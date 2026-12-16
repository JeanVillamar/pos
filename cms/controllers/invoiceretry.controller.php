<?php

/*=============================================
Retry policy for invoices that did not reach AUTORIZADO.

Pure decisions (no I/O, unit tested) used by the reprocessor
(cms/workers/reprocesar_facturas.php), the manual "resend" endpoint and
the stuck-invoice alert. Timestamps stored by the database are UTC.

SRI codes this relies on (from the SRI technical sheet and the worker logs):
  43 CLAVE ACCESO REGISTRADA  the key was already received -> only query the authorization
  70 CLAVE ACCESO EN PROCESAMIENTO  still being processed  -> only query the authorization
  anything else returned at reception (35 bad XML, 39 invalid signature,
  45 sequential already registered, ...) is a content error: retrying the
  same document can never fix it, so it is not retried automatically.
=============================================*/
require_once __DIR__ . '/sridocument.controller.php';

class InvoiceRetry
{
	const FINAL_STATUSES = array("AUTORIZADO", "NO AUTORIZADO");

	// Statuses where the reception already accepted the key: only query the authorization
	const RECEIVED_STATUSES = array("RECIBIDA", "EN PROCESO", "SIN_RESPUESTA");

	const RETRYABLE_STATUSES = array("PENDIENTE", "ERROR", "RECIBIDA", "EN PROCESO", "SIN_RESPUESTA");

	// A credit note is stored with this status while its items and cash link are being
	// written; it is published as PENDIENTE only once everything is in place. Nothing
	// (cron, manual resend) may send a document in this state.
	const CREATING_STATUS = "CREANDO";

	// last_error_invoice values that make a DEVUELTA document retryable (see classifyStored)
	const TRANSIENT_MARKERS = array("SIN_RESPUESTA", "CLAVE ACCESO REGISTRADA", "CLAVE ACCESO EN PROCESAMIENTO");

	const DEFAULTS = array(
		// wait after the 1st, 2nd, ... attempt; the last value repeats
		"backoff_segundos" => array(60, 120, 300, 600, 1800, 3600),
		// stop retrying automatically this many hours after the invoice was created
		"horas_max"        => 24,
		// an invoice not authorized after this many minutes raises the alert
		"alerta_minutos"   => 10
	);

	/*=============================================
	Settings from facturacion.config.php ("reintentos_factura"), with defaults
	=============================================*/
	/*=============================================
	Statuses a document can still leave by retrying (everything not final):
	the reprocessor queries each one so the API limit applies to due documents
	only, never to the newest rows of any status
	=============================================*/
	public static function candidateStatuses(): array
	{
		return array_merge(self::RETRYABLE_STATUSES, array("DEVUELTA"));
	}

	public static function transientMarkers(): array
	{
		return self::TRANSIENT_MARKERS;
	}

	/*=============================================
	API query fragments (without select/order/limit) that list only documents a
	retry can act on. DEVUELTA is split by its last error: permanent rejections
	are the bulk of that status and must not fill the per-query window.
	$type is the SRI document type, so the credit_notes column names apply.
	=============================================*/
	public static function candidateQueries(string $type): array
	{
		$status = SriDocument::column("status_invoice", $type);
		$error = SriDocument::column("last_error_invoice", $type);
		$queries = array();

		foreach (self::RETRYABLE_STATUSES as $name) {
			$queries[] = "linkTo=" . $status . "&equalTo=" . rawurlencode($name);
		}

		$queries[] = "linkTo=" . $status . "," . $error . "&equalTo=DEVUELTA,SIN_RESPUESTA";

		foreach (array_slice(self::TRANSIENT_MARKERS, 1) as $marker) {
			$queries[] = "linkTo=" . $error . "," . $status . "&search=" . rawurlencode($marker) . ",DEVUELTA";
		}

		return $queries;
	}

	public static function settings($config): array
	{
		$custom = is_array($config) && is_array($config["reintentos_factura"] ?? null) ? $config["reintentos_factura"] : array();
		$out = self::DEFAULTS;

		$schedule = $custom["backoff_segundos"] ?? null;
		if (is_array($schedule) && count($schedule) > 0 && count(array_filter($schedule, fn($v) => is_int($v) && $v > 0)) === count($schedule)) {
			$out["backoff_segundos"] = array_values($schedule);
		}

		foreach (array("horas_max", "alerta_minutos") as $key) {
			if (isset($custom[$key]) && is_numeric($custom[$key]) && $custom[$key] > 0) {
				$out[$key] = (int)$custom[$key];
			}
		}

		return $out;
	}

	public static function backoffSeconds(int $attempts, array $settings): int
	{
		$schedule = $settings["backoff_segundos"];
		$index = max(1, $attempts) - 1;

		return (int)$schedule[min($index, count($schedule) - 1)];
	}

	public static function normalizeStatus($status): string
	{
		return strtoupper(trim((string)$status));
	}

	public static function parseUtc($value): ?int
	{
		if (!is_string($value) || trim($value) === "") {
			return null;
		}

		$time = strtotime($value . " UTC");

		return $time === false ? null : $time;
	}

	/*=============================================
	Classify what the SRI answered at reception:
	  registered  the key is already in the SRI (43/70) -> go on with the authorization
	  transient   no answer at all -> same document may be sent again
	  permanent   the SRI rejected the content -> never retried by itself
	=============================================*/
	public static function classifyMessages($estado, array $mensajes): string
	{
		$registered = false;

		foreach ($mensajes as $m) {
			$m = trim((string)$m);

			if (preg_match('/^(43|70)\b/', $m) || stripos($m, "CLAVE ACCESO REGISTRADA") !== false || stripos($m, "CLAVE ACCESO EN PROCESAMIENTO") !== false) {
				$registered = true;
			} elseif ($m !== "") {
				return "permanent";
			}
		}

		if ($registered) {
			return "registered";
		}

		return self::normalizeStatus($estado) === "SIN_RESPUESTA" ? "transient" : "permanent";
	}

	/*=============================================
	Same classification from invoices.last_error_invoice
	(one message per line; a bare SIN_RESPUESTA line = no answer)
	=============================================*/
	public static function classifyStored($lastError): string
	{
		$lines = array_values(array_filter(array_map("trim", preg_split('/\R/', (string)$lastError)), fn($l) => $l !== ""));

		if (count($lines) === 0) {
			return "permanent";
		}

		if ($lines === array("SIN_RESPUESTA")) {
			return "transient";
		}

		return self::classifyMessages("DEVUELTA", $lines);
	}

	/*=============================================
	What to do with this invoice now:
	  final      AUTORIZADO / NO AUTORIZADO: never touched
	  permanent  needs a human (invalid content, unknown status)
	  expired    older than the give-up window
	  wait       backoff not elapsed
	  due        retry now
	$force is the manual resend: ignores backoff and give-up window.
	=============================================*/
	public static function decide(array $row, int $now, array $settings, bool $force = false): string
	{
		$status = self::normalizeStatus($row["status_invoice"] ?? "");

		if (in_array($status, self::FINAL_STATUSES, true)) {
			return "final";
		}

		if ($status === self::CREATING_STATUS) {
			return "creating";
		}

		if ($force) {
			return "due";
		}

		if ($status === "DEVUELTA") {
			if (self::classifyStored($row["last_error_invoice"] ?? "") === "permanent") {
				return "permanent";
			}
		} elseif (!in_array($status, self::RETRYABLE_STATUSES, true)) {
			return "permanent";
		}

		$queued = self::parseUtc($row["queued_at_invoice"] ?? null);

		if ($queued !== null && $now - $queued > $settings["horas_max"] * 3600 && !self::isWaitingForMail($row)) {
			return "expired";
		}

		$attempts = (int)($row["attempts_invoice"] ?? 0);
		$reference = self::parseUtc($row["last_attempt_invoice"] ?? null) ?? $queued;

		if ($reference !== null && $now < $reference + self::backoffSeconds($attempts, $settings)) {
			return "wait";
		}

		return "due";
	}

	/*=============================================
	Row fields after the SRI AUTHORIZED a document but a local output step failed
	(authorized XML, PDF): the document must keep an authorize-only state, never
	ERROR, which would demand the signed XML again before querying the SRI.
	RECIBIDA means "the SRI has it": retries only re-query the authorization and
	finish the local steps; the marker keeps the cause visible.
	=============================================*/
	private const AUTHORIZED_MARKER = "AUTORIZADO_EN_SRI:";

	// Written by MailSettings::waitForLookup in the stored error: wait N of the limit
	const MAIL_WAIT_PATTERN = '/\(espera ([0-9]{1,3}) de /';

	public static function localFailureFields(string $message): array
	{
		return array(
			"status_invoice"     => "RECIBIDA",
			"last_error_invoice" => self::AUTHORIZED_MARKER . " falló un paso local, se reintenta la finalización: " . $message
		);
	}

	/*=============================================
	Does the stored row already record that the SRI authorized the document
	(set by localFailureFields)? A later attempt starts from this state so a
	failed authorization query cannot erase it.
	=============================================*/
	public static function isAuthorizedBySri(?array $row): bool
	{
		return $row !== null
			&& self::normalizeStatus($row["status_invoice"] ?? "") === "RECIBIDA"
			&& strpos((string)($row["last_error_invoice"] ?? ""), self::AUTHORIZED_MARKER) === 0;
	}

	/*=============================================
	Authorized by the SRI and only waiting for its email account to be read.
	That wait has its own limit, after which the document is completed without
	email: the age limit must not leave it open before that.
	=============================================*/
	public static function isWaitingForMail(array $row): bool
	{
		return self::isAuthorizedBySri($row)
			&& preg_match(self::MAIL_WAIT_PATTERN, (string)$row["last_error_invoice"]) === 1;
	}

	/*=============================================
	authorize = the SRI already has the key: only query the authorization
	resend    = send reception first (a 43 answer then falls through to authorization)
	=============================================*/
	public static function mode(array $row): string
	{
		$status = self::normalizeStatus($row["status_invoice"] ?? "");

		if (in_array($status, self::RECEIVED_STATUSES, true)) {
			return "authorize";
		}

		if ($status === "DEVUELTA" && self::classifyStored($row["last_error_invoice"] ?? "") === "registered") {
			return "authorize";
		}

		return "resend";
	}

	/*=============================================
	What to do with a document once its per-key lock is held, from the row
	re-read AFTER acquiring it (a candidate selected earlier may have been
	finished by another process while this one waited):
	  missing  the row could not be read: do not talk to the SRI blindly
	  done     already AUTORIZADO
	  rejected already NO AUTORIZADO
	  go       still eligible, with the mode refreshed from the fresh row
	=============================================*/
	public static function lockedDecision(?array $row): array
	{
		if ($row === null) {
			return array("action" => "missing", "mode" => "resend");
		}

		$status = self::normalizeStatus($row["status_invoice"] ?? "");

		if ($status === "AUTORIZADO") {
			return array("action" => "done", "mode" => "resend");
		}

		if ($status === "NO AUTORIZADO") {
			return array("action" => "rejected", "mode" => "resend");
		}

		if ($status === self::CREATING_STATUS) {
			return array("action" => "creating", "mode" => "resend");
		}

		return array("action" => "go", "mode" => self::mode($row));
	}

	/*=============================================
	49-digit access key: ddmmyyyy(8) tipo(2) ruc(13) ambiente(1)
	estab(3) pto(3) secuencial(9) codigo(8) emision(1) dv(1)
	=============================================*/
	public static function parseAccessKey($key): ?array
	{
		if (!is_string($key) || !preg_match('/^\d{49}$/', $key)) {
			return null;
		}

		return array(
			"fecha"      => substr($key, 0, 8),
			"tipo"       => substr($key, 8, 2),
			"ruc"        => substr($key, 10, 13),
			"ambiente"   => substr($key, 23, 1),
			"estab"      => substr($key, 24, 3),
			"pto"        => substr($key, 27, 3),
			"secuencial" => substr($key, 30, 9)
		);
	}

	/*=============================================
	Signed XML file of an access key; the name depends on the document type
	(see SriDocument): invoices keep "firmado_<estab><pto><sec>.xml", credit
	notes use "firmado_04-<estab><pto><sec>.xml".
	=============================================*/
	public static function signedXmlFilename($key): ?string
	{
		return SriDocument::signedFilename($key);
	}

	/*=============================================
	Not final and older than the alert threshold (measured from creation)
	=============================================*/
	public static function isStuck(array $row, int $now, int $minutes): bool
	{
		if (in_array(self::normalizeStatus($row["status_invoice"] ?? ""), self::FINAL_STATUSES, true)) {
			return false;
		}

		$queued = self::parseUtc($row["queued_at_invoice"] ?? null);

		return $queued !== null && $now - $queued >= $minutes * 60;
	}

	/*=============================================
	Rows that raise the alert, oldest first
	=============================================*/
	public static function stuck(array $rows, int $now, int $minutes): array
	{
		$out = array_values(array_filter(array_map(fn($row) => (array)$row, $rows), fn($row) => self::isStuck($row, $now, $minutes)));

		usort($out, fn($a, $b) => strcmp((string)($a["queued_at_invoice"] ?? ""), (string)($b["queued_at_invoice"] ?? "")));

		return $out;
	}

	/*=============================================
	Show the "Reenviar al SRI" action
	=============================================*/
	public static function canResend($status): bool
	{
		$status = self::normalizeStatus($status);

		return $status !== "" && $status !== self::CREATING_STATUS && !in_array($status, self::FINAL_STATUSES, true);
	}
}

<?php

require_once __DIR__ . '/invoiceretry.controller.php';

/*=============================================
Reuse of a reserved invoice sequential across retries of the same order.

The sequential is reserved through the API (secuencials counter) before the
XML is signed. If invoicing fails afterwards the number would be lost and the
retry would reserve a new one, leaving a gap in the SRI numbering. The order
therefore stores the number it reserved ("estab-pto-sequential") and a retry
reuses it, but only when that cannot clash with a document the SRI may know.
=============================================*/
class SecuencialReuse
{
	/*=============================================
	Value stored in orders.secuencial_order
	=============================================*/
	public static function format($estab, $pto, $secuencial): string
	{
		return str_pad((string)$estab, 3, "0", STR_PAD_LEFT)
			. "-" . str_pad((string)$pto, 3, "0", STR_PAD_LEFT)
			. "-" . str_pad((string)$secuencial, 9, "0", STR_PAD_LEFT);
	}

	/*=============================================
	SRI establishment (1-999) of the office that issues the document, or null.
	Never the one of the session: a general admin who chose an office in the header
	has none, and without it the API would count every invoice as number 1.
	=============================================*/
	public static function establishment($office): ?int
	{
		$estab = (int)($office->id_local_office ?? 0);

		return $estab >= 1 && $estab <= 999 ? $estab : null;
	}

	/*=============================================
	Status to hand to reusable() for an invoice row. A DEVUELTA with no SRI answer
	(SIN_RESPUESTA) or with its key already registered is still in flight: the SRI
	may hold that number, so only a content rejection counts as DEVUELTA.
	=============================================*/
	public static function statusForReuse($status, $lastError): string
	{
		$status = (string)$status;

		if (InvoiceRetry::normalizeStatus($status) === "DEVUELTA" && InvoiceRetry::classifyStored($lastError) !== "permanent") {
			return "DEVUELTA_EN_CURSO";
		}

		return $status;
	}

	/*=============================================
	Returns the 9-digit sequential to reuse, or null when a new one must be reserved.

	Rule (conservative): reuse only if the stored number belongs to the same
	establishment/emission point AND the order has either no invoice at all
	(failed before the invoice row existed, e.g. signing error) or only
	DEVUELTA invoices (the SRI rejected them at reception, so the number was
	never registered and a new access key with it is accepted).
	Any other status (AUTORIZADO, PENDIENTE, EN PROCESO, RECIBIDA,
	NO AUTORIZADO, ERROR, unknown) means the number may be, or already is,
	known to the SRI, so it is never reused.
	=============================================*/
	public static function reusable($stored, array $invoiceStatuses, $estab, $pto): ?string
	{
		if (!is_string($stored) || !preg_match('/^(\d{3})-(\d{3})-(\d{9})$/', $stored, $m)) {
			return null;
		}

		if ($m[1] !== str_pad((string)$estab, 3, "0", STR_PAD_LEFT)
			|| $m[2] !== str_pad((string)$pto, 3, "0", STR_PAD_LEFT)) {
			return null;
		}

		foreach ($invoiceStatuses as $status) {
			if ($status !== "DEVUELTA") {
				return null;
			}
		}

		return $m[3];
	}

	/*=============================================
	True only when the API confirmed the invoice row was inserted
	(status 200 and a non-empty insert id). The background worker, which
	is what submits the document to the SRI, must not be launched otherwise.
	=============================================*/
	public static function invoiceInsertConfirmed($response): bool
	{
		if (!is_object($response) || !isset($response->status) || $response->status !== 200) {
			return false;
		}

		$results = $response->results ?? null;
		if (is_array($results)) {
			$results = (object)$results;
		}
		if (!is_object($results) || !isset($results->lastId)) {
			return false;
		}

		return (int)$results->lastId > 0;
	}
}

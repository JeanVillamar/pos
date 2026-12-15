<?php

/*=============================================
Reprocesador de comprobantes electrónicos atascados (cola de reintentos del SRI)

Reintenta las facturas y notas de crédito que no llegaron a AUTORIZADO (PENDIENTE, ERROR,
RECIBIDA, EN PROCESO y algunas DEVUELTA) con backoff exponencial:
  - NO AUTORIZADO y AUTORIZADO nunca se tocan.
  - DEVUELTA solo si el SRI no respondió o la clave ya estaba registrada;
    un rechazo por contenido (firma, estructura, secuencial) no se reintenta.
  - Si el SRI ya tiene la clave (RECIBIDA / EN PROCESO) solo se consulta la
    autorización; si no, se reenvía la recepción y luego la autorización.
  - Pasadas "horas_max" desde su creación se deja de reintentar sola
    (queda visible en Facturación con su último error).

Política configurable en cms/config/facturacion.config.php ("reintentos_factura").

Uso:
  php reprocesar_facturas.php              # una pasada (pensado para cron)
  php reprocesar_facturas.php --dry-run    # solo muestra qué haría
  php reprocesar_facturas.php --id=42      # reintento manual de una factura (ignora backoff)
  php reprocesar_facturas.php --nc=7       # reintento manual de una nota de crédito (ignora backoff)

Una sola instancia a la vez (flock global); una segunda sale de inmediato.
=============================================*/

if (php_sapi_name() !== "cli") {
	die("Este script solo puede ejecutarse por línea de comandos.");
}

date_default_timezone_set("America/Guayaquil");

require_once __DIR__ . "/factura_lib.php";

function salida($mensaje)
{
	echo "[" . date("Y-m-d H:i:s") . "] " . $mensaje . PHP_EOL;
}

$opciones = getopt("", array("dry-run", "id:", "nc:"));
$dryRun   = isset($opciones["dry-run"]);

// A manual run targets one document: an invoice (--id) or a credit note (--nc)
$manualTipo = isset($opciones["nc"]) ? SriDocument::CREDIT_NOTE : SriDocument::INVOICE;
$manual     = isset($opciones["nc"]) ? (int)$opciones["nc"] : (isset($opciones["id"]) ? (int)$opciones["id"] : null);

/*=============================================
Single instance: a manual run only competes per key
=============================================*/
$lockGlobal = null;
if ($manual === null) {
	$lockGlobal = @fopen(facturaRutaLogs() . "/reprocesar.lock", "c");
	if (!$lockGlobal) {
		// Not contention: the lock file cannot be opened (another OS user owns it)
		salida("ERROR: no se pudo abrir " . facturaRutaLogs() . "/reprocesar.lock; el reprocesador debe correr con el usuario del servidor web (ver PRODUCCION.md).");
		exit(2);
	}
	if (!flock($lockGlobal, LOCK_EX | LOCK_NB)) {
		salida("Ya hay un reprocesador en ejecución, se sale.");
		exit(0);
	}
}

$config = file_exists(__DIR__ . "/../config/facturacion.config.php") ? require __DIR__ . "/../config/facturacion.config.php" : array();
$politica = InvoiceRetry::settings($config);
$ahora = time();

// Keep the cashier's connectivity notice fresh (cheap: one short TCP connect, already a CLI)
if ($manual === null && !$dryRun) {
	require_once __DIR__ . "/../controllers/sriconnectivity.controller.php";
	SriConnectivity::runLocked($config, SriConnectivity::cacheFile(), SriConnectivity::lockFile(), $ahora);
}

// Columns read per document, written with the invoices names and translated to each table
$columnasBase = array("id_invoice", "id_order_invoce", "access_key_invoice", "status_invoice", "attempts_invoice", "last_attempt_invoice", "last_error_invoice", "queued_at_invoice", "recipient_email_invoice");

$resumen = array("due" => 0, "wait" => 0, "final" => 0, "permanent" => 0, "expired" => 0, "creating" => 0);
$ultimoExit = 0;
$encontrado = false;
$consultasFallidas = 0;

foreach ($manual !== null ? array($manualTipo) : array(SriDocument::INVOICE, SriDocument::CREDIT_NOTE) as $tipo) {

	$meta = SriDocument::meta($tipo);
	$columnas = implode(",", array_map(fn($c) => SriDocument::column($c, $tipo), $columnasBase));
	$idColumna = $meta["id"];

	if ($manual !== null) {
		$r = CurlController::request($meta["table"] . "?linkTo=" . $idColumna . "&equalTo=" . $manual . "&select=" . $columnas, "GET", array());
	} else {
		// Eligibility is filtered BEFORE the limit (InvoiceRetry::candidateQueries): finished
		// or permanently rejected rows can never fill the window and hide a due document.
		// A failed query is reported, never read as "nothing to do".
		$r = (object)array("status" => 404, "results" => array());
		$porId = array();

		foreach (InvoiceRetry::candidateQueries($tipo) as $consulta) {
			$q = CurlController::request(
				$meta["table"] . "?" . $consulta
				. "&orderBy=" . $idColumna . "&orderMode=DESC&startAt=0&endAt=500&select=" . $columnas,
				"GET",
				array()
			);

			if ($q && $q->status == 200 && !empty($q->results)) {
				foreach ($q->results as $fila) {
					$porId[(int)$fila->{$idColumna}] = $fila;
				}
			} elseif (!$q || $q->status != 404) {
				$consultasFallidas++;
				salida("ERROR: falló la consulta de " . $meta["table"] . " (" . $consulta . "): " . ($q ? $q->status : "sin respuesta"));
			}
		}

		if (count($porId) > 0) {
			ksort($porId, SORT_NUMERIC);
			$r = (object)array("status" => 200, "results" => array_reverse(array_values($porId)));
		}
	}

	if (!$r || $r->status != 200 || empty($r->results)) {
		continue;
	}

	$encontrado = true;

	foreach (array_reverse($r->results) as $fila) {

		$fila = SriDocument::normalizeRow((array)$fila, $tipo);
		$clave = (string)$fila["access_key_invoice"];
		$decision = InvoiceRetry::decide($fila, $ahora, $politica, $manual !== null);
		$resumen[$decision]++;
		$etiqueta = $meta["label"] . " " . $fila["id_invoice"];

		if ($decision != "due") {
			if ($manual !== null) {
				salida($etiqueta . " (" . $fila["status_invoice"] . "): no se reintenta (" . $decision . ").");
				$ultimoExit = 1;
			}
			continue;
		}

		$archivo = InvoiceRetry::signedXmlFilename($clave);
		$rutaFirmado = $archivo ? facturaRutaCms() . "/xml/firmados/" . $archivo : null;
		$modo = InvoiceRetry::mode($fila);

		// The signed XML is only needed to (re)send the reception; when the SRI already
		// has the key only the authorization is queried. A missing file is a local
		// problem: it is logged and never written to last_error (that column holds the
		// SRI classification, and a local text would turn a retryable row permanent).
		if ($modo !== "authorize" && (!$rutaFirmado || !is_file($rutaFirmado))) {
			$mensajeLocal = $etiqueta . ": no se encontró el XML firmado (" . ($archivo ?: "clave inválida") . "); se conserva el estado y se reintentará.";
			salida($mensajeLocal);
			if (!$dryRun && $clave !== "") {
				facturaLog($clave, $mensajeLocal);
			}
			$ultimoExit = 1;
			continue;
		}

		if ($dryRun) {
			salida("[dry-run] " . $etiqueta . " (" . $fila["status_invoice"] . ", intentos " . (int)$fila["attempts_invoice"] . ") -> " . $modo);
			continue;
		}

		list($emailCliente, $emailEmisor) = facturaCorreos($fila, $rutaFirmado);

		salida($etiqueta . " (" . $fila["status_invoice"] . ", intentos " . (int)$fila["attempts_invoice"] . ") -> " . $modo);
		$codigo = facturaProcesar($rutaFirmado, $clave, $emailCliente, $emailEmisor, $modo);
		salida("  resultado: " . $codigo . ($codigo === FACTURA_OK ? " (AUTORIZADO)" : ""));

		if ($codigo !== FACTURA_OK) {
			$ultimoExit = 1;
		}
	}
}

/*=============================================
Credit-note stock/cash effects an earlier run could not finish
=============================================*/
if ($manual === null) {
	require_once facturaRutaCms() . "/controllers/creditnoteservice.controller.php";
	$abandonadas = CreditNoteService::abandonStaleCreations($dryRun);

	if ($abandonadas["failed"]) {
		$consultasFallidas++;
		salida("ERROR: no se pudo consultar las notas de crédito en creación.");
	} elseif ($abandonadas["found"] > 0) {
		salida(($dryRun ? "[dry-run] " : "") . "Notas de crédito con la creación interrumpida: " . $abandonadas["found"] . ", cerradas: " . $abandonadas["closed"] . ".");
	}

	$efectos = CreditNoteService::finishPendingEffects($dryRun);

	if (!empty($efectos["failed"])) {
		$consultasFallidas++;
		salida("ERROR: no se pudo consultar los efectos pendientes de notas de crédito.");
	}

	if ($efectos["found"] > 0) {
		salida(($dryRun ? "[dry-run] " : "") . "Efectos de notas de crédito pendientes: " . $efectos["found"] . ", completados: " . $efectos["finished"] . ".");
	}
}

if ($manual !== null && !$encontrado) {
	salida("No existe el comprobante " . $manual . ".");
	exit(1);
}

if ($manual === null && !$encontrado) {
	salida($consultasFallidas > 0 ? "Pasada incompleta: " . $consultasFallidas . " consulta(s) fallaron." : "Sin comprobantes para revisar.");
	exit($consultasFallidas > 0 ? 2 : 0);
}

salida("Resumen: " . json_encode($resumen));
exit($manual !== null ? $ultimoExit : ($consultasFallidas > 0 ? 2 : 0));

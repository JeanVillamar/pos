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
	$lockGlobal = fopen(facturaRutaLogs() . "/reprocesar.lock", "c");
	if (!$lockGlobal || !flock($lockGlobal, LOCK_EX | LOCK_NB)) {
		salida("Ya hay un reprocesador en ejecución, se sale.");
		exit(0);
	}
}

$config = file_exists(__DIR__ . "/../config/facturacion.config.php") ? require __DIR__ . "/../config/facturacion.config.php" : array();
$politica = InvoiceRetry::settings($config);
$ahora = time();

// Columns read per document, written with the invoices names and translated to each table
$columnasBase = array("id_invoice", "id_order_invoce", "access_key_invoice", "status_invoice", "attempts_invoice", "last_attempt_invoice", "last_error_invoice", "queued_at_invoice");

$resumen = array("due" => 0, "wait" => 0, "final" => 0, "permanent" => 0, "expired" => 0);
$ultimoExit = 0;
$encontrado = false;

foreach ($manual !== null ? array($manualTipo) : array(SriDocument::INVOICE, SriDocument::CREDIT_NOTE) as $tipo) {

	$meta = SriDocument::meta($tipo);
	$columnas = implode(",", array_map(fn($c) => SriDocument::column($c, $tipo), $columnasBase));
	$idColumna = $meta["id"];

	if ($manual !== null) {
		$r = CurlController::request($meta["table"] . "?linkTo=" . $idColumna . "&equalTo=" . $manual . "&select=" . $columnas, "GET", array());
	} else {
		// Filter by non-final status BEFORE the limit: with one unfiltered "newest 500"
		// query, finished documents could fill the window and hide older due ones.
		// One query per status (case-insensitive match), merged oldest first.
		$r = (object)array("status" => 404, "results" => array());
		$porId = array();

		foreach (InvoiceRetry::candidateStatuses() as $estado) {
			$q = CurlController::request(
				$meta["table"] . "?linkTo=" . SriDocument::column("status_invoice", $tipo) . "&equalTo=" . urlencode($estado)
				. "&orderBy=" . $idColumna . "&orderMode=DESC&startAt=0&endAt=500&select=" . $columnas,
				"GET",
				array()
			);

			if ($q && $q->status == 200 && !empty($q->results)) {
				foreach ($q->results as $fila) {
					$porId[(int)$fila->{$idColumna}] = $fila;
				}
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

		if (!$rutaFirmado || !is_file($rutaFirmado)) {
			salida($etiqueta . ": no se encontró el XML firmado (" . ($archivo ?: "clave inválida") . ").");
			facturaActualizar($clave, array("last_error_invoice" => "No se encontró el XML firmado " . $archivo));
			$ultimoExit = 1;
			continue;
		}

		$modo = InvoiceRetry::mode($fila);

		if ($dryRun) {
			salida("[dry-run] " . $etiqueta . " (" . $fila["status_invoice"] . ", intentos " . (int)$fila["attempts_invoice"] . ") -> " . $modo);
			continue;
		}

		list($emailCliente, $emailEmisor) = facturaCorreos($fila["id_order_invoce"]);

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
	$efectos = CreditNoteService::finishPendingEffects($dryRun);

	if ($efectos["found"] > 0) {
		salida(($dryRun ? "[dry-run] " : "") . "Efectos de notas de crédito pendientes: " . $efectos["found"] . ", completados: " . $efectos["finished"] . ".");
	}
}

if ($manual !== null && !$encontrado) {
	salida("No existe el comprobante " . $manual . ".");
	exit(1);
}

if ($manual === null && !$encontrado) {
	salida("Sin comprobantes para revisar.");
	exit(0);
}

salida("Resumen: " . json_encode($resumen));
exit($manual !== null ? $ultimoExit : 0);

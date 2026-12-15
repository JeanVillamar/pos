<?php

/*=============================================
Reprocesador de facturas electrónicas atascadas (cola de reintentos del SRI)

Reintenta las facturas que no llegaron a AUTORIZADO (PENDIENTE, ERROR,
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

$opciones = getopt("", array("dry-run", "id:"));
$dryRun   = isset($opciones["dry-run"]);
$idManual = isset($opciones["id"]) ? (int)$opciones["id"] : null;

/*=============================================
Single instance: a manual --id run only competes per key
=============================================*/
$lockGlobal = null;
if ($idManual === null) {
	$lockGlobal = fopen(facturaRutaLogs() . "/reprocesar.lock", "c");
	if (!$lockGlobal || !flock($lockGlobal, LOCK_EX | LOCK_NB)) {
		salida("Ya hay un reprocesador en ejecución, se sale.");
		exit(0);
	}
}

$config = file_exists(__DIR__ . "/../config/facturacion.config.php") ? require __DIR__ . "/../config/facturacion.config.php" : array();
$politica = InvoiceRetry::settings($config);
$ahora = time();

$columnas = "id_invoice,id_order_invoce,access_key_invoice,status_invoice,attempts_invoice,last_attempt_invoice,last_error_invoice,queued_at_invoice";

if ($idManual !== null) {
	$r = CurlController::request("invoices?linkTo=id_invoice&equalTo=" . $idManual . "&select=" . $columnas, "GET", array());
} else {
	$r = CurlController::request("invoices?orderBy=id_invoice&orderMode=DESC&startAt=0&endAt=500&select=" . $columnas, "GET", array());
}

if (!$r || $r->status != 200 || empty($r->results)) {
	salida($idManual !== null ? "No existe la factura " . $idManual . "." : "Sin facturas para revisar.");
	exit($idManual !== null ? 1 : 0);
}

$resumen = array("due" => 0, "wait" => 0, "final" => 0, "permanent" => 0, "expired" => 0);
$ultimoExit = 0;

foreach (array_reverse($r->results) as $fila) {

	$fila = (array)$fila;
	$clave = (string)$fila["access_key_invoice"];
	$decision = InvoiceRetry::decide($fila, $ahora, $politica, $idManual !== null);
	$resumen[$decision]++;

	if ($decision != "due") {
		if ($idManual !== null) {
			salida("Factura " . $fila["id_invoice"] . " (" . $fila["status_invoice"] . "): no se reintenta (" . $decision . ").");
			$ultimoExit = 1;
		}
		continue;
	}

	$archivo = InvoiceRetry::signedXmlFilename($clave);
	$rutaFirmado = $archivo ? facturaRutaCms() . "/xml/firmados/" . $archivo : null;

	if (!$rutaFirmado || !is_file($rutaFirmado)) {
		salida("Factura " . $fila["id_invoice"] . ": no se encontró el XML firmado (" . ($archivo ?: "clave inválida") . ").");
		facturaActualizar($clave, array("last_error_invoice" => "No se encontró el XML firmado " . $archivo));
		$ultimoExit = 1;
		continue;
	}

	$modo = InvoiceRetry::mode($fila);

	if ($dryRun) {
		salida("[dry-run] Factura " . $fila["id_invoice"] . " (" . $fila["status_invoice"] . ", intentos " . (int)$fila["attempts_invoice"] . ") -> " . $modo);
		continue;
	}

	list($emailCliente, $emailEmisor) = facturaCorreos($fila["id_order_invoce"]);

	salida("Factura " . $fila["id_invoice"] . " (" . $fila["status_invoice"] . ", intentos " . (int)$fila["attempts_invoice"] . ") -> " . $modo);
	$codigo = facturaProcesar($rutaFirmado, $clave, $emailCliente, $emailEmisor, $modo);
	salida("  resultado: " . $codigo . ($codigo === FACTURA_OK ? " (AUTORIZADO)" : ""));

	if ($codigo !== FACTURA_OK) {
		$ultimoExit = 1;
	}
}

salida("Resumen: " . json_encode($resumen));
exit($idManual !== null ? $ultimoExit : 0);

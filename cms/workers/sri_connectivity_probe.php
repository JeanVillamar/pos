<?php

/*=============================================
Background SRI reachability probe (launched by cms/ajax/connectivity.ajax.php).

Probes the reception host once and writes the shared cache atomically. Only one probe runs
at a time (non-blocking flock); a second one exits immediately.
=============================================*/

if (php_sapi_name() !== "cli") {
	die("Este script solo puede ejecutarse por línea de comandos.");
}

require_once __DIR__ . "/../controllers/sriconnectivity.controller.php";

$ruta = __DIR__ . "/../config/facturacion.config.php";
$config = file_exists($ruta) ? require $ruta : array();

$ran = SriConnectivity::runLocked($config, SriConnectivity::cacheFile(), SriConnectivity::lockFile(), time());

echo "[" . date("Y-m-d H:i:s") . "] " . ($ran ? "probe done" : "skipped (another probe is running or no endpoint)") . PHP_EOL;

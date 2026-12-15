<?php

require_once "../controllers/ajaxguard.controller.php";
require_once "../controllers/sriconnectivity.controller.php";

/*=============================================
SRI reachability for the cashier's notice. Read-only GET (no CSRF), any logged-in admin.
The probe is cached, so polling never stalls on the network.
=============================================*/

AjaxGuard::enforce(AjaxGuard::ANY);

// Release the session lock: a slow probe must not block the other requests of the user
session_write_close();

$ruta = __DIR__ . "/../config/facturacion.config.php";
$config = file_exists($ruta) ? require $ruta : array();

$status = SriConnectivity::status($config, SriConnectivity::cacheFile(), time());

header("Content-Type: application/json");
header("Cache-Control: no-store");

echo json_encode(array(
	"status" => 200,
	"online" => $status["online"],
	"checked_at" => $status["checked_at"],
	"message" => SriConnectivity::MESSAGE
));

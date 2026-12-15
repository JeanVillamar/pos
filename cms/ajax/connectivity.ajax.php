<?php

require_once "../controllers/ajaxguard.controller.php";
require_once "../controllers/sriconnectivity.controller.php";

/*=============================================
SRI reachability for the cashier's notice. Read-only GET (no CSRF), any logged-in admin.
Never probes the network: it reads the cache and, when it is stale, launches ONE background
CLI probe, returning the last known status meanwhile.
=============================================*/

AjaxGuard::enforce(AjaxGuard::ANY);

session_write_close();

$ruta = __DIR__ . "/../config/facturacion.config.php";
$config = file_exists($ruta) ? require $ruta : array();

$state = SriConnectivity::read($config, SriConnectivity::cacheFile(), time());

// one launch per cooldown, however many dashboards poll at once
if (SriConnectivity::shouldLaunch($state) && SriConnectivity::claimLaunch(SriConnectivity::launchMarkerFile(), time())) {
	SriConnectivity::launchProbe();
}

header("Content-Type: application/json");
header("Cache-Control: no-store");

echo json_encode(array(
	"status" => 200,
	"configured" => $state["configured"],
	// null (unknown / not configured) never shows the warning
	"online" => $state["online"],
	"stale" => $state["stale"],
	"checked_at" => $state["checked_at"],
	"message" => SriConnectivity::message($config)
));

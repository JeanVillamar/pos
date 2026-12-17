<?php

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
Numbers of the page Informes (SalesReport). GET: it only reads.
  ?period=hoy|7d|30d|mes|mes_anterior|anio|rango[&from=YYYY-MM-DD&to=YYYY-MM-DD]
The office is the one of the session, never one sent by the browser.
=============================================*/

AjaxGuard::enforce(AjaxGuard::page("informes"));

require_once "../controllers/curl.controller.php";
require_once "../controllers/salesreport.controller.php";

$report = SalesReport::load(
	SalesReport::period($_GET["period"] ?? "", date("Y-m-d"), $_GET["from"] ?? "", $_GET["to"] ?? ""),
	$_SESSION["admin"]->id_office_admin ?? 0
);

http_response_code($report === null ? 502 : 200);
header("Content-Type: application/json; charset=utf-8");

echo json_encode($report ?? array("error" => "No se pudo calcular el informe"), JSON_INVALID_UTF8_SUBSTITUTE);

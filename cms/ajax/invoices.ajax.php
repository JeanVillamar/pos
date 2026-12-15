<?php

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
Manual "Reenviar al SRI": superadmin/admin only, POST with CSRF token
(AjaxGuard rejects anything else with 401/403 before this runs).

Runs one synchronous reprocess of the invoice through the reprocessor CLI
(cms/workers/reprocesar_facturas.php --id=N), bounded by a timeout.
=============================================*/

AjaxGuard::enforce(AjaxGuard::BUILDER);

if(($_SERVER["REQUEST_METHOD"] ?? "") !== "POST"){

	AjaxGuard::deny(403);
}

require_once "../controllers/curl.controller.php";
require_once "../controllers/invoiceretry.controller.php";
require_once "../controllers/reprocessrunner.controller.php";

const RESEND_TIMEOUT_SECONDS = 60;

function respond($status, $payload){

	http_response_code($status);
	header("Content-Type: application/json");
	echo json_encode($payload);
	exit;
}

$idInvoice = $_POST["idInvoice"] ?? "";

if(!is_string($idInvoice) || !ctype_digit($idInvoice) || (int)$idInvoice < 1){

	respond(400, array("ok" => false, "message" => "Factura inválida"));
}

$idInvoice = (int)$idInvoice;
$columns = "id_invoice,status_invoice,attempts_invoice,last_error_invoice";

$row = CurlController::request("invoices?linkTo=id_invoice&equalTo=".$idInvoice."&select=".$columns, "GET", array());

if(!$row || $row->status != 200 || empty($row->results)){

	respond(404, array("ok" => false, "message" => "La factura no existe"));
}

if(!InvoiceRetry::canResend($row->results[0]->status_invoice)){

	respond(409, array("ok" => false, "message" => "La factura ya está en un estado final (".$row->results[0]->status_invoice.")"));
}

/*=============================================
Run the reprocessor and wait for it, killing it past the timeout
=============================================*/

$run = ReprocessRunner::run("--id", $idInvoice, RESEND_TIMEOUT_SECONDS);

if(!$run["started"]){

	respond(500, array("ok" => false, "message" => "No se pudo iniciar el reproceso"));
}

$timedOut = $run["timedOut"];

$after = CurlController::request("invoices?linkTo=id_invoice&equalTo=".$idInvoice."&select=".$columns, "GET", array());
$new = ($after && $after->status == 200 && !empty($after->results)) ? $after->results[0] : $row->results[0];

respond(200, array(
	"ok"      => ($new->status_invoice === "AUTORIZADO"),
	"status"  => $new->status_invoice,
	"timeout" => $timedOut,
	"message" => $timedOut
		? "El SRI tardó demasiado; se reintentará automáticamente"
		: ($new->status_invoice === "AUTORIZADO" ? "Factura autorizada" : "Estado: ".$new->status_invoice.($new->last_error_invoice ? " — ".mb_substr($new->last_error_invoice, 0, 160) : ""))
));

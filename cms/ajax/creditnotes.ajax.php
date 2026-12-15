<?php

require_once "../controllers/ajaxguard.controller.php";
require_once "../controllers/creditnote.controller.php";

/*=============================================
Credit notes (nota de crédito) endpoint: superadmin/admin only, POST with CSRF
token (AjaxGuard answers 401/403 before anything else runs).

  action=lines    invoice lines with the remaining creditable quantity
  action=preview  server-side totals of a requested credit (nothing is written)
  action=create   issue the credit note (idInvoice, motive, qty[idSale]=n, refundMethod:
                   efectivo|tarjeta|transferencia, empty = the invoice's own method)
  action=resend   run the SRI reprocessor for one credit note (idCreditNote)

Money shown by the browser is never read: the server recomputes everything.
=============================================*/

// Ecuador time: the caja of the day and the document dates depend on it
date_default_timezone_set('America/Guayaquil');

AjaxGuard::enforce(CreditNote::POLICY);

if(($_SERVER["REQUEST_METHOD"] ?? "") !== "POST"){

	AjaxGuard::deny(403);
}

require_once "../controllers/curl.controller.php";
require_once "../controllers/creditnoteservice.controller.php";
require_once "../controllers/reprocessrunner.controller.php";

const CREDIT_NOTE_RESEND_TIMEOUT_SECONDS = 60;

function respond($status, $payload){

	http_response_code($status);
	header("Content-Type: application/json");
	echo json_encode($payload);
	exit;
}

function respondResult($result){

	respond($result["status"], array(
		"ok"      => $result["ok"],
		"message" => $result["message"],
		"data"    => $result["data"] ?? array()
	));
}

/*=============================================
qty[idSale]=n -> [idSale => n]; blank inputs are "not returned"
=============================================*/

function requestedQuantities(){

	$requested = array();
	$posted = $_POST["qty"] ?? array();

	if(!is_array($posted)){

		return $requested;
	}

	foreach($posted as $idSale => $qty){

		if(is_array($qty) || trim((string)$qty) === ""){

			continue;
		}

		$requested[$idSale] = $qty;
	}

	return $requested;
}

$admin = $_SESSION["admin"];
$action = $_POST["action"] ?? "";

if($action === "lines"){

	respondResult(CreditNoteService::describe($_POST["idInvoice"] ?? "", $admin));
}

if($action === "preview"){

	respondResult(CreditNoteService::preview($_POST["idInvoice"] ?? "", requestedQuantities(), $admin));
}

if($action === "create"){

	respondResult(CreditNoteService::create($_POST["idInvoice"] ?? "", $_POST["motive"] ?? "", requestedQuantities(), $admin, $_POST["refundMethod"] ?? ""));
}

if($action === "resend"){

	$idNote = pos_valid_id($_POST["idCreditNote"] ?? "");

	if($idNote === null){

		respond(400, array("ok" => false, "message" => "Nota de crédito inválida"));
	}

	$columns = "id_credit_note,id_office_credit_note,status_credit_note,attempts_credit_note,last_error_credit_note";
	$row = CurlController::request("credit_notes?linkTo=id_credit_note&equalTo=".$idNote."&select=".$columns, "GET", array());

	if(!$row || $row->status != 200 || empty($row->results)){

		respond(404, array("ok" => false, "message" => "La nota de crédito no existe"));
	}

	if((int)($admin->id_office_admin ?? 0) !== (int)$row->results[0]->id_office_credit_note){

		respond(403, array("ok" => false, "message" => "La nota de crédito pertenece a otra sucursal"));
	}

	if(!InvoiceRetry::canResend($row->results[0]->status_credit_note)){

		respond(409, array("ok" => false, "message" => "La nota de crédito ya está en un estado final (".$row->results[0]->status_credit_note.")"));
	}

	$run = ReprocessRunner::run("--nc", $idNote, CREDIT_NOTE_RESEND_TIMEOUT_SECONDS);

	if(!$run["started"]){

		respond(500, array("ok" => false, "message" => "No se pudo iniciar el reproceso"));
	}

	$after = CurlController::request("credit_notes?linkTo=id_credit_note&equalTo=".$idNote."&select=".$columns, "GET", array());
	$new = ($after && $after->status == 200 && !empty($after->results)) ? $after->results[0] : $row->results[0];

	respond(200, array(
		"ok"      => ($new->status_credit_note === "AUTORIZADO"),
		"status"  => $new->status_credit_note,
		"timeout" => $run["timedOut"],
		"message" => $run["timedOut"]
			? "El SRI tardó demasiado; se reintentará automáticamente"
			: ($new->status_credit_note === "AUTORIZADO" ? "Nota de crédito autorizada" : "Estado: ".$new->status_credit_note.($new->last_error_credit_note ? " — ".mb_substr($new->last_error_credit_note, 0, 160) : ""))
	));
}

respond(400, array("ok" => false, "message" => "Acción inválida"));

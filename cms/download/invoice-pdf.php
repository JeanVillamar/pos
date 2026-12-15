<?php

/*=============================================
Authenticated download of an invoice or credit note PDF.
Reached from router.php (php -S) or cms/.htaccess (Apache) for
exactly /xml/PDF/<49 digits>.pdf; the key is validated again here.
=============================================*/

require_once __DIR__ . "/../controllers/httpguard.controller.php";
require_once __DIR__ . "/../controllers/session.controller.php";

SessionConfig::start();

$key = (string)($_GET["key"] ?? "");

if(!preg_match('/^[0-9]{49}$/', $key)){
	http_response_code(404);
	echo "Not Found";
	exit;
}

$status = HttpGuard::documentPdfDecision($_SESSION["admin"] ?? null, $key);

if($status != 200){
	http_response_code($status);
	header("Content-Type: text/plain; charset=utf-8");
	echo $status == 401 ? "Sesión no válida" : "Permiso denegado";
	exit;
}

/* Credit note RIDEs are scoped to the office that issued them */
if(SriDocument::typeOfKey($key) === SriDocument::CREDIT_NOTE){

	require_once __DIR__ . "/../controllers/curl.controller.php";

	$note = CurlController::request("credit_notes?linkTo=access_key_credit_note&equalTo=".$key."&select=id_office_credit_note", "GET", array());

	if(!$note || $note->status != 200 || empty($note->results) || !HttpGuard::officeMatches($_SESSION["admin"] ?? null, $note->results[0]->id_office_credit_note)){

		http_response_code(403);
		header("Content-Type: text/plain; charset=utf-8");
		echo "Permiso denegado";
		exit;
	}
}

$file = __DIR__ . "/../xml/PDF/" . $key . ".pdf";

if(!is_file($file)){
	http_response_code(404);
	echo "Not Found";
	exit;
}

header("Content-Type: application/pdf");
header("Content-Disposition: inline; filename=" . $key . ".pdf");
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store");
header("Content-Length: " . filesize($file));
readfile($file);
exit;

<?php

/*=============================================
Router for the PHP built-in server (php -S 0.0.0.0:8000 router.php).
Blocks sensitive paths; everything else is served as before.
Apache uses cms/.htaccess with the same rules.
=============================================*/

require_once __DIR__ . "/controllers/httpguard.controller.php";

/* Invoice PDFs are served only through the authenticated endpoint. */
$invoiceKey = HttpGuard::invoicePdfKey($_SERVER["REQUEST_URI"] ?? "/");

if($invoiceKey !== null){
	$_GET["key"] = $invoiceKey;
	require __DIR__ . "/download/invoice-pdf.php";
	return true;
}

if(HttpGuard::denied($_SERVER["REQUEST_URI"] ?? "/")){
	http_response_code(404);
	echo "Not Found";
	return true;
}

return false;

<?php

/*=============================================
Decides which request paths must never be served over HTTP:
generated invoices/PDFs/logs, certificates, configuration, workers,
server-side libraries and dependency manifests.
Used by router.php (php -S); cms/.htaccess mirrors these rules for Apache.
=============================================*/

require_once __DIR__ . "/ajaxguard.controller.php";
require_once __DIR__ . "/sridocument.controller.php";

class HttpGuard{

	const DENIED_DIRS = array(
		"xml", "certificados", "config", "workers", "lib", "xsd", "mail",
		"extensions", "generatepdffromxml", "controllers", "vendor"
	);

	/*=============================================
	Access key (49 digits) when the URI is exactly an invoice PDF link
	stored by the worker ("xml/PDF/<key>.pdf"); null for anything else.
	Strict match after decoding, so no traversal or suffix trick passes.
	=============================================*/

	static public function invoicePdfKey($uri){

		$path = strtok((string)$uri, "?#");

		if($path === false){
			return null;
		}

		if(preg_match('#^/xml/PDF/([0-9]{49})\.pdf$#', rawurldecode($path), $match)){
			return $match[1];
		}

		return null;
	}

	/*=============================================
	200 / 401 / 403 for a session admin asking for an invoice PDF:
	superadmin and admin always; editors need the facturacion or pos page.
	=============================================*/

	static public function invoicePdfDecision($admin){

		$status = AjaxGuard::decide($admin, AjaxGuard::ANY);

		if($status != 200){
			return $status;
		}

		if(AjaxGuard::hasPagePermission($admin, "facturacion") || AjaxGuard::hasPagePermission($admin, "pos")){
			return 200;
		}

		return 403;
	}

	/*=============================================
	Same as invoicePdfDecision for any document PDF; credit note RIDEs
	(access key codDoc 04) are limited to superadmin/admin, like issuing them.
	=============================================*/

	static public function documentPdfDecision($admin, $key){

		if(SriDocument::typeOfKey($key) === SriDocument::CREDIT_NOTE){

			return AjaxGuard::decide($admin, AjaxGuard::BUILDER);
		}

		return self::invoicePdfDecision($admin);
	}

	/*=============================================
	The session admin works in the office the document belongs to
	(credit note PDFs are scoped like issuing and resending them)
	=============================================*/

	static public function officeMatches($admin, $idOffice){

		$mine = is_object($admin) ? (int)($admin->id_office_admin ?? 0) : 0;

		return $mine > 0 && (int)$idOffice === $mine;
	}

	static public function denied($uri){

		/* Not parse_url(): it treats "//xml/..." as a host name. */
		$path = strtok((string)$uri, "?#");

		if($path === false){
			return false;
		}

		$path = strtolower(rawurldecode($path));

		/* Normalise slashes and resolve "." / ".." so traversal can't dodge the rules. */
		$segments = array();

		foreach(explode("/", str_replace("\\", "/", $path)) as $segment){

			if($segment === "" || $segment === "."){
				continue;
			}

			if($segment === ".."){
				array_pop($segments);
				continue;
			}

			$segments[] = $segment;
		}

		if(empty($segments)){
			return false;
		}

		if(in_array($segments[0], self::DENIED_DIRS, true)){
			return true;
		}

		$file = end($segments);

		if($file[0] === "."){
			return true;
		}

		if(in_array($file, array("php_error_log", "firmado_log.txt", "composer.json", "composer.lock"), true)){
			return true;
		}

		return (bool)preg_match('/\.(log|jar|sql|p12|pem|key|bak)$/', $file);
	}
}

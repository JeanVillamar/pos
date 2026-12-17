<?php

/*=============================================
Authorization guard shared by every cms/ajax/*.php endpoint.

CurlController always adds the server API key, so an AJAX endpoint that
runs without checking the session is anonymous access to the whole API.
The decisions are pure static functions (unit tested); enforce() is the
only part that touches the session and the HTTP response.
=============================================*/

require_once __DIR__ . "/csrf.controller.php";
require_once __DIR__ . "/session.controller.php";

class AjaxGuard{

	const ANY = "any";

	// superadmin and admin only (page builder, uploads, issuer data)
	const BUILDER = "builder";

	// Tables that hold builder metadata or credentials: editors never reach them
	const EDITOR_DENIED_TABLES = array("admins", "informations", "modules", "pages", "folders", "columns", "mail_settings");

	// Tables with their own endpoint, which checks the office: closed to the
	// generic ones for every role
	const DEDICATED_TABLES = array("mail_settings");

	// Documents sent to the SRI: their rows are only created by issuing them, with
	// the office of the order (it picks the email account)
	const ISSUED_TABLES = array("invoices", "credit_notes");

	const ROLES = array("superadmin", "admin", "editor");

	/*=============================================
	Policy for editors that hold the permission of one CMS page
	=============================================*/

	public static function page($urlPage){

		return "page:".$urlPage;
	}

	/*=============================================
	Does the editor have the page enabled in permissions_admin?
	Superadmin and admin always pass. The column is stored either as
	plain JSON or URL-encoded JSON, like template.php reads it.
	=============================================*/

	public static function hasPagePermission($admin, $urlPage){

		if(!is_object($admin)){

			return false;
		}

		if(in_array($admin->rol_admin ?? "", array("superadmin", "admin"), true)){

			return true;
		}

		$permissions = json_decode(urldecode($admin->permissions_admin ?? ""), true);

		return is_array($permissions) && ($permissions[$urlPage] ?? "") === "on";
	}

	/*=============================================
	Decide from a session admin object:
	200 allowed, 401 no valid session, 403 valid session without rights
	=============================================*/

	public static function decide($admin, $policy){

		if(!is_object($admin) || !in_array($admin->rol_admin ?? "", self::ROLES, true) || empty($admin->token_admin)){

			return 401;
		}

		if($policy === self::ANY){

			return 200;
		}

		if($policy === self::BUILDER){

			return in_array($admin->rol_admin, array("superadmin", "admin"), true) ? 200 : 403;
		}

		if(strpos($policy, "page:") === 0){

			return self::hasPagePermission($admin, substr($policy, 5)) ? 200 : 403;
		}

		// Unknown policy: fail closed
		return 403;
	}

	/*=============================================
	May this admin read or change a module table through AJAX?
	$pageUrls are the url_page values of the pages whose "tables"
	modules use this table (see pageUrlsForTable). Editors need one of
	them enabled and never reach the builder tables.
	=============================================*/

	public static function canAccessTable($admin, $table, $pageUrls){

		$status = self::decide($admin, self::ANY);

		if($status != 200){

			return $status;
		}

		if(!is_string($table) || !preg_match("/^[A-Za-z][A-Za-z0-9_]*$/", $table)){

			return 403;
		}

		if(self::isDedicated($table)){

			return 403;
		}

		if(in_array($admin->rol_admin, array("superadmin", "admin"), true)){

			return 200;
		}

		if(in_array($table, self::EDITOR_DENIED_TABLES, true)){

			return 403;
		}

		foreach($pageUrls as $urlPage){

			if(self::hasPagePermission($admin, $urlPage)){

				return 200;
			}
		}

		return 403;
	}

	/*=============================================
	Office of an admin. id_office_admin is the office the admin works in, which
	a general admin changes from the page header; assigned_office_admin is the
	one of the account, kept at login (0 = general, every office).
	=============================================*/

	public static function rememberOffice($admin){

		$admin->assigned_office_admin = $admin->id_office_admin ?? null;

		return $admin;
	}

	public static function isGeneral($admin){

		if(!is_object($admin)){

			return false;
		}

		if(property_exists($admin, "assigned_office_admin")){

			return $admin->assigned_office_admin !== null && (int)$admin->assigned_office_admin === 0;
		}

		// Session opened before that field existed: only an admin with an assigned
		// office got its columns at login
		return isset($admin->id_office_admin) && !property_exists($admin, "phone_office");
	}

	/* Apply the office chosen in the header ("5_Name"), only for general admins */
	public static function chooseOffice($admin, $choice){

		if(self::isGeneral($admin) && is_string($choice) && preg_match('/^([0-9]{1,10})_(.*)$/Ds', $choice, $parts)){

			$admin->id_office_admin = $parts[1];
			$admin->title_office = $parts[2];
		}
	}

	/* MySQL may ignore the case of table names */
	public static function isDedicated($table){

		return is_string($table) && in_array(strtolower($table), self::DEDICATED_TABLES, true);
	}

	public static function isIssued($table){

		return is_string($table) && in_array(strtolower($table), self::ISSUED_TABLES, true);
	}

	/*=============================================
	Pages (url_page) that own a "tables" module for this table
	=============================================*/

	public static function pageUrlsForTable($table){

		if(!is_string($table) || !preg_match("/^[A-Za-z][A-Za-z0-9_]*$/", $table)){

			return array();
		}

		$modules = CurlController::request("modules?linkTo=title_module,type_module&equalTo=".$table.",tables&select=id_page_module","GET",array());
		$pages = CurlController::request("pages?select=id_page,url_page","GET",array());

		if(!isset($modules->status, $pages->status) || $modules->status != 200 || $pages->status != 200){

			return array();
		}

		$idPages = array_column($modules->results, "id_page_module");
		$urls = array();

		foreach($pages->results as $page){

			if(in_array($page->id_page, $idPages)){

				$urls[] = $page->url_page;
			}
		}

		return $urls;
	}

	/*=============================================
	Stop the request when the session admin may not use a table
	=============================================*/

	public static function enforceTable($table){

		self::enforce(self::ANY);

		$admin = $_SESSION["admin"];

		// Builder roles skip the module lookup
		$pageUrls = in_array($admin->rol_admin, array("superadmin", "admin"), true) ? array() : self::pageUrlsForTable($table);

		$status = self::canAccessTable($admin, $table, $pageUrls);

		if($status != 200){

			self::deny($status);
		}
	}

	/*=============================================
	JSON error response and stop
	=============================================*/

	public static function deny($status){

		http_response_code($status);
		header("Content-Type: application/json");
		echo json_encode(array("status" => $status, "error" => $status == 401 ? "Sesión no válida" : "Permiso denegado"));
		exit;
	}

	/*=============================================
	API token of the logged-in admin. The token posted by the browser
	is never trusted: a forged or stolen value in the request is ignored.
	=============================================*/

	public static function token(){

		$admin = $_SESSION["admin"] ?? null;

		return (is_object($admin) && !empty($admin->token_admin)) ? $admin->token_admin : "";
	}

	/*=============================================
	Role of the logged-in admin (never the one posted by the browser)
	=============================================*/

	public static function role(){

		$admin = $_SESSION["admin"] ?? null;

		return is_object($admin) ? ($admin->rol_admin ?? "") : "";
	}

	/*=============================================
	CSRF decision for an AJAX request: 200 allowed, 403 rejected.
	Safe methods are exempt; any other method needs the session token,
	sent by the JS in the X-CSRF-Token header (or a csrf_token field).
	=============================================*/

	public static function csrfDecision($method, $sessionToken, $provided){

		if(in_array(strtoupper((string)$method), array("GET", "HEAD", "OPTIONS"), true)){

			return 200;
		}

		if(!is_string($sessionToken) || $sessionToken === "" || !is_string($provided) || !hash_equals($sessionToken, $provided)){

			return 403;
		}

		return 200;
	}

	/*=============================================
	Start the session, check the policy and stop the request on failure
	=============================================*/

	public static function enforce($policy = self::ANY){

		SessionConfig::start();

		$status = self::decide($_SESSION["admin"] ?? null, $policy);

		if($status != 200){

			self::deny($status);
		}

		$provided = $_SERVER["HTTP_X_CSRF_TOKEN"] ?? ($_POST["csrf_token"] ?? null);

		if(self::csrfDecision($_SERVER["REQUEST_METHOD"] ?? "POST", $_SESSION["csrf_token"] ?? null, $provided) != 200){

			self::deny(403);
		}

		// The endpoints only read $_SESSION. Keeping it open would make the other
		// requests of the same user wait for this one
		session_write_close();
	}
}

<?php

/*=============================================
Authorization guard shared by every cms/ajax/*.php endpoint.

CurlController always adds the server API key, so an AJAX endpoint that
runs without checking the session is anonymous access to the whole API.
The decisions are pure static functions (unit tested); enforce() is the
only part that touches the session and the HTTP response.
=============================================*/

class AjaxGuard{

	const ANY = "any";

	const ROLES = array("superadmin", "admin", "editor");

	/*=============================================
	Decide from a session admin object: 200 allowed, 401 no valid session
	=============================================*/

	public static function decide($admin, $policy){

		if(!is_object($admin) || !in_array($admin->rol_admin ?? "", self::ROLES, true) || empty($admin->token_admin)){

			return 401;
		}

		return 200;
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
	Start the session, check the policy and stop the request on failure
	=============================================*/

	public static function enforce($policy = self::ANY){

		if(session_status() === PHP_SESSION_NONE){

			session_start();
		}

		$status = self::decide($_SESSION["admin"] ?? null, $policy);

		if($status != 200){

			http_response_code($status);
			header("Content-Type: application/json");
			echo json_encode(array("status" => $status, "error" => "Sesión no válida"));
			exit;
		}
	}
}

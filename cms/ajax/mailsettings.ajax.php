<?php

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
SMTP accounts of the business: general admins only, POST with CSRF token
(AjaxGuard answers 401/403 before anything else runs).

"account" is the id of the account, 0 for a new one.
  action=save    store the account (validated by MailSettings)
  action=test    send a fixed message to "to" with the stored account
  action=remove  delete the account
=============================================*/

date_default_timezone_set("America/Guayaquil");

AjaxGuard::enforce(AjaxGuard::BUILDER);

if(($_SERVER["REQUEST_METHOD"] ?? "") !== "POST"){

	AjaxGuard::deny(403);
}

require_once "../controllers/mailsettings.controller.php";

function respond($status, $message, $extra = array()){

	http_response_code($status);
	header("Content-Type: application/json");
	echo json_encode(array("ok" => $status === 200, "message" => $message) + $extra);
	exit;
}

if(!MailSettings::canManage($_SESSION["admin"])){

	respond(403, "Solo el administrador general puede configurar el correo.");
}

$account = $_POST["account"] ?? "";

if(!is_string($account) || !preg_match('/^[0-9]{1,10}$/D', $account)){

	respond(400, "Cuenta inválida");
}

$account = (int)$account;
$action = $_POST["action"] ?? "";
$token = AjaxGuard::token();

// The SMTP server can be slow: do not block the other requests of this user
session_write_close();

try{

	if($action === "save"){

		$error = MailSettings::save($account, $_POST, $token);

		respond($error === "" ? 200 : 422, $error === "" ? "Cuenta guardada. Envía un correo de prueba para comprobarla." : $error);
	}

	if($action === "remove"){

		$error = MailSettings::remove($account, $token);

		respond($error === "" ? 200 : 422, $error === "" ? "Cuenta eliminada." : $error);
	}

	if($action === "test"){

		$to = is_string($_POST["to"] ?? null) ? trim($_POST["to"]) : "";

		if(!filter_var($to, FILTER_VALIDATE_EMAIL)){

			respond(422, "Escribe un correo válido para recibir la prueba.");
		}

		try{

			$config = MailSettings::forAccount($account);

		}catch(Throwable $e){

			$stored = $e instanceof MailSettingsException && $e->recorded;

			respond(422, MailSettings::problem($e), $stored ? array("warning" => $e->getMessage()) : array());
		}

		if($config === null){

			respond(409, "Guarda primero la cuenta de correo.");
		}

		require_once "../mail/vendor/autoload.php";
		require_once "../mail/FacturaMailer.php";

		$mailer = new FacturaMailer($config);
		$sent = $mailer->addRecipient($to)
			->setBody("Prueba de correo", "<p>La cuenta de correo está bien configurada. Tus facturas se enviarán desde aquí.</p>", "La cuenta de correo está bien configurada. Tus facturas se enviarán desde aquí.")
			->send();

		$message = $sent ? "" : MailSettings::explain($mailer->error(), $config["host"] === MailSettings::GMAIL["host"] ? "gmail" : "other");

		// "warning" is the one now stored with the account, for its card
		$recorded = MailSettings::recordResult($account, $config["revision"], $message);

		respond($sent ? 200 : 422, ($sent ? "Correo de prueba enviado. Revisa también la carpeta de spam." : $message).($recorded ? "" : " No se pudo actualizar el aviso de esta página."), $recorded ? array("warning" => $message) : array());
	}

}catch(Throwable $e){

	error_log("mailsettings: ".$e->getMessage());
	respond(500, "No se pudo completar la operación. Revisa la configuración del sistema.");
}

respond(400, "Acción inválida");

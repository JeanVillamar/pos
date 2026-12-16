<?php

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
SMTP account of an office: superadmin/admin only, POST with CSRF token
(AjaxGuard answers 401/403 before anything else runs).

  action=save    store the account (validated by MailSettings)
  action=test    send a fixed message to "to" with the stored account
  action=remove  go back to the general account
=============================================*/

date_default_timezone_set("America/Guayaquil");

AjaxGuard::enforce(AjaxGuard::BUILDER);

if(($_SERVER["REQUEST_METHOD"] ?? "") !== "POST"){

	AjaxGuard::deny(403);
}

require_once "../controllers/mailsettings.controller.php";

function respond($status, $message){

	http_response_code($status);
	header("Content-Type: application/json");
	echo json_encode(array("ok" => $status === 200, "message" => $message));
	exit;
}

$idOffice = $_POST["idOffice"] ?? "";

if(!is_string($idOffice) || !ctype_digit($idOffice) || !MailSettings::canManage($_SESSION["admin"], $idOffice)){

	respond(403, "No puedes configurar el correo de esta sucursal");
}

$action = $_POST["action"] ?? "";
$token = AjaxGuard::token();

// The SMTP server can be slow: do not block the other requests of this user
session_write_close();

try{

	if($action === "save"){

		$error = MailSettings::save($idOffice, $_POST, $token);

		respond($error === "" ? 200 : 422, $error === "" ? "Cuenta guardada. Envía un correo de prueba para comprobarla." : $error);
	}

	if($action === "remove"){

		$error = MailSettings::remove($idOffice, $token);

		respond($error === "" ? 200 : 422, $error === "" ? "Se usará la cuenta general del sistema." : $error);
	}

	if($action === "test"){

		$to = is_string($_POST["to"] ?? null) ? trim($_POST["to"]) : "";

		if(!filter_var($to, FILTER_VALIDATE_EMAIL)){

			respond(422, "Escribe un correo válido para recibir la prueba.");
		}

		try{

			$config = MailSettings::forOffice($idOffice);

		}catch(Throwable $e){

			error_log("mailsettings: ".$e->getMessage());
			respond(422, "No se pudo leer la contraseña guardada. Vuelve a escribirla y guarda.");
		}

		if($config === null){

			respond(409, "Guarda primero la cuenta de correo.");
		}

		if(!MailSettings::isPublicHost($config["host"], array("MailSettings", "resolve"))){

			respond(422, "No se encontró el servidor SMTP en internet. Revisa el nombre.");
		}

		require_once "../mail/vendor/autoload.php";
		require_once "../mail/FacturaMailer.php";

		$mailer = new FacturaMailer($config);
		$sent = $mailer->addRecipient($to)
			->setBody("Prueba de correo", "<p>La cuenta de correo está bien configurada. Tus facturas se enviarán desde aquí.</p>", "La cuenta de correo está bien configurada. Tus facturas se enviarán desde aquí.")
			->send();

		$message = $sent ? "" : MailSettings::explain($mailer->error(), $config["host"] === MailSettings::GMAIL["host"] ? "gmail" : "other");
		MailSettings::recordResult($idOffice, $message);

		respond($sent ? 200 : 422, $sent ? "Correo de prueba enviado. Revisa también la carpeta de spam." : $message);
	}

}catch(Throwable $e){

	error_log("mailsettings: ".$e->getMessage());
	respond(500, "No se pudo completar la operación. Revisa la configuración del sistema.");
}

respond(400, "Acción inválida");

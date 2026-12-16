<?php

/*=============================================
Shared steps of the electronic-document pipeline (invoices codDoc 01 and
credit notes codDoc 04; the type is read from the access key), used by:
  - cms/workers/procesar_factura.php   (launched right after signing)
  - cms/workers/reprocesar_facturas.php (retries stuck invoices)

facturaProcesar() talks to the SRI, completes an authorized invoice
(XML, RIDE PDF, client email, invoices row) and records every attempt
(attempts_invoice, last_attempt_invoice, last_error_invoice).
=============================================*/

$rutaCmsLib = realpath(__DIR__ . "/..");

require_once $rutaCmsLib . "/controllers/curl.controller.php";
require_once $rutaCmsLib . "/controllers/sri.controller.php";
require_once $rutaCmsLib . "/controllers/invoiceretry.controller.php";
require_once $rutaCmsLib . "/controllers/sridocument.controller.php";
require_once $rutaCmsLib . "/controllers/documentrecipient.controller.php";
require_once $rutaCmsLib . "/controllers/mailsettings.controller.php";
require_once $rutaCmsLib . "/GeneratePDFfromXML/facturapdf.php";

// Exit codes shared by both CLIs
const FACTURA_OK         = 0;
const FACTURA_DEVUELTA   = 2;
const FACTURA_NO_AUTORIZ = 3;
const FACTURA_ERROR      = 10;
const FACTURA_OCUPADA    = 11; // another process is already working on this key

function facturaRutaCms()
{
	return realpath(__DIR__ . "/..");
}

function facturaRutaLogs()
{
	$ruta = facturaRutaCms() . "/xml/logs";
	if (!file_exists($ruta)) {
		mkdir($ruta, 0777, true);
	}
	return $ruta;
}

function facturaLog($claveAcceso, $mensaje)
{
	file_put_contents(
		facturaRutaLogs() . "/" . $claveAcceso . ".log",
		"[" . date("Y-m-d H:i:s") . "] " . $mensaje . PHP_EOL,
		FILE_APPEND
	);
}

/*=============================================
Update the document row (invoices or credit_notes, by access key) through the
API, no session. $campos use the invoices column names (status_invoice, ...);
they are translated to the table of the document type.
=============================================*/
function facturaActualizar($claveAcceso, $campos)
{
	$tipo = SriDocument::typeOfKey($claveAcceso) ?? SriDocument::INVOICE;
	$meta = SriDocument::meta($tipo);
	$campos = SriDocument::translateFields($campos, $tipo);

	$url = $meta["table"] . "?id=" . urlencode($claveAcceso) . "&nameId=" . SriDocument::column("access_key_invoice", $tipo) . "&token=no&except=" . $meta["id"];
	$respuesta = CurlController::request($url, "PUT", http_build_query($campos));

	if (!$respuesta || $respuesta->status != 200) {
		facturaLog($claveAcceso, "ADVERTENCIA: no se pudo actualizar la tabla " . $meta["table"] . " (" . json_encode($campos) . ")");
		return false;
	}
	return true;
}

/*=============================================
The document row of an access key, as array with the invoices column
names (null if missing)
=============================================*/
function facturaRegistro($claveAcceso)
{
	$tipo = SriDocument::typeOfKey($claveAcceso) ?? SriDocument::INVOICE;
	$meta = SriDocument::meta($tipo);

	$respuesta = CurlController::request(
		$meta["table"] . "?linkTo=" . SriDocument::column("access_key_invoice", $tipo) . "&equalTo=" . urlencode($claveAcceso),
		"GET",
		array()
	);

	if (!$respuesta || $respuesta->status != 200 || empty($respuesta->results)) {
		return null;
	}
	return SriDocument::normalizeRow((array)$respuesta->results[0], $tipo);
}

/*=============================================
The SRI definitively refused the document: a credit note gives its stock and
cash back (see CreditNoteService::reverseEffects)
=============================================*/
function facturaRechazada($claveAcceso)
{
	if (SriDocument::typeOfKey($claveAcceso) !== SriDocument::CREDIT_NOTE) {
		return;
	}

	require_once facturaRutaCms() . "/controllers/creditnoteservice.controller.php";

	$ok = CreditNoteService::reverseEffects($claveAcceso);
	facturaLog($claveAcceso, $ok ? "Nota de crédito rechazada: se revirtieron el stock y el egreso de caja." : "ADVERTENCIA: no se pudo revertir por completo el stock/egreso de la nota de crédito rechazada.");
}

/*=============================================
Recipient and issuer emails of a document (for retries, where there is no session).
The client email is the one stored with the document (recipient_email_*); a
document created before that column falls back to the order's current client only
while that client is still the buyer of the signed XML (see DocumentRecipient).
$fila is the document row (invoices column names), $rutaFirmado its signed XML.
=============================================*/
function facturaCorreos($fila, $rutaFirmado = null)
{
	$cliente = "";
	$emisor  = "";
	$guardado = DocumentRecipient::normalize($fila["recipient_email_invoice"] ?? "");

	$orden = CurlController::request("orders?linkTo=id_order&equalTo=" . (int)($fila["id_order_invoce"] ?? 0) . "&select=id_client_order,id_office_order", "GET", array());
	if ($orden && $orden->status == 200 && !empty($orden->results)) {

		$o = $orden->results[0];

		if ($guardado !== "") {
			$cliente = $guardado;
		} else {
			$c = CurlController::request("clients?linkTo=id_client&equalTo=" . (int)$o->id_client_order . "&select=email_client,dni_client", "GET", array());
			if ($c && $c->status == 200 && !empty($c->results)) {
				$xml = ($rutaFirmado && is_file($rutaFirmado)) ? @file_get_contents($rutaFirmado) : false;
				$cliente = DocumentRecipient::resolve(
					"",
					$c->results[0]->email_client ?? "",
					urldecode((string)($c->results[0]->dni_client ?? "")),
					$xml === false ? null : DocumentRecipient::buyerIdFromXml($xml)
				);
			}
		}

		$f = CurlController::request("offices?linkTo=id_office&equalTo=" . (int)$o->id_office_order . "&select=email_office", "GET", array());
		if ($f && $f->status == 200 && !empty($f->results)) {
			$emisor = (string)($f->results[0]->email_office ?? "");
		}
	} elseif ($guardado !== "") {
		$cliente = $guardado;
	}

	return array($cliente, $emisor);
}

/*=============================================
Office that issued a document ($fila uses the invoices column names), 0 if its
order no longer exists. A failed lookup throws while the document can still be
retried: guessing would email it from the wrong account.
=============================================*/
function facturaSucursal($fila)
{
	// Stored with the document; older rows only know their order
	if (!empty($fila["id_office_invoice"])) {
		return (int)$fila["id_office_invoice"];
	}

	$orden = CurlController::request("orders?linkTo=id_order&equalTo=" . (int)($fila["id_order_invoce"] ?? 0) . "&select=id_office_order", "GET", array());

	if ($orden && $orden->status == 200 && !empty($orden->results)) {
		return (int)$orden->results[0]->id_office_order;
	}

	if ($orden && $orden->status == 404) {
		return 0;
	}

	throw new MailLookupException("No se pudo consultar la sucursal del comprobante.");
}

/*=============================================
Name of the office for the emails, "" when the business has only one. It only
labels the message: a failed lookup must not stop it.
=============================================*/
function facturaNombreSucursal($idOffice)
{
	$sucursales = CurlController::request("offices?select=id_office,title_office", "GET", array());

	if (!$sucursales || $sucursales->status != 200 || count($sucursales->results) < 2) {
		return "";
	}

	foreach ($sucursales->results as $sucursal) {
		if ((int)$sucursal->id_office === (int)$idOffice) {
			return urldecode((string)$sucursal->title_office);
		}
	}

	return "";
}

/*=============================================
Steps 3-5 for an AUTORIZADO answer: save the authorized XML, generate the
RIDE PDF, update the row and email the client (email failure is not fatal).
Returns false when the AUTORIZADO update could not be stored (nothing emailed).
The email account is read before that update: once the row says AUTORIZADO
nothing retries the document, so a failed lookup throws while it still can, a
limited number of times (MailSettings::waitForLookup). $registro is the row.
=============================================*/
function facturaCompletar($sri, $autorizacion, $claveAcceso, $emailCliente, $emailEmisor, $registro)
{
	$rutaCms = facturaRutaCms();

	// guardarXmlAutorizado throws when the XML cannot be written (an old file is never reused)
	$rutaAutorizado = $sri->guardarXmlAutorizado($autorizacion, $rutaCms . "/xml/autorizados", $claveAcceso);
	facturaLog($claveAcceso, "XML autorizado guardado en: " . $rutaAutorizado);

	$esNotaCredito = SriDocument::typeOfKey($claveAcceso) === SriDocument::CREDIT_NOTE;

	if ($esNotaCredito) {
		// The invoice RIDE generator (submodule) only reads <factura>
		require_once $rutaCms . "/controllers/creditnotepdf.controller.php";
		$parser = CreditNotePdf::generate(
			$rutaAutorizado,
			$rutaCms . "/xml/PDF/" . $claveAcceso . ".pdf",
			obtenerLogoInformationParaPdf(substr($claveAcceso, 10, 13))
		);
	} else {
		$parser = generarPdfDesdeXml($rutaAutorizado, true);
	}

	$rutaPDF = $rutaCms . "/xml/PDF/" . $parser->claveAcceso . ".pdf";
	facturaLog($claveAcceso, "PDF generado en: " . $rutaPDF);

	$conCorreo = $emailCliente && filter_var($emailCliente, FILTER_VALIDATE_EMAIL);
	$idOffice = 0;
	$smtp = null;
	$sinCuenta = null;

	if ($conCorreo) {
		try {
			$idOffice = facturaSucursal($registro);
			$smtp = MailSettings::forOffice($idOffice);
		} catch (Throwable $e) {
			$espera = MailSettings::waitForLookup($e, (string)($registro["last_error_invoice"] ?? ""));

			if ($espera !== null) {
				throw $espera;
			}
			$sinCuenta = $e;
		}
	}

	$datos = array(
		"status_invoice"     => "AUTORIZADO",
		"pdf_invoice"        => "xml/PDF/" . $parser->claveAcceso . ".pdf",
		"last_error_invoice" => ""
	);

	// Real SRI date; otherwise the column takes the UTC time of the update
	$fecha = SriController::fechaAutorizacionLocal($autorizacion["fechaAutorizacion"] ?? null);
	if ($fecha) {
		$datos["authorization_date_invoice"] = $fecha;
	}

	// The row must say AUTORIZADO before the client is told so: otherwise the
	// document stays retryable and the reprocessor completes it (and emails) later
	if (!facturaActualizar($claveAcceso, $datos)) {
		return false;
	}

	if ($conCorreo) {
		try {
			if ($sinCuenta !== null) {
				throw $sinCuenta;
			}

			$sucursal = facturaNombreSucursal($idOffice);

			if ($esNotaCredito) {
				require_once $rutaCms . "/mail/notacredito.mail.php";
				enviarcorreoNotaCredito($rutaPDF, $rutaAutorizado, $emailCliente, $emailEmisor ?: "", $smtp, $idOffice, $sucursal);
			} else {
				enviarcorreo($rutaPDF, $rutaAutorizado, $emailCliente, $emailEmisor ?: "", $smtp, $idOffice, $sucursal);
			}
			facturaLog($claveAcceso, "Correo enviado a: " . $emailCliente);

			if ($smtp !== null) {
				MailSettings::recordResult($smtp["account"], $smtp["revision"], "");
			}
		} catch (Throwable $e) {
			facturaLog($claveAcceso, "ADVERTENCIA: falló el envío de correo: " . $e->getMessage());

			if ($smtp !== null) {
				MailSettings::recordResult($smtp["account"], $smtp["revision"], MailSettings::explain($e->getMessage(), $smtp["host"] === MailSettings::GMAIL["host"] ? "gmail" : "other"));
			}
		}
	} else {
		facturaLog($claveAcceso, "Cliente sin correo válido, no se envía email.");
	}

	return true;
}

/*=============================================
One processing attempt of a signed invoice.
$modo: "resend" = reception first (a 43/70 answer falls through to the
authorization), "authorize" = the SRI already has the key.
Returns a FACTURA_* code.
=============================================*/
function facturaProcesar($rutaFirmado, $claveAcceso, $emailCliente, $emailEmisor, $modo = "resend")
{
	// One process per key (worker at creation, cron, manual resend)
	$lock = @fopen(facturaRutaLogs() . "/" . $claveAcceso . ".lock", "c");
	if (!$lock) {
		// Not contention: the lock file cannot be opened (usually another OS user created
		// it, see PRODUCCION.md "Identidad del scheduler"). Say so instead of "busy".
		facturaLog($claveAcceso, "ERROR: no se pudo abrir el archivo de bloqueo en xml/logs (permisos); el reproceso debe correr con el usuario del servidor web.");
		return FACTURA_ERROR;
	}
	if (!flock($lock, LOCK_EX | LOCK_NB)) {
		fclose($lock);
		facturaLog($claveAcceso, "Otro proceso está trabajando esta clave, se omite.");
		return FACTURA_OCUPADA;
	}

	// Read the row only now that the lock is held: another process may have
	// finished this document while we waited, and the mode may have changed
	$registro = facturaRegistro($claveAcceso);
	$decision = InvoiceRetry::lockedDecision($registro);

	if ($decision["action"] !== "go") {
		$mensajes = array(
			"missing"  => "No se pudo leer el registro del comprobante, se omite.",
			"done"     => "El comprobante ya estaba AUTORIZADO, no se reenvía.",
			"rejected" => "El comprobante ya estaba NO AUTORIZADO, no se reenvía.",
			"creating" => "La nota de crédito aún se está creando, no se envía."
		);
		facturaLog($claveAcceso, $mensajes[$decision["action"]]);
		flock($lock, LOCK_UN);
		fclose($lock);

		return array("missing" => FACTURA_ERROR, "done" => FACTURA_OK, "rejected" => FACTURA_NO_AUTORIZ, "creating" => FACTURA_OCUPADA)[$decision["action"]];
	}

	$modo = $decision["mode"];
	$intentos = (int)($registro["attempts_invoice"] ?? 0) + 1;

	// The attempt is recorded before talking to the SRI, so a crash still counts.
	// If it cannot be stored, stop: the document stays queued for the next run
	// instead of reaching the SRI with nothing recording its outcome.
	if (!facturaActualizar($claveAcceso, array(
		"attempts_invoice"     => $intentos,
		"last_attempt_invoice" => gmdate("Y-m-d H:i:s")
	))) {
		facturaLog($claveAcceso, "No se pudo registrar el intento, se reintentará en la próxima pasada.");
		flock($lock, LOCK_UN);
		fclose($lock);
		return FACTURA_ERROR;
	}

	facturaLog($claveAcceso, "Inicio de procesamiento (intento " . $intentos . ", modo " . $modo . "). XML: " . $rutaFirmado);

	// Starts from the stored state: a retry after an earlier SRI authorization must keep
	// the authorize-only recovery even if this attempt's authorization query fails
	$autorizadoPorSri = InvoiceRetry::isAuthorizedBySri(is_array($registro) ? $registro : null);

	try {

		$sri = new SriController();

		/*=============================================
		1. Reception
		=============================================*/
		if ($modo != "authorize") {

			$recepcion = $sri->enviarComprobante($rutaFirmado);
			facturaLog($claveAcceso, "Recepción SRI: " . $recepcion["estado"]);

			if ($recepcion["estado"] != "RECIBIDA") {

				foreach ($recepcion["mensajes"] as $m) {
					facturaLog($claveAcceso, "  - " . $m);
				}

				// 43 CLAVE ACCESO REGISTRADA: already received before, go on with the authorization
				if (InvoiceRetry::classifyMessages($recepcion["estado"], $recepcion["mensajes"]) != "registered") {

					$error = count($recepcion["mensajes"]) ? implode("\n", $recepcion["mensajes"]) : (string)$recepcion["estado"];
					$permanente = InvoiceRetry::classifyMessages($recepcion["estado"], $recepcion["mensajes"]) === "permanent";
					$campos = array("status_invoice" => "DEVUELTA", "last_error_invoice" => $error);

					// A content rejection is final (it is never retried): a credit note stores its
					// pending reversal in the SAME update as the rejection, so the stock/cash undo
					// can always be found again if this process stops before finishing it.
					// "No answer" (transient) stays in flight and is retried.
					$guardado = facturaActualizar($claveAcceso, $permanente ? SriDocument::rejectionFields($claveAcceso, $campos) : $campos);

					if (!$guardado) {
						facturaLog($claveAcceso, "ERROR: no se pudo guardar el rechazo del SRI; se reintentará.");
						return FACTURA_ERROR;
					}

					if ($permanente) {
						facturaRechazada($claveAcceso);
					}
					facturaLog($claveAcceso, "Proceso terminado: comprobante DEVUELTO por el SRI.");
					return FACTURA_DEVUELTA;
				}

				facturaLog($claveAcceso, "La clave ya estaba registrada en el SRI, se continúa con la autorización.");
			}
		}

		/*=============================================
		2. Authorization (internal retries)
		=============================================*/
		$autorizacion = $sri->autorizarComprobante($claveAcceso);
		facturaLog($claveAcceso, "Autorización SRI: " . $autorizacion["estado"]);

		foreach ($autorizacion["mensajes"] as $m) {
			facturaLog($claveAcceso, "  - " . $m);
		}

		if ($autorizacion["estado"] != "AUTORIZADO") {
			$definitivo = InvoiceRetry::normalizeStatus($autorizacion["estado"]) === "NO AUTORIZADO";
			$campos = array(
				"status_invoice"     => $autorizacion["estado"],
				"last_error_invoice" => implode("\n", array_merge(array($autorizacion["estado"]), $autorizacion["mensajes"]))
			);
			$guardado = facturaActualizar($claveAcceso, $definitivo ? SriDocument::rejectionFields($claveAcceso, $campos) : $campos);

			if (!$guardado) {
				facturaLog($claveAcceso, "ERROR: no se pudo guardar el resultado de la autorización; se reintentará.");
				return FACTURA_ERROR;
			}

			facturaLog($claveAcceso, "Proceso terminado: comprobante no autorizado.");

			if ($definitivo) {
				facturaRechazada($claveAcceso);
			}
			return FACTURA_NO_AUTORIZ;
		}

		/*=============================================
		3-5. Complete
		=============================================*/
		$autorizadoPorSri = true;
		if (!facturaCompletar($sri, $autorizacion, $claveAcceso, $emailCliente, $emailEmisor, $registro)) {
			facturaLog($claveAcceso, "ERROR: el SRI autorizó pero no se pudo guardar el estado AUTORIZADO; se reintentará.");
			return FACTURA_ERROR;
		}

		facturaLog($claveAcceso, "Proceso completado con éxito.");
		return FACTURA_OK;

	} catch (Throwable $e) {

		facturaLog($claveAcceso, "ERROR: " . $e->getMessage());
		// After an SRI authorization the document must stay authorize-capable (see InvoiceRetry::localFailureFields)
		facturaActualizar($claveAcceso, $autorizadoPorSri
			? InvoiceRetry::localFailureFields($e->getMessage())
			: array("status_invoice" => "ERROR", "last_error_invoice" => $e->getMessage()));
		return FACTURA_ERROR;

	} finally {
		flock($lock, LOCK_UN);
		fclose($lock);
	}
}

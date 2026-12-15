<?php

/*=============================================
Who receives the RIDE/XML of an electronic document.

The recipient is bound to the document, not to the order: the email the buyer
had when the document was created is stored on its row (recipient_email_*), and
every retry (cron, manual resend) uses that value. Rows created before that
column existed fall back to the order's current client, but only while that
client is still the buyer named in the signed XML (identificacionComprador).
Pure functions, unit tested.
=============================================*/
class DocumentRecipient
{
	public static function normalize($email): string
	{
		$email = trim((string)$email);

		return ($email !== "" && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : "";
	}

	public static function resolve($stored, $clientEmail, $clientId, $xmlBuyerId): string
	{
		$stored = self::normalize($stored);

		if ($stored !== "") {
			return $stored;
		}

		$clientId = trim((string)$clientId);
		$xmlBuyerId = trim((string)$xmlBuyerId);

		if ($clientId === "" || $xmlBuyerId === "" || $clientId !== $xmlBuyerId) {
			return "";
		}

		return self::normalize($clientEmail);
	}

	/*=============================================
	identificacionComprador of a signed invoice / credit note XML
	=============================================*/
	public static function buyerIdFromXml($xml): ?string
	{
		if (!is_string($xml) || trim($xml) === "") {
			return null;
		}

		$previous = libxml_use_internal_errors(true);
		$doc = simplexml_load_string($xml);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if ($doc === false) {
			return null;
		}

		$found = $doc->xpath("//identificacionComprador");

		if (!$found || trim((string)$found[0]) === "") {
			return null;
		}

		return trim((string)$found[0]);
	}

	/*=============================================
	Buyer of an authorized invoice (wrapper with the invoice inside <comprobante>,
	or the plain invoice XML): the credit note must name the same buyer, not
	whoever the order points at now. Null when any of the three fields is missing.
	=============================================*/
	public static function buyerFromAuthorizedXml($xml): ?array
	{
		if (!is_string($xml) || trim($xml) === "") {
			return null;
		}

		$previous = libxml_use_internal_errors(true);

		try {
			$doc = simplexml_load_string($xml);

			if ($doc !== false && $doc->getName() === "autorizacion") {
				$doc = simplexml_load_string((string)$doc->comprobante);
			}
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}

		if (!$doc || $doc->getName() !== "factura" || !isset($doc->infoFactura)) {
			return null;
		}

		$info = $doc->infoFactura;
		$buyer = array(
			"tipoIdentificacion" => trim((string)$info->tipoIdentificacionComprador),
			"razonSocial"        => trim((string)$info->razonSocialComprador),
			"identificacion"     => trim((string)$info->identificacionComprador),
		);

		return in_array("", $buyer, true) ? null : $buyer;
	}
}

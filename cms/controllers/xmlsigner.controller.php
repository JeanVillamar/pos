<?php

/*=============================================
XAdES-BES signature of the SRI documents, without Java.
Produces the same document as the former sri.jar (tests/Unit/XmlSignerTest.php):
enveloped, RSA-SHA1 and inclusive canonicalization, as the SRI data sheet asks.
=============================================*/

class XmlSigner
{
	const DS = "http://www.w3.org/2000/09/xmldsig#";
	const ETSI = "http://uri.etsi.org/01903/v1.3.2#";

	/* Names RFC 2253 keeps; any other attribute is written as oid=#der */
	const NAMES = array(
		"2.5.4.3" => "CN", "2.5.4.6" => "C", "2.5.4.7" => "L", "2.5.4.8" => "ST", "2.5.4.9" => "STREET",
		"2.5.4.10" => "O", "2.5.4.11" => "OU",
		"0.9.2342.19200300.100.1.25" => "DC", "0.9.2342.19200300.100.1.1" => "UID"
	);

	/*=============================================
	Signing certificate and key of a .p12: array("cert" => PEM, "key" => OpenSSLAsymmetricKey).
	=============================================*/
	public static function readP12($content, #[SensitiveParameter] $password)
	{
		$native = array();

		if (@openssl_pkcs12_read($content, $native, $password)) {
			$found = self::choose(array_merge(array($native["cert"]), $native["extracerts"] ?? array()), array($native["pkey"]), time());
			if ($found !== null) {
				return $found;
			}
		}
		while (openssl_error_string() !== false);

		// Old encryption (RC2, usual in Ecuador) or a file with several keys
		foreach (array(array("-legacy"), array()) as $options) {
			$pem = self::opensslPkcs12($content, $password, $options);
			preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $pem, $certs);
			preg_match_all('/-----BEGIN ([A-Z ]*)PRIVATE KEY-----.+?-----END \1PRIVATE KEY-----/s', $pem, $keys);

			$found = self::choose($certs[0], $keys[0], time());
			if ($found !== null) {
				return $found;
			}
		}

		throw new RuntimeException("La clave del certificado .p12 es incorrecta o el archivo no tiene una firma válida.");
	}

	/* The password goes through a pipe: it is never on the command line nor on disk */
	private static function opensslPkcs12($content, #[SensitiveParameter] $password, $options)
	{
		$file = tmpfile();
		if ($file === false || fwrite($file, $content) !== strlen($content)) {
			throw new RuntimeException("No se pudo preparar el certificado .p12.");
		}
		fflush($file);

		$null = PHP_OS_FAMILY === "Windows" ? "NUL" : "/dev/null";
		$process = @proc_open(
			array_merge(array("openssl", "pkcs12", "-in", stream_get_meta_data($file)["uri"], "-nodes", "-passin", "stdin"), $options),
			array(array("pipe", "r"), array("pipe", "w"), array("file", $null, "w")),
			$pipes
		);

		if (!is_resource($process)) {
			fclose($file);
			throw new RuntimeException("No se encontró el programa openssl, necesario para leer el certificado .p12.");
		}

		@fwrite($pipes[0], $password . "\n");
		fclose($pipes[0]);
		$pem = stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		$status = proc_close($process);
		fclose($file);

		return $status === 0 ? (string)$pem : "";
	}

	/* A file may also carry the chain of the issuer and a key that is only for encryption */
	private static function choose($certs, $keys, $now)
	{
		$best = null;

		foreach ($certs as $cert) {
			$data = openssl_x509_parse($cert);
			$usage = $data["extensions"]["keyUsage"] ?? null;

			if ($data === false || ($usage !== null && !preg_match('/Digital Signature|Non Repudiation/', $usage))) {
				continue;
			}

			foreach ($keys as $pem) {
				$key = openssl_pkey_get_private($pem);

				if ($key === false || openssl_pkey_get_details($key)["type"] !== OPENSSL_KEYTYPE_RSA || !openssl_x509_check_private_key($cert, $key)) {
					continue;
				}

				// A renewed file may keep the old certificate, and the new one may start later:
				// first the ones valid today, then the one that lasts longer
				$rank = array($now >= $data["validFrom_time_t"] && $now <= $data["validTo_time_t"], $data["validTo_time_t"]);

				if ($best === null || $rank > $best["rank"]) {
					openssl_x509_export($cert, $clean);
					$best = array("cert" => $clean, "key" => $key, "rank" => $rank);
				}
			}
		}

		return $best;
	}

	/* The SRI rejects these: better to say so than to send it */
	public static function assertCurrent($credentials, $now)
	{
		$data = openssl_x509_parse($credentials["cert"]);

		if ($now > $data["validTo_time_t"]) {
			throw new RuntimeException("La firma electrónica venció el " . date("d/m/Y", $data["validTo_time_t"]) . ". Súbela renovada en Información.");
		}
		if ($now < $data["validFrom_time_t"]) {
			throw new RuntimeException("La firma electrónica todavía no es válida: empieza el " . date("d/m/Y", $data["validFrom_time_t"]) . ".");
		}
	}

	/*=============================================
	Signed copy of a document whose root has id="comprobante".
	$ids only lets the tests repeat a known signature.
	=============================================*/
	public static function sign($xml, $credentials, $time, $ids = array())
	{
		$doc = new DOMDocument();
		$doc->preserveWhiteSpace = true;

		$previous = libxml_use_internal_errors(true);
		$loaded = $xml !== "" && $doc->loadXML($xml, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if (!$loaded || $doc->doctype !== null || $doc->documentElement->getAttribute("id") !== "comprobante") {
			throw new RuntimeException("El XML del comprobante no es válido.");
		}

		$root = $doc->documentElement;
		if ($doc->getElementsByTagNameNS(self::DS, "Signature")->length > 0) {
			throw new RuntimeException("El comprobante ya está firmado.");
		}

		foreach (array("signature", "signedInfo", "propertiesReference", "properties", "certificate", "reference", "value", "object") as $name) {
			$ids[$name] = $ids[$name] ?? random_int(100000, 99999999);
		}

		$documentDigest = self::digest($root->C14N());

		$fragment = $doc->createDocumentFragment();
		$fragment->appendXML(self::template($credentials, $time, $ids, $documentDigest));
		$root->appendChild($fragment);

		$xpath = new DOMXPath($doc);
		$xpath->registerNamespace("ds", self::DS);
		$xpath->registerNamespace("etsi", self::ETSI);
		$node = function ($path) use ($xpath, $root) {
			return $xpath->query("ds:Signature/" . $path, $root)->item(0);
		};

		// Digests of the parts as they stay inside the document, then the signature over them
		$node("ds:SignedInfo/ds:Reference[1]/ds:DigestValue")->textContent = self::digest($node("ds:Object/etsi:QualifyingProperties/etsi:SignedProperties")->C14N());
		$node("ds:SignedInfo/ds:Reference[2]/ds:DigestValue")->textContent = self::digest($node("ds:KeyInfo")->C14N());

		$signature = "";
		if (!openssl_sign($node("ds:SignedInfo")->C14N(), $signature, $credentials["key"], OPENSSL_ALGO_SHA1)) {
			throw new RuntimeException("No se pudo firmar el comprobante.");
		}
		$node("ds:SignatureValue")->textContent = self::wrapped($signature);

		return $doc->saveXML();
	}

	private static function template($credentials, $time, $ids, $documentDigest)
	{
		$der = self::der($credentials["cert"]);
		$rsa = openssl_pkey_get_details($credentials["key"])["rsa"];
		$data = openssl_x509_parse($credentials["cert"]);

		$sha1 = '<ds:DigestMethod Algorithm="' . self::DS . 'sha1"/>';
		$signature = "Signature" . $ids["signature"];
		$properties = $signature . "-SignedProperties" . $ids["properties"];
		$certificate = "Certificate" . $ids["certificate"];
		$reference = "Reference-ID-" . $ids["reference"];
		$issuer = htmlspecialchars(self::issuerName($der), ENT_XML1 | ENT_NOQUOTES, "UTF-8");

		return '<ds:Signature xmlns:ds="' . self::DS . '" xmlns:etsi="' . self::ETSI . '" Id="' . $signature . '">' . "\n"
			. '<ds:SignedInfo Id="Signature-SignedInfo' . $ids["signedInfo"] . '">' . "\n"
			. '<ds:CanonicalizationMethod Algorithm="http://www.w3.org/TR/2001/REC-xml-c14n-20010315"/>' . "\n"
			. '<ds:SignatureMethod Algorithm="' . self::DS . 'rsa-sha1"/>' . "\n"
			. '<ds:Reference Id="SignedPropertiesID' . $ids["propertiesReference"] . '" Type="http://uri.etsi.org/01903#SignedProperties" URI="#' . $properties . '">' . "\n"
			. $sha1 . "\n<ds:DigestValue/>\n</ds:Reference>\n"
			. '<ds:Reference URI="#' . $certificate . '">' . "\n" . $sha1 . "\n<ds:DigestValue/>\n</ds:Reference>\n"
			. '<ds:Reference Id="' . $reference . '" URI="#comprobante">' . "\n"
			. "<ds:Transforms>\n" . '<ds:Transform Algorithm="' . self::DS . 'enveloped-signature"/>' . "\n</ds:Transforms>\n"
			. $sha1 . "\n<ds:DigestValue>" . $documentDigest . "</ds:DigestValue>\n</ds:Reference>\n</ds:SignedInfo>\n"
			. '<ds:SignatureValue Id="SignatureValue' . $ids["value"] . '"/>' . "\n"
			. '<ds:KeyInfo Id="' . $certificate . '">' . "\n<ds:X509Data>\n"
			. "<ds:X509Certificate>" . self::wrapped($der) . "</ds:X509Certificate>\n</ds:X509Data>\n"
			. "<ds:KeyValue>\n<ds:RSAKeyValue>\n<ds:Modulus>" . self::wrapped($rsa["n"]) . "</ds:Modulus>\n"
			. "<ds:Exponent>" . base64_encode($rsa["e"]) . "</ds:Exponent>\n</ds:RSAKeyValue>\n</ds:KeyValue>\n</ds:KeyInfo>\n"
			. '<ds:Object Id="' . $signature . "-Object" . $ids["object"] . '"><etsi:QualifyingProperties Target="#' . $signature . '">'
			. '<etsi:SignedProperties Id="' . $properties . '"><etsi:SignedSignatureProperties>'
			. "<etsi:SigningTime>" . $time . "</etsi:SigningTime>"
			. "<etsi:SigningCertificate><etsi:Cert><etsi:CertDigest>" . $sha1 . "<ds:DigestValue>" . self::digest($der) . "</ds:DigestValue></etsi:CertDigest>"
			. "<etsi:IssuerSerial><ds:X509IssuerName>" . $issuer . "</ds:X509IssuerName>"
			. "<ds:X509SerialNumber>" . self::decimal($data["serialNumberHex"]) . "</ds:X509SerialNumber></etsi:IssuerSerial></etsi:Cert></etsi:SigningCertificate>"
			. "</etsi:SignedSignatureProperties><etsi:SignedDataObjectProperties>"
			. '<etsi:DataObjectFormat ObjectReference="#' . $reference . '"><etsi:Description>contenido comprobante</etsi:Description><etsi:MimeType>text/xml</etsi:MimeType></etsi:DataObjectFormat>'
			. "</etsi:SignedDataObjectProperties></etsi:SignedProperties></etsi:QualifyingProperties></ds:Object></ds:Signature>";
	}

	private static function digest($data)
	{
		return base64_encode(sha1($data, true));
	}

	private static function wrapped($data)
	{
		return "\n" . chunk_split(base64_encode($data), 76, "\n");
	}

	private static function der($pem)
	{
		return base64_decode(preg_replace('/-----[^-]+-----|\s/', "", $pem));
	}

	/* Serial numbers have up to 20 bytes, more than an integer holds */
	private static function decimal($hex)
	{
		$digits = array(0);

		foreach (str_split($hex) as $nibble) {
			$carry = hexdec($nibble);
			foreach ($digits as $i => $digit) {
				$value = $digit * 16 + $carry;
				$digits[$i] = $value % 10;
				$carry = intdiv($value, 10);
			}
			for (; $carry > 0; $carry = intdiv($carry, 10)) {
				$digits[] = $carry % 10;
			}
		}

		return implode("", array_reverse($digits));
	}

	/*=============================================
	Issuer as RFC 2253 writes it. openssl_x509_parse() loses the encoding of the
	values, needed for the attributes without a name, so it is read from the certificate.
	=============================================*/
	private static function issuerName($der)
	{
		$tbs = self::children(self::children($der)[0]["body"])[0]["body"];
		$fields = self::children($tbs);
		// [0] version is optional; then serial, algorithm, issuer
		$issuer = $fields[$fields[0]["tag"] === 0xA0 ? 3 : 2]["body"];

		$names = array();
		foreach (self::children($issuer) as $set) {
			$parts = array();
			foreach (self::children($set["body"]) as $pair) {
				list($type, $value) = self::children($pair["body"]);
				$oid = self::oid($type["body"]);
				$parts[] = isset(self::NAMES[$oid])
					? self::NAMES[$oid] . "=" . self::escapedName(self::text($value))
					: $oid . "=#" . bin2hex($value["raw"]);
			}
			$names[] = implode("+", $parts);
		}

		return implode(",", array_reverse($names));
	}

	private static function text($value)
	{
		// BMPString, UniversalString and TeletexString; the other types are ASCII or UTF-8
		$from = array(0x1E => "UTF-16BE", 0x1C => "UTF-32BE", 0x14 => "ISO-8859-1")[$value["tag"]] ?? "UTF-8";

		return mb_convert_encoding($value["body"], "UTF-8", $from);
	}

	private static function escapedName($text)
	{
		$text = preg_replace('/[,=+<>#;"\\\\]/', '\\\\$0', $text);
		$text = preg_replace_callback('/^ +| +$/', function ($m) { return str_repeat("\\ ", strlen($m[0])); }, $text);

		return $text;
	}

	private static function oid($body)
	{
		$numbers = array();
		$value = 0;
		foreach (unpack("C*", $body) as $byte) {
			$value = ($value << 7) | ($byte & 0x7F);
			if (!($byte & 0x80)) {
				$numbers[] = $value;
				$value = 0;
			}
		}

		$first = min(2, intdiv($numbers[0], 40));
		array_splice($numbers, 0, 1, array($first, $numbers[0] - $first * 40));

		return implode(".", $numbers);
	}

	/* DER elements one after the other */
	private static function children($der)
	{
		$items = array();

		for ($at = 0, $end = strlen($der); $at < $end;) {
			$start = $at;
			$tag = ord($der[$at]);
			$length = ord($der[$at + 1]);
			$at += 2;

			if ($length & 0x80) {
				$size = $length & 0x7F;
				$length = hexdec(bin2hex(substr($der, $at, $size)));
				$at += $size;
			}

			$items[] = array("tag" => $tag, "body" => substr($der, $at, $length), "raw" => substr($der, $start, $at + $length - $start));
			$at += $length;
		}

		return $items;
	}
}

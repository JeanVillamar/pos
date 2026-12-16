<?php

require_once __DIR__ . "/curl.controller.php";
require_once __DIR__ . "/secret.controller.php";
require_once __DIR__ . "/ajaxguard.controller.php";

/* Problem with an account whose message can be shown to the user */
class MailSettingsException extends RuntimeException
{
}

/*=============================================
Own SMTP account of each office (table mail_settings), used to email its
invoices and credit notes. An office without a row uses the general account
of cms/config/facturacion.config.php.

The password is stored encrypted (SecretController) and never sent back to
the browser. Changing the server, port or user needs it again: otherwise an
admin could point the account to another server and receive the stored one.
=============================================*/
class MailSettings
{
	// Port => encryption. Both are always encrypted: plain SMTP is not offered
	const PORTS = array(587 => "tls", 465 => "ssl", 2525 => "tls");

	const GMAIL = array("host" => "smtp.gmail.com", "port" => 587);

	const TIMEOUT_SECONDS = 20;

	/*=============================================
	Superadmin/admin of the office, or with no office (general)
	=============================================*/
	public static function canManage($admin, $idOffice): bool
	{
		if (AjaxGuard::decide($admin, AjaxGuard::BUILDER) != 200 || (int)$idOffice < 1) {
			return false;
		}

		$own = $admin->id_office_admin ?? null;

		return $own !== null && in_array((int)$own, array(0, (int)$idOffice), true);
	}

	/*=============================================
	Check the form. $stored is the current row (null = new), $resolve maps a
	host name to its IP addresses.
	Returns error ("" = valid), fields (columns) and password (null = keep).
	=============================================*/
	public static function validate(array $input, $stored, callable $resolve): array
	{
		$text = fn ($name) => is_string($input[$name] ?? null) ? $input[$name] : "";
		$fail = fn ($message) => array("error" => $message, "fields" => array(), "password" => null);

		$provider = $text("provider");
		$user = trim($text("user"));
		$password = $text("password");

		if ($provider === "gmail") {

			$host = self::GMAIL["host"];
			$port = self::GMAIL["port"];
			$from = $user;
			// Google shows the app password in groups separated by spaces
			$password = preg_replace('/\s+/', "", $password);

			if (!filter_var($user, FILTER_VALIDATE_EMAIL)) {
				return $fail("Escribe un correo de Gmail válido.");
			}

		} elseif ($provider === "other") {

			$host = strtolower(trim($text("host")));
			$port = ctype_digit($text("port")) ? (int)$text("port") : 0;
			$from = trim($text("from"));

			if (strlen($host) > 253 || !preg_match('/^(?=.*[a-z])[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/D', $host)) {
				return $fail("El servidor SMTP no es válido. Ejemplo: mail.tunegocio.com");
			}

			if (!isset(self::PORTS[$port])) {
				return $fail("Elige un puerto de la lista.");
			}

			if ($user === "" || strlen($user) > 254 || preg_match('/[\x00-\x1F\x7F]/', $user)) {
				return $fail("Escribe el usuario de la cuenta de correo.");
			}

			if (strlen($from) > 254 || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
				return $fail("El correo que envía no es válido.");
			}

		} else {

			return $fail("Elige el proveedor de correo.");
		}

		if (strlen($password) > 500) {
			return $fail("La contraseña no es válida.");
		}

		$sameAccount = is_object($stored)
			&& $stored->host_mail_setting === $host
			&& (int)$stored->port_mail_setting === $port
			&& $stored->user_mail_setting === $user;

		if ($password === "" && !$sameAccount) {
			return $fail(is_object($stored)
				? "Al cambiar la cuenta o el servidor debes escribir otra vez la contraseña."
				: "Escribe la contraseña de la cuenta.");
		}

		if (!self::isPublicHost($host, $resolve)) {
			return $fail("No se encontró el servidor SMTP en internet. Revisa el nombre.");
		}

		return array(
			"error" => "",
			"fields" => array(
				"provider_mail_setting" => $provider,
				"host_mail_setting" => $host,
				"port_mail_setting" => $port,
				"user_mail_setting" => $user,
				"from_mail_setting" => $from
			),
			"password" => $password === "" ? null : $password
		);
	}

	/*=============================================
	The server must be on the internet: an internal address would let an admin
	probe the local network from here. POS_SMTP_ALLOW_PRIVATE=1 in .env allows
	an own mail server inside the LAN.
	=============================================*/
	public static function isPublicHost(string $host, callable $resolve): bool
	{
		$ips = $resolve($host);

		if (empty($ips)) {
			return false;
		}

		if (getenv("POS_SMTP_ALLOW_PRIVATE") === "1") {
			return true;
		}

		foreach ($ips as $ip) {
			if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
				return false;
			}
		}

		return true;
	}

	public static function resolve(string $host): array
	{
		$ips = gethostbynamel($host) ?: array();

		foreach (@dns_get_record($host, DNS_AAAA) ?: array() as $record) {
			$ips[] = $record["ipv6"];
		}

		return $ips;
	}

	/*=============================================
	Resolve the server again when sending and connect to that same address: the
	answer checked when the account was saved may have changed since then.
	"host" stays as the name the TLS certificate must match.
	=============================================*/
	public static function pin(array $config, callable $resolve): array
	{
		$ips = array();

		if (!self::isPublicHost($config["host"], function ($host) use ($resolve, &$ips) {
			return $ips = $resolve($host);
		})) {
			throw new MailSettingsException("No se encontró el servidor SMTP en internet. Revisa el nombre.");
		}

		// resolve() lists IPv4 first
		$config["connect"] = strpos($ips[0], ":") === false ? $ips[0] : "[" . $ips[0] . "]";

		return $config;
	}

	/*=============================================
	Encrypt the password together with the account it belongs to. The generic
	CMS forms let an admin edit any column of any table, so a host changed
	there must make the password unusable instead of sending it elsewhere.
	=============================================*/
	public static function seal(array $fields, $idOffice, string $password): string
	{
		return SecretController::encrypt(json_encode(array(
			"account" => self::account($fields["host_mail_setting"], $fields["port_mail_setting"], $fields["user_mail_setting"], $idOffice),
			"password" => base64_encode($password)
		)));
	}

	/* Password of a row, only if the row still is the account it was sealed for */
	public static function open($row): string
	{
		$data = json_decode(SecretController::decrypt($row->password_mail_setting), true);
		$account = self::account($row->host_mail_setting, $row->port_mail_setting, $row->user_mail_setting, $row->id_office_mail_setting);

		if (!is_array($data) || ($data["account"] ?? null) !== $account || !is_string($data["password"] ?? null)) {
			throw new MailSettingsException("La cuenta de correo cambió fuera de la página Correo: vuelve a escribir la contraseña.");
		}

		return base64_decode($data["password"]);
	}

	private static function account($host, $port, $user, $idOffice): array
	{
		return array((int)$idOffice, (string)$host, (int)$port, (string)$user);
	}

	/*=============================================
	Configuration for FacturaMailer
	=============================================*/
	public static function smtpConfig($row, string $password): array
	{
		$port = (int)$row->port_mail_setting;

		return array(
			"host" => $row->host_mail_setting,
			"user" => $row->user_mail_setting,
			"pass" => $password,
			"port" => $port,
			"secure" => self::PORTS[$port] ?? "tls",
			"from" => $row->from_mail_setting,
			"timeout" => self::TIMEOUT_SECONDS
		);
	}

	/*=============================================
	Row of an API answer. null = the office has no own account; any other
	failure throws, so a document is never sent from the wrong account.
	=============================================*/
	public static function rowFrom($response)
	{
		$status = is_object($response) ? (int)($response->status ?? 0) : 0;

		if ($status === 404) {
			return null;
		}

		if ($status !== 200 || empty($response->results[0])) {
			throw new MailSettingsException("No se pudo leer la cuenta de correo de la sucursal.");
		}

		return $response->results[0];
	}

	/* Stored settings of an office, without the password */
	public static function stored($idOffice)
	{
		return self::rowFrom(CurlController::request("mail_settings?linkTo=id_office_mail_setting&equalTo=" . ApiUrl::int($idOffice), "GET", array()));
	}

	/*=============================================
	SMTP configuration of an office, null when it uses the general account
	=============================================*/
	public static function forOffice($idOffice): ?array
	{
		if ((int)$idOffice < 1) {
			return null;
		}

		$row = self::rowFrom(CurlController::request("mail_settings?secret=smtp&office=" . ApiUrl::int($idOffice), "GET", array()));

		return $row === null ? null : self::pin(self::smtpConfig($row, self::open($row)), array(self::class, "resolve"));
	}

	/*=============================================
	Columns to write for a valid form. Keeping the password leaves the account
	columns out: another admin may have just replaced both, and the old server
	next to the new password would be unusable.
	=============================================*/
	public static function columns(array $result, $idOffice): array
	{
		$fields = $result["fields"] + array("last_error_mail_setting" => "");

		if ($result["password"] === null) {
			return array_diff_key($fields, array_flip(array("host_mail_setting", "port_mail_setting", "user_mail_setting")));
		}

		return $fields + array("password_mail_setting" => self::seal($fields, $idOffice, $result["password"]));
	}

	/*=============================================
	Create or update the account of an office. Returns "" or an error.
	=============================================*/
	public static function save($idOffice, array $input, string $token): string
	{
		$stored = self::stored($idOffice);
		$result = self::validate($input, $stored, array(self::class, "resolve"));

		if ($result["error"] !== "") {
			return $result["error"];
		}

		$fields = self::columns($result, $idOffice);
		$auth = "token=" . ApiUrl::value($token) . "&table=admins&suffix=admin";

		if ($stored === null) {
			$fields += array("id_office_mail_setting" => (int)$idOffice, "date_created_mail_setting" => date("Y-m-d"));
			$response = CurlController::request("mail_settings?" . $auth, "POST", $fields);
		} else {
			$response = CurlController::request("mail_settings?id=" . (int)$stored->id_mail_setting . "&nameId=id_mail_setting&" . $auth, "PUT", http_build_query($fields));
		}

		return ($response->status ?? 0) == 200 ? "" : "No se pudo guardar la cuenta de correo. Vuelve a iniciar sesión e intenta de nuevo.";
	}

	/* Back to the general account. Returns "" or an error. */
	public static function remove($idOffice, string $token): string
	{
		$stored = self::stored($idOffice);

		if ($stored === null) {
			return "";
		}

		$response = CurlController::request("mail_settings?id=" . (int)$stored->id_mail_setting . "&nameId=id_mail_setting&token=" . ApiUrl::value($token) . "&table=admins&suffix=admin", "DELETE", array());

		return ($response->status ?? 0) == 200 ? "" : "No se pudo quitar la cuenta de correo.";
	}

	/* Keep the result of the last delivery, shown in the Correo page ("" = fine) */
	public static function recordResult($idOffice, string $message): void
	{
		CurlController::request("mail_settings?id=" . (int)$idOffice . "&nameId=id_office_mail_setting&token=no&except=id_mail_setting", "PUT", http_build_query(array("last_error_mail_setting" => mb_substr($message, 0, 300))));
	}

	/* Why an account could not be used, for the user */
	public static function problem(Throwable $e): string
	{
		return $e instanceof MailSettingsException ? $e->getMessage() : "No se pudo leer la contraseña guardada. Vuelve a escribirla.";
	}

	/*=============================================
	Message for the user. The server's own text is never shown: it may carry
	addresses and internal names (the workers keep it in their log).
	=============================================*/
	public static function explain(string $error, string $provider): string
	{
		if (stripos($error, "authenticate") !== false) {
			return $provider === "gmail"
				? "Gmail rechazó el usuario o la contraseña. Usa una contraseña de aplicación, no la contraseña normal de la cuenta."
				: "El servidor rechazó el usuario o la contraseña.";
		}

		if (stripos($error, "connect") !== false) {
			return "No se pudo conectar con el servidor. Revisa el nombre y el puerto.";
		}

		if (stripos($error, "From address") !== false) {
			return "El servidor no permite usar ese correo como remitente.";
		}

		if (stripos($error, "recipients") !== false) {
			return "El servidor rechazó el correo del destinatario.";
		}

		return "El servidor de correo no aceptó el mensaje.";
	}
}

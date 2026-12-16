<?php

require_once __DIR__ . "/curl.controller.php";
require_once __DIR__ . "/secret.controller.php";
require_once __DIR__ . "/ajaxguard.controller.php";
require_once __DIR__ . "/orderlock.controller.php";
require_once __DIR__ . "/invoiceretry.controller.php";

/* Problem with an account whose message can be shown to the user */
class MailSettingsException extends RuntimeException
{
	// Is this message now the warning stored with the account?
	public $recorded = false;
}

/* The API did not say which account applies: nothing is wrong with the account */
class MailLookupException extends MailSettingsException
{
}

/*=============================================
SMTP accounts of the business (table mail_settings), used to email its
invoices and credit notes. The main account serves every office; an extra one
only the offices assigned to it (a second business). Without a main account,
the one of cms/config/facturacion.config.php is used.

The password is stored encrypted (SecretController) and never sent back to
the browser. Changing the server, port or user needs it again: otherwise an
admin could point the account to another server and receive the stored one.
=============================================*/
class MailSettings
{
	// Port => encryption. Both are always encrypted: plain SMTP is not offered
	const PORTS = array(587 => "tls", 465 => "ssl", 2525 => "tls");

	const BUSY = "Las cuentas se están guardando en este momento. Intenta de nuevo en unos segundos.";

	const GMAIL = array("host" => "smtp.gmail.com", "port" => 587);

	const TIMEOUT_SECONDS = 20;

	// Addresses of the server to try when one does not answer
	const MAX_ADDRESSES = 3;

	// Times a document waits for an account that cannot be read
	const MAX_WAITS = 5;

	// Saving and recording results read before writing: one at a time
	// (one PHP host, like OrderLock)
	const LOCK = "mail-settings";

	/*=============================================
	Superadmin, or an admin of the whole business: the accounts are shared by
	every office. The office assigned to the admin counts, not the one chosen
	to work in.
	=============================================*/
	public static function canManage($admin): bool
	{
		if (AjaxGuard::decide($admin, AjaxGuard::BUILDER) != 200) {
			return false;
		}

		return $admin->rol_admin === "superadmin" || AjaxGuard::isGeneral($admin);
	}

	/*=============================================
	Offices chosen for an extra account. $accounts are the stored rows, $id the
	one being edited (0 = new) and $known the ids of the existing offices.
	Returns error ("" = valid) and offices ("3,8").
	=============================================*/
	public static function offices($input, array $accounts, int $id, array $known): array
	{
		$fail = fn ($message) => array("error" => $message, "offices" => "");
		$chosen = array();

		foreach (is_array($input) ? $input : array() as $office) {
			if (!is_string($office) || !ctype_digit($office) || !in_array((int)$office, array_map("intval", $known), true)) {
				return $fail("Una de las sucursales elegidas no existe. Recarga la página.");
			}
			$chosen[(int)$office] = (int)$office;
		}

		if (empty($chosen)) {
			return $fail("Elige al menos una sucursal para esta cuenta.");
		}

		foreach ($accounts as $account) {
			if ((int)$account->id_mail_setting !== $id && array_intersect($chosen, self::officesOf($account))) {
				return $fail("Una de las sucursales elegidas ya usa otra cuenta adicional.");
			}
		}

		sort($chosen);

		return array("error" => "", "offices" => implode(",", $chosen));
	}

	/* Ids of the offices assigned to an account */
	public static function officesOf($account): array
	{
		return array_map("intval", array_filter(explode(",", (string)($account->offices_mail_setting ?? ""))));
	}

	/*=============================================
	Sender name of an email: the brand, plus the branch when it adds something
	=============================================*/
	public static function senderName(string $brand, string $branch): string
	{
		$brand = trim($brand);
		$branch = trim($branch);

		if ($branch === "" || mb_strtolower($branch) === mb_strtolower($brand)) {
			return $brand;
		}

		// "Frio Polo Norte" already says "Frio Polo"
		return mb_stripos($branch, $brand) === 0 ? $branch : $brand . " - " . $branch;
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
	Resolve the server again when sending and connect to those same addresses:
	the answer checked when the account was saved may have changed since then.
	"connect" is a PHPMailer host list (the next one is tried if it cannot
	connect); "host" stays as the name the TLS certificate must match.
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
		$config["connect"] = implode(";", array_map(
			fn ($ip) => strpos($ip, ":") === false ? $ip : "[" . $ip . "]",
			array_slice($ips, 0, self::MAX_ADDRESSES)
		));

		return $config;
	}

	/*=============================================
	Encrypt the password together with the account it belongs to. The generic
	CMS forms let an admin edit any column of any table, so a host changed
	there must make the password unusable instead of sending it elsewhere.
	=============================================*/
	public static function seal(array $fields, string $password): string
	{
		return SecretController::encrypt(json_encode(array(
			"account" => self::account($fields["host_mail_setting"], $fields["port_mail_setting"], $fields["user_mail_setting"]),
			"password" => base64_encode($password)
		)));
	}

	/* Password of a row, only if the row still is the account it was sealed for */
	public static function open($row): string
	{
		$data = json_decode(SecretController::decrypt($row->password_mail_setting), true);
		$account = self::account($row->host_mail_setting, $row->port_mail_setting, $row->user_mail_setting);

		if (!is_array($data) || ($data["account"] ?? null) !== $account || !is_string($data["password"] ?? null)) {
			throw new MailSettingsException("La cuenta de correo cambió fuera de la página Correo: vuelve a escribir la contraseña.");
		}

		return base64_decode($data["password"]);
	}

	private static function account($host, $port, $user): array
	{
		return array((string)$host, (int)$port, (string)$user);
	}

	/*=============================================
	Identifies what was read of an account. The stored password changes every
	time it is saved, even if it is the same one.
	=============================================*/
	public static function revision($row): string
	{
		return hash("sha256", json_encode(array_map(fn ($column) => (string)($row->$column ?? ""), array(
			"host_mail_setting", "port_mail_setting", "user_mail_setting", "from_mail_setting", "password_mail_setting"
		))));
	}

	/*=============================================
	Configuration for FacturaMailer
	=============================================*/
	public static function smtpConfig($row, string $password): array
	{
		$port = (int)$row->port_mail_setting;

		return array(
			"account" => (int)($row->id_mail_setting ?? 0),
			"revision" => self::revision($row),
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
	Row of an API answer. null = there is no such account; any other
	failure throws, so a document is never sent from the wrong account.
	=============================================*/
	public static function rowFrom($response)
	{
		$status = is_object($response) ? (int)($response->status ?? 0) : 0;

		if ($status === 404) {
			return null;
		}

		if ($status !== 200 || empty($response->results[0])) {
			throw new MailLookupException("No se pudo leer la cuenta de correo.");
		}

		return $response->results[0];
	}

	/*=============================================
	Should a document wait for the next retry instead of finishing without its
	email? Only while the account could not be read, and not forever: an
	authorized invoice must not stay open because of its email.
	Returns the exception to throw, whose message counts the waits in
	last_error ($lastError is the stored one), or null to go on.
	=============================================*/
	public static function waitForLookup(Throwable $e, string $lastError): ?MailLookupException
	{
		$waits = preg_match(InvoiceRetry::MAIL_WAIT_PATTERN, $lastError, $match) ? (int)$match[1] : 0;

		if (!$e instanceof MailLookupException || $waits >= self::MAX_WAITS) {
			return null;
		}

		return new MailLookupException($e->getMessage() . " (espera " . ($waits + 1) . " de " . self::MAX_WAITS . ")");
	}

	/* Every account without its password, the main one first */
	public static function accounts(): array
	{
		$response = CurlController::request("mail_settings?orderBy=id_mail_setting&orderMode=ASC", "GET", array());
		$accounts = self::rowFrom($response) === null ? array() : $response->results;

		usort($accounts, fn ($a, $b) => (int)$b->main_mail_setting <=> (int)$a->main_mail_setting);

		return $accounts;
	}

	/*=============================================
	SMTP configuration for the documents of an office (its extra account or the
	main one), null when the one of the system applies
	=============================================*/
	public static function forOffice($idOffice): ?array
	{
		return self::read("office=" . ApiUrl::int($idOffice));
	}

	public static function forAccount($idAccount): ?array
	{
		return self::read("account=" . ApiUrl::int($idAccount));
	}

	private static function read(string $which): ?array
	{
		$row = self::rowFrom(CurlController::request("mail_settings?secret=smtp&" . $which, "GET", array()));

		if ($row === null) {
			return null;
		}

		try {
			return self::pin(self::smtpConfig($row, self::open($row)), array(self::class, "resolve"));
		} catch (Throwable $e) {
			error_log("mailsettings: " . $e->getMessage());
			$problem = new MailSettingsException(self::problem($e));
			$problem->recorded = self::recordResult((int)$row->id_mail_setting, self::revision($row), $problem->getMessage());
			throw $problem;
		}
	}

	/* Columns to write for a valid form */
	public static function columns(array $result): array
	{
		$fields = $result["fields"] + array("last_error_mail_setting" => "");

		if ($result["password"] === null) {
			return array_diff_key($fields, array_flip(array("host_mail_setting", "port_mail_setting", "user_mail_setting")));
		}

		return $fields + array("password_mail_setting" => self::seal($fields, $result["password"]));
	}

	/*=============================================
	The form says which kind of account it showed ("main" or "extra"). If another
	admin added or removed the main one meanwhile, saving it as the other kind
	would change which account the offices use.
	=============================================*/
	public static function kindError($kind, bool $isMain): string
	{
		return $kind === ($isMain ? "main" : "extra") ? "" : "Las cuentas cambiaron mientras editabas. Recarga la página.";
	}

	/* Run alone: the checks of $task still hold when it writes. null = busy */
	private static function exclusive(callable $task)
	{
		$lock = OrderLock::acquireNamed(self::LOCK);

		if ($lock === null) {
			return null;
		}

		try {
			return $task();
		} finally {
			OrderLock::release($lock);
		}
	}

	/*=============================================
	Create ($id = 0) or update an account. The first one is the main account;
	the others need their offices. Returns "" or an error.
	=============================================*/
	public static function save(int $id, array $input, string $token): string
	{
		return self::exclusive(fn () => self::saveLocked($id, $input, $token)) ?? self::BUSY;
	}

	private static function saveLocked(int $id, array $input, string $token): string
	{
		$accounts = self::accounts();
		$stored = self::find($accounts, $id);

		if ($id > 0 && $stored === null) {
			return "Esa cuenta ya no existe. Recarga la página.";
		}

		$isMain = $stored !== null ? !empty($stored->main_mail_setting) : empty($accounts[0]->main_mail_setting);
		$kindError = self::kindError($input["kind"] ?? null, $isMain);

		if ($kindError !== "") {
			return $kindError;
		}

		$result = self::validate($input, $stored, array(self::class, "resolve"));

		if ($result["error"] !== "") {
			return $result["error"];
		}

		$fields = self::columns($result);

		if (!$isMain) {
			$response = CurlController::request("offices?select=id_office", "GET", array());
			$known = ($response->status ?? 0) == 200 ? array_column($response->results, "id_office") : array();
			$offices = self::offices($input["offices"] ?? null, $accounts, $id, $known);

			if ($offices["error"] !== "") {
				return $offices["error"];
			}

			$fields["offices_mail_setting"] = $offices["offices"];
		}

		$auth = "token=" . ApiUrl::value($token) . "&table=admins&suffix=admin";

		if ($stored === null) {
			$fields += array("date_created_mail_setting" => date("Y-m-d")) + ($isMain ? array("main_mail_setting" => 1) : array());
			$response = CurlController::request("mail_settings?" . $auth, "POST", $fields);
		} else {
			$response = CurlController::request("mail_settings?id=" . $id . "&nameId=id_mail_setting&" . $auth, "PUT", http_build_query($fields));
		}

		return ($response->status ?? 0) == 200 ? "" : "No se pudo guardar la cuenta de correo. Vuelve a iniciar sesión e intenta de nuevo.";
	}

	private static function find(array $accounts, int $id)
	{
		foreach ($accounts as $account) {
			if ((int)$account->id_mail_setting === $id) {
				return $account;
			}
		}

		return null;
	}

	/* Delete an account: its offices go back to the main one. Returns "" or an error. */
	public static function remove(int $id, string $token): string
	{
		return self::exclusive(fn () => self::removeLocked($id, $token)) ?? self::BUSY;
	}

	private static function removeLocked(int $id, string $token): string
	{
		if (self::find(self::accounts(), $id) === null) {
			return "";
		}

		$response = CurlController::request("mail_settings?id=" . $id . "&nameId=id_mail_setting&token=" . ApiUrl::value($token) . "&table=admins&suffix=admin", "DELETE", array());

		return ($response->status ?? 0) == 200 ? "" : "No se pudo quitar la cuenta de correo.";
	}

	/*=============================================
	Keep the result of the last delivery, shown in the Correo page ("" = fine).
	$revision is the account that was used: if it was edited meanwhile, the
	result says nothing about the new one and is dropped.
	Returns whether it was stored; a failure never affects the email.
	=============================================*/
	public static function recordResult(int $idAccount, string $revision, string $message): bool
	{
		try {
			$stored = self::exclusive(function () use ($idAccount, $revision, $message) {

				$row = self::rowFrom(CurlController::request("mail_settings?secret=smtp&account=" . $idAccount, "GET", array()));

				if ($row === null || self::revision($row) !== $revision) {
					return false;
				}

				$response = CurlController::request("mail_settings?id=" . $idAccount . "&nameId=id_mail_setting&token=no&except=id_mail_setting", "PUT", http_build_query(array("last_error_mail_setting" => mb_substr($message, 0, 300))));

				if (($response->status ?? 0) != 200) {
					throw new MailLookupException("the API refused the update");
				}

				return true;
			});
		} catch (Throwable $e) {
			$stored = null;
		}

		if ($stored === null) {
			error_log("mailsettings: the result of account " . $idAccount . " could not be stored");
		}

		return $stored === true;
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

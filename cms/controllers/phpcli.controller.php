<?php

/*=============================================
Resolves the PHP CLI binary used to launch the background workers
(procesar_factura.php, reprocesar_facturas.php).

PHP_BINARY is the executable of the RUNNING process: under php-fpm/cgi that is
php-fpm itself, which cannot run a script, so a CLI binary is looked up:
  1. "php_cli" in cms/config/facturacion.config.php (explicit, recommended
     under php-fpm)
  2. the running binary when the SAPI already is cli
  3. PHP_BINDIR/php (php.exe on Windows)
  4. "php" resolved through the PATH
=============================================*/
class PhpCli
{
	/**
	 * @param callable $exists file existence check (injectable for tests)
	 */
	public static function resolve(array $config, string $sapi, string $phpBinary, string $binDir, string $os, callable $exists): string
	{
		$configured = trim((string)($config["php_cli"] ?? ""));

		if ($configured !== "" && $exists($configured)) {
			return $configured;
		}

		if ($sapi === "cli") {
			return $phpBinary;
		}

		$sep = $os === "Windows" ? "\\" : "/";
		$candidate = rtrim($binDir, "/\\") . $sep . ($os === "Windows" ? "php.exe" : "php");

		return $exists($candidate) ? $candidate : "php";
	}

	/*=============================================
	A candidate binary must exist and, outside Windows, be executable: a regular
	file without the execute bit would mask a usable fallback
	=============================================*/
	public static function isRunnable(string $path, string $os): bool
	{
		return is_file($path) && ($os === "Windows" || is_executable($path));
	}

	public static function binary(): string
	{
		$file = __DIR__ . "/../config/facturacion.config.php";
		$config = is_file($file) ? require $file : array();

		return self::resolve(is_array($config) ? $config : array(), PHP_SAPI, PHP_BINARY, PHP_BINDIR, PHP_OS_FAMILY, fn($path) => self::isRunnable($path, PHP_OS_FAMILY));
	}

	/*=============================================
	Null device of the platform (stdin of a detached worker)
	=============================================*/
	public static function nullDevice(string $os): string
	{
		return $os === "Windows" ? "NUL" : "/dev/null";
	}
}

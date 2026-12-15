<?php

/*=============================================
SRI reachability, for the cashier's "offline" notice.

A short TCP connect to the reception host, cached in a temp file. Interactive requests only
READ the cache (DNS resolution is not bounded by the connect timeout and would block a
single-worker server); a stale cache launches one background CLI probe. The decision logic
is pure (unit tested); only tcpProbe(), the lock and the cache file touch the outside world.
=============================================*/
class SriConnectivity
{
	const TTL = 60;
	const TIMEOUT = 2;

	/** Host and port of the reception service of the configured environment, or null. */
	public static function endpoint(array $config): ?array
	{
		$url = $config["sri"][(string)($config["ambiente"] ?? "")]["recepcion"] ?? null;
		$parts = is_string($url) ? parse_url($url) : false;

		if (!is_array($parts) || empty($parts["host"])) {
			return null;
		}

		$scheme = $parts["scheme"] ?? "https";

		return array("host" => $parts["host"], "port" => (int)($parts["port"] ?? ($scheme === "http" ? 80 : 443)));
	}

	public static function tcpProbe(string $host, int $port, int $timeout = self::TIMEOUT): bool
	{
		$socket = @stream_socket_client("tcp://" . $host . ":" . $port, $errno, $error, $timeout);

		if ($socket === false) {
			return false;
		}

		fclose($socket);

		return true;
	}

	/**
	 * Last known state from the cache only: never touches the network.
	 * online is null when nothing trustworthy is known (no cache, corrupted, future, or another endpoint).
	 *
	 * @return array{configured: bool, online: ?bool, checked_at: ?int, stale: bool}
	 */
	public static function read(array $config, string $cacheFile, int $now, int $ttl = self::TTL): array
	{
		$endpoint = self::endpoint($config);

		// Nothing to check: not a successful check either
		if ($endpoint === null) {
			return array("configured" => false, "online" => null, "checked_at" => null, "stale" => false);
		}

		$target = $endpoint["host"] . ":" . $endpoint["port"];
		$cached = is_file($cacheFile) ? json_decode((string)@file_get_contents($cacheFile), true) : null;

		// a cached answer is only valid for the endpoint it probed
		if (is_array($cached) && isset($cached["online"], $cached["checked_at"], $cached["target"]) && is_bool($cached["online"]) && is_int($cached["checked_at"])
			&& $cached["target"] === $target && $cached["checked_at"] <= $now) {
			return array("configured" => true, "online" => $cached["online"], "checked_at" => $cached["checked_at"], "stale" => $now - $cached["checked_at"] >= $ttl);
		}

		return array("configured" => true, "online" => null, "checked_at" => null, "stale" => true);
	}

	/** An interactive request launches a background probe only when there is an endpoint and the answer is stale. */
	public static function shouldLaunch(array $state): bool
	{
		return $state["configured"] && $state["stale"];
	}

	/**
	 * Probes and writes the cache atomically. Only for CLI workers: DNS resolution is not bounded by the connect timeout.
	 *
	 * @param callable|null $probe fn(string $host, int $port): bool, defaults to tcpProbe
	 * @return bool false when there is no endpoint to probe
	 */
	public static function refresh(array $config, string $cacheFile, int $now, ?callable $probe = null): bool
	{
		$endpoint = self::endpoint($config);

		if ($endpoint === null) {
			return false;
		}

		$probe = $probe ?? array(self::class, "tcpProbe");
		$result = array("online" => (bool)$probe($endpoint["host"], $endpoint["port"]), "checked_at" => $now, "target" => $endpoint["host"] . ":" . $endpoint["port"]);

		$tmp = $cacheFile . "." . getmypid() . ".tmp";

		if (@file_put_contents($tmp, json_encode($result)) === false) {
			return false;
		}

		return @rename($tmp, $cacheFile);
	}

	/** Single probe at a time: returns false when another probe holds the lock (or there is nothing to probe). */
	public static function runLocked(array $config, string $cacheFile, string $lockFile, int $now, ?callable $probe = null): bool
	{
		$lock = @fopen($lockFile, "c");

		if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
			return false;
		}

		try {
			return self::refresh($config, $cacheFile, $now, $probe);
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	/** Cashier notice; the automatic-retry window is the one InvoiceRetry applies. */
	public static function message(array $config): string
	{
		require_once __DIR__ . "/invoiceretry.controller.php";

		$hours = InvoiceRetry::settings($config)["horas_max"];

		return "Sin conexión con el SRI: las facturas se guardan y se reenvían automáticamente al volver la conexión (hasta " . $hours . " h; después, un administrador debe usar «Reenviar al SRI»)";
	}

	// Cache and lock live in the installation's own runtime directory (xml/logs: web-user
	// writable, denied over HTTP), never in a shared temp directory other local users can claim.
	public static function runtimeDir(): string
	{
		return __DIR__ . "/../xml/logs";
	}

	public static function lockFile(): string
	{
		return self::runtimeDir() . "/sri_connectivity.lock";
	}

	/**
	 * Claims the right to start a background probe: at most one launch per cooldown, across
	 * concurrent requests (the claim is taken under an exclusive lock, before any process starts).
	 */
	public static function claimLaunch(string $markerFile, $clock = "time", int $cooldown = self::TTL / 2): bool
	{
		$handle = @fopen($markerFile, "c+");

		if (!$handle) {
			return false;
		}

		try {
			if (!flock($handle, LOCK_EX | LOCK_NB)) {
				return false;
			}

			// read the clock only while holding the lock, so claims are ordered by it
			$now = is_callable($clock) ? (int)$clock() : (int)$clock;
			$last = (int)trim((string)stream_get_contents($handle));

			// a marker from the future (clock change) never blocks forever
			if ($last > 0 && $last <= $now && $now - $last < $cooldown) {
				return false;
			}

			$stamp = (string)$now;

			// the claim only counts once the marker is really written
			return ftruncate($handle, 0) && rewind($handle)
				&& fwrite($handle, $stamp) === strlen($stamp) && fflush($handle);
		} finally {
			flock($handle, LOCK_UN);
			fclose($handle);
		}
	}

	public static function launchMarkerFile(): string
	{
		return self::runtimeDir() . "/sri_connectivity.launch";
	}

	/**
	 * Fire-and-forget CLI probe, same background pattern as SriWorker. Advisory only: a host
	 * without exec/popen just keeps the last known status, it never raises.
	 */
	public static function launchProbe(): bool
	{
		require_once __DIR__ . "/phpcli.controller.php";

		try {
			$worker = realpath(__DIR__ . "/../workers/sri_connectivity_probe.php");
			$php = PhpCli::binary();

			if (PHP_OS_FAMILY === "Windows") {
				if (!function_exists("popen")) {
					return false;
				}

				pclose(popen('start /B "" ' . escapeshellarg($php) . " " . escapeshellarg($worker), "r"));
			} else {
				if (!function_exists("exec")) {
					return false;
				}

				exec(escapeshellarg($php) . " " . escapeshellarg($worker) . " > " . PhpCli::nullDevice(PHP_OS_FAMILY) . " 2>&1 &");
			}

			return true;
		} catch (\Throwable $e) {
			error_log("SRI connectivity probe could not be launched: " . $e->getMessage());

			return false;
		}
	}

	public static function cacheFile(): string
	{
		return self::runtimeDir() . "/sri_connectivity.json";
	}
}

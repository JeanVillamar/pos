<?php

/*=============================================
SRI reachability, for the cashier's "offline" notice.

A short TCP connect to the reception host, cached in a temp file so a page never waits on
the network more than once per TTL. The decision logic is pure (unit tested); only
tcpProbe() and the cache file touch the outside world.
=============================================*/
class SriConnectivity
{
	const TTL = 60;
	const TIMEOUT = 2;
	const MESSAGE = "Sin conexión con el SRI: las facturas se guardan y se enviarán automáticamente al volver la conexión";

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
	 * @param callable|null $probe fn(string $host, int $port): bool, defaults to tcpProbe
	 * @return array{online: bool, checked_at: int}
	 */
	public static function status(array $config, string $cacheFile, int $now, ?callable $probe = null, int $ttl = self::TTL): array
	{
		$endpoint = self::endpoint($config);

		// Nothing to check: never raise a false alarm
		if ($endpoint === null) {
			return array("online" => true, "checked_at" => $now);
		}

		$target = $endpoint["host"] . ":" . $endpoint["port"];
		$cached = is_file($cacheFile) ? json_decode((string)@file_get_contents($cacheFile), true) : null;

		// a cached answer is only valid for the endpoint it probed
		if (is_array($cached) && isset($cached["online"], $cached["checked_at"], $cached["target"]) && is_bool($cached["online"]) && is_int($cached["checked_at"])
			&& $cached["target"] === $target && $cached["checked_at"] <= $now && $now - $cached["checked_at"] < $ttl) {
			return array("online" => $cached["online"], "checked_at" => $cached["checked_at"]);
		}

		$probe = $probe ?? array(self::class, "tcpProbe");
		$result = array("online" => (bool)$probe($endpoint["host"], $endpoint["port"]), "checked_at" => $now);

		$tmp = $cacheFile . "." . getmypid() . ".tmp";

		if (@file_put_contents($tmp, json_encode($result + array("target" => $target))) !== false) {
			@rename($tmp, $cacheFile);
		}

		return $result;
	}

	public static function cacheFile(): string
	{
		return sys_get_temp_dir() . "/pos_sri_connectivity.json";
	}
}

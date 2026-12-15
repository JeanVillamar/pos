<?php

/**
 * Per-order exclusive lock used to serialize payment/invoicing.
 *
 * Two concurrent POSTs for the same order must not both pass the
 * "already paid" check, nor both reuse the same reserved sequential.
 *
 * ASSUMPTION: a single PHP host. flock() only coordinates processes that
 * share the same filesystem; a multi-host deployment would need a
 * DB-level claim (e.g. an atomic UPDATE ... WHERE status_order <> 'Completada'
 * or SELECT ... FOR UPDATE on the order row) instead.
 */
class OrderLock
{
	/**
	 * Canonical order id: a positive integer, or null when the value is not
	 * a plain decimal number. "42", "042" and " 42 " all become 42, so every
	 * spelling of one order shares one lock and one API query.
	 */
	public static function normalizeId($idOrder): ?int
	{
		if (is_int($idOrder)) {
			return $idOrder > 0 ? $idOrder : null;
		}
		if (!is_string($idOrder)) {
			return null;
		}

		$idOrder = trim($idOrder);
		if (!preg_match('/^\d{1,18}$/', $idOrder) || (int)$idOrder <= 0) {
			return null;
		}

		return (int)$idOrder;
	}

	/**
	 * Try to acquire the lock for an order, waiting up to $timeoutSeconds.
	 *
	 * @return resource|null Lock handle to pass to release(), or null if it
	 *                       could not be acquired in time.
	 */
	public static function acquire($idOrder, float $timeoutSeconds = 5.0, ?string $dir = null)
	{
		$id = self::normalizeId($idOrder);
		if ($id === null) {
			return null;
		}

		return self::acquireNamed('order-' . $id, $timeoutSeconds, $dir);
	}

	/**
	 * Same lock for an arbitrary key (e.g. "stock-31" to serialize the stock
	 * rebuild of one product). Only [A-Za-z0-9_-] names are accepted so a key
	 * can never escape the lock directory.
	 */
	public static function acquireNamed(string $name, float $timeoutSeconds = 5.0, ?string $dir = null)
	{
		if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $name)) {
			return null;
		}

		$dir = $dir ?? sys_get_temp_dir() . '/pos-locks';
		if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
			return null;
		}

		$file = $dir . '/' . $name . '.lock';
		$handle = @fopen($file, 'c');
		if ($handle === false) {
			return null;
		}

		$deadline = microtime(true) + $timeoutSeconds;
		do {
			if (flock($handle, LOCK_EX | LOCK_NB)) {
				return $handle;
			}
			usleep(100000);
		} while (microtime(true) < $deadline);

		fclose($handle);
		return null;
	}

	public static function release($handle): void
	{
		if (is_resource($handle)) {
			flock($handle, LOCK_UN);
			fclose($handle);
		}
	}
}

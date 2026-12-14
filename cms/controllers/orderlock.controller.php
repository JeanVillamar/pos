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
	 * Try to acquire the lock for an order, waiting up to $timeoutSeconds.
	 *
	 * @return resource|null Lock handle to pass to release(), or null if it
	 *                       could not be acquired in time.
	 */
	public static function acquire($idOrder, float $timeoutSeconds = 5.0, ?string $dir = null)
	{
		$dir = $dir ?? sys_get_temp_dir() . '/pos-locks';
		if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
			return null;
		}

		// Only digits in the file name: the id comes from a POST field
		$file = $dir . '/order-' . preg_replace('/\D/', '', (string)$idOrder) . '.lock';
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

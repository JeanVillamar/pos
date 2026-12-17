<?php

/*=============================================
Door of the CMS, prepended to each of its requests (see apache.conf): while pos.sh
closes it for a backup, the new requests wait here and the ones under way finish.
The API has no door: the requests under way need it to finish.
=============================================*/
function pos_puerta(): void
{
	// Static of a named function: the lock lasts until the request ends
	static $lock;

	$closed = "/run/pos/cerrado";
	$lock = @fopen("/run/pos/peticiones", "c");

	if ($lock === false) {
		return;
	}

	while (true) {
		// First the lock, then the sign: puerta.sh does it the other way round
		flock($lock, LOCK_SH);
		clearstatcache(true, $closed);
		$since = @filemtime($closed);

		// An old sign was left by a pos.sh that could not finish
		if ($since === false || time() - $since > 60) {
			return;
		}

		flock($lock, LOCK_UN);
		usleep(100000);
	}
}

pos_puerta();

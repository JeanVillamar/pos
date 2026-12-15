<?php

/*=============================================
Runs the reprocessor CLI (cms/workers/reprocesar_facturas.php) for one document
and waits for it, killing it past the timeout. Used by the guarded "Reenviar al
SRI" endpoints (invoices and credit notes).
=============================================*/
require_once __DIR__ . "/phpcli.controller.php";

class ReprocessRunner
{
	/**
	 * @param string $flag "--id" (invoice) or "--nc" (credit note)
	 * @return array{started: bool, timedOut: bool, exitCode: int}
	 */
	public static function run(string $flag, int $id, int $timeoutSeconds): array
	{
		$worker = realpath(__DIR__ . "/../workers/reprocesar_facturas.php");
		$process = proc_open(
			array(PhpCli::binary(), $worker, $flag . "=" . $id),
			array(0 => array("pipe", "r"), 1 => array("pipe", "w"), 2 => array("pipe", "w")),
			$pipes
		);

		if (!is_resource($process)) {
			return array("started" => false, "timedOut" => false, "exitCode" => -1);
		}

		// The worker reads nothing: close its stdin right away (portable, no null device)
		fclose($pipes[0]);

		$deadline = time() + $timeoutSeconds;
		$timedOut = false;

		while (true) {

			$info = proc_get_status($process);

			if (!$info["running"]) {
				break;
			}

			if (time() >= $deadline) {
				proc_terminate($process, 9);
				$timedOut = true;
				break;
			}

			usleep(200000);
		}

		$exitCode = $timedOut ? -1 : $info["exitcode"];
		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		return array("started" => true, "timedOut" => $timedOut, "exitCode" => $exitCode);
	}
}

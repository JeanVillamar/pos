<?php

/*=============================================
Launches cms/workers/procesar_factura.php (SRI reception + authorization, RIDE,
email, row update) in the background so the cashier does not wait for the SRI.
Works for every document type: the worker reads the type from the access key.
=============================================*/
require_once __DIR__ . '/phpcli.controller.php';

class SriWorker
{
	public static function launch($rutaFirmado, $claveAcceso, $emailCliente, $emailEmisor): void
	{
		$worker = realpath(__DIR__ . '/../workers/procesar_factura.php');
		$php = PhpCli::binary();

		$args = ' --firmado=' . escapeshellarg($rutaFirmado)
			. ' --clave=' . escapeshellarg($claveAcceso)
			. ' --email-cliente=' . escapeshellarg($emailCliente)
			. ' --email-emisor=' . escapeshellarg($emailEmisor);

		if (PHP_OS_FAMILY === 'Windows') {
			pclose(popen('start /B "" ' . escapeshellarg($php) . ' ' . escapeshellarg($worker) . $args, 'r'));
		} else {
			exec(escapeshellarg($php) . ' ' . escapeshellarg($worker) . $args . ' > ' . PhpCli::nullDevice(PHP_OS_FAMILY) . ' 2>&1 &');
		}
	}
}

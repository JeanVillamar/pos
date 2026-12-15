<?php

require_once __DIR__ . '/curl.controller.php';
require_once __DIR__ . '/invoiceretry.controller.php';

/*=============================================
Banner for superadmin/admin: electronic invoices that are still not
authorized after "alerta_minutos" (default 10). Since the SRI expects
immediate transmission, a stuck invoice must not go unnoticed.
=============================================*/
class InvoiceAlert
{
	public static function render($admin): string
	{
		if (!is_object($admin) || !in_array($admin->rol_admin ?? "", array("superadmin", "admin"), true)) {
			return "";
		}

		$ruta = __DIR__ . "/../config/facturacion.config.php";
		$config = file_exists($ruta) ? require $ruta : array();
		$minutos = InvoiceRetry::settings($config)["alerta_minutos"];

		// One query per non-final status: authorized rows can never fill the window and
		// hide an old unauthorized invoice (the limit applies to candidates only), oldest queued first so overdue ones always make the window
		$rows = array();

		foreach (InvoiceRetry::candidateStatuses() as $estado) {
			$r = CurlController::request(
				"invoices?linkTo=status_invoice&equalTo=" . rawurlencode($estado)
				. "&orderBy=queued_at_invoice&orderMode=ASC&startAt=0&endAt=100&select=id_invoice,status_invoice,attempts_invoice,last_error_invoice,queued_at_invoice",
				"GET",
				array()
			);

			if ($r && $r->status == 200 && !empty($r->results)) {
				$rows = array_merge($rows, $r->results);
			}
		}

		if (count($rows) === 0) {
			return "";
		}

		$atascadas = InvoiceRetry::stuck($rows, time(), $minutos);

		if (count($atascadas) === 0) {
			return "";
		}

		$items = "";
		foreach (array_slice($atascadas, 0, 5) as $f) {
			$items .= "<li>Factura #" . (int)$f["id_invoice"] . ": " . htmlspecialchars((string)$f["status_invoice"], ENT_QUOTES, "UTF-8")
				. " (" . (int)$f["attempts_invoice"] . " intentos)</li>";
		}

		return '<div class="alert alert-danger rounded m-3 invoiceAlert" role="alert">'
			. '<strong>' . count($atascadas) . ' factura(s) electrónica(s) sin autorizar hace más de ' . (int)$minutos . ' min.</strong> '
			. 'El SRI exige la transmisión inmediata: revise y use «Reenviar al SRI» en '
			. '<a href="/facturacion" class="alert-link">Facturación</a>.'
			. '<ul class="mb-0 small">' . $items . '</ul></div>';
	}

	/*=============================================
	"Reenviar al SRI" button for one row of the invoices table
	(empty for editors and for invoices already in a final state)
	=============================================*/
	public static function resendButton($tableName, $row, $role): string
	{
		if ($tableName !== "invoices" || !in_array($role, array("superadmin", "admin"), true) || !InvoiceRetry::canResend($row["status_invoice"] ?? "")) {
			return "";
		}

		return '<button type="button" class="btn btn-sm text-success rounded m-0 p-0 border-0 resendInvoice" title="Reenviar al SRI" idInvoice="' . (int)$row["id_invoice"] . '">'
			. '<i class="bi bi-arrow-repeat"></i></button>';
	}
}

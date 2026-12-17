<?php

/*=============================================
Checkout consistency checks. The browser is never authoritative for the client or
the amount, but it must confirm the values the cashier saw: if the stored client
or the recomputed total differ, checkout stops and asks for a refresh.
=============================================*/
class CheckoutGuard
{
	// The browser rounds per line exactly like the server (posmoney.js), so the totals
	// agree to the cent: the tolerance only absorbs float noise in the submitted string
	const TOTAL_TOLERANCE = 0.01;

	/**
	 * @param mixed $shownClient client id selected in the browser
	 * @param mixed $shownTotal  total displayed to the cashier
	 * @return string|null error message, or null when everything matches
	 */
	public static function mismatch($shownClient, $shownTotal, $storedClient, float $serverTotal): ?string
	{
		if ($shownClient === null || $shownClient === "" || (string)$shownClient !== (string)$storedClient) {
			return "El cliente seleccionado no coincide con el de la orden. Recargue la página e intente de nuevo.";
		}

		if (!is_numeric($shownTotal) || abs((float)$shownTotal - $serverTotal) > self::TOTAL_TOLERANCE + 1e-9) {
			return "El total de la orden cambió (ahora " . number_format($serverTotal, 2, ".", "") . "). Recargue la página y confirme el nuevo monto.";
		}

		return null;
	}

	// Above this total the invoice must identify the buyer (article 19 of the Reglamento
	// de Comprobantes de Venta, since November 2022)
	const FINAL_CONSUMER_MAX = 50.0;

	/**
	 * @param string $idType SRI type of identification of the buyer ("07" = final consumer)
	 * @return string|null error message, or null when the invoice can be issued
	 */
	public static function buyerRequired(string $idType, float $total): ?string
	{
		if ($idType !== "07" || $total <= self::FINAL_CONSUMER_MAX + 1e-9) {
			return null;
		}

		return "Una factura de más de $50 no puede ser a consumidor final. Elija o agregue al cliente con su cédula o RUC e intente de nuevo.";
	}

	// Only a pending order may be repriced or have its client changed
	public static function isEditable($status): bool
	{
		return $status === "Pendiente";
	}
}

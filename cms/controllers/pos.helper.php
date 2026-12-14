<?php

/*=============================================
Pure helpers shared by the POS pages and unit tests.
=============================================*/

/**
 * An invoice lookup is conclusive only when the API answered 200 (rows found)
 * or 404 (confirmed: no invoice). Status 0 (cURL error / timeout / bad JSON)
 * and any other code leave the invoice state unknown.
 */
function pos_invoice_lookup_is_conclusive($status): bool
{
	return $status == 200 || $status == 404;
}

/**
 * Contract of sales.subtotal_sale (what the totals and the SRI XML expect):
 * the line subtotal AFTER the product discount, i.e.
 * qty * price * (1 - discount% / 100), rounded to cents.
 */
function pos_discounted_subtotal($price, $qty, $discountPercent): float
{
	return round((float)$price * (float)$qty * (1 - (float)$discountPercent / 100), 2);
}

/**
 * Inverse of pos_discounted_subtotal(): the undiscounted unit price.
 */
function pos_unit_price($subtotal, $qty, $discountPercent): float
{
	$factor = 1 - (float)$discountPercent / 100;

	if ((float)$qty <= 0 || $factor <= 0) {
		return 0.0;
	}

	return (float)$subtotal / (float)$qty / $factor;
}

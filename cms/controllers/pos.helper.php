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

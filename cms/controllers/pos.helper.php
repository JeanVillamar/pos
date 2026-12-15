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

/**
 * SRI VAT table, keyed by the upper-cased products.tax_product label.
 * Single source of truth for the POS totals and the XML builder.
 */
function pos_iva_map(): array
{
	return [
		'IVA_0' => ['codigoPorcentaje' => '0', 'tarifa' => '0.00'],
		'IVA_12' => ['codigoPorcentaje' => '2', 'tarifa' => '12.00'],
		'IVA_15' => ['codigoPorcentaje' => '4', 'tarifa' => '15.00'],
		'EXENTO DE IVA' => ['codigoPorcentaje' => '7', 'tarifa' => '0.00'],
		'NO OBJETO DE IMPUESTO' => ['codigoPorcentaje' => '6', 'tarifa' => '0.00'],
	];
}

/**
 * SRI entry for a products.tax_product label (case-insensitive). Unknown labels
 * fall back to IVA 15, the same conservative default the XML builder always had.
 */
function pos_iva_entry($taxProduct): array
{
	$map = pos_iva_map();
	$key = strtoupper(trim((string)$taxProduct));

	return $map[$key] ?? $map['IVA_15'];
}

/**
 * VAT percentage (e.g. 15.0) for a products.tax_product label.
 */
function pos_tax_rate($taxProduct): float
{
	return (float)pos_iva_entry($taxProduct)['tarifa'];
}

/**
 * Line VAT, rounded per line exactly like the XML <impuesto><valor>.
 */
function pos_line_tax($subtotal, $taxRate): float
{
	return round((float)$subtotal * ((float)$taxRate / 100), 2);
}

/**
 * Quantity from the request: a whole number between 1 and 99999, else null.
 * (sales.qty_sale is an INT column; fractional quantities are not supported.)
 */
function pos_valid_qty($value): ?int
{
	if (is_int($value)) {
		$qty = $value;
	} elseif (is_string($value) && preg_match('/^\d{1,5}(\.0+)?$/', trim($value))) {
		$qty = (int)$value;
	} else {
		return null;
	}

	return ($qty >= 1 && $qty <= 99999) ? $qty : null;
}

/**
 * Pure money calculator. Input lines: [{price, qty, discount (%), taxRate (%)}].
 * Every amount is rounded to cents per line (same rules as xml.controller.php:
 * line subtotal after discount, per-line discount and per-line VAT) and the order
 * totals are the sums of those rounded line values, so the XML sums always match.
 *
 * @return array{lines: array<int, array{subtotal: float, discount: float, tax: float}>, subtotal: float, discount: float, tax: float, total: float}
 */
function pos_calculate_order(array $lines): array
{
	$out = [];
	$sumSubtotal = 0;
	$sumDiscount = 0;
	$sumTax = 0;

	foreach ($lines as $line) {
		$qty = (float)$line['qty'];
		$discountPercent = (float)$line['discount'];
		$subtotal = pos_discounted_subtotal($line['price'], $qty, $discountPercent);

		$discount = 0.0;
		if ($discountPercent > 0 && $discountPercent < 100 && $qty > 0) {
			// Same derivation as xml.controller.php calcularItemFactura()
			$unit = ($subtotal / $qty * 100) / (100 - $discountPercent);
			$discount = round($unit * $qty * ($discountPercent / 100), 2);
		}

		$tax = pos_line_tax($subtotal, $line['taxRate']);

		$out[] = ['subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax];

		// Integer cents: no float drift when summing many lines
		$sumSubtotal += (int)round($subtotal * 100);
		$sumDiscount += (int)round($discount * 100);
		$sumTax += (int)round($tax * 100);
	}

	return [
		'lines' => $out,
		'subtotal' => $sumSubtotal / 100.0,
		'discount' => $sumDiscount / 100.0,
		'tax' => $sumTax / 100.0,
		'total' => ($sumSubtotal + $sumTax) / 100.0,
	];
}

/**
 * Plans the server-side recomputation of an order: the stored line subtotals and
 * order totals are ignored; price, discount and tax come from $products
 * (id_product => [price, discount, tax_product]) and the quantity from the stored
 * line (itself validated on every write). Returns null (fail closed) when a
 * product is unknown or a quantity is invalid.
 *
 * @param object[] $sales rows with id_sale, id_product_sale, qty_sale
 * @return array{saleSubtotals: array<int, float>, totals: array}|null
 */
function pos_plan_order_totals(array $sales, array $products): ?array
{
	$lines = [];

	foreach ($sales as $sale) {
		$product = $products[$sale->id_product_sale] ?? null;
		$qty = pos_valid_qty((int)$sale->qty_sale);

		if ($product === null || $qty === null) {
			return null;
		}

		$lines[] = [
			'price' => $product['price'],
			'qty' => $qty,
			'discount' => $product['discount'],
			'taxRate' => pos_tax_rate($product['tax_product']),
		];
	}

	$totals = pos_calculate_order($lines);
	$saleSubtotals = [];

	foreach ($sales as $i => $sale) {
		$saleSubtotals[(int)$sale->id_sale] = $totals['lines'][$i]['subtotal'];
	}

	return ['saleSubtotals' => $saleSubtotals, 'totals' => $totals];
}

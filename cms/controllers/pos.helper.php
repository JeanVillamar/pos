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
 * products.tax_product label ("IVA_15", "EXENTO DE IVA", ...) for an SRI
 * codigoPorcentaje, null when the code is not in the VAT table.
 */
function pos_iva_label_for_code($codigoPorcentaje): ?string
{
	foreach (pos_iva_map() as $label => $entry) {
		if ($entry['codigoPorcentaje'] === (string)$codigoPorcentaje) {
			return $label;
		}
	}

	return null;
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
 * Line discount in money, derived from the discounted line subtotal exactly like
 * xml.controller.php calcularItemFactura() (shared by orders and credit notes).
 */
function pos_line_discount($subtotal, $qty, $discountPercent): float
{
	$qty = (float)$qty;
	$discountPercent = (float)$discountPercent;

	if ($discountPercent <= 0 || $discountPercent >= 100 || $qty <= 0) {
		return 0.0;
	}

	$unit = ((float)$subtotal / $qty * 100) / (100 - $discountPercent);

	return round($unit * $qty * ($discountPercent / 100), 2);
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

		$discount = pos_line_discount($subtotal, $qty, $discountPercent);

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

/**
 * Groups invoice lines by SRI (codigo, codigoPorcentaje) for
 * infoFactura/totalConImpuestos. base = sum of the line subtotals; valor = sum
 * of the per-line rounded VAT (pos_line_tax), i.e. the same values the detalles
 * carry, so group sums always equal the detail sums. Sorted by codigoPorcentaje.
 *
 * @param array<int, array{subtotal: float|string, tax_product: string}> $lines
 * @return array<int, array{codigo: string, codigoPorcentaje: string, base: float, valor: float}>
 */
function pos_tax_groups(array $lines): array
{
	$groups = [];

	foreach ($lines as $line) {
		$iva = pos_iva_entry($line['tax_product']);
		$key = $iva['codigoPorcentaje'];

		if (!isset($groups[$key])) {
			$groups[$key] = ['codigo' => '2', 'codigoPorcentaje' => $key, 'base' => 0, 'valor' => 0];
		}

		// Integer cents: no float drift when summing many lines
		$groups[$key]['base'] += (int)round((float)$line['subtotal'] * 100);
		$groups[$key]['valor'] += (int)round(pos_line_tax($line['subtotal'], $iva['tarifa']) * 100);
	}

	ksort($groups, SORT_NUMERIC);

	return array_values(array_map(static function ($g) {
		$g['base'] /= 100.0;
		$g['valor'] /= 100.0;
		return $g;
	}, $groups));
}

/**
 * VAT percentage for an SRI codigoPorcentaje (0 -> 0, 2 -> 12, 4 -> 15, 6/7 -> 0).
 */
function pos_tax_rate_for_code($codigoPorcentaje): float
{
	foreach (pos_iva_map() as $entry) {
		if ($entry['codigoPorcentaje'] === (string)$codigoPorcentaje) {
			return (float)$entry['tarifa'];
		}
	}

	return 0.0;
}

/**
 * sales.tax_type_sale / sales.tax_sale for a products.tax_product label:
 * "IVA_15" -> ['IVA', 15.0]; labels without a rate suffix ("Exento de IVA",
 * "No Objeto de Impuesto") keep the label as type and a 0 rate.
 */
function pos_sale_tax_fields($taxProduct): array
{
	$label = trim((string)$taxProduct);
	$parts = explode('_', $label);

	if (count($parts) === 2 && is_numeric($parts[1])) {
		return [$parts[0], (float)$parts[1]];
	}

	return [$label, 0.0];
}

/**
 * Inverse of pos_sale_tax_fields(): the tax label of a sales row from its
 * stored snapshot (tax_type_sale, tax_sale), so reports reflect the tax applied
 * when the line was sold. Rows without a snapshot use $fallback (the product's
 * current label).
 */
function pos_sale_tax_label($taxType, $taxRate, $fallback): string
{
	$type = trim((string)$taxType);

	if ($type === '') {
		return (string)$fallback;
	}

	if (strtoupper($type) === 'IVA') {
		return 'IVA_' . (int)round((float)$taxRate);
	}

	return $type;
}

/**
 * A positive integer id from the request (int or digit-only string), else null.
 */
function pos_valid_id($value): ?int
{
	if (is_int($value)) {
		$id = $value;
	} elseif (is_string($value) && preg_match('/^\d{1,9}$/', $value)) {
		$id = (int)$value;
	} else {
		return null;
	}

	return $id > 0 ? $id : null;
}

/**
 * Sales may only be added to an existing order that is still Pendiente and
 * belongs to the posted office.
 */
function pos_order_accepts_sales($order, $idOffice): bool
{
	return is_object($order)
		&& ($order->status_order ?? null) === 'Pendiente'
		&& (int)($order->id_office_order ?? 0) === (int)$idOffice;
}

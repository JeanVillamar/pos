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
	return pos_cents_discounted_subtotal($price, $qty, $discountPercent) / 100.0;
}

/*=============================================
Money policy (version independent, mirrored by cms/views/assets/js/pos/posmoney.js):
every amount is computed in INTEGER arithmetic and rounded half-up once, so PHP
round() / JS Math.round float quirks (and the PHP 8.4 rounding changes) can never
make browser and server disagree by a cent. Inputs are fixed-point:
price = integer 1/10000 units, percentages = integer basis points (1/100 %),
quantity = whole number.
=============================================*/

/** Integer division rounded half-up for a non-negative numerator. */
function pos_div_half_up(int $numerator, int $denominator): int
{
	return intdiv(2 * $numerator + $denominator, 2 * $denominator);
}

/** A decimal amount as integer 1/10000 units (price), or basis points (percent, scale 100). */
function pos_fixed($value, int $scale): int
{
	$scaled = (float)$value * $scale;
	$units = (int)floor(abs($scaled) + 0.5); // plain floor, not round(): no version-dependent pre-rounding

	return $scaled < 0 ? -$units : $units;
}

/**
 * Line subtotal after discount, in cents:
 * round_half_up(price * qty * (100 - discount%) / 100 * 100).
 */
function pos_cents_discounted_subtotal($price, $qty, $discountPercent): int
{
	$priceUnits = pos_fixed($price, 10000);
	$qty = (int)floor((float)$qty + 0.5);
	$factor = 10000 - pos_fixed($discountPercent, 100);

	if ($priceUnits <= 0 || $qty <= 0 || $factor <= 0) {
		return 0;
	}

	// cents = priceUnits/10000 * qty * factor/10000 * 100
	return pos_div_half_up($priceUnits * $qty * $factor, 1000000);
}

/** Line VAT in cents: round_half_up(subtotalCents * rate%). */
function pos_cents_line_tax(int $subtotalCents, $taxRate): int
{
	$rateBp = pos_fixed($taxRate, 100);

	return $subtotalCents <= 0 || $rateBp <= 0 ? 0 : pos_div_half_up($subtotalCents * $rateBp, 10000);
}

/**
 * Line discount in cents, derived from the discounted subtotal like
 * xml.controller.php: subtotal * d / (100 - d), half-up.
 */
function pos_cents_line_discount(int $subtotalCents, $discountPercent): int
{
	$bp = pos_fixed($discountPercent, 100);

	if ($bp <= 0 || $bp >= 10000 || $subtotalCents <= 0) {
		return 0;
	}

	return pos_div_half_up($subtotalCents * $bp, 10000 - $bp);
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
	return pos_cents_line_tax(pos_fixed($subtotal, 100), $taxRate) / 100.0;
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
	if ((float)$qty <= 0) {
		return 0.0;
	}

	return pos_cents_line_discount(pos_fixed($subtotal, 100), $discountPercent) / 100.0;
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

		$subtotalCents = pos_cents_discounted_subtotal($line['price'], $qty, $discountPercent);
		$discountCents = $qty > 0 ? pos_cents_line_discount($subtotalCents, $discountPercent) : 0;
		$taxCents = pos_cents_line_tax($subtotalCents, $line['taxRate']);

		$out[] = ['subtotal' => $subtotalCents / 100.0, 'discount' => $discountCents / 100.0, 'tax' => $taxCents / 100.0];

		$sumSubtotal += $subtotalCents;
		$sumDiscount += $discountCents;
		$sumTax += $taxCents;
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
 * @return array{saleSubtotals: array<int, float>, saleCosts: array<int, float|null>, totals: array}|null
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
	$saleCosts = []; // null: the product has no known cost

	foreach ($sales as $i => $sale) {
		$saleSubtotals[(int)$sale->id_sale] = $totals['lines'][$i]['subtotal'];
		$cost = $products[$sale->id_product_sale]['cost'] ?? null;
		$saleCosts[(int)$sale->id_sale] = $cost === null ? null : round($cost * (int)$sale->qty_sale, 2);
	}

	return ['saleSubtotals' => $saleSubtotals, 'saleCosts' => $saleCosts, 'totals' => $totals];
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
		$groups[$key]['base'] += pos_fixed($line['subtotal'], 100);
		$groups[$key]['valor'] += pos_cents_line_tax(pos_fixed($line['subtotal'], 100), $iva['tarifa']);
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

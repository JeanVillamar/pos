<?php

require_once __DIR__ . '/pos.helper.php';
require_once __DIR__ . '/ajaxguard.controller.php';
require_once __DIR__ . '/invoiceretry.controller.php';

/*=============================================
Pure rules of the electronic credit notes (nota de crédito, SRI codDoc 04).

A credit note returns part (or all) of an AUTORIZADO invoice. The money of each
line is derived from the stored invoice line (sales row: line subtotal after
discount, quantity, discount %) and rounded with the same helpers as the
invoice XML (pos_discounted_subtotal, pos_line_discount, pos_line_tax,
pos_tax_groups), so a credit note of the whole invoice reproduces its totals.

Invoiced line shape:  [id_sale => [id_sale, id_product, qty, subtotal, discount (%), tax_product]]
Prior item shape:     [id_sale, qty, subtotal]  (from credit notes that still count)
=============================================*/
class CreditNote
{
	// Only superadmin and admin issue credit notes (they reverse money and stock)
	const POLICY = AjaxGuard::BUILDER;

	const MOTIVE_MAX = 300;

	/*=============================================
	Only an invoice the SRI already authorized can be modified
	=============================================*/
	public static function invoiceCanBeCredited($status): bool
	{
		return InvoiceRetry::normalizeStatus($status) === "AUTORIZADO";
	}

	/*=============================================
	A credit note the SRI definitively refused (NO AUTORIZADO, or DEVUELTA for a
	content error) never existed legally: it does not count against the invoice and
	its stock/cash effects are reversed. Anything in flight or authorized counts.
	=============================================*/
	public static function isRejected($status, $lastError): bool
	{
		$status = InvoiceRetry::normalizeStatus($status);

		if ($status === "NO AUTORIZADO") {
			return true;
		}

		return $status === "DEVUELTA" && InvoiceRetry::classifyStored($lastError) === "permanent";
	}

	/*=============================================
	Remaining creditable quantity per invoiced line: invoiced - sum of prior items
	=============================================*/
	public static function creditableQuantities(array $invoiceLines, array $priorItems): array
	{
		$left = array();

		foreach ($invoiceLines as $idSale => $line) {
			$left[(int)$idSale] = (int)$line["qty"];
		}

		foreach ($priorItems as $item) {
			$id = (int)$item["id_sale"];

			if (isset($left[$id])) {
				$left[$id] -= (int)$item["qty"];
			}
		}

		return array_map(static fn($q) => max(0, $q), $left);
	}

	/*=============================================
	"" nothing credited, PARCIAL, TOTAL (everything credited)
	=============================================*/
	public static function creditState(array $invoiceLines, array $priorItems): string
	{
		if (count($priorItems) === 0) {
			return "";
		}

		return array_sum(self::creditableQuantities($invoiceLines, $priorItems)) === 0 ? "TOTAL" : "PARCIAL";
	}

	/*=============================================
	Invoice-time lines (tax code and discount exactly as the SRI authorized
	them) from the authorized invoice XML, matched to the sales rows. The XML
	builder wrote one <detalle> per sales row in order, so detalles and sales
	are paired by position and verified by quantity and subtotal. Returns
	[id_sale => line] in the shape plan() expects, or null (fail closed) when
	the XML cannot be read or does not match the sales.

	The discount percentage uses the sale snapshot (sales.discount_sale) when
	it reproduces the authorized <descuento>; otherwise it is derived from the
	XML amounts. Never the product's current discount or tax.
	=============================================*/
	public static function linesFromAuthorizedXml(string $autorizacionXml, array $sales): ?array
	{
		$prev = libxml_use_internal_errors(true);

		try {
			$autorizacion = simplexml_load_string($autorizacionXml);
			$factura = $autorizacion ? simplexml_load_string((string)$autorizacion->comprobante) : false;
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($prev);
		}

		if (!$factura || $factura->getName() !== "factura" || !isset($factura->detalles->detalle)) {
			return null;
		}

		$detalles = array();
		foreach ($factura->detalles->detalle as $detalle) {
			$detalles[] = $detalle;
		}

		$sales = array_values($sales);

		if (count($detalles) !== count($sales) || count($sales) === 0) {
			return null;
		}

		$lines = array();

		foreach ($sales as $i => $sale) {
			$d = $detalles[$i];
			$qty = (int)$sale->qty_sale;
			$subtotal = (float)$sale->subtotal_sale;

			if ((int)$d->cantidad !== $qty || abs((float)$d->precioTotalSinImpuesto - $subtotal) > 0.005) {
				return null;
			}

			$taxProduct = pos_iva_label_for_code((string)$d->impuestos->impuesto->codigoPorcentaje);

			if ($taxProduct === null) {
				return null;
			}

			$xmlDiscount = (float)$d->descuento;
			$gross = (float)$d->precioUnitario * $qty;
			$snapshot = (float)($sale->discount_sale ?? 0);

			if ($xmlDiscount <= 0) {
				$discount = 0.0;
			} elseif (abs(pos_line_discount($subtotal, $qty, $snapshot) - $xmlDiscount) <= 0.01) {
				$discount = $snapshot;
			} else {
				$discount = $gross > 0 ? round($xmlDiscount / $gross * 100, 2) : 0.0;
			}

			$lines[(int)$sale->id_sale] = array(
				"id_sale"     => (int)$sale->id_sale,
				"id_product"  => (int)$sale->id_product_sale,
				"qty"         => $qty,
				"subtotal"    => $subtotal,
				"discount"    => $discount,
				"tax_product" => $taxProduct,
			);
		}

		return $lines;
	}

	/*=============================================
	Plan a credit note: requested = [id_sale => qty].
	Returns ["ok" => true, "lines" => [...], "totals" => [subtotal, discount, tax, total, groups]]
	or ["ok" => false, "error" => code, "message" => text].
	Codes: empty, unknown_line, duplicate_line, invalid_qty, over_credit.
	=============================================*/
	public static function plan(array $invoiceLines, array $priorItems, array $requested): array
	{
		if (count($requested) === 0) {
			return self::fail("empty", "Seleccione al menos un producto a devolver.");
		}

		$left = self::creditableQuantities($invoiceLines, $priorItems);
		$priorSubtotal = array();

		foreach ($priorItems as $item) {
			$id = (int)$item["id_sale"];
			$priorSubtotal[$id] = ($priorSubtotal[$id] ?? 0) + (int)round((float)$item["subtotal"] * 100);
		}

		$lines = array();
		$taxLines = array();

		$seen = array();

		foreach ($requested as $idSale => $rawQty) {
			if (!is_int($idSale) && !(is_string($idSale) && ctype_digit($idSale))) {
				return self::fail("unknown_line", "Línea de factura desconocida.");
			}

			$idSale = (int)$idSale;

			// "1" and "01" are distinct request keys but the same line: each would
			// pass the remaining-quantity check on its own and credit it twice
			if (isset($seen[$idSale])) {
				return self::fail("duplicate_line", "La línea " . $idSale . " está repetida en la solicitud.");
			}

			$seen[$idSale] = true;

			if (!isset($invoiceLines[$idSale])) {
				return self::fail("unknown_line", "La línea " . $idSale . " no pertenece a la factura.");
			}

			$qty = pos_valid_qty($rawQty);

			if ($qty === null) {
				return self::fail("invalid_qty", "Cantidad inválida (use un número entero positivo).");
			}

			if ($qty > $left[$idSale]) {
				return self::fail("over_credit", "No se puede acreditar más de lo facturado: restan " . $left[$idSale] . " unidad(es) de la línea " . $idSale . ".");
			}

			$line = $invoiceLines[$idSale];
			$discountPercent = (float)$line["discount"];
			$price = pos_unit_price($line["subtotal"], $line["qty"], $discountPercent);

			if ($qty === $left[$idSale]) {
				// Last units of the line: take what is left of the invoiced subtotal so
				// that split credit notes add up to the invoice to the cent
				$cents = (int)round((float)$line["subtotal"] * 100) - ($priorSubtotal[$idSale] ?? 0);
				$subtotal = max(0, $cents) / 100.0;
			} else {
				$subtotal = pos_discounted_subtotal($price, $qty, $discountPercent);
			}

			$tax = pos_line_tax($subtotal, pos_tax_rate($line["tax_product"]));

			$lines[] = array(
				"id_sale"     => $idSale,
				"id_product"  => (int)$line["id_product"],
				"qty"         => $qty,
				"price"       => $price,
				"discount"    => pos_line_discount($subtotal, $qty, $discountPercent),
				"subtotal"    => $subtotal,
				"tax"         => $tax,
				"tax_product" => $line["tax_product"],
				"tax_code"    => pos_iva_entry($line["tax_product"])["codigoPorcentaje"],
				"tax_rate"    => pos_iva_entry($line["tax_product"])["tarifa"]
			);

			$taxLines[] = array("subtotal" => $subtotal, "tax_product" => $line["tax_product"]);
		}

		$groups = pos_tax_groups($taxLines);
		$subtotal = 0;
		$tax = 0;
		$discount = 0;

		foreach ($lines as $l) {
			$subtotal += (int)round($l["subtotal"] * 100);
			$tax += (int)round($l["tax"] * 100);
			$discount += (int)round($l["discount"] * 100);
		}

		return array(
			"ok"     => true,
			"lines"  => $lines,
			"totals" => array(
				"subtotal" => $subtotal / 100.0,
				"discount" => $discount / 100.0,
				"tax"      => $tax / 100.0,
				"total"    => ($subtotal + $tax) / 100.0,
				"groups"   => $groups
			)
		);
	}

	private static function fail(string $code, string $message): array
	{
		return array("ok" => false, "error" => $code, "message" => $message);
	}

	/*=============================================
	numDocModificado: "estab-pto-secuencial" of the invoice
	(the format orders.secuencial_order already stores)
	=============================================*/
	public static function numDocModificado($secuencialOrder): ?string
	{
		return is_string($secuencialOrder) && preg_match('/^\d{3}-\d{3}-\d{9}$/', $secuencialOrder) ? $secuencialOrder : null;
	}

	/*=============================================
	Motive (required by the SRI): whitespace collapsed, 1..300 chars
	=============================================*/
	public static function cleanMotive($motive): ?string
	{
		if (!is_string($motive)) {
			return null;
		}

		$motive = trim(preg_replace('/\s+/u', ' ', $motive));
		$length = mb_strlen($motive, "UTF-8");

		return ($length >= 1 && $length <= self::MOTIVE_MAX) ? $motive : null;
	}
}

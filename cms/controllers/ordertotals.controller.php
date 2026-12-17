<?php

require_once __DIR__ . '/apiclient.controller.php';
require_once __DIR__ . '/pos.helper.php';

/*=============================================
Server-side recomputation of an order's money.

The browser is never trusted for amounts: every line subtotal and the order
subtotal/discount/tax/total are rebuilt from the products' authoritative data
(price from purchases, discount and tax from products) and the stored,
validated quantity. Price semantics: the line does not store a unit price, so
the CURRENT product price/discount/tax apply at every recomputation (the same
values the XML builder reads for the invoice). A price change after a line was
added is therefore picked up the next time the order is touched.
=============================================*/
class OrderTotals
{
	/**
	 * Purchases of a product joined with the product, newest purchase first.
	 * The pricing rule is "the latest purchase row (highest id_purchase)": without
	 * an ORDER BY the row returned for a product with several purchases is
	 * undefined. The POS add-to-order path uses the same URL so both always agree.
	 */
	public static function pricingUrl($idProduct): string
	{
		return "relations?rel=purchases,products&type=purchase,product&linkTo=id_product&equalTo=" . urlencode((string)$idProduct)
			. "&orderBy=id_purchase&orderMode=DESC&startAt=0&endAt=1";
	}

	/**
	 * Authoritative pricing of one product, or null when it cannot be resolved.
	 */
	public static function productPricing($idProduct): ?array
	{
		$response = ApiClient::get(self::pricingUrl($idProduct));

		if ($response->status !== 200 || empty($response->results[0])) {
			return null;
		}

		$row = $response->results[0];

		if (!isset($row->price_purchase) || !is_numeric($row->price_purchase)) {
			return null;
		}

		return [
			'price' => (float)$row->price_purchase,
			'cost' => is_numeric($row->cost_purchase ?? null) ? (float)$row->cost_purchase : null,
			'discount' => (float)($row->discount_product ?? 0),
			'tax_product' => $row->tax_product ?? '',
		];
	}

	/**
	 * Must the stored cost of a line be written? Once sold it stays: its profit must not
	 * change when the product is bought at another cost.
	 */
	public static function costChanges($sale, ?float $cost): bool
	{
		if ($cost === null) {
			return false;
		}

		if (!isset($sale->cost_sale)) {
			return true;
		}

		return ($sale->status_sale ?? '') !== 'Completada' && abs((float)$sale->cost_sale - $cost) >= 0.005;
	}

	/**
	 * Rebuilds and stores the line subtotals and order totals.
	 * Extra order fields (e.g. id_client_order) can be written in the same PUT.
	 *
	 * @return array|null the stored totals, or null when anything failed (nothing is trusted then)
	 */
	public static function recompute($idOrder, string $token, array $extraOrderFields = []): ?array
	{
		$salesResponse = ApiClient::get("sales?linkTo=id_order_sale&equalTo=" . urlencode((string)$idOrder));

		if ($salesResponse->status === 404) {
			$sales = [];
		} elseif ($salesResponse->status === 200) {
			$sales = $salesResponse->results;
		} else {
			return null;
		}

		$products = [];
		foreach ($sales as $sale) {
			$id = $sale->id_product_sale;
			if (!isset($products[$id])) {
				$pricing = self::productPricing($id);
				if ($pricing === null) {
					return null;
				}
				$products[$id] = $pricing;
			}
		}

		$plan = pos_plan_order_totals($sales, $products);

		if ($plan === null) {
			return null;
		}

		$suffix = "&token=" . $token . "&table=admins&suffix=admin";

		foreach ($sales as $sale) {
			$new = $plan['saleSubtotals'][(int)$sale->id_sale];

			$cost = $plan['saleCosts'][(int)$sale->id_sale];
			$fields = [];

			if (abs((float)$sale->subtotal_sale - $new) >= 0.005) {
				$fields["subtotal_sale"] = $new;
			}

			if (self::costChanges($sale, $cost)) {
				$fields["cost_sale"] = $cost;
			}

			if (empty($fields)) {
				continue;
			}

			$put = ApiClient::put("sales?id=" . (int)$sale->id_sale . "&nameId=id_sale" . $suffix, $fields);

			if ($put->status !== 200) {
				return null;
			}
		}

		$totals = $plan['totals'];
		$fields = $extraOrderFields + [
			"subtotal_order" => $totals['subtotal'],
			"discount_order" => $totals['discount'],
			"tax_order" => $totals['tax'],
			"total_order" => $totals['total'],
		];

		$put = ApiClient::put("orders?id=" . urlencode((string)$idOrder) . "&nameId=id_order" . $suffix, $fields);

		return $put->status === 200 ? $totals : null;
	}
}

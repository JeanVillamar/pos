<?php

require_once __DIR__ . '/apiclient.controller.php';
require_once __DIR__ . '/creditnote.controller.php';
require_once __DIR__ . '/orderlock.controller.php';

/*=============================================
Stock bookkeeping for credit notes.

products.stock_product is a cache of  purchases - sales  (cms/ajax/stock.ajax.php
rebuilds it from the purchases and sales tables). Returned goods are added to
that formula as  + credited  where credited = quantities of the credit notes
that still count (not definitively rejected by the SRI). Because the stock is
derived, rejecting a credit note reverses its stock effect with no extra
bookkeeping: refresh() just recomputes.
=============================================*/
class CreditStock
{
	/*=============================================
	stock = purchased - sold + credited (never below what the formula gives)
	=============================================*/
	public static function stock($purchased, $sold, $credited): int
	{
		return (int)$purchased - (int)$sold + (int)$credited;
	}

	/*=============================================
	Quantity of the credit-note items that count. Rows:
	[qty, status, last_error] (status of the credit note they belong to).
	=============================================*/
	public static function countedQuantity(array $rows): int
	{
		$total = 0;

		foreach ($rows as $row) {
			$row = (array)$row;

			if (!CreditNote::isRejected($row["status"] ?? "", $row["last_error"] ?? "")) {
				$total += (int)($row["qty"] ?? 0);
			}
		}

		return $total;
	}

	/*=============================================
	Sum of one column over an API response. 404 is the API's "no rows" answer
	(a confirmed empty result = 0); any other non-200 status is a failed read
	and returns null so it is never mistaken for zero.
	=============================================*/
	public static function aggregate($response, string $column): ?int
	{
		$status = (int)($response->status ?? 0);

		if ($status === 404) {
			return 0;
		}

		if ($status !== 200 || !is_array($response->results ?? null)) {
			return null;
		}

		$total = 0;

		foreach ($response->results as $row) {
			$total += (int)($row->{$column} ?? 0);
		}

		return $total;
	}

	/*=============================================
	stock from the three reads, or null when any of them failed
	=============================================*/
	public static function combine(?int $purchased, ?int $sold, ?int $credited): ?int
	{
		if ($purchased === null || $sold === null || $credited === null) {
			return null;
		}

		return self::stock($purchased, $sold, $credited);
	}

	/*=============================================
	Credited quantity of a product, from the API. Null when the credit history
	could not be read completely (items or a parent note lookup failed).
	=============================================*/
	public static function creditedQuantity($idProduct): ?int
	{
		$items = ApiClient::get("credit_items?linkTo=id_product_credit_item&equalTo=" . (int)$idProduct . "&select=qty_credit_item,id_credit_note_credit_item");

		if ((int)$items->status === 404) {
			return 0;
		}

		if ((int)$items->status !== 200 || !is_array($items->results)) {
			return null;
		}

		$notes = array();
		$rows = array();

		foreach ($items->results as $item) {
			$id = (int)$item->id_credit_note_credit_item;

			if (!array_key_exists($id, $notes)) {
				$note = ApiClient::get("credit_notes?linkTo=id_credit_note&equalTo=" . $id . "&select=status_credit_note,last_error_credit_note");

				if ((int)$note->status === 200 && !empty($note->results)) {
					$notes[$id] = $note->results[0];
				} elseif ((int)$note->status === 404) {
					$notes[$id] = false; // orphan item: the note does not exist
				} else {
					return null;
				}
			}

			if ($notes[$id] === false) {
				continue;
			}

			$rows[] = array(
				"qty"        => $item->qty_credit_item,
				"status"     => $notes[$id]->status_credit_note,
				"last_error" => $notes[$id]->last_error_credit_note
			);
		}

		return self::countedQuantity($rows);
	}

	/*=============================================
	Stock of a product from purchases, sales and credits; null if any read failed.
	$onlyPaid leaves out the lines of pending orders
	=============================================*/
	public static function compute($idProduct, bool $onlyPaid = false): ?int
	{
		$id = (int)$idProduct;
		$sales = $onlyPaid ? "sales?linkTo=id_product_sale,status_sale&equalTo=" . $id . ",Completada" : "sales?linkTo=id_product_sale&equalTo=" . $id;

		return self::combine(
			self::aggregate(ApiClient::summary("purchases?linkTo=id_product_purchase&equalTo=" . $id, array("sum" => "qty_purchase")), "suma"),
			self::aggregate(ApiClient::summary($sales, array("sum" => "qty_sale")), "suma"),
			self::creditedQuantity($id)
		);
	}

	/*=============================================
	Products of an office whose stored stock is not the one of their history, read
	with one query per table instead of several per product. Null if any read failed.
	It is only a first look, without locks: each one is computed again before writing
	=============================================*/
	public static function outdatedOf($idOffice): ?array
	{
		// Credited quantities are added by MySQL; only the notes that may be rejected are read,
		// because that depends on their error (CreditNote::isRejected)
		$credits = "relations?rel=credit_items,credit_notes,products&type=credit_item,credit_note,product&linkTo=id_office_product";
		$office = (int)$idOffice;
		$refused = ",status_credit_note&select=id_product_credit_item,qty_credit_item,status_credit_note,last_error_credit_note&equalTo=" . $office . ",";

		$reads = array(
			ApiClient::get("products?linkTo=id_office_product&equalTo=" . $office . "&select=id_product,stock_product"),
			ApiClient::summary("purchases", array("sum" => "qty_purchase", "groupBy" => "id_product_purchase")),
			ApiClient::summary("sales", array("sum" => "qty_sale", "groupBy" => "id_product_sale")),
			ApiClient::summary($credits . "&equalTo=" . $office, array("sum" => "qty_credit_item", "groupBy" => "id_product_credit_item")),
			ApiClient::get($credits . $refused . rawurlencode("NO AUTORIZADO")),
			ApiClient::get($credits . $refused . "DEVUELTA")
		);
		$rows = array();

		foreach ($reads as $response) {
			$status = (int)($response->status ?? 0);

			if ($status !== 404 && ($status !== 200 || !is_array($response->results ?? null))) {
				return null;
			}

			$rows[] = $status === 404 ? array() : $response->results;
		}

		return self::outdated($rows[0], $rows[1], $rows[2], $rows[3], array_merge($rows[4], $rows[5]));
	}

	public static function outdated(array $products, array $purchased, array $sold, array $credited, array $refused): array
	{
		$purchased = array_column($purchased, "suma", "grupo");
		$sold = array_column($sold, "suma", "grupo");
		$credited = array_column($credited, "suma", "grupo");
		$outdated = array();

		foreach ($refused as $item) {
			if (CreditNote::isRejected($item->status_credit_note, $item->last_error_credit_note)) {
				$credited[$item->id_product_credit_item] = ($credited[$item->id_product_credit_item] ?? 0) - $item->qty_credit_item;
			}
		}

		foreach ($products as $product) {
			$id = $product->id_product;

			if ((int)$product->stock_product !== self::stock($purchased[$id] ?? 0, $sold[$id] ?? 0, $credited[$id] ?? 0)) {
				$outdated[] = (int)$id;
			}
		}

		return $outdated;
	}

	/*=============================================
	Recompute and store stock_product of one product (no session needed).
	The reads and the write run under a per-product lock (shared with the
	stock rebuild in cms/ajax/stock.ajax.php) so two concurrent returns cannot
	overwrite each other with a stale value. Nothing is written when any read
	fails.
	=============================================*/
	public static function refresh($idProduct): bool
	{
		$id = (int)$idProduct;

		$lock = OrderLock::acquireNamed('stock-' . $id, 10.0);
		if ($lock === null) {
			return false;
		}

		try {
			$stock = self::compute($id);

			if ($stock === null) {
				return false;
			}

			$response = ApiClient::put(
				"products?id=" . $id . "&nameId=id_product&token=no&except=id_product",
				array("stock_product" => $stock)
			);

			return (int)$response->status === 200;
		} finally {
			OrderLock::release($lock);
		}
	}
}

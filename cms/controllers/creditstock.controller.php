<?php

require_once __DIR__ . '/apiclient.controller.php';
require_once __DIR__ . '/creditnote.controller.php';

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
	Credited quantity of a product, from the API
	=============================================*/
	public static function creditedQuantity($idProduct): int
	{
		$items = ApiClient::get("credit_items?linkTo=id_product_credit_item&equalTo=" . (int)$idProduct . "&select=qty_credit_item,id_credit_note_credit_item");

		if ($items->status !== 200 || empty($items->results)) {
			return 0;
		}

		$notes = array();
		$rows = array();

		foreach ($items->results as $item) {
			$id = (int)$item->id_credit_note_credit_item;

			if (!isset($notes[$id])) {
				$note = ApiClient::get("credit_notes?linkTo=id_credit_note&equalTo=" . $id . "&select=status_credit_note,last_error_credit_note");
				$notes[$id] = ($note->status === 200 && !empty($note->results)) ? $note->results[0] : null;
			}

			if ($notes[$id] === null) {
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

	private static function sum($url, $column): int
	{
		$response = ApiClient::get($url);
		$total = 0;

		if ($response->status === 200) {
			foreach ($response->results as $row) {
				$total += (int)$row->{$column};
			}
		}

		return $total;
	}

	/*=============================================
	Recompute and store stock_product of one product (no session needed)
	=============================================*/
	public static function refresh($idProduct): bool
	{
		$id = (int)$idProduct;

		$stock = self::stock(
			self::sum("purchases?linkTo=id_product_purchase&equalTo=" . $id . "&select=qty_purchase", "qty_purchase"),
			self::sum("sales?linkTo=id_product_sale&equalTo=" . $id . "&select=qty_sale", "qty_sale"),
			self::creditedQuantity($id)
		);

		$response = ApiClient::put(
			"products?id=" . $id . "&nameId=id_product&token=no&except=id_product",
			array("stock_product" => $stock)
		);

		return $response->status === 200;
	}
}

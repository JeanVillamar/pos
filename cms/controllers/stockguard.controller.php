<?php

require_once __DIR__ . '/creditstock.controller.php';
require_once __DIR__ . '/orderlock.controller.php';

/*=============================================
Nothing is sold without stock. The quantity is computed from the history (CreditStock),
not read from products.stock_product, which is refreshed when the sale screen opens.
  - Adding a product or raising its quantity counts every line, also the ones of other
    pending orders: the same number the sale screen shows.
  - Charging counts only what is already sold: the first one to pay takes the unit.
Each check and its write run under the lock of the product, always taken after the lock
of the order and, when there are several, from the lowest id.
=============================================*/
class StockGuard
{
	/* Message for the cashier, or null when there is enough */
	public static function shortage($name, ?int $available, int $wanted): ?string
	{
		if ($available === null) {
			return "No se pudo comprobar el stock. Intente de nuevo.";
		}

		if ($wanted <= $available) {
			return null;
		}

		$name = trim(urldecode((string)$name));

		if ($available <= 0) {
			return "No queda stock de " . $name . ".";
		}

		return "Solo hay " . $available . ($available === 1 ? " unidad" : " unidades") . " de " . $name . ".";
	}

	/* The same for a line that already holds $current units, discounted from $stock */
	public static function shortageOfLine($name, ?int $stock, int $current, int $wanted): ?string
	{
		return $wanted <= $current ? null : self::shortage($name, $stock === null ? null : $stock + $current, $wanted);
	}

	/*=============================================
	Units per product that an order still has to take, sorted by product. A charge that
	was cut short may have completed some lines: those are already discounted
	=============================================*/
	public static function quantities(array $sales): array
	{
		$quantities = array();

		foreach ($sales as $sale) {
			if (($sale->status_sale ?? "") === "Completada") {
				continue;
			}

			$quantities[(int)$sale->id_product_sale] = ($quantities[(int)$sale->id_product_sale] ?? 0) + (int)$sale->qty_sale;
		}

		ksort($quantities);

		return $quantities;
	}

	public static function lock($idProduct)
	{
		return OrderLock::acquireNamed("stock-" . (int)$idProduct, 10.0);
	}

	public static function productName($idProduct): string
	{
		$product = ApiClient::get("products?linkTo=id_product&equalTo=" . (int)$idProduct . "&select=title_product");

		return (int)$product->status === 200 ? (string)$product->results[0]->title_product : "este producto";
	}

	/*=============================================
	Check of a whole order before charging. The locks stay in $locks until the caller
	releases them, once the lines are sold.
	=============================================*/
	public static function shortageOfOrder(array $sales, array &$locks): ?string
	{
		foreach (self::quantities($sales) as $idProduct => $quantity) {
			$lock = self::lock($idProduct);

			if ($lock === null) {
				return "Otra caja está vendiendo uno de estos productos. Intente de nuevo en unos segundos.";
			}

			$locks[] = $lock;
			$available = CreditStock::compute($idProduct, true);

			if ($available === null || $quantity > $available) {
				return self::shortage(self::productName($idProduct), $available, $quantity);
			}
		}

		return null;
	}
}

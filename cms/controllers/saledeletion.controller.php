<?php

require_once __DIR__ . '/orderlock.controller.php';

/**
 * Deletes pending sales under the same per-order lock the payment uses.
 *
 * Without it a cashier could pick pending sales while another request is
 * signing the invoice, and delete them after the payment completed them.
 * The sales are (re)loaded INSIDE the lock, so the decision sees the final
 * state. API access is injected so the decision is unit testable.
 */
class SaleDeletion
{
	const OK = 'ok';
	const BUSY = 'busy';       // the order is being paid right now
	const ERROR = 'error';     // nothing deletable (completed / not found / invalid id)
	const FAILED = 'logout';   // an API DELETE failed (same signal the UI already handles)

	/**
	 * @param mixed         $idOrder     raw order id
	 * @param callable      $loadSales   fn(int $idOrder): ?array  sales rows (id_sale, status_sale), [] if none, null on API failure
	 * @param callable      $deleteSale  fn(int $idSale): bool
	 * @param int[]|null    $onlyIds     restrict to these sale ids (single delete); null = every pending sale of the order
	 */
	public static function run($idOrder, callable $loadSales, callable $deleteSale, ?array $onlyIds = null, ?string $lockDir = null): string
	{
		$id = OrderLock::normalizeId($idOrder);
		if ($id === null) {
			return self::ERROR;
		}

		$lock = OrderLock::acquire($id, 3.0, $lockDir);
		if ($lock === null) {
			return self::BUSY;
		}

		try {
			$sales = $loadSales($id);
			if (!is_array($sales)) {
				return self::ERROR;
			}

			$targets = [];
			foreach ($sales as $sale) {
				if ($onlyIds !== null && !in_array((int)$sale->id_sale, $onlyIds, true)) {
					continue;
				}
				if (($sale->status_sale ?? '') === 'Pendiente') {
					$targets[] = (int)$sale->id_sale;
				} elseif ($onlyIds !== null) {
					return self::ERROR; // an explicitly requested sale is no longer pending
				}
			}

			if ($targets === [] || ($onlyIds !== null && count($targets) !== count($onlyIds))) {
				return self::ERROR;
			}

			foreach ($targets as $idSale) {
				if (!$deleteSale($idSale)) {
					return self::FAILED;
				}
			}

			return self::OK;
		} finally {
			OrderLock::release($lock);
		}
	}
}

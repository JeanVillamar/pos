<?php

/*=============================================
Refund method of a credit note and its effect on the caja close.

Every refund is recorded in the caja as one row of `bills` carrying its method
(method_bill). Only the efectivo rows leave the till, so only they reduce the
expected cash of the close; tarjeta/transferencia rows are listed in the report
but never touch the cash count. Rows written before the column existed (or by
the manual expenses screen) have no method and count as efectivo.
=============================================*/
class CashRefund
{
	const METHODS = array("efectivo", "tarjeta", "transferencia");
	const DEFAULT_METHOD = "efectivo";

	// Concept prefix of the expense rows written for credit notes (see CreditNoteService::billConcept)
	const CONCEPT_PREFIX = "Nota de crédito ";

	/*=============================================
	Validated refund method, or null when the requested one is not allowed.
	An empty request defaults to the invoice's own payment method when that is
	a refundable one, else efectivo.
	=============================================*/
	public static function normalize($requested, $invoiceMethod): ?string
	{
		if ($requested !== null && !is_scalar($requested)) {
			return null;
		}

		$requested = strtolower(trim((string)$requested));

		if ($requested === "") {
			$fallback = is_scalar($invoiceMethod) ? strtolower(trim((string)$invoiceMethod)) : "";

			return in_array($fallback, self::METHODS, true) ? $fallback : self::DEFAULT_METHOD;
		}

		return in_array($requested, self::METHODS, true) ? $requested : null;
	}

	public static function isCash($method): bool
	{
		return self::rowMethod($method) === "efectivo";
	}

	// Method of a bills row: legacy rows without one are efectivo
	private static function rowMethod($method): string
	{
		$method = strtolower(trim((string)$method));

		return $method === "" ? self::DEFAULT_METHOD : $method;
	}

	// Sum of the bills that leave the till (efectivo)
	public static function cashExpenses(array $bills): float
	{
		$total = 0.0;

		foreach ($bills as $bill) {
			if (self::isCash($bill->method_bill ?? "")) {
				$total += (float)($bill->cost_bill ?? 0);
			}
		}

		return round($total, 2);
	}

	public static function expectedCash($start, $cashSales, array $bills): float
	{
		return round((float)$start + (float)$cashSales - self::cashExpenses($bills), 2);
	}

	// Expense ids actually linked to a credit note (credit_notes.id_bill_credit_note)
	public static function linkedBillIds(array $notes): array
	{
		$ids = array();

		foreach ($notes as $note) {
			$id = (int)($note->id_bill_credit_note ?? 0);

			if ($id > 0) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	// Linked expense ids from a credit_notes lookup: 404 means no notes, any other
	// non-200 (including a transport error, status 0) means the links are unknown (null)
	public static function creditBillIdsFrom($status, $results): ?array
	{
		if ((int)$status === 200) {
			return self::linkedBillIds(is_array($results) ? $results : array());
		}

		return (int)$status === 404 ? array() : null;
	}

	// Credit-note refunds of the day by method (every method present, zero when none).
	// Origin comes from the credit-note link, never from the editable expense label.
	public static function refundsByMethod(array $bills, array $creditBillIds): array
	{
		$byMethod = array_fill_keys(self::METHODS, 0.0);
		$linked = array_flip(array_map("intval", $creditBillIds));

		foreach ($bills as $bill) {
			if (!isset($linked[(int)($bill->id_bill ?? 0)])) {
				continue;
			}

			$method = self::rowMethod($bill->method_bill ?? "");

			if (isset($byMethod[$method])) {
				$byMethod[$method] += (float)($bill->cost_bill ?? 0);
			}
		}

		return array_map(fn($total) => round($total, 2), $byMethod);
	}

	// Read-only block for the caja close: refunds by method and which ones moved cash
	public static function reportHtml(array $bills, ?array $creditBillIds): string
	{
		$html = '<div class="small mt-1 text-muted"><strong>Devoluciones (notas de crédito)</strong>';

		if ($creditBillIds === null) {
			// never show zero totals when the credit-note links could not be read
			return $html . '<div>Detalle no disponible: no se pudieron leer las notas de crédito.</div></div>';
		}

		$byMethod = self::refundsByMethod($bills, $creditBillIds);

		foreach ($byMethod as $method => $total) {
			$html .= '<div>' . htmlspecialchars(ucfirst($method), ENT_QUOTES, "UTF-8") . ': $ ' . number_format($total, 2, ".", "")
				. ($method === "efectivo" ? "" : " (no afecta el efectivo)") . '</div>';
		}

		return $html . '</div>';
	}
}

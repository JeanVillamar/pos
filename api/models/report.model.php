<?php

require_once "connection.php";

/*=============================================
Sums of a period for the page Informes (cms/controllers/salesreport.controller.php):
  reports?from=YYYY-MM-DD&to=YYYY-MM-DD&office=<id, 0 = all>[&totals=1]
totals=1 leaves out the rankings, which the previous period does not need.
=============================================*/
class ReportModel
{
	// Rows of each ranking
	const TOP = 8;

	/* null = invalid dates, false = the database failed */
	public static function period($from, $to, $office, bool $onlyTotals = false)
	{
		foreach (array($from, $to) as $date) {
			if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
				return null;
			}
		}

		$office = (int)$office;
		$link = Connection::connect();

		$read = function (string $sql, string $officeColumn) use ($link, $from, $to, $office) {
			$params = array(":from" => $from, ":to" => $to);
			$filter = "";

			if ($office > 0) {
				$filter = " AND " . $officeColumn . " = :office";
				$params[":office"] = $office;
			}

			$stmt = $link->prepare(str_replace("{office}", $filter, $sql));
			$stmt->execute($params);

			return $stmt->fetchAll(PDO::FETCH_OBJ);
		};

		$sold = "FROM sales %s WHERE date_created_sale BETWEEN :from AND :to {office} AND status_sale = 'Completada'";
		$money = "SUM(subtotal_sale) AS ventas, SUM(COALESCE(cost_sale, 0)) AS costo";

		try {
			$report = array(
				"sales" => $read("SELECT date_created_sale AS dia, $money, SUM(qty_sale) AS unidades, SUM(COALESCE(cost_sale, 0) <= 0) AS sin_costo "
					. sprintf($sold, "") . " GROUP BY dia ORDER BY dia", "id_office_sale"),

				"orders" => $read("SELECT LOWER(COALESCE(method_order, '')) AS metodo, COUNT(*) AS ordenes, SUM(total_order) AS total FROM orders
					WHERE date_created_order BETWEEN :from AND :to {office} AND status_order = 'Completada' GROUP BY metodo", "id_office_order"),

				// The cost of a returned unit is the one it was sold with
				"credits" => $read("SELECT date_created_credit_note AS dia, id_product_credit_item AS producto, subtotal_credit_item AS ventas,
						COALESCE(cost_sale * qty_credit_item / NULLIF(qty_sale, 0), 0) AS costo, qty_credit_item AS unidades,
						status_credit_note AS estado, last_error_credit_note AS error
					FROM credit_notes JOIN credit_items ON id_credit_note_credit_item = id_credit_note
					LEFT JOIN sales ON id_sale = id_sale_credit_item
					WHERE date_created_credit_note BETWEEN :from AND :to {office}", "id_office_credit_note"),

				"bills" => (float)$read("SELECT SUM(cost_bill) AS total FROM bills
					WHERE date_created_bill BETWEEN :from AND :to {office}", "id_office_bill")[0]->total,

				// Which of those are refunds of credit notes: the CMS knows which notes count
				"refunds" => $read("SELECT cost_bill AS costo, status_credit_note AS estado, last_error_credit_note AS error
					FROM bills JOIN credit_notes ON id_bill_credit_note = id_bill
					WHERE date_created_bill BETWEEN :from AND :to {office}", "id_office_bill"),

				"purchases" => (float)$read("SELECT SUM(invest_purchase) AS total FROM purchases
					WHERE date_created_purchase BETWEEN :from AND :to {office}", "id_office_purchase")[0]->total,

				"clients" => (int)$read("SELECT COUNT(*) AS total FROM clients
					WHERE date_created_client BETWEEN :from AND :to {office}", "id_office_client")[0]->total
			);

			if ($onlyTotals) {
				return $report;
			}

			// The CMS discounts the returns: each returned product may leave the ranking
			$products = self::TOP + count(array_unique(array_column($report["credits"], "producto")));

			$report["products"] = $read("SELECT id_product AS id, title_product AS nombre, ventas, costo FROM (
					SELECT id_product_sale, $money " . sprintf($sold, "") . " GROUP BY id_product_sale ORDER BY ventas - costo DESC LIMIT " . $products . "
				) s JOIN products ON id_product = id_product_sale", "id_office_sale");

			// Without the final consumer, who is nobody in particular
			$report["buyers"] = $read("SELECT CONCAT_WS(' ', name_client, surname_client) AS nombre, ventas FROM (
					SELECT id_client_sale, $money " . sprintf($sold, "") . "
					AND id_client_sale NOT IN (SELECT id_client FROM clients WHERE dni_client = '9999999999999')
					GROUP BY id_client_sale ORDER BY ventas DESC LIMIT " . self::TOP . "
				) s JOIN clients ON id_client = id_client_sale", "id_office_sale");

			$report["offices"] = $office > 0 ? array() : $read("SELECT title_office AS nombre, ventas, costo FROM (
					SELECT id_office_sale, $money " . sprintf($sold, "") . " GROUP BY id_office_sale
				) s JOIN offices ON id_office = id_office_sale", "id_office_sale");

			return $report;

		} catch (PDOException $e) {
			error_log("ReportModel query failed: " . $e->getMessage());

			return false;
		}
	}
}

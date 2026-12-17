<?php

require_once __DIR__ . '/apiclient.controller.php';
require_once __DIR__ . '/creditnote.controller.php';

/*=============================================
Report of a period for the page Informes: sales and profit without IVA.
  gross profit = sales - cost of what was sold - returned goods (credit notes)
  net profit   = gross profit - expenses (Gastos, without the refunds of credit notes)
period() and build() are pure; load() asks the API.
=============================================*/
class SalesReport
{
	const TOP = 8;

	// Longer periods are shown by month
	const MAX_DAYS = 92;

	// Longest range that can be asked: ten years
	const MAX_RANGE = 3660;

	/*=============================================
	[from, to, previous from, previous to] of a button of the page
	=============================================*/
	public static function period($key, string $today, $from = "", $to = ""): array
	{
		$day = fn ($base, $change = "now") => (new DateTimeImmutable($base))->modify($change)->format("Y-m-d");

		if ($key === "rango" && self::isDate($from) && self::isDate($to) && $from <= $to && self::days($from, $to) <= self::MAX_RANGE) {
			$days = self::days($from, $to);
			return array($from, $to, $day($from, "-$days days"), $day($from, "-1 day"));
		}

		if ($key === "mes") {
			$previous = $day($today, "first day of previous month");
			// The same day of that month, or its last one
			$end = min($day($previous, "+" . ((int)substr($today, 8) - 1) . " days"), $day($previous, "last day of this month"));
			return array(substr($today, 0, 8) . "01", $today, $previous, $end);
		}

		if ($key === "mes_anterior") {
			$first = $day($today, "first day of previous month");
			$before = $day($first, "first day of previous month");
			return array($first, $day($first, "last day of this month"), $before, $day($before, "last day of this month"));
		}

		if ($key === "anio") {
			$year = (int)substr($today, 0, 4);
			$end = substr($today, 5) === "02-29" ? "02-28" : substr($today, 5);
			return array("$year-01-01", $today, ($year - 1) . "-01-01", ($year - 1) . "-" . $end);
		}

		$days = array("hoy" => 1, "7d" => 7)[$key] ?? 30;
		$first = $day($today, "-" . ($days - 1) . " days");

		return array($first, $today, $day($first, "-$days days"), $day($first, "-1 day"));
	}

	private static function isDate($value): bool
	{
		return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $d) && checkdate((int)$d[2], (int)$d[3], (int)$d[1]);
	}

	private static function days(string $from, string $to): int
	{
		return (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days + 1;
	}

	/* Report of $idOffice (0 = every office), or null when the API failed */
	public static function load(array $period, $idOffice): ?array
	{
		$read = function ($from, $to, $extra) use ($idOffice) {
			$response = ApiClient::get("reports?from=" . $from . "&to=" . $to . "&office=" . ApiUrl::int($idOffice) . $extra);
			return (int)($response->status ?? 0) === 200 ? $response->results : null;
		};

		$now = $read($period[0], $period[1], "");
		$before = $read($period[2], $period[3], "&totals=1");

		return $now === null || $before === null ? null : self::build($now, $before, $period[0], $period[1]);
	}

	public static function build(object $now, object $before, string $from, string $to): array
	{
		$current = self::totals($now);
		$previous = self::totals($before);
		$kpis = array();

		foreach ($current as $name => $value) {
			$old = $previous[$name];
			$kpis[$name] = array("valor" => $value, "cambio" => $old > 0 ? round(($value - $old) / $old * 100, 1) : null);
		}

		return array(
			"desde" => $from,
			"hasta" => $to,
			"kpis" => $kpis,
			"tendencia" => self::trend($now, $from, $to),
			"productos" => self::products($now),
			"metodos" => self::methods($now),
			"clientes" => self::ranking($now->buyers ?? array(), false),
			// Comparing one office with itself says nothing
			"sucursales" => count($now->offices ?? array()) > 1 ? self::ranking($now->offices, true) : array(),
			"sin_costo" => (int)array_sum(array_column($now->sales, "sin_costo"))
		);
	}

	/* Credit notes that count: the SRI did not reject them */
	private static function credits(object $data): array
	{
		return self::counted($data->credits);
	}

	private static function counted(array $notes): array
	{
		return array_filter($notes, fn ($note) => !CreditNote::isRejected($note->estado ?? "", $note->error ?? ""));
	}

	private static function totals(object $data): array
	{
		$credits = self::credits($data);
		$sum = fn ($rows, $column) => (float)array_sum(array_column($rows, $column));

		$sales = $sum($data->sales, "ventas") - $sum($credits, "ventas");
		$gross = $sales - ($sum($data->sales, "costo") - $sum($credits, "costo"));
		$orders = (int)$sum($data->orders, "ordenes");

		// A refund is already discounted from the sales, unless its note does not count
		$bills = (float)$data->bills - $sum(self::counted($data->refunds), "costo");

		return array(
			"ventas" => round($sales, 2),
			"bruta" => round($gross, 2),
			"neta" => round($gross - $bills, 2),
			"margen" => $sales > 0 ? round($gross / $sales * 100, 1) : 0.0,
			"ordenes" => $orders,
			"ticket" => $orders > 0 ? round($sales / $orders, 2) : 0.0,
			"gastos" => round($bills, 2),
			"compras" => round((float)$data->purchases, 2),
			"unidades" => (int)($sum($data->sales, "unidades") - $sum($credits, "unidades")),
			"clientes" => (int)$data->clients
		);
	}

	/* Every day of the period (or month, when it is long), also the ones without sales */
	private static function trend(object $data, string $from, string $to): array
	{
		$days = self::days($from, $to);

		if ($days === 1) {
			return array();
		}

		$length = $days > self::MAX_DAYS ? 7 : 10;
		$points = array();
		$day = new DateTimeImmutable($from);

		for ($i = 0; $i < $days; $i++) {
			$points[substr($day->format("Y-m-d"), 0, $length)] = array(0.0, 0.0);
			$day = $day->modify("+1 day");
		}

		foreach (array(array($data->sales, 1), array(self::credits($data), -1)) as list($rows, $sign)) {
			foreach ($rows as $row) {
				$x = substr($row->dia, 0, $length);
				$points[$x][0] += $sign * $row->ventas;
				$points[$x][1] += $sign * ($row->ventas - $row->costo);
			}
		}

		$trend = array();

		foreach ($points as $x => $point) {
			$trend[] = array("x" => $x, "ventas" => round($point[0], 2), "utilidad" => round($point[1], 2));
		}

		return $trend;
	}

	private static function products(object $data): array
	{
		$rows = array();

		foreach ($data->products ?? array() as $product) {
			$rows[$product->id] = clone $product;
		}

		foreach (self::credits($data) as $note) {
			if (isset($rows[$note->producto])) {
				$rows[$note->producto]->ventas -= $note->ventas;
				$rows[$note->producto]->costo -= $note->costo;
			}
		}

		return self::ranking(array_values($rows), true);
	}

	/* Names with their amount, the biggest first: the profit, or the sales */
	private static function ranking(array $rows, bool $profit): array
	{
		$ranking = array();

		foreach ($rows as $row) {
			$ranking[] = array(
				"nombre" => trim(urldecode((string)$row->nombre)),
				"valor" => round($profit ? $row->ventas - $row->costo : $row->ventas, 2),
				"ventas" => round($row->ventas, 2)
			);
		}

		usort($ranking, fn ($a, $b) => $b["valor"] <=> $a["valor"]);

		return array_slice($ranking, 0, self::TOP);
	}

	private static function methods(object $data): array
	{
		$methods = array();

		foreach ($data->orders as $row) {
			$methods[] = array("nombre" => ucfirst(trim((string)$row->metodo)) ?: "Sin registrar", "valor" => round((float)$row->total, 2), "ordenes" => (int)$row->ordenes);
		}

		usort($methods, fn ($a, $b) => $b["valor"] <=> $a["valor"]);

		return $methods;
	}
}

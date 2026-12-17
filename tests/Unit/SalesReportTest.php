<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/salesreport.controller.php';
require_once __DIR__ . '/../../cms/controllers/ordertotals.controller.php';

final class SalesReportTest extends TestCase
{
    public function testPeriodsCompareWithTheSameStretchBefore(): void
    {
        $p = fn(string $key, $from = '', $to = '') => SalesReport::period($key, '2026-03-31', $from, $to);

        $this->assertSame(['2026-03-31', '2026-03-31', '2026-03-30', '2026-03-30'], $p('hoy'));
        $this->assertSame(['2026-03-25', '2026-03-31', '2026-03-18', '2026-03-24'], $p('7d'));
        $this->assertSame(['2026-03-01', '2026-03-31', '2026-02-01', '2026-02-28'], $p('mes'), 'February has no day 31');
        $this->assertSame(['2026-02-01', '2026-02-28', '2026-01-01', '2026-01-31'], $p('mes_anterior'));
        $this->assertSame(['2026-01-01', '2026-03-31', '2025-01-01', '2025-03-31'], $p('anio'));
        $this->assertSame(['2026-02-10', '2026-02-11', '2026-02-08', '2026-02-09'], $p('rango', '2026-02-10', '2026-02-11'));
        $this->assertSame($p('30d'), $p('rango', '2026-02-30', 'x'), 'a wrong range falls back');
        $this->assertSame($p('30d'), $p('rango', '2026-02-11', '2026-02-10'));
        $this->assertSame($p('30d'), $p('rango', '0001-01-01', '9999-12-31'), 'a range without end is not calculated');
        $this->assertSame($p('30d'), $p('nope'));
    }

    private function data(array $changes = []): object
    {
        return json_decode(json_encode($changes + [
            'sales' => [
                ['dia' => '2026-03-01', 'ventas' => 100, 'costo' => 60, 'unidades' => '4', 'sin_costo' => '0'],
                ['dia' => '2026-03-03', 'ventas' => 50, 'costo' => 20, 'unidades' => '1', 'sin_costo' => '1'],
            ],
            'orders' => [
                ['metodo' => 'efectivo', 'ordenes' => 2, 'total' => 115], ['metodo' => 'tarjeta', 'ordenes' => 1, 'total' => 57.5],
            ],
            'credits' => [
                ['dia' => '2026-03-03', 'producto' => 7, 'ventas' => 10, 'costo' => 6, 'unidades' => 1, 'estado' => 'AUTORIZADO', 'error' => null],
                ['dia' => '2026-03-03', 'producto' => 7, 'ventas' => 99, 'costo' => 9, 'unidades' => 1, 'estado' => 'NO AUTORIZADO', 'error' => null],
            ],
            'bills' => 45, 'refunds' => [
                ['costo' => 20, 'estado' => 'AUTORIZADO', 'error' => null],
                ['costo' => 5, 'estado' => 'NO AUTORIZADO', 'error' => null],
            ], 'purchases' => 300, 'clients' => 3,
            'products' => [['id' => 7, 'nombre' => 'Caf%C3%A9', 'ventas' => 100, 'costo' => 60], ['id' => 8, 'nombre' => 'Agua', 'ventas' => 50, 'costo' => 20]],
            'buyers' => [], 'offices' => [['nombre' => 'Matriz', 'ventas' => 150, 'costo' => 80]],
        ]));
    }

    public function testKpisSubtractCostCreditNotesAndExpenses(): void
    {
        $r = SalesReport::build($this->data(), $this->data(['sales' => [], 'orders' => [], 'credits' => [], 'bills' => 0, 'refunds' => []]), '2026-03-01', '2026-03-03');

        $this->assertSame(140.0, $r['kpis']['ventas']['valor']);
        $this->assertSame(66.0, $r['kpis']['bruta']['valor'], '(150 - 80) - (10 - 6)');
        $this->assertSame(41.0, $r['kpis']['neta']['valor'], 'minus 25 of expenses: the refund of a note that counts is not one');
        $this->assertSame(47.1, $r['kpis']['margen']['valor']);
        $this->assertSame(3, $r['kpis']['ordenes']['valor']);
        $this->assertSame(46.67, $r['kpis']['ticket']['valor']);
        $this->assertNull($r['kpis']['ventas']['cambio'], 'nothing to compare with');
        $this->assertSame(1, $r['sin_costo']);
    }

    public function testChangeAgainstThePreviousPeriod(): void
    {
        $before = $this->data(['sales' => [['dia' => '2026-02-01', 'ventas' => 70, 'costo' => 37, 'unidades' => 1, 'sin_costo' => 0]], 'credits' => []]);
        $r = SalesReport::build($this->data(), $before, '2026-03-01', '2026-03-03');

        $this->assertSame(100.0, $r['kpis']['ventas']['cambio']);
        $this->assertSame(100.0, $r['kpis']['bruta']['cambio']);
    }

    public function testTrendFillsTheDaysWithoutSalesAndGroupsLongPeriodsByMonth(): void
    {
        $r = SalesReport::build($this->data(), $this->data(), '2026-03-01', '2026-03-03');
        $this->assertSame(['2026-03-01', '2026-03-02', '2026-03-03'], array_column($r['tendencia'], 'x'));
        $this->assertSame([100.0, 0.0, 40.0], array_column($r['tendencia'], 'ventas'));
        $this->assertSame([40.0, 0.0, 26.0], array_column($r['tendencia'], 'utilidad'));

        $r = SalesReport::build($this->data(), $this->data(), '2026-01-01', '2026-12-31');
        $this->assertCount(12, $r['tendencia']);
        $this->assertSame(['x' => '2026-03', 'ventas' => 140.0, 'utilidad' => 66.0], $r['tendencia'][2]);

        $this->assertSame([], SalesReport::build($this->data(), $this->data(), '2026-03-01', '2026-03-01')['tendencia'], 'one day is not a trend');
    }

    public function testProductsDiscountTheirReturnsAndOneOfficeIsNotCompared(): void
    {
        $r = SalesReport::build($this->data(), $this->data(), '2026-03-01', '2026-03-03');
        $this->assertSame([['nombre' => 'Café', 'valor' => 36.0, 'ventas' => 90.0], ['nombre' => 'Agua', 'valor' => 30.0, 'ventas' => 50.0]], $r['productos']);
        $this->assertSame([], $r['sucursales']);

        $two = $this->data(['offices' => [['nombre' => 'A', 'ventas' => 10, 'costo' => 4], ['nombre' => 'B', 'ventas' => 20, 'costo' => 5]]]);
        $this->assertSame(['B', 'A'], array_column(SalesReport::build($two, $two, '2026-03-01', '2026-03-03')['sucursales'], 'nombre'));
    }

    public function testTheCostOfTheLineIsPlannedWithItsMoney(): void
    {
        $sale = (object)['id_sale' => 1, 'id_product_sale' => 1, 'qty_sale' => 3];
        $product = ['price' => 10, 'discount' => 0, 'tax_product' => 'IVA_0'];

        $this->assertSame([1 => 12.6], pos_plan_order_totals([$sale], [1 => $product + ['cost' => 4.2]])['saleCosts']);

        $sold = (object)['status_sale' => 'Completada', 'cost_sale' => 4];
        $this->assertFalse(OrderTotals::costChanges($sold, 6.0), 'a finished sale keeps its cost');
        $this->assertTrue(OrderTotals::costChanges((object)['status_sale' => 'Completada', 'cost_sale' => null], 6.0));
        $this->assertTrue(OrderTotals::costChanges((object)['status_sale' => 'Pendiente', 'cost_sale' => 4], 6.0));
        $this->assertFalse(OrderTotals::costChanges((object)['status_sale' => 'Pendiente', 'cost_sale' => 6], 6.0));
        $this->assertFalse(OrderTotals::costChanges((object)['status_sale' => 'Pendiente', 'cost_sale' => 4], null));
        $this->assertSame([1 => null], pos_plan_order_totals([$sale], [1 => $product + ['cost' => null]])['saleCosts']);
    }

    /* The API report against the same sums made here */
    public function testApiReportMatchesTheRows(): void
    {
        $cwd = getcwd();
        chdir(__DIR__ . '/../../api');
        require_once 'models/report.model.php';
        try {
            $all = ReportModel::period('2000-01-01', '2100-01-01', 0);
            $db = Connection::connect();
            $row = $db->query("SELECT COALESCE(SUM(subtotal_sale),0) v, COALESCE(SUM(cost_sale),0) c FROM sales WHERE status_sale = 'Completada' AND date_created_sale BETWEEN '2000-01-01' AND '2100-01-01'")->fetch(PDO::FETCH_OBJ);
            $this->assertEqualsWithDelta($row->v, array_sum(array_column($all['sales'], 'ventas')), 0.01);
            $this->assertEqualsWithDelta($row->c, array_sum(array_column($all['sales'], 'costo')), 0.01);
            $this->assertSame([], ReportModel::period('2000-01-01', '2000-01-02', 0)['sales']);
            $this->assertNull(ReportModel::period("2000-01-01' OR 1", '2100-01-01', 0));
            $this->assertSame([], ReportModel::period('2000-01-01', '2100-01-01', 999999)['orders']);
        } finally {
            chdir($cwd);
        }
    }
}

<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/pos.helper.php';
require_once __DIR__ . '/../../cms/controllers/ordertotals.controller.php';

/*=============================================
Server-side money calculator: line subtotals and order totals must be
derived from authoritative data and agree with what the SRI XML builder
computes for the same lines.
=============================================*/
class OrderTotalsTest extends TestCase
{
    private function line($price, $qty, $discount, $tax): array
    {
        return ['price' => $price, 'qty' => $qty, 'discount' => $discount, 'taxRate' => $tax];
    }

    public function testSingleLineWithFifteenPercentTax(): void
    {
        $r = pos_calculate_order([$this->line(120, 1, 0, 15)]);

        $this->assertSame(120.0, $r['lines'][0]['subtotal']);
        $this->assertSame(18.0, $r['lines'][0]['tax']);
        $this->assertSame(120.0, $r['subtotal']);
        $this->assertSame(0.0, $r['discount']);
        $this->assertSame(18.0, $r['tax']);
        $this->assertSame(138.0, $r['total']);
    }

    public function testMixedZeroAndFifteenPercentLines(): void
    {
        $r = pos_calculate_order([
            $this->line(10, 2, 0, 0),
            $this->line(100, 1, 0, 15),
        ]);

        $this->assertSame(120.0, $r['subtotal']);
        $this->assertSame(15.0, $r['tax']);
        $this->assertSame(135.0, $r['total']);
    }

    public function testDiscountIsAppliedToTheLineSubtotalAndReportedSeparately(): void
    {
        $r = pos_calculate_order([$this->line(100, 3, 20, 15)]);

        $this->assertSame(240.0, $r['lines'][0]['subtotal']);
        $this->assertSame(60.0, $r['lines'][0]['discount']);
        $this->assertSame(240.0, $r['subtotal']);
        $this->assertSame(60.0, $r['discount']);
        $this->assertSame(36.0, $r['tax']);
        $this->assertSame(276.0, $r['total']);
    }

    public function testRoundsHalfCentUpPerLine(): void
    {
        // 0.99 at 50% off = 0.495 -> 0.50 ; 3 x 0.335 = 1.005 -> 1.01
        $r = pos_calculate_order([$this->line(0.99, 1, 50, 0), $this->line(0.335, 3, 0, 0)]);

        $this->assertSame(0.5, $r['lines'][0]['subtotal']);
        $this->assertSame(1.01, $r['lines'][1]['subtotal']);
        $this->assertSame(1.51, $r['subtotal']);
        $this->assertSame(1.51, $r['total']);
    }

    public function testTaxIsRoundedPerLineLikeTheXmlBuilderAndThenSummed(): void
    {
        // 0.10 * 15% = 0.015 -> 0.02 per line; three lines = 0.06 (not round(0.045)=0.05)
        $r = pos_calculate_order([
            $this->line(0.10, 1, 0, 15),
            $this->line(0.10, 1, 0, 15),
            $this->line(0.10, 1, 0, 15),
        ]);

        $this->assertSame(0.06, $r['tax']);
        $this->assertSame(0.36, $r['total']);
    }

    public function testEmptyOrderIsZero(): void
    {
        $r = pos_calculate_order([]);

        $this->assertSame(0.0, $r['subtotal']);
        $this->assertSame(0.0, $r['total']);
        $this->assertSame([], $r['lines']);
    }

    public function testNoFloatNoiseInSums(): void
    {
        $lines = [];
        for ($i = 0; $i < 10; $i++) {
            $lines[] = $this->line(0.1, 1, 0, 0);
        }
        $this->assertSame(1.0, pos_calculate_order($lines)['subtotal']);
    }

    public function testTaxRateFromProductTaxLabel(): void
    {
        $this->assertSame(15.0, pos_tax_rate('IVA_15'));
        $this->assertSame(12.0, pos_tax_rate('IVA_12'));
        $this->assertSame(0.0, pos_tax_rate('IVA_0'));
        $this->assertSame(0.0, pos_tax_rate('Exento de IVA'));
        $this->assertSame(0.0, pos_tax_rate('No Objeto de Impuesto'));
        // Unknown label: same fallback as the XML builder (IVA 15)
        $this->assertSame(15.0, pos_tax_rate('whatever'));
    }

    public function testQuantityValidation(): void
    {
        $this->assertSame(1, pos_valid_qty('1'));
        $this->assertSame(25, pos_valid_qty(25));
        $this->assertSame(3, pos_valid_qty('3.0'));
        foreach (['0', '-1', '1.5', 'abc', '', null, '1e3', '100000'] as $bad) {
            $this->assertNull(pos_valid_qty($bad), var_export($bad, true));
        }
    }

    /**
     * The calculator and xml.controller.php must agree on every cent they both produce.
     */
    public function testParityWithXmlBuilderLineCalculations(): void
    {
        $cases = [
            [120, 1, 0, 'IVA_15'],
            [0.99, 1, 50, 'IVA_15'],
            [0.335, 3, 0, 'IVA_15'],
            [100, 3, 20, 'IVA_15'],
            [19.99, 7, 12.5, 'IVA_15'],
            [10, 2, 0, 'IVA_0'],
            [3.33, 3, 0, 'Exento de IVA'],
            [8.5, 4, 0, 'No Objeto de Impuesto'],
        ];

        $xml = new xmlController();
        $m = new ReflectionMethod($xml, 'calcularItemFactura');
        $m->setAccessible(true);

        $sumDiscount = 0.0;
        $lines = [];
        foreach ($cases as [$price, $qty, $disc, $tax]) {
            $lines[] = $this->line($price, $qty, $disc, pos_tax_rate($tax));
        }
        $calc = pos_calculate_order($lines);

        foreach ($cases as $i => [$price, $qty, $disc, $tax]) {
            $subtotal = $calc['lines'][$i]['subtotal'];
            $item = ['subtotal_sale' => $subtotal, 'qty_sale' => $qty];
            $producto = ['tax_product' => $tax, 'discount_product' => $disc];
            $x = $m->invoke($xml, $item, $producto);

            $this->assertSame(
                number_format($x['valorImpuesto'], 2, '.', ''),
                number_format($calc['lines'][$i]['tax'], 2, '.', ''),
                "tax of case $i"
            );
            $this->assertSame(
                number_format($x['descuento'], 2, '.', ''),
                number_format($calc['lines'][$i]['discount'], 2, '.', ''),
                "discount of case $i"
            );
            $sumDiscount += round($x['descuento'], 2);
        }

        $this->assertSame(number_format($sumDiscount, 2, '.', ''), number_format($calc['discount'], 2, '.', ''));
    }

    public function testPlanIgnoresStoredLineMoneyAndUsesProductData(): void
    {
        // Line 7 was tampered to 1.00 for a $120 product; line 8 has a bogus qty-derived subtotal
        $sales = [
            (object)['id_sale' => 7, 'id_product_sale' => 1, 'qty_sale' => 1, 'subtotal_sale' => 1.0],
            (object)['id_sale' => 8, 'id_product_sale' => 2, 'qty_sale' => 2, 'subtotal_sale' => 0.01],
        ];
        $products = [
            1 => ['price' => 120, 'discount' => 0, 'tax_product' => 'IVA_15'],
            2 => ['price' => 10, 'discount' => 50, 'tax_product' => 'IVA_0'],
        ];

        $plan = pos_plan_order_totals($sales, $products);

        $this->assertSame([7 => 120.0, 8 => 10.0], $plan['saleSubtotals']);
        $this->assertSame(130.0, $plan['totals']['subtotal']);
        $this->assertSame(18.0, $plan['totals']['tax']);
        $this->assertSame(148.0, $plan['totals']['total']);
    }

    public function testPlanFailsClosedWhenAProductIsMissingOrQtyInvalid(): void
    {
        $sale = (object)['id_sale' => 1, 'id_product_sale' => 9, 'qty_sale' => 1, 'subtotal_sale' => 5];
        $this->assertNull(pos_plan_order_totals([$sale], []));

        $bad = (object)['id_sale' => 1, 'id_product_sale' => 1, 'qty_sale' => 0, 'subtotal_sale' => 5];
        $this->assertNull(pos_plan_order_totals([$bad], [1 => ['price' => 1, 'discount' => 0, 'tax_product' => 'IVA_0']]));
    }

    public function testPricingUsesTheLatestPurchaseDeterministically(): void
    {
        $url = OrderTotals::pricingUrl('31');

        // newest purchase row first, so results[0] is always the same row
        $this->assertStringContainsString('orderBy=id_purchase', $url);
        $this->assertStringContainsString('orderMode=DESC', $url);
        $this->assertStringContainsString('linkTo=id_product&equalTo=31', $url);
        $this->assertStringContainsString('equalTo=31%27', OrderTotals::pricingUrl("31'"));
    }
}

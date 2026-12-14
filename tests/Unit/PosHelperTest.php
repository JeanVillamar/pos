<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/pos.helper.php';

class PosHelperTest extends TestCase
{
    public function testInvoiceLookupIsConclusiveOnlyForFoundOrConfirmedMissing(): void
    {
        $this->assertTrue(pos_invoice_lookup_is_conclusive(200));
        $this->assertTrue(pos_invoice_lookup_is_conclusive(404));
        $this->assertFalse(pos_invoice_lookup_is_conclusive(0));
        $this->assertFalse(pos_invoice_lookup_is_conclusive(500));
        $this->assertFalse(pos_invoice_lookup_is_conclusive(null));
    }

    public function testDiscountedSubtotalMatchesTheQuantityChangePathContract(): void
    {
        // $100 product with 20% off: one unit and three units
        $this->assertSame(80.0, pos_discounted_subtotal(100, 1, 20));
        $this->assertSame(240.0, pos_discounted_subtotal(100, 3, 20));
        $this->assertSame(100.0, pos_discounted_subtotal('100.00', 1, '0.00'));
    }

    public function testUnitPriceIsTheUndiscountedPriceForAnyQuantity(): void
    {
        $this->assertEqualsWithDelta(100.0, pos_unit_price(80, 1, 20), 0.001);
        $this->assertEqualsWithDelta(100.0, pos_unit_price(240, 3, 20), 0.001);
        $this->assertEqualsWithDelta(50.0, pos_unit_price(100, 2, 0), 0.001);
        $this->assertSame(0.0, pos_unit_price(10, 0, 0));
        $this->assertSame(0.0, pos_unit_price(10, 1, 100));
    }
}

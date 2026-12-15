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

    public function testSaleTaxLabelRebuildsTheProductLabelFromTheSaleSnapshot(): void
    {
        $this->assertSame('IVA_15', pos_sale_tax_label('IVA', 15.0, 'IVA_0'));
        $this->assertSame('IVA_0', pos_sale_tax_label('IVA', 0.0, 'IVA_15'));
        $this->assertSame('Exento de IVA', pos_sale_tax_label('Exento de IVA', 0.0, 'IVA_15'));
        // rows without a snapshot fall back to the product's label
        $this->assertSame('IVA_12', pos_sale_tax_label('', 0.0, 'IVA_12'));
        $this->assertSame('IVA_12', pos_sale_tax_label(null, null, 'IVA_12'));

        // round trip with pos_sale_tax_fields
        foreach (['IVA_15', 'IVA_0', 'IVA_12', 'Exento de IVA', 'No Objeto de Impuesto'] as $label) {
            [$type, $rate] = pos_sale_tax_fields($label);
            $this->assertSame(strtoupper($label), strtoupper(pos_sale_tax_label($type, $rate, 'x')));
        }
    }
}

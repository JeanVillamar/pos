<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/pos.helper.php';

/*=============================================
infoFactura/totalConImpuestos: one group per (codigo, codigoPorcentaje)
=============================================*/
final class TaxGroupsTest extends TestCase
{
    public function testMixedOrderProducesOneGroupPerRate(): void
    {
        $groups = pos_tax_groups([
            ['subtotal' => 10.00, 'tax_product' => 'IVA_15'],
            ['subtotal' => 5.00, 'tax_product' => 'IVA_0'],
            ['subtotal' => 0.10, 'tax_product' => 'IVA_15'],
        ]);

        $this->assertCount(2, $groups);
        $this->assertSame(['codigo' => '2', 'codigoPorcentaje' => '0', 'base' => 5.00, 'valor' => 0.00], $groups[0]);
        $this->assertSame(['codigo' => '2', 'codigoPorcentaje' => '4', 'base' => 10.10, 'valor' => 1.52], $groups[1]);
    }

    public function testValueIsTheSumOfPerLineRoundedTax(): void
    {
        // 0.10 * 15% = 0.015 -> 0.02 per line; three lines = 0.06, not round(0.045)=0.05
        $groups = pos_tax_groups([
            ['subtotal' => 0.10, 'tax_product' => 'IVA_15'],
            ['subtotal' => 0.10, 'tax_product' => 'IVA_15'],
            ['subtotal' => 0.10, 'tax_product' => 'IVA_15'],
        ]);

        $this->assertSame(0.30, $groups[0]['base']);
        $this->assertSame(0.06, $groups[0]['valor']);
    }

    public function testExemptAndNotSubjectAreSeparateGroups(): void
    {
        $groups = pos_tax_groups([
            ['subtotal' => 1.00, 'tax_product' => 'Exento de IVA'],
            ['subtotal' => 2.00, 'tax_product' => 'No Objeto de Impuesto'],
            ['subtotal' => 3.00, 'tax_product' => 'IVA_15'],
        ]);

        $this->assertCount(3, $groups);
        $this->assertSame(['4', '6', '7'], array_column($groups, 'codigoPorcentaje'));
    }

    public function testSingleRateOrderMatchesTheOldSingleEntry(): void
    {
        $groups = pos_tax_groups([
            ['subtotal' => 100.00, 'tax_product' => 'IVA_15'],
            ['subtotal' => 20.00, 'tax_product' => 'iva_15'],
        ]);

        $this->assertSame([['codigo' => '2', 'codigoPorcentaje' => '4', 'base' => 120.00, 'valor' => 18.00]], $groups);
    }

    public function testParityWithOrderCalculator(): void
    {
        $lines = [
            ['price' => 3.33, 'qty' => 3, 'discount' => 10, 'taxRate' => 15.0, 'tax_product' => 'IVA_15'],
            ['price' => 1.99, 'qty' => 7, 'discount' => 0, 'taxRate' => 0.0, 'tax_product' => 'Exento de IVA'],
            ['price' => 0.35, 'qty' => 9, 'discount' => 0, 'taxRate' => 15.0, 'tax_product' => 'IVA_15'],
        ];
        $calc = pos_calculate_order($lines);
        $in = [];
        foreach ($calc['lines'] as $i => $l) {
            $in[] = ['subtotal' => $l['subtotal'], 'tax_product' => $lines[$i]['tax_product']];
        }
        $groups = pos_tax_groups($in);

        $this->assertEqualsWithDelta($calc['subtotal'], array_sum(array_column($groups, 'base')), 0.0001);
        $this->assertEqualsWithDelta($calc['tax'], array_sum(array_column($groups, 'valor')), 0.0001);
    }

    public function testRateForSriCode(): void
    {
        $this->assertSame(0.0, pos_tax_rate_for_code('0'));
        $this->assertSame(15.0, pos_tax_rate_for_code('4'));
        $this->assertSame(0.0, pos_tax_rate_for_code('6'));
        $this->assertSame(0.0, pos_tax_rate_for_code('7'));
    }

    public function testSaleTaxFieldsHandleLabelsWithoutRate(): void
    {
        $this->assertSame(['IVA', 15.0], pos_sale_tax_fields('IVA_15'));
        $this->assertSame(['IVA', 0.0], pos_sale_tax_fields('IVA_0'));
        $this->assertSame(['Exento de IVA', 0.0], pos_sale_tax_fields('Exento de IVA'));
        $this->assertSame(['No Objeto de Impuesto', 0.0], pos_sale_tax_fields('No Objeto de Impuesto'));
    }

    public function testEmptyOrderHasNoGroups(): void
    {
        $this->assertSame([], pos_tax_groups([]));
    }
}

<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/pos.helper.php';
require_once __DIR__ . '/../../cms/controllers/creditnote.controller.php';

/*=============================================
Pure rules of the credit notes: how much of an invoice can still be
credited, and the money of a (partial) credit note, which must round
exactly like the invoice XML.
=============================================*/
final class CreditNoteTest extends TestCase
{
    /** Invoice lines as CreditNote::plan() receives them (stored sale rows + product data). */
    private function invoice(): array
    {
        return [
            10 => ['id_sale' => 10, 'id_product' => 1, 'qty' => 2, 'subtotal' => 240.00, 'discount' => 0.0, 'tax_product' => 'IVA_15'],
            11 => ['id_sale' => 11, 'id_product' => 2, 'qty' => 3, 'subtotal' => 10.00, 'discount' => 0.0, 'tax_product' => 'IVA_0'],
        ];
    }

    public function testCreditableQuantitiesStartAtTheInvoicedQuantities(): void
    {
        $this->assertSame([10 => 2, 11 => 3], CreditNote::creditableQuantities($this->invoice(), []));
    }

    public function testCreditableQuantitiesSubtractEveryPriorCreditNote(): void
    {
        $prior = [
            ['id_sale' => 10, 'qty' => 1, 'subtotal' => 120.00],
            ['id_sale' => 11, 'qty' => 1, 'subtotal' => 3.33],
            ['id_sale' => 11, 'qty' => 1, 'subtotal' => 3.33],
        ];

        $this->assertSame([10 => 1, 11 => 1], CreditNote::creditableQuantities($this->invoice(), $prior));
    }

    public function testPlanAcceptsAPartialCreditAndComputesTheMoney(): void
    {
        $plan = CreditNote::plan($this->invoice(), [], [10 => 1]);

        $this->assertTrue($plan['ok']);
        $this->assertCount(1, $plan['lines']);
        $line = $plan['lines'][0];
        $this->assertSame(10, $line['id_sale']);
        $this->assertSame(1, $line['qty']);
        $this->assertSame(120.00, $line['subtotal']);
        $this->assertSame(18.00, $line['tax']);
        $this->assertSame(120.00, $plan['totals']['subtotal']);
        $this->assertSame(18.00, $plan['totals']['tax']);
        $this->assertSame(138.00, $plan['totals']['total']);
        $this->assertSame([['codigo' => '2', 'codigoPorcentaje' => '4', 'base' => 120.00, 'valor' => 18.00]], $plan['totals']['groups']);
    }

    public function testPlanRejectsMoreThanInvoiced(): void
    {
        $plan = CreditNote::plan($this->invoice(), [], [10 => 3]);

        $this->assertFalse($plan['ok']);
        $this->assertSame('over_credit', $plan['error']);
    }

    public function testPlanRejectsMoreThanWhatIsLeftAfterPriorCreditNotes(): void
    {
        $prior = [['id_sale' => 10, 'qty' => 1, 'subtotal' => 120.00]];

        $this->assertTrue(CreditNote::plan($this->invoice(), $prior, [10 => 1])['ok']);

        $plan = CreditNote::plan($this->invoice(), $prior, [10 => 2]);
        $this->assertFalse($plan['ok']);
        $this->assertSame('over_credit', $plan['error']);
    }

    public function testPlanRejectsAFullyCreditedLine(): void
    {
        $prior = [['id_sale' => 10, 'qty' => 2, 'subtotal' => 240.00]];

        $plan = CreditNote::plan($this->invoice(), $prior, [10 => 1]);

        $this->assertFalse($plan['ok']);
        $this->assertSame('over_credit', $plan['error']);
    }

    public function testPlanRejectsUnknownLinesAndInvalidQuantities(): void
    {
        $this->assertSame('unknown_line', CreditNote::plan($this->invoice(), [], [99 => 1])['error']);
        $this->assertSame('invalid_qty', CreditNote::plan($this->invoice(), [], [10 => 0])['error']);
        $this->assertSame('invalid_qty', CreditNote::plan($this->invoice(), [], [10 => -1])['error']);
        $this->assertSame('invalid_qty', CreditNote::plan($this->invoice(), [], [10 => '1.5'])['error']);
        $this->assertSame('invalid_qty', CreditNote::plan($this->invoice(), [], [10 => 'abc'])['error']);
    }

    public function testPlanRequiresAtLeastOneLine(): void
    {
        $this->assertSame('empty', CreditNote::plan($this->invoice(), [], [])['error']);
    }

    public function testLinesWithoutAQuantityAreIgnored(): void
    {
        $plan = CreditNote::plan($this->invoice(), [], [10 => 0, 11 => 1]);

        $this->assertFalse($plan['ok'], 'qty 0 is an explicit invalid value, not a skipped line');

        $plan = CreditNote::plan($this->invoice(), [], [11 => 1]);
        $this->assertTrue($plan['ok']);
        $this->assertSame([11], array_column($plan['lines'], 'id_sale'));
    }

    public function testFullCreditEqualsTheInvoiceTotalsWithTheSameRounding(): void
    {
        $invoice = $this->invoice();
        $plan = CreditNote::plan($invoice, [], [10 => 2, 11 => 3]);

        $reference = pos_calculate_order([
            ['price' => 120.00, 'qty' => 2, 'discount' => 0, 'taxRate' => 15],
            ['price' => 10.00 / 3, 'qty' => 3, 'discount' => 0, 'taxRate' => 0],
        ]);

        $this->assertTrue($plan['ok']);
        $this->assertSame($reference['subtotal'], $plan['totals']['subtotal']);
        $this->assertSame($reference['tax'], $plan['totals']['tax']);
        $this->assertSame($reference['total'], $plan['totals']['total']);
    }

    public function testSplitCreditNotesNeverCreditMoreThanTheInvoicedSubtotal(): void
    {
        // 3 units for 10.00: 3.33 + 3.33 would leave 3.34 for the last unit
        $invoice = [11 => ['id_sale' => 11, 'id_product' => 2, 'qty' => 3, 'subtotal' => 10.00, 'discount' => 0.0, 'tax_product' => 'IVA_0']];

        $first = CreditNote::plan($invoice, [], [11 => 1]);
        $this->assertSame(3.33, $first['lines'][0]['subtotal']);

        $prior = [['id_sale' => 11, 'qty' => 1, 'subtotal' => 3.33]];
        $second = CreditNote::plan($invoice, $prior, [11 => 1]);
        $this->assertSame(3.33, $second['lines'][0]['subtotal']);

        $prior[] = ['id_sale' => 11, 'qty' => 1, 'subtotal' => 3.33];
        $third = CreditNote::plan($invoice, $prior, [11 => 1]);
        $this->assertSame(3.34, $third['lines'][0]['subtotal'], 'the last unit takes the rounding remainder');
    }

    public function testDiscountedLineKeepsTheInvoiceDiscountSemantics(): void
    {
        // 2 x 100 with 10% discount: line subtotal 180.00
        $invoice = [5 => ['id_sale' => 5, 'id_product' => 3, 'qty' => 2, 'subtotal' => 180.00, 'discount' => 10.0, 'tax_product' => 'IVA_15']];

        $plan = CreditNote::plan($invoice, [], [5 => 1]);

        $this->assertSame(90.00, $plan['lines'][0]['subtotal']);
        $this->assertSame(10.00, $plan['lines'][0]['discount']);
        $this->assertSame(100.00, $plan['lines'][0]['price']);
        $this->assertSame(13.50, $plan['lines'][0]['tax']);
    }

    public function testMixedRatesProduceOneGroupPerRate(): void
    {
        $plan = CreditNote::plan($this->invoice(), [], [10 => 1, 11 => 3]);

        $this->assertSame(['0', '4'], array_column($plan['totals']['groups'], 'codigoPorcentaje'));
        $this->assertSame(10.00, $plan['totals']['groups'][0]['base']);
        $this->assertSame(120.00, $plan['totals']['groups'][1]['base']);
        $this->assertSame(148.00, $plan['totals']['total']);
    }

    public function testOnlyAnAuthorizedInvoiceCanBeCredited(): void
    {
        $this->assertTrue(CreditNote::invoiceCanBeCredited('AUTORIZADO'));
        $this->assertTrue(CreditNote::invoiceCanBeCredited(' autorizado '));

        foreach (['PENDIENTE', 'ERROR', 'DEVUELTA', 'NO AUTORIZADO', 'RECIBIDA', '', null] as $status) {
            $this->assertFalse(CreditNote::invoiceCanBeCredited($status), (string)$status);
        }
    }

    public function testRejectedCreditNotesDoNotCountAsCredited(): void
    {
        $this->assertTrue(CreditNote::isRejected('NO AUTORIZADO', ''));
        $this->assertTrue(CreditNote::isRejected('DEVUELTA', '35 ARCHIVO NO CUMPLE ESTRUCTURA XML'));

        // in flight or authorized: they count against the invoice
        $this->assertFalse(CreditNote::isRejected('AUTORIZADO', ''));
        $this->assertFalse(CreditNote::isRejected('PENDIENTE', ''));
        $this->assertFalse(CreditNote::isRejected('ERROR', 'timeout'));
        $this->assertFalse(CreditNote::isRejected('RECIBIDA', ''));
        // DEVUELTA because the SRI did not answer or already has the key is retried, so still in flight
        $this->assertFalse(CreditNote::isRejected('DEVUELTA', 'SIN_RESPUESTA'));
        $this->assertFalse(CreditNote::isRejected('DEVUELTA', '43 CLAVE ACCESO REGISTRADA'));
    }

    public function testCreditStateOfAnInvoice(): void
    {
        $this->assertSame('', CreditNote::creditState($this->invoice(), []));
        $this->assertSame('PARCIAL', CreditNote::creditState($this->invoice(), [['id_sale' => 10, 'qty' => 1, 'subtotal' => 120.0]]));
        $this->assertSame('TOTAL', CreditNote::creditState($this->invoice(), [
            ['id_sale' => 10, 'qty' => 2, 'subtotal' => 240.0],
            ['id_sale' => 11, 'qty' => 3, 'subtotal' => 10.0],
        ]));
    }

    public function testNumDocModificadoKeepsTheInvoiceFormat(): void
    {
        $this->assertSame('001-001-000000123', CreditNote::numDocModificado('001-001-000000123'));
        $this->assertNull(CreditNote::numDocModificado('123'));
        $this->assertNull(CreditNote::numDocModificado(null));
    }

    public function testMotiveIsRequiredAndBounded(): void
    {
        $this->assertSame('Producto defectuoso', CreditNote::cleanMotive("  Producto   defectuoso \n"));
        $this->assertNull(CreditNote::cleanMotive('   '));
        $this->assertNull(CreditNote::cleanMotive(null));
        $this->assertNull(CreditNote::cleanMotive(str_repeat('x', 301)));
        $this->assertSame(str_repeat('x', 300), CreditNote::cleanMotive(str_repeat('x', 300)));
    }

    public function testOnlySuperadminAndAdminMayIssueCreditNotes(): void
    {
        $mk = fn($rol) => (object)['rol_admin' => $rol, 'token_admin' => 't', 'permissions_admin' => ''];

        $this->assertSame(200, AjaxGuard::decide($mk('superadmin'), CreditNote::POLICY));
        $this->assertSame(200, AjaxGuard::decide($mk('admin'), CreditNote::POLICY));
        $this->assertSame(403, AjaxGuard::decide($mk('editor'), CreditNote::POLICY));
        $this->assertSame(401, AjaxGuard::decide(null, CreditNote::POLICY));
    }

    public function testPlanRejectsTwoRequestKeysThatNormalizeToTheSameSale(): void
    {
        // "10" and "010" are distinct PHP array keys but the same invoice line
        $plan = CreditNote::plan($this->invoice(), [], ['10' => 1, '010' => 1]);

        $this->assertFalse($plan['ok']);
        $this->assertSame('duplicate_line', $plan['error']);

        $this->assertTrue(CreditNote::plan($this->invoice(), [], ['10' => 1])['ok']);
    }

    private function authorized(string $detalles): string
    {
        return '<?xml version="1.0" encoding="utf-8"?><autorizacion><estado>AUTORIZADO</estado><comprobante><![CDATA['
            . '<?xml version="1.0" encoding="UTF-8"?><factura id="comprobante" version="1.1.0"><detalles>'
            . $detalles . '</detalles></factura>]]></comprobante></autorizacion>';
    }

    private function detalle(int $qty, string $unit, string $discount, string $subtotal, string $code): string
    {
        return '<detalle><cantidad>' . $qty . '</cantidad><precioUnitario>' . $unit . '</precioUnitario><descuento>' . $discount
            . '</descuento><precioTotalSinImpuesto>' . $subtotal . '</precioTotalSinImpuesto><impuestos><impuesto><codigo>2</codigo>'
            . '<codigoPorcentaje>' . $code . '</codigoPorcentaje><tarifa>0</tarifa></impuesto></impuestos></detalle>';
    }

    private function sale(int $id, int $product, int $qty, float $subtotal, float $discount): object
    {
        return (object)['id_sale' => $id, 'id_product_sale' => $product, 'qty_sale' => $qty, 'subtotal_sale' => $subtotal, 'discount_sale' => $discount];
    }

    public function testInvoiceLinesComeFromTheAuthorizedXmlNotFromTheProduct(): void
    {
        $xml = $this->authorized(
            $this->detalle(2, '60.000000', '12.00', '108.00', '4') . $this->detalle(1, '10.000000', '0.00', '10.00', '7')
        );
        $sales = [$this->sale(10, 1, 2, 108.00, 10.0), $this->sale(11, 2, 1, 10.00, 0.0)];

        $lines = CreditNote::linesFromAuthorizedXml($xml, $sales);

        $this->assertSame(['id_sale', 'id_product', 'qty', 'subtotal', 'discount', 'tax_product'], array_keys($lines[10]));
        $this->assertSame(10.0, $lines[10]['discount']);
        $this->assertSame(4, (int)pos_iva_entry($lines[10]['tax_product'])['codigoPorcentaje']);
        $this->assertSame('7', pos_iva_entry($lines[11]['tax_product'])['codigoPorcentaje']);
        $this->assertSame(108.00, $lines[10]['subtotal']);
    }

    public function testDiscountFallsBackToTheXmlWhenTheSnapshotDisagrees(): void
    {
        // snapshot says 0% but the authorized XML discounted 12.00 of 120.00 => 10%
        $xml = $this->authorized($this->detalle(2, '60.000000', '12.00', '108.00', '4'));
        $lines = CreditNote::linesFromAuthorizedXml($xml, [$this->sale(10, 1, 2, 108.00, 0.0)]);

        $this->assertSame(10.0, $lines[10]['discount']);
    }

    public function testMismatchBetweenXmlAndSalesFailsClosed(): void
    {
        $xml = $this->authorized($this->detalle(2, '60.000000', '0.00', '120.00', '4'));

        $this->assertNull(CreditNote::linesFromAuthorizedXml($xml, [$this->sale(10, 1, 3, 120.00, 0.0)]));
        $this->assertNull(CreditNote::linesFromAuthorizedXml($xml, [$this->sale(10, 1, 2, 120.00, 0.0), $this->sale(11, 1, 1, 5.0, 0.0)]));
        $this->assertNull(CreditNote::linesFromAuthorizedXml('not xml', [$this->sale(10, 1, 2, 120.00, 0.0)]));
        $this->assertNull(CreditNote::linesFromAuthorizedXml(
            $this->authorized($this->detalle(2, '60.000000', '0.00', '120.00', '99')),
            [$this->sale(10, 1, 2, 120.00, 0.0)]
        ));
    }
}

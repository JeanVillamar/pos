<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/creditstock.controller.php';
require_once __DIR__ . '/../../cms/controllers/creditnoteservice.controller.php';

/*=============================================
Stock and cash effects of a credit note (pure parts).
=============================================*/
final class CreditNoteEffectsTest extends TestCase
{
    public function testStockFormulaAddsCreditedGoodsBack(): void
    {
        $this->assertSame(10, CreditStock::stock(20, 12, 2));
        $this->assertSame(8, CreditStock::stock(20, 12, 0));
    }

    public function testRejectedCreditNotesDoNotReturnStock(): void
    {
        $rows = [
            ['qty' => 2, 'status' => 'AUTORIZADO', 'last_error' => ''],
            ['qty' => 1, 'status' => 'PENDIENTE', 'last_error' => ''],
            ['qty' => 4, 'status' => 'NO AUTORIZADO', 'last_error' => ''],
            ['qty' => 8, 'status' => 'DEVUELTA', 'last_error' => '35 ARCHIVO NO CUMPLE ESTRUCTURA XML'],
            ['qty' => 16, 'status' => 'DEVUELTA', 'last_error' => 'SIN_RESPUESTA'],
        ];

        // 2 + 1 + 16: the two rejected notes are reversed
        $this->assertSame(19, CreditStock::countedQuantity($rows));
        $this->assertSame(0, CreditStock::countedQuantity([]));
    }

    public function testOnlyCashSalesAreRefundedFromTheCaja(): void
    {
        $this->assertTrue(CreditNoteService::refundsCash('efectivo'));
        $this->assertTrue(CreditNoteService::refundsCash(' Efectivo '));
        $this->assertFalse(CreditNoteService::refundsCash('tarjeta'));
        $this->assertFalse(CreditNoteService::refundsCash('transferencia'));
        $this->assertFalse(CreditNoteService::refundsCash(null));
    }

    public function testBillConceptNamesBothDocuments(): void
    {
        $this->assertSame(
            'Nota de crédito 001-001-000000007 (factura 001-001-000000123)',
            CreditNoteService::billConcept('001-001-000000007', '001-001-000000123')
        );
    }
}

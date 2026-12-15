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

    public function testAggregateDistinguishesEmptyFromFailedReads(): void
    {
        $ok = (object)['status' => 200, 'results' => [(object)['q' => '3'], (object)['q' => 4]]];
        $empty = (object)['status' => 404, 'results' => 'Not Found'];

        $this->assertSame(7, CreditStock::aggregate($ok, 'q'));
        $this->assertSame(0, CreditStock::aggregate($empty, 'q'));
        // a failed request is not "zero rows": it must not become authoritative stock
        $this->assertNull(CreditStock::aggregate((object)['status' => 0, 'results' => 'Curl error'], 'q'));
        $this->assertNull(CreditStock::aggregate((object)['status' => 500, 'results' => 'x'], 'q'));
    }

    public function testCombineRefusesIncompleteHistory(): void
    {
        $this->assertSame(7, CreditStock::combine(10, 5, 2));
        $this->assertSame(5, CreditStock::combine(10, 5, 0));
        $this->assertNull(CreditStock::combine(null, 5, 2));
        $this->assertNull(CreditStock::combine(10, null, 2));
        $this->assertNull(CreditStock::combine(10, 5, null));
    }

    public function testPendingEffectsAreFinishedAccordingToTheNoteStatus(): void
    {
        // a rejected note gives its stock and cash back, any other one just refreshes the stock
        $this->assertSame('reverse', CreditNoteService::pendingEffectsAction((object)['status_credit_note' => 'NO AUTORIZADO', 'last_error_credit_note' => '']));
        $this->assertSame('reverse', CreditNoteService::pendingEffectsAction((object)['status_credit_note' => 'DEVUELTA', 'last_error_credit_note' => '35 ARCHIVO NO CUMPLE ESTRUCTURA XML']));
        $this->assertSame('refresh', CreditNoteService::pendingEffectsAction((object)['status_credit_note' => 'AUTORIZADO', 'last_error_credit_note' => '']));
        $this->assertSame('refresh', CreditNoteService::pendingEffectsAction((object)['status_credit_note' => 'PENDIENTE', 'last_error_credit_note' => null]));
    }

    public function testIncompleteCreationIsMarkedAsRejectedSoItNeverCounts(): void
    {
        $fields = CreditNoteService::incompleteCreationFields();

        $this->assertTrue(CreditNote::isRejected($fields['status_credit_note'], $fields['last_error_credit_note']));
    }
}

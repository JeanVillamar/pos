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


    public function testAnIncompleteCreationLeavesAPendingReversalInTheSameWrite(): void
    {
        $fields = CreditNoteService::incompleteCreationFields();

        $this->assertSame(1, $fields['effects_pending_credit_note']);
    }

    public function testANoteStillBeingCreatedCountsButIsNotRejected(): void
    {
        // it reserves its quantities under the order lock, but is not a document the SRI knows
        $this->assertFalse(CreditNote::isRejected(CreditNoteService::CREATING_STATUS, ''));
    }

    public function testOnlyOldCreatingNotesAreAbandoned(): void
    {
        $now = strtotime('2026-12-15 12:00:00 UTC');
        $note = fn($status, $queued) => (object)['status_credit_note' => $status, 'queued_at_credit_note' => $queued];

        $this->assertTrue(CreditNoteService::isStaleCreation($note('CREANDO', '2026-12-15 11:30:00'), $now));
        $this->assertFalse(CreditNoteService::isStaleCreation($note('CREANDO', '2026-12-15 11:59:00'), $now));
        $this->assertFalse(CreditNoteService::isStaleCreation($note('PENDIENTE', '2026-12-15 08:00:00'), $now));
        // an unreadable timestamp is never treated as abandoned
        $this->assertFalse(CreditNoteService::isStaleCreation($note('CREANDO', null), $now));
    }

    public function testRefreshNeverClearsAPendingReversalAddedMeanwhile(): void
    {
        // the stock-only pass may clear the flag only while the note is not rejected any more
        $this->assertTrue(CreditNoteService::mayClearAfterRefresh((object)['status_credit_note' => 'PENDIENTE', 'last_error_credit_note' => '']));
        $this->assertFalse(CreditNoteService::mayClearAfterRefresh((object)['status_credit_note' => 'NO AUTORIZADO', 'last_error_credit_note' => '']));
        $this->assertFalse(CreditNoteService::mayClearAfterRefresh(null));
    }

    public function testOrphanExpenseIsDiscoverableByItsConcept(): void
    {
        // the expense row is written before the link to the note: reversal and the stale
        // sweep find it again through the concept, which names both documents
        $path = CreditNoteService::billLookupPath('001-001-000000007', '001-001-000000123', 3);

        $this->assertStringStartsWith('bills?linkTo=concept_bill,id_office_bill&equalTo=', $path);
        $this->assertStringContainsString(rawurlencode('Nota de crédito 001-001-000000007 (factura 001-001-000000123)') . ',3', $path);
        $this->assertStringContainsString('select=id_bill', $path);
    }

    public function testFailedCashReversalKeepsTheNoteRejectedAndPending(): void
    {
        $fields = CreditNoteService::incompleteCreationFields();

        $this->assertSame('NO AUTORIZADO', $fields['status_credit_note']);
        $this->assertSame(1, $fields['effects_pending_credit_note']);
        $this->assertSame('reverse', CreditNoteService::pendingEffectsAction((object)[
            'status_credit_note' => $fields['status_credit_note'],
            'last_error_credit_note' => $fields['last_error_credit_note'],
        ]));
    }

    public function testRejectedAfterRefreshIsNotClearedAndPublishedNoteIsRecognised(): void
    {
        $this->assertTrue(CreditNoteService::isPublished((object)['status_credit_note' => 'PENDIENTE']));
        $this->assertTrue(CreditNoteService::isPublished((object)['status_credit_note' => 'AUTORIZADO']));
        $this->assertFalse(CreditNoteService::isPublished((object)['status_credit_note' => 'CREANDO']));
        $this->assertFalse(CreditNoteService::isPublished(null));
    }

    public function testClearingThePendingFlagRunsOnlyUnderTheSamePerKeyLockAsTheWorker(): void
    {
        $dir = sys_get_temp_dir() . '/cnlock_' . bin2hex(random_bytes(4));
        mkdir($dir);
        $key = str_repeat('1', 49);

        // free: the callback runs and its result is returned
        $this->assertSame('ran', CreditNoteService::withKeyLock($key, fn() => 'ran', $dir));

        // held by a worker (facturaProcesar locks "<key>.lock" in the same directory): skipped
        $worker = fopen($dir . '/' . $key . '.lock', 'c');
        $this->assertTrue(flock($worker, LOCK_EX | LOCK_NB));
        $called = false;
        $this->assertNull(CreditNoteService::withKeyLock($key, function () use (&$called) { $called = true; return 'ran'; }, $dir));
        $this->assertFalse($called);
        flock($worker, LOCK_UN);
        fclose($worker);

        // released again once the worker is done
        $this->assertSame('ran', CreditNoteService::withKeyLock($key, fn() => 'ran', $dir));

        array_map('unlink', glob($dir . '/*'));
        rmdir($dir);
    }
}

<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/cashrefund.controller.php';
require_once __DIR__ . '/../../cms/controllers/creditstock.controller.php';
require_once __DIR__ . '/../../cms/controllers/creditnoteservice.controller.php';

/*=============================================
Refund method of a credit note and its effect on the caja close.
=============================================*/
final class CashRefundTest extends TestCase
{
    private function bill(float $cost, ?string $method, string $concept = 'Gasto', int $id = 0): object
    {
        $row = ['id_bill' => $id, 'cost_bill' => $cost, 'concept_bill' => $concept];
        if ($method !== null) {
            $row['method_bill'] = $method;
        }

        return (object)$row;
    }

    public function testMethodIsValidatedAgainstAnAllowlist(): void
    {
        $this->assertSame('efectivo', CashRefund::normalize('efectivo', null));
        $this->assertSame('tarjeta', CashRefund::normalize(' Tarjeta ', 'efectivo'));
        $this->assertSame('transferencia', CashRefund::normalize('TRANSFERENCIA', null));
        $this->assertNull(CashRefund::normalize('cheque', 'efectivo'));
        $this->assertNull(CashRefund::normalize("efectivo'; DROP", null));
        $this->assertNull(CashRefund::normalize(['efectivo'], null));
    }

    public function testMissingMethodDefaultsToTheInvoicePaymentThenToEfectivo(): void
    {
        $this->assertSame('tarjeta', CashRefund::normalize('', 'tarjeta'));
        $this->assertSame('transferencia', CashRefund::normalize(null, 'Transferencia'));
        $this->assertSame('efectivo', CashRefund::normalize('', null));
        $this->assertSame('efectivo', CashRefund::normalize('', 'cortesia'));
    }

    public function testOnlyEfectivoRefundsReduceTheExpectedCash(): void
    {
        $bills = [
            $this->bill(10, 'efectivo'),
            $this->bill(20, null),                       // legacy row without method: efectivo
            $this->bill(50, 'tarjeta', 'Nota de crédito 001-001-000000001 (factura 001-001-000000009)'),
            $this->bill(70, 'transferencia', 'Nota de crédito 001-001-000000002 (factura 001-001-000000010)'),
            $this->bill(5.5, 'efectivo', 'Nota de crédito 001-001-000000003 (factura 001-001-000000011)'),
        ];

        $this->assertSame(35.5, CashRefund::cashExpenses($bills));
        // expected cash = start + cash sales - cash expenses
        $this->assertSame(100 + 300 - 35.5, CashRefund::expectedCash(100, 300, $bills));
    }

    public function testNonCashRefundsLeaveTheExpectedCashUntouched(): void
    {
        $card = [$this->bill(40, 'tarjeta', 'Nota de crédito 001-001-000000001 (factura 001-001-000000009)')];

        $this->assertSame(0.0, CashRefund::cashExpenses($card));
        $this->assertSame(250.0, CashRefund::expectedCash(50, 200, $card));
    }

    public function testRefundsAreListedByMethodFromLinkedCreditNoteExpensesOnly(): void
    {
        $bills = [
            $this->bill(10, 'efectivo', 'Compra de bolsas', 1),
            $this->bill(50, 'tarjeta', 'Nota de crédito 001-001-000000001 (factura 001-001-000000009)', 2),
            $this->bill(70, 'transferencia', 'Nota de crédito 001-001-000000002 (factura 001-001-000000010)', 3),
            $this->bill(5.5, 'efectivo', 'Nota de crédito 001-001-000000003 (factura 001-001-000000011)', 4),
            $this->bill(4.5, null, 'Nota de crédito 001-001-000000004 (factura 001-001-000000012)', 5),
            // a manual expense that only copies the label is not a refund
            $this->bill(99, 'efectivo', 'Nota de crédito 001-001-000000099 (factura 001-001-000000099)', 6),
        ];

        $this->assertSame(
            ['efectivo' => 10.0, 'tarjeta' => 50.0, 'transferencia' => 70.0],
            CashRefund::refundsByMethod($bills, [2, 3, 4, 5])
        );
        $this->assertSame(['efectivo' => 0.0, 'tarjeta' => 0.0, 'transferencia' => 0.0], CashRefund::refundsByMethod($bills, []));
        $this->assertSame(['efectivo' => 0.0, 'tarjeta' => 0.0, 'transferencia' => 0.0], CashRefund::refundsByMethod([], [1]));
    }

    public function testLinkedRefundIdsComeFromTheCreditNotes(): void
    {
        $notes = [
            (object) ['id_bill_credit_note' => 7],
            (object) ['id_bill_credit_note' => 0],
            (object) ['id_bill_credit_note' => '9'],
            (object) [],
        ];

        $this->assertSame([7, 9], CashRefund::linkedBillIds($notes));
    }

    public function testFailedCreditNoteLookupIsNotReportedAsZeroRefunds(): void
    {
        // 200 with rows: their links; 404: genuinely no credit notes; anything else: unknown
        $this->assertSame([3], CashRefund::creditBillIdsFrom(200, [(object) ['id_bill_credit_note' => 3]]));
        $this->assertSame([], CashRefund::creditBillIdsFrom(404, null));
        $this->assertNull(CashRefund::creditBillIdsFrom(500, null));
        $this->assertNull(CashRefund::creditBillIdsFrom(0, null));

        $html = CashRefund::reportHtml([$this->bill(50, 'tarjeta', 'Nota de crédito X', 11)], null);
        $this->assertStringContainsString('no disponible', $html);
        $this->assertStringNotContainsString('$ 0.00', $html);
    }

    public function testCashFloatingPointSumsAreRoundedToCents(): void
    {
        $bills = [$this->bill(0.1, 'efectivo'), $this->bill(0.2, 'efectivo')];

        $this->assertSame(0.3, CashRefund::cashExpenses($bills));
    }

    public function testTheExpenseRowCarriesTheMethodForEveryMethod(): void
    {
        foreach (['efectivo', 'tarjeta', 'transferencia'] as $method) {
            $fields = CreditNoteService::billFields($method, '001-001-000000007', '001-001-000000123', 12.34, 5, 3);

            $this->assertSame($method, $fields['method_bill']);
            $this->assertSame(12.34, $fields['cost_bill']);
            $this->assertSame(3, $fields['id_office_bill']);
            $this->assertSame(CreditNoteService::billConcept('001-001-000000007', '001-001-000000123'), $fields['concept_bill']);
        }
    }

    public function testReversalFindsTheExpenseWhateverItsMethod(): void
    {
        // the orphan lookup is by concept and office only: a card or transfer row is
        // discovered and deleted exactly like a cash one
        $path = CreditNoteService::billLookupPath('001-001-000000007', '001-001-000000123', 3);

        $this->assertStringNotContainsString('method_bill', $path);
    }

    public function testEveryRefundRequiresAnOpenCaja(): void
    {
        foreach (['efectivo', 'tarjeta', 'transferencia'] as $method) {
            $this->assertTrue(CreditNoteService::requiresOpenCaja($method));
        }
    }

    public function testCajaReportListsEveryMethodAndFlagsTheNonCashOnes(): void
    {
        $html = CashRefund::reportHtml([
            $this->bill(50, 'tarjeta', 'Nota de crédito 001-001-000000001 (factura 001-001-000000009)', 11),
        ], [11]);

        $this->assertStringContainsString('Devoluciones (notas de crédito)', $html);
        $this->assertStringContainsString('Tarjeta: $ 50.00 (no afecta el efectivo)', $html);
        $this->assertStringContainsString('Transferencia: $ 0.00', $html);
        $this->assertStringContainsString('Efectivo: $ 0.00</div>', $html);
    }
}

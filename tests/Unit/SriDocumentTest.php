<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/sridocument.controller.php';

/*=============================================
Invoices (codDoc 01) and credit notes (codDoc 04) share the SRI pipeline;
the document type comes from the access key (positions 9-10).
=============================================*/
final class SriDocumentTest extends TestCase
{
    private function key(string $tipo, string $secuencial = '000000007'): string
    {
        // ddmmyyyy tipo ruc(13) ambiente estab pto secuencial codigo(8) emision dv
        return '15122026' . $tipo . '0951656735001' . '1' . '001' . '002' . $secuencial . '12345678' . '1' . '3';
    }

    public function testTypeComesFromTheAccessKey(): void
    {
        $this->assertSame('01', SriDocument::typeOfKey($this->key('01')));
        $this->assertSame('04', SriDocument::typeOfKey($this->key('04')));
        $this->assertNull(SriDocument::typeOfKey($this->key('05')));
        $this->assertNull(SriDocument::typeOfKey('123'));
        $this->assertNull(SriDocument::typeOfKey(null));
    }

    public function testInvoiceFilenamesKeepTheirHistoricalNames(): void
    {
        $this->assertSame('001002000000007.xml', SriDocument::unsignedFilename('01', '001', '002', '000000007'));
        $this->assertSame('firmado_001002000000007.xml', SriDocument::signedFilename($this->key('01')));
    }

    public function testCreditNoteFilenamesAreNotTheInvoiceOnes(): void
    {
        $this->assertSame('04-001002000000007.xml', SriDocument::unsignedFilename('04', '001', '002', '000000007'));
        $this->assertSame('firmado_04-001002000000007.xml', SriDocument::signedFilename($this->key('04')));
        $this->assertNotSame(SriDocument::signedFilename($this->key('01')), SriDocument::signedFilename($this->key('04')));
    }

    public function testSignedFilenameOfAnUnknownKeyIsNull(): void
    {
        $this->assertNull(SriDocument::signedFilename('nope'));
        $this->assertNull(SriDocument::signedFilename($this->key('05')));
    }

    public function testTablesAndSuffixes(): void
    {
        $this->assertSame('invoices', SriDocument::meta('01')['table']);
        $this->assertSame('invoice', SriDocument::meta('01')['suffix']);
        $this->assertSame('credit_notes', SriDocument::meta('04')['table']);
        $this->assertSame('credit_note', SriDocument::meta('04')['suffix']);
        $this->assertSame('access_key_credit_note', SriDocument::column('access_key_invoice', '04'));
        $this->assertSame('status_invoice', SriDocument::column('status_invoice', '01'));
        $this->assertSame('id_credit_note', SriDocument::meta('04')['id']);
    }

    public function testRowsAreNormalizedToTheInvoiceColumnNames(): void
    {
        $row = ['id_credit_note' => 3, 'status_credit_note' => 'ERROR', 'attempts_credit_note' => 2, 'queued_at_credit_note' => '2026-12-15 10:00:00', 'last_error_credit_note' => 'x', 'id_order_credit_note' => 9, 'access_key_credit_note' => 'K'];

        $n = SriDocument::normalizeRow($row, '04');

        $this->assertSame(3, $n['id_invoice']);
        $this->assertSame('ERROR', $n['status_invoice']);
        $this->assertSame(2, $n['attempts_invoice']);
        $this->assertSame('x', $n['last_error_invoice']);
        $this->assertSame(9, $n['id_order_invoce']);
        $this->assertSame('K', $n['access_key_invoice']);
        $this->assertSame('04', $n['doc_type']);
    }

    public function testFieldsAreTranslatedToTheTableOfTheDocument(): void
    {
        $this->assertSame(
            ['status_credit_note' => 'AUTORIZADO', 'attempts_credit_note' => 2],
            SriDocument::translateFields(['status_invoice' => 'AUTORIZADO', 'attempts_invoice' => 2], '04')
        );
        $this->assertSame(
            ['status_invoice' => 'AUTORIZADO'],
            SriDocument::translateFields(['status_invoice' => 'AUTORIZADO'], '01')
        );
    }

    public function testDocumentNumberIsEstabPtoSecuencialOfTheKey(): void
    {
        $this->assertSame('001-002-000000007', SriDocument::documentNumber($this->key('01')));
        $this->assertSame('001-002-000000009', SriDocument::documentNumber($this->key('04', '000000009')));
        $this->assertNull(SriDocument::documentNumber('nope'));
    }

    public function testOrderColumnOfTheInvoicesTableIsMappedToo(): void
    {
        $this->assertSame('id_order_credit_note', SriDocument::column('id_order_invoce', '04'));
        $this->assertSame('id_order_invoce', SriDocument::column('id_order_invoce', '01'));
    }

    public function testCreditNoteRowsFlowThroughTheRetryPolicy(): void
    {
        $now = strtotime('2026-12-15 12:00:00 UTC');
        $settings = InvoiceRetry::settings([]);
        $row = fn(array $o) => SriDocument::normalizeRow($o + [
            'id_credit_note' => 5, 'id_order_credit_note' => 9, 'access_key_credit_note' => $this->key('04'),
            'status_credit_note' => 'PENDIENTE', 'attempts_credit_note' => 0, 'last_attempt_credit_note' => null,
            'last_error_credit_note' => '', 'queued_at_credit_note' => '2026-12-15 11:50:00',
        ], '04');

        $this->assertSame('due', InvoiceRetry::decide($row([]), $now, $settings));
        $this->assertSame('final', InvoiceRetry::decide($row(['status_credit_note' => 'AUTORIZADO']), $now, $settings));
        $this->assertSame('permanent', InvoiceRetry::decide($row(['status_credit_note' => 'DEVUELTA', 'last_error_credit_note' => '35 ARCHIVO NO CUMPLE ESTRUCTURA XML']), $now, $settings));
        $this->assertSame('authorize', InvoiceRetry::mode($row(['status_credit_note' => 'RECIBIDA'])));
        $this->assertSame('firmado_04-001002000000007.xml', InvoiceRetry::signedXmlFilename($row([])['access_key_invoice']));
    }


    public function testRejectionFieldsRecordPendingReversalForCreditNotesOnly(): void
    {
        $fields = ['status_invoice' => 'NO AUTORIZADO', 'last_error_invoice' => 'x'];

        // same UPDATE as the terminal status: the reversal can never be lost between two writes
        $this->assertSame(
            $fields + ['effects_pending_invoice' => 1],
            SriDocument::rejectionFields($this->key('04'), $fields)
        );
        // invoices have no local effects to undo (and no such column)
        $this->assertSame($fields, SriDocument::rejectionFields($this->key('01'), $fields));
        $this->assertSame('effects_pending_credit_note', SriDocument::column('effects_pending_invoice', '04'));
    }
}

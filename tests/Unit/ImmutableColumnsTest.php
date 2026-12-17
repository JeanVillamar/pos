<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../api/models/immutablecolumns.php';

/* The office of a document decides which business account emails it: it is written once */
final class ImmutableColumnsTest extends TestCase
{
    public function testTheOfficeOfADocumentCannotBeUpdated(): void
    {
        $this->assertTrue(ImmutableColumns::touched('invoices', ['status_invoice', 'id_office_invoice']));
        $this->assertTrue(ImmutableColumns::touched('credit_notes', ['id_office_credit_note']));

        // MySQL accepts any case in names
        $this->assertTrue(ImmutableColumns::touched('Invoices', ['ID_Office_Invoice']));
    }

    public function testTheOtherColumnsStayEditable(): void
    {
        $this->assertFalse(ImmutableColumns::touched('invoices', ['status_invoice', 'last_error_invoice']));
        $this->assertFalse(ImmutableColumns::touched('credit_notes', ['id_bill_credit_note']));
        $this->assertFalse(ImmutableColumns::touched('orders', ['id_office_order']));
    }
}

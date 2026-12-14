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
}

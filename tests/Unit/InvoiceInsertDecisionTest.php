<?php

use PHPUnit\Framework\TestCase;

final class InvoiceInsertDecisionTest extends TestCase
{
    public function testConfirmedInsertHasStatus200AndAnId(): void
    {
        $ok = (object)["status" => 200, "results" => (object)["lastId" => "42", "comment" => "x"]];
        $this->assertTrue(SecuencialReuse::invoiceInsertConfirmed($ok));
    }

    public function testFailuresAreNotConfirmed(): void
    {
        $this->assertFalse(SecuencialReuse::invoiceInsertConfirmed(null));
        $this->assertFalse(SecuencialReuse::invoiceInsertConfirmed((object)["status" => 400, "results" => "err"]));
        $this->assertFalse(SecuencialReuse::invoiceInsertConfirmed((object)["status" => 500]));
        $this->assertFalse(SecuencialReuse::invoiceInsertConfirmed((object)["status" => 200, "results" => (object)["lastId" => "0"]]));
        $this->assertFalse(SecuencialReuse::invoiceInsertConfirmed((object)["status" => 200, "results" => "x"]));
    }
}

<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/checkoutguard.controller.php';

/*=============================================
Checkout must charge what the cashier saw: the client and the total shown in the
browser are only compared (never trusted) against the stored/recomputed ones.
=============================================*/
class CheckoutGuardTest extends TestCase
{
    public function testMatchingClientAndTotalPass(): void
    {
        $this->assertNull(CheckoutGuard::mismatch('7', '138.00', 7, 138.0));
    }

    public function testDifferentClientIsRejected(): void
    {
        $this->assertStringContainsString('cliente', (string)CheckoutGuard::mismatch('9', '138.00', 7, 138.0));
    }

    public function testChangedTotalIsRejected(): void
    {
        $this->assertStringContainsString('total', (string)CheckoutGuard::mismatch('7', '120.00', 7, 138.0));
    }

    public function testSubCentDifferenceIsTolerated(): void
    {
        $this->assertNull(CheckoutGuard::mismatch('7', '137.999', 7, 138.0));
    }

    public function testRealPriceChangeBeyondRoundingDriftIsRejected(): void
    {
        $this->assertNull(CheckoutGuard::mismatch('7', '137.99', 7, 138.0));
        $this->assertNotNull(CheckoutGuard::mismatch('7', '137.97', 7, 138.0));
        $this->assertNotNull(CheckoutGuard::mismatch('7', '137.90', 7, 138.0));
    }

    public function testMissingBrowserValuesAreRejected(): void
    {
        // an old/tampered client that omits them cannot skip the check
        $this->assertNotNull(CheckoutGuard::mismatch(null, '138', 7, 138.0));
        $this->assertNotNull(CheckoutGuard::mismatch('7', null, 7, 138.0));
        $this->assertNotNull(CheckoutGuard::mismatch('7', 'abc', 7, 138.0));
    }

    public function testOnlyPendingOrdersCanBeEdited(): void
    {
        $this->assertTrue(CheckoutGuard::isEditable('Pendiente'));
        $this->assertFalse(CheckoutGuard::isEditable('Completada'));
        $this->assertFalse(CheckoutGuard::isEditable(null));
    }

    public function testInvoiceOverFiftyNeedsTheBuyer(): void
    {
        $this->assertNull(CheckoutGuard::buyerRequired('07', 50.00));
        $this->assertNotNull(CheckoutGuard::buyerRequired('07', 50.01));
        $this->assertNull(CheckoutGuard::buyerRequired('05', 5000));
    }
}

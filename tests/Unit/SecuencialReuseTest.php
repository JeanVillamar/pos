<?php

use PHPUnit\Framework\TestCase;

final class SecuencialReuseTest extends TestCase
{
    public function testFormatBuildsSeriesAndPaddedNumber(): void
    {
        $this->assertSame('001-002-000000123', SecuencialReuse::format('1', '2', 123));
    }

    public function testNoStoredSequentialReservesNew(): void
    {
        $this->assertNull(SecuencialReuse::reusable(null, [], '001', '002'));
        $this->assertNull(SecuencialReuse::reusable('', [], '001', '002'));
    }

    public function testStoredSequentialWithoutInvoicesIsReused(): void
    {
        $this->assertSame('000000123', SecuencialReuse::reusable('001-002-000000123', [], '001', '002'));
    }

    public function testOnlyReturnedInvoicesAllowReuse(): void
    {
        $this->assertSame('000000123', SecuencialReuse::reusable('001-002-000000123', ['DEVUELTA', 'DEVUELTA'], '001', '002'));
    }

    /**
     * @dataProvider unsafeStatuses
     */
    public function testAnyOtherStatusForcesNewSequential(string $status): void
    {
        $this->assertNull(SecuencialReuse::reusable('001-002-000000123', ['DEVUELTA', $status], '001', '002'));
    }

    public static function unsafeStatuses(): array
    {
        return [['AUTORIZADO'], ['PENDIENTE'], ['EN PROCESO'], ['RECIBIDA'], ['NO AUTORIZADO'], ['ERROR'], [''], ['whatever']];
    }

    public function testDifferentSeriesIsNotReused(): void
    {
        $this->assertNull(SecuencialReuse::reusable('001-002-000000123', [], '002', '002'));
        $this->assertNull(SecuencialReuse::reusable('001-002-000000123', [], '001', '003'));
    }

    public function testMalformedStoredValueReservesNew(): void
    {
        $this->assertNull(SecuencialReuse::reusable('123', [], '001', '002'));
        $this->assertNull(SecuencialReuse::reusable('001-002-12', [], '001', '002'));
    }
}

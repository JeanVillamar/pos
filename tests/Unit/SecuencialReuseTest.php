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


    public function testNoAnswerDevueltaIsNotReusableButContentRejectionIs(): void
    {
        // SIN_RESPUESTA / key already registered: the SRI may hold that number
        $this->assertSame('DEVUELTA_EN_CURSO', SecuencialReuse::statusForReuse('DEVUELTA', 'SIN_RESPUESTA'));
        $this->assertSame('DEVUELTA_EN_CURSO', SecuencialReuse::statusForReuse('DEVUELTA', "43 CLAVE ACCESO REGISTRADA"));
        $this->assertSame('DEVUELTA', SecuencialReuse::statusForReuse('DEVUELTA', '35 ARCHIVO NO CUMPLE ESTRUCTURA XML'));
        $this->assertSame('PENDIENTE', SecuencialReuse::statusForReuse('PENDIENTE', ''));

        $this->assertNull(SecuencialReuse::reusable('001-002-000000123', [SecuencialReuse::statusForReuse('DEVUELTA', 'SIN_RESPUESTA')], '001', '002'));
        $this->assertSame('000000123', SecuencialReuse::reusable('001-002-000000123', [SecuencialReuse::statusForReuse('DEVUELTA', '39 FIRMA INVALIDA')], '001', '002'));
    }

    /* A general admin has no establishment in the session: it is always the one of the issuing office */
    public function testTheEstablishmentComesFromTheIssuingOffice(): void
    {
        $this->assertSame(2, SecuencialReuse::establishment((object)["id_office" => 7, "id_local_office" => "2"]));

        foreach ([null, (object)[], (object)["id_local_office" => null], (object)["id_local_office" => "0"], (object)["id_local_office" => "1000"]] as $office) {
            $this->assertNull(SecuencialReuse::establishment($office));
        }
    }
}

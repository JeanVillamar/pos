<?php

use PHPUnit\Framework\TestCase;

/*=============================================
invoices.authorization_date_invoice debe guardar la fecha que
devuelve el SRI, en hora local de Ecuador, no la hora UTC en que
MySQL actualizó la fila.
=============================================*/
class FechaAutorizacionTest extends TestCase
{
    public function testConvierteFechaIsoConZonaAHoraLocalDeEcuador(): void
    {
        $this->assertSame('2026-12-14 15:28:45', SriController::fechaAutorizacionLocal('2026-12-14T15:28:45-05:00'));
    }

    public function testFechaEnUtcSeConvierteAEcuador(): void
    {
        $this->assertSame('2026-12-14 15:28:45', SriController::fechaAutorizacionLocal('2026-12-14T20:28:45Z'));
    }

    public function testFechaVaciaOInvalidaDevuelveNull(): void
    {
        $this->assertNull(SriController::fechaAutorizacionLocal(null));
        $this->assertNull(SriController::fechaAutorizacionLocal('no-es-fecha'));
    }
}

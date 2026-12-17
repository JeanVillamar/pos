<?php

use PHPUnit\Framework\TestCase;

/*=============================================
procesarCliente() decide qué comprador se envía al SRI.
Regla del SRI (error 69): si tipoIdentificacionComprador es 07
(consumidor final), la identificación debe ser 9999999999999.
Los clientes creados desde el POS no tienen dni_type_client,
así que el tipo se debe deducir del número.
=============================================*/
class ProcesarClienteTest extends TestCase
{
    private function procesar(array $cliente): array
    {
        $method = new ReflectionMethod('xmlController', 'procesarCliente');
        $method->setAccessible(true);
        return $method->invoke(new xmlController(), ['results' => [$cliente]]);
    }

    private function cliente(string $dni, $tipo = null): array
    {
        return [
            'name_client' => 'Prueba',
            'surname_client' => 'Retomar',
            'dni_client' => $dni,
            'dni_type_client' => $tipo,
            'email_client' => 'prueba@example.com',
        ];
    }

    public function testSinTipoConDiezDigitosSeEnviaComoCedula(): void
    {
        $r = $this->procesar($this->cliente('1710034065'));

        $this->assertSame('05', $r['tipoIdentificacion']);
        $this->assertSame('1710034065', $r['identificacion']);
        $this->assertSame('Prueba Retomar', $r['razonSocial']);
    }

    public function testSinTipoConTreceDigitosSeEnviaComoRuc(): void
    {
        $r = $this->procesar($this->cliente('1710034065001'));

        $this->assertSame('04', $r['tipoIdentificacion']);
        $this->assertSame('1710034065001', $r['identificacion']);
    }

    public function testSinTipoYNumeroNoReconocibleEsConsumidorFinalConNuevesTrece(): void
    {
        $r = $this->procesar($this->cliente('12345678'));

        $this->assertSame('07', $r['tipoIdentificacion']);
        $this->assertSame('9999999999999', $r['identificacion']);
    }

    public function testTipoConsumidorFinalExplicitoSiempreUsaNuevesTrece(): void
    {
        $r = $this->procesar($this->cliente('1710034065', 'Venta a consumidor final'));

        $this->assertSame('07', $r['tipoIdentificacion']);
        $this->assertSame('9999999999999', $r['identificacion']);
    }

    public function testTipoExplicitoPasaporteSeRespeta(): void
    {
        $r = $this->procesar($this->cliente('AB12345', 'Pasaporte'));

        $this->assertSame('06', $r['tipoIdentificacion']);
        $this->assertSame('AB12345', $r['identificacion']);
    }

    public function testSentinelConsumidorFinalSinTipoNoSeInfiereComoRuc(): void
    {
        $r = $this->procesar($this->cliente('9999999999999'));

        $this->assertSame('07', $r['tipoIdentificacion']);
        $this->assertSame('9999999999999', $r['identificacion']);
    }

    public function testPasaporteConservaAlfanumericosYQuitaSeparadores(): void
    {
        $r = $this->procesar($this->cliente('ab-123 45', 'Pasaporte'));

        $this->assertSame('ab12345', $r['identificacion']);
    }

    public function testCedulaSigueLimpiandoNoNumericos(): void
    {
        $r = $this->procesar($this->cliente('171-003406-5', 'Cédula'));

        $this->assertSame('05', $r['tipoIdentificacion']);
        $this->assertSame('1710034065', $r['identificacion']);
    }

    public function testSinClienteEsConsumidorFinal(): void
    {
        $method = new ReflectionMethod('xmlController', 'procesarCliente');
        $method->setAccessible(true);
        $r = $method->invoke(new xmlController(), null);

        $this->assertSame('07', $r['tipoIdentificacion']);
        $this->assertSame('9999999999999', $r['identificacion']);
    }

    /* The form offered the second name, unknown to the map: the buyer became a final consumer */
    public function testForeignIdentificationKeepsTheBuyer(): void
    {
        $method = new ReflectionMethod(xmlController::class, 'procesarCliente');

        foreach (['IDENTIFICACION DEL EXTERIOR', 'IDENTIFICACION EXTERIOR'] as $type) {
            $client = ['results' => [['dni_client' => 'AB-12345', 'dni_type_client' => $type, 'name_client' => 'Ana', 'surname_client' => 'Paz']]];
            $result = $method->invoke(new xmlController(), $client);

            $this->assertSame(['Ana Paz', 'AB12345', '08'], [$result['razonSocial'], $result['identificacion'], $result['tipoIdentificacion']]);
        }
    }
}

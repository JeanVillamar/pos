<?php

use PHPUnit\Framework\TestCase;

/*=============================================
La clave del .p12 se cifra con app_key. Un app_key débil o el
valor de ejemplo del repo dejaría la clave de la firma descifrable
por cualquiera que lea el código.
=============================================*/
class SecretControllerTest extends TestCase
{
    private $original;

    protected function setUp(): void
    {
        $this->original = getenv('POS_APP_KEY');
    }

    protected function tearDown(): void
    {
        if ($this->original === false) {
            putenv('POS_APP_KEY');
        } else {
            putenv('POS_APP_KEY=' . $this->original);
        }
    }

    public function testRechazaElValorDeEjemploDelRepo(): void
    {
        putenv('POS_APP_KEY=CAMBIAR_POR_UN_VALOR_ALEATORIO_LARGO');

        $this->expectException(Exception::class);
        SecretController::encrypt('clave-de-prueba');
    }

    public function testRechazaUnaClaveCorta(): void
    {
        putenv('POS_APP_KEY=corta-123');

        $this->expectException(Exception::class);
        SecretController::encrypt('clave-de-prueba');
    }

    public function testCifraYDescifraConUnaClaveFuerte(): void
    {
        putenv('POS_APP_KEY=' . str_repeat('a1B2c3D4', 5));

        $cifrado = SecretController::encrypt('clave-de-prueba');

        $this->assertTrue(SecretController::isEncrypted($cifrado));
        $this->assertStringNotContainsString('clave-de-prueba', $cifrado);
        $this->assertSame('clave-de-prueba', SecretController::decrypt($cifrado));
    }
}

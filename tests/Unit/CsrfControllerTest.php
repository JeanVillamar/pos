<?php

use PHPUnit\Framework\TestCase;

class CsrfControllerTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testTokenGeneraUnoNuevoLaPrimeraVez()
    {
        $this->assertArrayNotHasKey('csrf_token', $_SESSION);

        $token = CsrfController::token();

        $this->assertNotEmpty($token);
        $this->assertSame(64, strlen($token)); // bin2hex(random_bytes(32))
        $this->assertSame($token, $_SESSION['csrf_token']);
    }

    public function testTokenReutilizaElMismoValorDentroDeLaSesion()
    {
        $primero = CsrfController::token();
        $segundo = CsrfController::token();

        $this->assertSame($primero, $segundo);
    }

    public function testValidateAceptaElTokenCorrecto()
    {
        $token = CsrfController::token();

        $this->assertTrue(CsrfController::validate($token));
    }

    public function testValidateRechazaTokenIncorrecto()
    {
        CsrfController::token();

        $this->assertFalse(CsrfController::validate('token-falso'));
    }

    public function testValidateRechazaCuandoNoHaySesionIniciada()
    {
        $this->assertFalse(CsrfController::validate('cualquier-cosa'));
    }

    public function testValidateRechazaValoresNoString()
    {
        CsrfController::token();

        $this->assertFalse(CsrfController::validate(null));
        $this->assertFalse(CsrfController::validate(['array']));
    }

    public function testFieldDevuelveInputHiddenConElToken()
    {
        $html = CsrfController::field();

        $this->assertStringContainsString('type="hidden"', $html);
        $this->assertStringContainsString('name="csrf_token"', $html);
        $this->assertStringContainsString($_SESSION['csrf_token'], $html);
    }

    public function testAPagePostWithTheSessionTokenKeepsItsData(): void
    {
        $_POST = ['title_page' => 'Ventas', 'csrf_token' => CsrfController::token()];

        $this->assertTrue(CsrfController::guardPageRequest('POST'));
        $this->assertSame('Ventas', $_POST['title_page']);
    }

    /**
     * @dataProvider rejectedTokens
     */
    public function testAPagePostWithoutTheSessionTokenLosesItsData($token): void
    {
        CsrfController::token();
        $_POST = ['title_page' => 'Ventas', 'csrf_token' => $token];
        $_FILES = ['file' => ['name' => 'x']];
        $_REQUEST = $_POST;

        $this->assertFalse(CsrfController::guardPageRequest('POST'));
        $this->assertSame([], $_POST);
        $this->assertSame([], $_FILES);
        $this->assertSame([], $_REQUEST);
    }

    public static function rejectedTokens(): array
    {
        return ['missing' => [null], 'empty' => [''], 'wrong' => ['otro'], 'array' => [['x']]];
    }

    public function testAPagePostWithoutASessionTokenIsRejected(): void
    {
        $_SESSION = [];
        $_POST = ['csrf_token' => ''];

        $this->assertFalse(CsrfController::guardPageRequest('POST'));
    }

    public function testNavigationNeedsNoToken(): void
    {
        $_POST = [];

        $this->assertTrue(CsrfController::guardPageRequest('GET'));
        $this->assertTrue(CsrfController::guardPageRequest('HEAD'));
    }
}

<?php

use PHPUnit\Framework\TestCase;

final class HttpGuardTest extends TestCase
{
    public static function deniedPaths(): array
    {
        return [
            ['/xml/PDF/123.pdf'],
            ['/xml/logs/123.log'],
            ['/XML/autorizados/a.xml'],
            ['/certificados/firma.p12'],
            ['/config/facturacion.config.php'],
            ['/workers/procesar_factura.php'],
            ['/lib/MITyCLibAPI-1.1.7.jar'],
            ['/xsd/factura_V1.1.0.xsd'],
            ['/mail/composer.json'],
            ['/extensions/composer.json'],
            ['/GeneratePDFfromXML/index.php'],
            ['/controllers/secret.controller.php'],
            ['/php_error_log'],
            ['/ajax/php_error_log'],
            ['/firmado_log.txt'],
            ['/sri.jar'],
            ['/composer.json'],
            ['/vendor/autoload.php'],
            ['/.htaccess'],
            ['/.env'],
            ['/views/../xml/PDF/a.pdf'],
            ['/%78ml/PDF/a.pdf'],
            ['//xml/PDF/a.pdf'],
        ];
    }

    public static function allowedPaths(): array
    {
        return [
            ['/'],
            ['/pos'],
            ['/facturacion'],
            ['/reports?id_order=MTYw'],
            ['/views/assets/css/style.css'],
            ['/views/assets/files/6760a08e6d34e6.png'],
            ['/ajax/pos.ajax.php'],
            ['/ajax/files.ajax.php'],
            ['/index.php'],
        ];
    }

    /** @dataProvider deniedPaths */
    public function testSensitivePathsAreDenied(string $uri): void
    {
        $this->assertTrue(HttpGuard::denied($uri), $uri);
    }

    /** @dataProvider allowedPaths */
    public function testApplicationPathsAreAllowed(string $uri): void
    {
        $this->assertFalse(HttpGuard::denied($uri), $uri);
    }

    public static function invoicePdfUris(): array
    {
        $key = str_repeat('1', 49);
        return [
            ["/xml/PDF/$key.pdf", $key],
            ["/xml/PDF/$key.pdf?download=1", $key],
            ["/xml/pdf/$key.pdf", null],
            ["//xml/PDF/$key.pdf", null],
            ["/xml/PDF/" . str_repeat('1', 48) . ".pdf", null],
            ["/xml/PDF/" . str_repeat('1', 50) . ".pdf", null],
            ["/xml/PDF/../logs/$key.pdf", null],
            ["/xml/PDF/%2e%2e/$key.pdf", null],
            ["/xml/PDF/$key.pdf/extra", null],
            ["/xml/PDF/{$key}.pdf%00.log", null],
            ["/xml/PDF/" . str_repeat('a', 49) . ".pdf", null],
            ["/xml/autorizados/$key.xml", null],
            ["/", null],
        ];
    }

    /** @dataProvider invoicePdfUris */
    public function testInvoicePdfKeyIsStrict(string $uri, ?string $expected): void
    {
        $this->assertSame($expected, HttpGuard::invoicePdfKey($uri), $uri);
    }

    public function testInvoicePdfPermissionDecision(): void
    {
        $mk = fn($rol, $perm = '') => (object)['rol_admin' => $rol, 'token_admin' => 't', 'permissions_admin' => $perm];

        $this->assertSame(401, HttpGuard::invoicePdfDecision(null));
        $this->assertSame(200, HttpGuard::invoicePdfDecision($mk('superadmin')));
        $this->assertSame(200, HttpGuard::invoicePdfDecision($mk('admin')));
        $this->assertSame(200, HttpGuard::invoicePdfDecision($mk('editor', json_encode(['facturacion' => 'on']))));
        $this->assertSame(200, HttpGuard::invoicePdfDecision($mk('editor', urlencode(json_encode(['pos' => 'on'])))));
        $this->assertSame(403, HttpGuard::invoicePdfDecision($mk('editor', json_encode(['facturacion' => 'off']))));
        $this->assertSame(403, HttpGuard::invoicePdfDecision($mk('editor', '')));
    }

    public function testCreditNotePdfsAreLimitedToSuperadminAndAdmin(): void
    {
        $mk = fn($rol, $perm = '') => (object)['rol_admin' => $rol, 'token_admin' => 't', 'permissions_admin' => $perm];
        $nc = '15122026' . '04' . '0951656735001' . '1' . '001001' . '000000001' . '12345678' . '1' . '3';
        $inv = '15122026' . '01' . '0951656735001' . '1' . '001001' . '000000001' . '12345678' . '1' . '3';

        $this->assertSame(401, HttpGuard::documentPdfDecision(null, $nc));
        $this->assertSame(200, HttpGuard::documentPdfDecision($mk('superadmin'), $nc));
        $this->assertSame(200, HttpGuard::documentPdfDecision($mk('admin'), $nc));
        $this->assertSame(403, HttpGuard::documentPdfDecision($mk('editor', json_encode(['facturacion' => 'on'])), $nc));
        // invoices keep their rule: an editor with the facturacion page may download them
        $this->assertSame(200, HttpGuard::documentPdfDecision($mk('editor', json_encode(['facturacion' => 'on'])), $inv));
    }


    public function testCreditNotePdfIsLimitedToTheOfficeOfTheNote(): void
    {
        $admin = (object)['rol_admin' => 'admin', 'id_office_admin' => 3];

        $this->assertTrue(HttpGuard::officeMatches($admin, 3));
        $this->assertTrue(HttpGuard::officeMatches($admin, '3'));
        $this->assertFalse(HttpGuard::officeMatches($admin, 1));
        $this->assertFalse(HttpGuard::officeMatches($admin, null));
        $this->assertFalse(HttpGuard::officeMatches((object)['id_office_admin' => 0], 0));
        $this->assertFalse(HttpGuard::officeMatches(null, 3));
    }
}

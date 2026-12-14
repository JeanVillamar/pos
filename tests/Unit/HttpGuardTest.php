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
}

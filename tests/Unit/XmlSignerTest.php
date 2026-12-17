<?php

use PHPUnit\Framework\TestCase;

/*
 * tests/fixtures/firma holds made-up certificates (password "clave-prueba") and a document
 * signed with the Java signer the SRI accepted for years. RSA signatures are deterministic:
 * with the same identifiers and time, XmlSigner must produce exactly the same document.
 */
final class XmlSignerTest extends TestCase
{
    private const DIR = __DIR__ . '/../fixtures/firma/';
    private const PASSWORD = 'clave-prueba';

    private static function credentials(string $name): array
    {
        return XmlSigner::readP12(base64_decode(file_get_contents(self::DIR . $name . '.p12.b64')), self::PASSWORD);
    }

    private static function canonical(string $xml): string
    {
        $doc = new DOMDocument();
        $doc->loadXML($xml);

        return $doc->C14N();
    }

    public function testItSignsExactlyLikeTheJavaSigner(): void
    {
        $expected = file_get_contents(self::DIR . 'firmado-por-jar.xml');
        preg_match('/<ds:Signature .*?Id="Signature(\d+)"/', $expected, $signature);
        preg_match('/Signature-SignedInfo(\d+)/', $expected, $signedInfo);
        preg_match('/SignedPropertiesID(\d+)/', $expected, $propertiesReference);
        preg_match('/-SignedProperties(\d+)/', $expected, $properties);
        preg_match('/"Certificate(\d+)/', $expected, $certificate);
        preg_match('/Reference-ID-(\d+)/', $expected, $reference);
        preg_match('/SignatureValue(\d+)/', $expected, $value);
        preg_match('/-Object(\d+)/', $expected, $object);
        preg_match('/SigningTime>([^<]+)/', $expected, $time);

        $signed = XmlSigner::sign(file_get_contents(self::DIR . 'comprobante.xml'), self::credentials('modern'), $time[1], [
            'signature' => $signature[1], 'signedInfo' => $signedInfo[1], 'propertiesReference' => $propertiesReference[1],
            'properties' => $properties[1], 'certificate' => $certificate[1], 'reference' => $reference[1],
            'value' => $value[1], 'object' => $object[1],
        ]);

        $this->assertSame(self::canonical($expected), self::canonical($signed));
    }

    /* The certificates sold in Ecuador still use RC2, which openssl_pkcs12_read() refuses */
    public function testItReadsACertificateWithTheOldEncryption(): void
    {
        $this->assertSame(self::credentials('modern')['cert'], self::credentials('legacy')['cert']);
    }

    public function testItChoosesTheSigningKeyWhenTheFileHasTwo(): void
    {
        $this->assertSame(self::credentials('modern')['cert'], self::credentials('two')['cert']);
    }

    public function testAWrongPasswordIsRefused(): void
    {
        foreach (['modern', 'legacy'] as $name) {
            try {
                XmlSigner::readP12(base64_decode(file_get_contents(self::DIR . $name . '.p12.b64')), 'otra');
                $this->fail("$name was read with a wrong password");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('clave', $e->getMessage());
                $this->assertStringNotContainsString('otra', $e->getMessage());
            }
        }
    }

    public function testAnExpiredCertificateIsRefused(): void
    {
        $credentials = self::credentials('modern');
        XmlSigner::assertCurrent($credentials, time());

        $this->expectExceptionMessage('venció');
        XmlSigner::assertCurrent($credentials, strtotime('2090-01-01'));
    }

    public function testTheDocumentMustBeUnsignedAndHaveItsIdentifier(): void
    {
        $refused = 0;
        foreach (['<factura/>', 'no es xml', file_get_contents(self::DIR . 'firmado-por-jar.xml')] as $xml) {
            try {
                XmlSigner::sign($xml, self::credentials('modern'), '2026-12-16T10:00:00-05:00');
            } catch (RuntimeException $e) {
                $refused++;
            }
        }

        $this->assertSame(3, $refused);
    }

    private static function certificate($key, int $days): string
    {
        $csr = openssl_csr_new(['commonName' => 'Prueba'], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($csr, null, $key, $days, ['digest_alg' => 'sha256']), $pem);

        return $pem;
    }

    public function testARenewedCertificateIsUsedEvenIfTheOldOneComesFirst(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $old = self::certificate($key, 0); // expires at once
        sleep(2);
        $new = self::certificate($key, 30);
        openssl_pkcs12_export($old, $p12, $key, 'clave', ['extracerts' => [$new]]);

        $this->assertSame($new, XmlSigner::readP12($p12, 'clave')['cert']);
    }

    public function testACertificateThatHasNotStartedDoesNotReplaceTheCurrentOne(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $current = self::certificate($key, 1);
        sleep(2);
        $next = self::certificate($key, 30);
        $choose = new ReflectionMethod(XmlSigner::class, 'choose');
        $start = openssl_x509_parse($current)['validFrom_time_t'];

        $this->assertSame($current, $choose->invoke(null, [$current, $next], [$pem], $start)['cert']);
        $this->assertSame($next, $choose->invoke(null, [$current, $next], [$pem], time())['cert']);
    }

    public function testIssuerNamesInUniversalStringAreRead(): void
    {
        $text = new ReflectionMethod(XmlSigner::class, 'text');

        $this->assertSame('Ñandú', $text->invoke(null, ['tag' => 0x1C, 'body' => mb_convert_encoding('Ñandú', 'UTF-32BE', 'UTF-8')]));
    }
}

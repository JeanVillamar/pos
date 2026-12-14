<?php

use PHPUnit\Framework\TestCase;

final class UploadValidatorTest extends TestCase
{
    private array $tmp = [];

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
    }

    private function file(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $bytes);
        $this->tmp[] = $path;
        return $path;
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    public function testRealPngIsAccepted(): void
    {
        $this->assertNull(UploadValidator::check($this->file($this->png()), 'png'));
    }

    public function testSvgIsRejectedEvenWhenItIsAValidSvg(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $this->assertNotNull(UploadValidator::check($this->file($svg), 'svg'));
    }

    public function testHtmlRenamedAsPngIsRejected(): void
    {
        $this->assertNotNull(UploadValidator::check($this->file('<html><script>alert(1)</script></html>'), 'png'));
    }

    public function testPhpRenamedAsJpgIsRejected(): void
    {
        $this->assertNotNull(UploadValidator::check($this->file("<?php system(\$_GET['c']); ?>"), 'jpg'));
    }

    public function testUnknownExtensionIsRejected(): void
    {
        $this->assertNotNull(UploadValidator::check($this->file($this->png()), 'php'));
    }

    public function testRealPdfIsAccepted(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
        $this->assertNull(UploadValidator::check($this->file($pdf), 'pdf'));
    }

    public function testTextRenamedAsPdfIsRejected(): void
    {
        $this->assertNotNull(UploadValidator::check($this->file('just text'), 'pdf'));
    }

    public function testP12BinaryIsAccepted(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'test'], $key), null, $key, 1);
        openssl_pkcs12_export($cert, $p12, $key, 'x');
        $this->assertNull(UploadValidator::check($this->file($p12), 'p12'));
    }

    public function testTextRenamedAsP12IsRejected(): void
    {
        $this->assertNotNull(UploadValidator::check($this->file("<?php echo 1; ?>"), 'p12'));
    }
}

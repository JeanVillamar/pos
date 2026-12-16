<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/*=============================================
Each subproject must ship a composer.lock that pins
its dependencies at or above the first release that
fixes their published security advisories.
=============================================*/
class DependencyVersionsTest extends TestCase
{
    public static function minimumVersions(): array
    {
        return [
            // CVE-2021-46743 (algorithm confusion) and weak HMAC keys
            'php-jwt' => ['api', 'firebase/php-jwt', '7.0.0'],
            // SVG and font-face file disclosure, oversized image DoS
            'dompdf' => ['cms/extensions', 'dompdf/dompdf', '3.1.6'],
            // Header and address injection, STARTTLS buffer, attachment names
            'phpmailer (invoices)' => ['cms/mail', 'phpmailer/phpmailer', '7.4.0'],
            'phpmailer (accounts)' => ['cms/extensions', 'phpmailer/phpmailer', '7.4.0'],
        ];
    }

    #[DataProvider('minimumVersions')]
    public function testTheLockedVersionIncludesTheSecurityFixes(string $project, string $package, string $minimum): void
    {
        $file = __DIR__ . "/../../$project/composer.lock";
        $this->assertFileExists($file);

        $lock = json_decode(file_get_contents($file), true);
        $versions = array_column($lock['packages'], 'version', 'name');

        $this->assertArrayHasKey($package, $versions);
        $this->assertTrue(
            version_compare(ltrim($versions[$package], 'v'), $minimum, '>='),
            "$package {$versions[$package]} is older than $minimum"
        );
    }
}

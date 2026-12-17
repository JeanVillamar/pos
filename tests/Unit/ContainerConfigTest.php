<?php

use PHPUnit\Framework\TestCase;

/* cms/config/facturacion.config.php of the image: everything of a client comes from its environment */
final class ContainerConfigTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $root = __DIR__ . '/../..';
        $this->dir = sys_get_temp_dir() . '/pos-config-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        copy("$root/docker/facturacion.config.php", "$this->dir/facturacion.config.php");
        copy("$root/cms/config/facturacion.config.example.php", "$this->dir/facturacion.config.example.php");
    }

    protected function tearDown(): void
    {
        putenv('POS_SRI_AMBIENTE');
        array_map('unlink', glob("$this->dir/*"));
        rmdir($this->dir);
    }

    private function config(?string $ambiente): array
    {
        putenv($ambiente === null ? 'POS_SRI_AMBIENTE' : "POS_SRI_AMBIENTE=$ambiente");

        return require "$this->dir/facturacion.config.php";
    }

    public function testTheSriEnvironmentIsTestingUnlessProductionIsAsked(): void
    {
        $this->assertSame('2', $this->config('2')['ambiente']);

        foreach ([null, '', '1', '3', 'produccion'] as $value) {
            $this->assertSame('1', $this->config($value)['ambiente']);
        }
    }

    public function testNoSampleSecretReachesAClient(): void
    {
        $config = $this->config(null);

        $this->assertArrayNotHasKey('app_key', $config);
        $this->assertArrayNotHasKey('smtp', $config);
        $this->assertStringNotContainsString('CAMBIAR', json_encode($config));
        $this->assertArrayHasKey('2', $config['sri']);
        $this->assertSame('/usr/local/bin/php', $config['php_cli']);
    }
}

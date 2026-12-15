<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/phpcli.controller.php';

/*=============================================
The background workers must run under a CLI php, never under php-fpm/cgi.
=============================================*/
final class PhpCliTest extends TestCase
{
    public function testConfiguredBinaryWinsWhenItExists(): void
    {
        $exists = fn($p) => $p === '/custom/php';
        $this->assertSame('/custom/php', PhpCli::resolve(['php_cli' => '/custom/php'], 'fpm-fcgi', '/usr/sbin/php-fpm', '/usr/bin', 'Linux', $exists));
        $this->assertSame('/custom/php', PhpCli::resolve(['php_cli' => '/custom/php'], 'cli', '/usr/bin/php', '/usr/bin', 'Linux', $exists));
    }

    public function testCliSapiUsesItsOwnBinary(): void
    {
        $this->assertSame('/opt/php/bin/php', PhpCli::resolve([], 'cli', '/opt/php/bin/php', '/opt/php/bin', 'Linux', fn($p) => false));
    }

    public function testFpmFallsBackToThePhpNextToTheInstallation(): void
    {
        $exists = fn($p) => $p === '/usr/bin/php';
        $this->assertSame('/usr/bin/php', PhpCli::resolve([], 'fpm-fcgi', '/usr/sbin/php-fpm', '/usr/bin', 'Linux', $exists));
        $this->assertSame('C:\\php\\php.exe', PhpCli::resolve([], 'cgi-fcgi', 'C:\\php\\php-cgi.exe', 'C:\\php', 'Windows', fn($p) => $p === 'C:\\php\\php.exe'));
    }

    public function testFallsBackToPhpOnThePathAsALastResort(): void
    {
        $this->assertSame('php', PhpCli::resolve([], 'fpm-fcgi', '/usr/sbin/php-fpm', '/nowhere', 'Linux', fn($p) => false));
    }

    public function testNullDeviceIsPlatformSpecific(): void
    {
        $this->assertSame('NUL', PhpCli::nullDevice('Windows'));
        $this->assertSame('/dev/null', PhpCli::nullDevice('Linux'));
    }


    public function testAFileWithoutExecutePermissionIsNotRunnable(): void
    {
        $dir = sys_get_temp_dir() . '/phpcli-' . uniqid();
        mkdir($dir);
        $plain = $dir . '/php-plain';
        $exec = $dir . '/php-exec';
        file_put_contents($plain, "#!/bin/sh\n");
        file_put_contents($exec, "#!/bin/sh\n");
        chmod($plain, 0644);
        chmod($exec, 0755);

        $this->assertFalse(PhpCli::isRunnable($plain, 'Linux'));
        $this->assertTrue(PhpCli::isRunnable($exec, 'Linux'));
        $this->assertFalse(PhpCli::isRunnable($dir . '/missing', 'Linux'));
        $this->assertTrue(PhpCli::isRunnable($plain, 'Windows'));

        unlink($plain);
        unlink($exec);
        rmdir($dir);
    }
}

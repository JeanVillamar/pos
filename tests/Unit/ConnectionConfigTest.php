<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/install.controller.php';

/**
 * The DB host must be configurable so the app can reach a MySQL server
 * running in Docker (TCP 127.0.0.1) instead of only the local unix socket.
 */
class ConnectionConfigTest extends TestCase
{
    private $originalHost;

    protected function setUp(): void
    {
        $this->originalHost = getenv('DB_HOST');
    }

    protected function tearDown(): void
    {
        if ($this->originalHost === false) {
            putenv('DB_HOST');
        } else {
            putenv('DB_HOST=' . $this->originalHost);
        }
    }

    public function testHostComesFromDbHostEnvVar(): void
    {
        putenv('DB_HOST=127.0.0.1');

        $this->assertSame('127.0.0.1', Connection::infoDatabase()['host']);
    }

    public function testHostDefaultsToLocalhostWhenDbHostIsNotSet(): void
    {
        putenv('DB_HOST');

        $this->assertSame('localhost', Connection::infoDatabase()['host']);
    }

    public function testInstallControllerUsesTheSameHost(): void
    {
        putenv('DB_HOST=127.0.0.1');

        $this->assertSame('127.0.0.1', InstallController::infoDatabase()['host']);
    }
}

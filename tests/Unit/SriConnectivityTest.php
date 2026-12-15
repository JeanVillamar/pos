<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/sriconnectivity.controller.php';

class SriConnectivityTest extends TestCase
{
    private string $cache;

    protected function setUp(): void
    {
        $this->cache = sys_get_temp_dir() . '/sri_conn_test_' . uniqid() . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->cache);
    }

    private function config(string $ambiente = '1'): array
    {
        return [
            'ambiente' => $ambiente,
            'sri' => [
                '1' => ['recepcion' => 'https://celcer.sri.gob.ec/ws/Recepcion?wsdl'],
                '2' => ['recepcion' => 'http://127.0.0.1:9/ws?wsdl'],
            ],
        ];
    }

    public function testEndpointComesFromTheConfiguredEnvironment(): void
    {
        $this->assertSame(['host' => 'celcer.sri.gob.ec', 'port' => 443], SriConnectivity::endpoint($this->config('1')));
        $this->assertSame(['host' => '127.0.0.1', 'port' => 9], SriConnectivity::endpoint($this->config('2')));
    }

    public function testEndpointIsNullWhenTheConfigHasNoUsableUrl(): void
    {
        $this->assertNull(SriConnectivity::endpoint([]));
        $this->assertNull(SriConnectivity::endpoint(['ambiente' => '1', 'sri' => ['1' => ['recepcion' => 'garbage']]]));
    }

    public function testProbeResultIsCachedForTheTtl(): void
    {
        $calls = 0;
        $probe = function () use (&$calls) { $calls++; return false; };

        $first = SriConnectivity::status($this->config(), $this->cache, 1000, $probe, 60);
        $second = SriConnectivity::status($this->config(), $this->cache, 1030, $probe, 60);

        $this->assertFalse($first['online']);
        $this->assertFalse($second['online']);
        $this->assertSame(1, $calls);
        $this->assertSame(1000, $second['checked_at']);
    }

    public function testCacheOfAnotherEndpointIsNotReused(): void
    {
        $calls = 0;
        $probe = function () use (&$calls) { $calls++; return $calls > 1; };

        // environment 2 offline at 1000, then environment 1 is selected at 1030
        $this->assertFalse(SriConnectivity::status($this->config('2'), $this->cache, 1000, $probe, 60)['online']);
        $this->assertTrue(SriConnectivity::status($this->config('1'), $this->cache, 1030, $probe, 60)['online']);
        $this->assertSame(2, $calls);
    }

    public function testProbeRunsAgainAfterTheTtl(): void
    {
        $answers = [false, true];
        $probe = function () use (&$answers) { return array_shift($answers); };

        $this->assertFalse(SriConnectivity::status($this->config(), $this->cache, 1000, $probe, 60)['online']);
        $this->assertTrue(SriConnectivity::status($this->config(), $this->cache, 1061, $probe, 60)['online']);
    }

    public function testCacheFromTheFutureOrCorruptedIsIgnored(): void
    {
        $probe = fn() => true;

        file_put_contents($this->cache, json_encode(['online' => false, 'checked_at' => 5000]));
        $this->assertTrue(SriConnectivity::status($this->config(), $this->cache, 1000, $probe, 60)['online']);

        file_put_contents($this->cache, '{not json');
        $this->assertTrue(SriConnectivity::status($this->config(), $this->cache, 2000, $probe, 60)['online']);
    }

    public function testUnknownEndpointNeverRaisesAnAlarm(): void
    {
        $probe = function () { $this->fail('must not probe without an endpoint'); };

        $this->assertTrue(SriConnectivity::status([], $this->cache, 1000, $probe, 60)['online']);
    }

    public function testTcpProbeFailsFastOnAClosedPort(): void
    {
        $start = microtime(true);

        $this->assertFalse(SriConnectivity::tcpProbe('127.0.0.1', 9, 2));
        $this->assertLessThan(3.0, microtime(true) - $start);
    }

    public function testTcpProbeSucceedsOnAListeningPort(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $err);
        $port = (int)substr(strrchr(stream_socket_get_name($server, false), ':'), 1);

        $this->assertTrue(SriConnectivity::tcpProbe('127.0.0.1', $port, 2));
    }

    public function testMessageExplainsInvoicesAreKeptAndSentLater(): void
    {
        $this->assertStringContainsString('Sin conexión con el SRI', SriConnectivity::MESSAGE);
        $this->assertStringContainsString('se enviarán automáticamente', SriConnectivity::MESSAGE);
    }
}

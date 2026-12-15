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

    public function testMissingCacheIsUnknownAndStale(): void
    {
        $state = SriConnectivity::read($this->config(), $this->cache, 1000, 60);

        $this->assertTrue($state['configured']);
        $this->assertNull($state['online']);
        $this->assertTrue($state['stale']);
        $this->assertTrue(SriConnectivity::shouldLaunch($state));
    }

    public function testFreshCacheIsServedWithoutLaunching(): void
    {
        SriConnectivity::refresh($this->config(), $this->cache, 1000, fn() => false);
        $state = SriConnectivity::read($this->config(), $this->cache, 1030, 60);

        $this->assertFalse($state['online']);
        $this->assertFalse($state['stale']);
        $this->assertSame(1000, $state['checked_at']);
        $this->assertFalse(SriConnectivity::shouldLaunch($state));
    }

    public function testStaleCacheKeepsTheLastKnownStatusAndAsksForAProbe(): void
    {
        SriConnectivity::refresh($this->config(), $this->cache, 1000, fn() => false);
        $state = SriConnectivity::read($this->config(), $this->cache, 1061, 60);

        $this->assertFalse($state['online']);
        $this->assertTrue($state['stale']);
        $this->assertTrue(SriConnectivity::shouldLaunch($state));
    }

    public function testCacheOfAnotherEndpointIsUnknown(): void
    {
        SriConnectivity::refresh($this->config('2'), $this->cache, 1000, fn() => false);
        $state = SriConnectivity::read($this->config('1'), $this->cache, 1010, 60);

        $this->assertNull($state['online']);
        $this->assertTrue($state['stale']);
    }

    public function testCacheFromTheFutureOrCorruptedIsUnknown(): void
    {
        file_put_contents($this->cache, json_encode(['online' => false, 'checked_at' => 5000, 'target' => 'celcer.sri.gob.ec:443']));
        $this->assertNull(SriConnectivity::read($this->config(), $this->cache, 1000, 60)['online']);

        file_put_contents($this->cache, '{not json');
        $state = SriConnectivity::read($this->config(), $this->cache, 2000, 60);
        $this->assertNull($state['online']);
        $this->assertTrue($state['stale']);
    }

    public function testNoEndpointIsNotConfiguredAndNeverProbed(): void
    {
        $state = SriConnectivity::read([], $this->cache, 1000, 60);

        $this->assertFalse($state['configured']);
        $this->assertNull($state['online']);
        $this->assertFalse(SriConnectivity::shouldLaunch($state));

        $probe = function () { $this->fail('must not probe without an endpoint'); };
        $this->assertFalse(SriConnectivity::refresh([], $this->cache, 1000, $probe));
        $this->assertFileDoesNotExist($this->cache);
    }

    public function testRefreshWritesTheCacheWithItsTarget(): void
    {
        $this->assertTrue(SriConnectivity::refresh($this->config(), $this->cache, 1000, fn() => true));

        $saved = json_decode(file_get_contents($this->cache), true);
        $this->assertSame(['online' => true, 'checked_at' => 1000, 'target' => 'celcer.sri.gob.ec:443'], $saved);
    }

    public function testRunLockedSkipsWhenAnotherProbeHoldsTheLock(): void
    {
        $lockFile = $this->cache . '.lock';
        $held = fopen($lockFile, 'c');
        flock($held, LOCK_EX | LOCK_NB);

        $probe = function () { $this->fail('must not probe while another probe holds the lock'); };
        $this->assertFalse(SriConnectivity::runLocked($this->config(), $this->cache, $lockFile, 1000, $probe));

        flock($held, LOCK_UN);
        fclose($held);

        $this->assertTrue(SriConnectivity::runLocked($this->config(), $this->cache, $lockFile, 1000, fn() => true));
        $this->assertTrue(SriConnectivity::read($this->config(), $this->cache, 1001, 60)['online']);
        @unlink($lockFile);
    }

    public function testProbeLaunchesAreRateLimited(): void
    {
        $marker = $this->cache . '.launch';

        try {
            $this->assertTrue(SriConnectivity::claimLaunch($marker, 1000, 30));
            // concurrent or repeated polls within the cooldown do not start another process
            $this->assertFalse(SriConnectivity::claimLaunch($marker, 1010, 30));
            $this->assertTrue(SriConnectivity::claimLaunch($marker, 1031, 30));
            // a marker from the future (clock change) never blocks forever
            file_put_contents($marker, '99999');
            $this->assertTrue(SriConnectivity::claimLaunch($marker, 2000, 30));
        } finally {
            @unlink($marker);
        }
    }

    public function testTheClockIsReadInsideTheLock(): void
    {
        $marker = $this->cache . '.launch';
        $reads = 0;
        $clock = function () use (&$reads) { $reads++; return 1000 + $reads; };

        try {
            // a callable clock is sampled only after the lock is held
            $this->assertTrue(SriConnectivity::claimLaunch($marker, $clock, 30));
            $this->assertSame(1, $reads);
            $this->assertSame('1001', trim(file_get_contents($marker)));
            $this->assertFalse(SriConnectivity::claimLaunch($marker, $clock, 30));
        } finally {
            @unlink($marker);
        }
    }

    public function testAClaimFailsWhenTheMarkerCannotBeWritten(): void
    {
        $this->assertFalse(SriConnectivity::claimLaunch('/nonexistent-dir-' . uniqid() . '/marker', 1000, 30));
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

    public function testMessageDoesNotPromiseAutomaticSendingUnconditionally(): void
    {
        $message = SriConnectivity::message([]);

        $this->assertStringContainsString('Sin conexión con el SRI', $message);
        $this->assertStringContainsString('hasta 24 h', $message);
        $this->assertStringContainsString('Reenviar al SRI', $message);
    }

    public function testMessageReadsTheHoursFromTheRetryPolicy(): void
    {
        $this->assertStringContainsString('hasta 48 h', SriConnectivity::message(['reintentos_factura' => ['horas_max' => 48]]));
    }
}

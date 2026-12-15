<?php

use PHPUnit\Framework\TestCase;

/*=============================================
Session cookie hardening. Every session in cms/ must start through
SessionConfig::start() so no entry point can emit a weaker cookie.
=============================================*/
class SessionConfigTest extends TestCase
{
    public function testPlainHttpRequestIsNotHttps(): void
    {
        $this->assertFalse(SessionConfig::isHttps([], false));
        $this->assertFalse(SessionConfig::isHttps(['HTTPS' => 'off'], false));
        $this->assertFalse(SessionConfig::isHttps(['HTTPS' => ''], false));
        $this->assertFalse(SessionConfig::isHttps(['SERVER_PORT' => '8000'], false));
    }

    public function testDirectTlsIsDetected(): void
    {
        $this->assertTrue(SessionConfig::isHttps(['HTTPS' => 'on'], false));
        $this->assertTrue(SessionConfig::isHttps(['HTTPS' => '1'], false));
        $this->assertTrue(SessionConfig::isHttps(['SERVER_PORT' => '443'], false));
    }

    public function testForwardedProtoIsIgnoredUnlessProxyIsTrusted(): void
    {
        $server = ['HTTP_X_FORWARDED_PROTO' => 'https'];

        $this->assertFalse(SessionConfig::isHttps($server, false));
        $this->assertTrue(SessionConfig::isHttps($server, true));
        $this->assertTrue(SessionConfig::isHttps(['HTTP_X_FORWARDED_PROTO' => 'HTTPS'], true));
        $this->assertFalse(SessionConfig::isHttps(['HTTP_X_FORWARDED_PROTO' => 'http'], true));
    }

    public function testCookieParamsAreAlwaysHttpOnlyAndLax(): void
    {
        foreach ([false, true] as $https) {
            $params = SessionConfig::cookieParams($https);

            $this->assertTrue($params['httponly']);
            $this->assertSame('Lax', $params['samesite']);
            $this->assertSame('/', $params['path']);
            $this->assertSame(0, $params['lifetime']);
            $this->assertSame($https, $params['secure']);
        }
    }

    public function testTrustProxyComesFromExplicitConfigOnly(): void
    {
        $this->assertFalse(SessionConfig::trustProxy(null));
        $this->assertFalse(SessionConfig::trustProxy(''));
        $this->assertFalse(SessionConfig::trustProxy('0'));
        $this->assertTrue(SessionConfig::trustProxy('1'));
        $this->assertTrue(SessionConfig::trustProxy('true'));
    }

    public function testNoEntryPointStartsASessionOutsideTheHelper(): void
    {
        $root = realpath(__DIR__ . '/../../cms');
        $offenders = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = $file->getPathname();

            if ($file->getExtension() !== 'php' || strpos($path, '/vendor/') !== false || strpos($path, '/GeneratePDFfromXML/') !== false) {
                continue;
            }

            if (basename($path) === 'session.controller.php') {
                continue;
            }

            if (preg_match('/\bsession_start\s*\(/', file_get_contents($path))) {
                $offenders[] = substr($path, strlen($root) + 1);
            }
        }

        $this->assertSame([], $offenders, 'These files call session_start() directly');
    }

    /* Most AJAX endpoints start the session before curl.controller.php loads .env */
    public function testSessionControllerLoadsTheEnvironmentItself(): void
    {
        $path = realpath(__DIR__ . '/../../cms/controllers/session.controller.php');
        $code = 'require ' . var_export($path, true) . '; echo function_exists("loadEnv") ? "yes" : "no";';

        $this->assertSame('yes', shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code)));
    }

    /* PHP resumes a session without sending Set-Cookie, so an older cookie keeps its weak flags */
    public function testResumedSessionWithoutAHardenedCookieIsReissuedOnce(): void
    {
        $this->assertTrue(SessionConfig::needsReissue([], 'abc', 'abc', false));
        $this->assertFalse(SessionConfig::needsReissue([SessionConfig::COOKIE_MARK => 'plain'], 'abc', 'abc', false));
    }

    public function testCookieIsReissuedWhenTheSessionMovesToHttps(): void
    {
        $this->assertTrue(SessionConfig::needsReissue([SessionConfig::COOKIE_MARK => 'plain'], 'abc', 'abc', true));
        $this->assertFalse(SessionConfig::needsReissue([SessionConfig::COOKIE_MARK => 'secure'], 'abc', 'abc', true));
        // Never downgrade a Secure cookie from a plain HTTP request
        $this->assertFalse(SessionConfig::needsReissue([SessionConfig::COOKIE_MARK => 'secure'], 'abc', 'abc', false));
    }

    public function testNewSessionsAreNotReissued(): void
    {
        $this->assertFalse(SessionConfig::needsReissue([], 'new', null, false));
        $this->assertFalse(SessionConfig::needsReissue([], 'new', 'rejected-by-strict-mode', false));
    }

    /* Browsers replace a cookie only when name, domain and path match */
    public function testReissuedCookieKeepsTheConfiguredDomain(): void
    {
        $params = SessionConfig::reissueParams(['lifetime' => 0, 'domain' => 'example.test'] + SessionConfig::cookieParams(true));

        $this->assertSame('example.test', $params['domain']);
        $this->assertSame(0, $params['expires']);
        $this->assertArrayNotHasKey('lifetime', $params);
        $this->assertTrue($params['secure'] && $params['httponly']);
        $this->assertSame('Lax', $params['samesite']);
    }

    private function runIsolated(string $code): string
    {
        $path = realpath(__DIR__ . '/../../cms/controllers/session.controller.php');
        $code = 'require ' . var_export($path, true) . '; ' . $code;

        return (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -r ' . escapeshellarg($code) . ' 2>/dev/null');
    }

    public function testRegenerateReportsWhetherTheIdChanged(): void
    {
        $result = 'echo $ok === true ? "ok" : ($ok === false ? "failed" : "unknown"); echo $old === session_id() ? " same" : " new";';

        $this->assertSame('ok new', $this->runIsolated('ob_start(); session_start(); $old = session_id(); $ok = SessionConfig::regenerate(); ' . $result));
        $this->assertSame('failed same', $this->runIsolated('$old = session_id(); $ok = SessionConfig::regenerate(); ' . $result));
        // Headers already sent: the browser would never get the new id
        $this->assertSame('.failed same', $this->runIsolated('session_start(); $old = session_id(); echo "."; flush(); $ok = SessionConfig::regenerate(); ' . $result));
    }

    public function testLoginStoresTheAdminOnlyAfterASuccessfulRotation(): void
    {
        $source = file_get_contents(__DIR__ . '/../../cms/controllers/admins.controller.php');

        $this->assertSame(2, substr_count($source, 'if(!self::rotateSession()){ return; }'));
        $this->assertSame(2, preg_match_all('/if\(!self::rotateSession\(\)\)\{ return; \}\s*\$_SESSION\["admin"\] = /', $source));
        $this->assertSame(2, preg_match_all('/\$_SESSION\["admin"\] = /', $source));
    }

    /* Broken session storage: no fatal error, and nobody gets to sign in */
    public function testStartSurvivesWhenTheSessionCannotBeOpened(): void
    {
        $code = 'ob_start(); class BrokenStore extends SessionHandler { public function open($path, $name): bool { return false; } } '
            . 'session_set_save_handler(new BrokenStore(), true); SessionConfig::start(); '
            . 'echo "alive ", SessionConfig::regenerate() ? "rotated" : "refused";';

        $this->assertSame('alive refused', $this->runIsolated($code));
    }
}

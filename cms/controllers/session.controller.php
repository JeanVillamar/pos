<?php

require_once __DIR__ . '/../config/env.php';

/*=============================================
Single place where the CMS starts its PHP session, so every entry point
(template, AJAX guard, downloads) emits the same hardened cookie:
HttpOnly, SameSite=Lax and Secure whenever the request arrived over HTTPS.

Behind a TLS-terminating proxy the request reaches PHP as plain HTTP, so
the Secure flag needs the proxy's X-Forwarded-Proto header. That header is
client-controlled when there is no proxy, therefore it is only honored when
POS_TRUST_PROXY_HTTPS=1 is set explicitly in .env (see PRODUCCION.md).
=============================================*/
class SessionConfig
{
    /* Session key that records the flags of the last cookie sent: "plain" or "secure" */
    public const COOKIE_MARK = '_cookie_flags';

    /* Whether the request used TLS; $trustProxy opts in to X-Forwarded-Proto. */
    public static function isHttps(array $server, bool $trustProxy): bool
    {
        $https = strtolower((string)($server['HTTPS'] ?? ''));

        if ($https !== '' && $https !== 'off') {
            return true;
        }

        if ((string)($server['SERVER_PORT'] ?? '') === '443') {
            return true;
        }

        return $trustProxy
            && strtolower((string)($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    /* Value of POS_TRUST_PROXY_HTTPS: only an explicit truthy string enables it. */
    public static function trustProxy($value): bool
    {
        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function cookieParams(bool $https): array
    {
        return [
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    /* Start the session with the hardened cookie (no-op if already active). */
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $envValue = getenv('POS_TRUST_PROXY_HTTPS');
        $https = self::isHttps($_SERVER, self::trustProxy($envValue === false ? '' : $envValue));

        session_set_cookie_params(self::cookieParams($https));
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        if (!session_start()) {
            // Without a session every guard denies access and the login refuses to continue
            error_log('The session could not be started: check session.save_path');
            return;
        }

        $reissue = self::needsReissue($_SESSION, session_id(), $_COOKIE[session_name()] ?? null, $https);

        if ($reissue && !headers_sent()) {
            setcookie(session_name(), session_id(), self::reissueParams(session_get_cookie_params()));
        }

        if ($reissue || !isset($_SESSION[self::COOKIE_MARK])) {
            $_SESSION[self::COOKIE_MARK] = $https ? 'secure' : 'plain';
        }
    }

    /* setcookie() options from the live session parameters, session.cookie_domain included. */
    public static function reissueParams(array $params): array
    {
        unset($params['lifetime']);

        return $params + ['expires' => 0];
    }

    /*
     * PHP resumes a session without sending Set-Cookie, so a cookie issued
     * before this class existed (or before HTTPS) would keep its old flags.
     */
    public static function needsReissue(array $session, string $id, $cookieId, bool $https): bool
    {
        if ($cookieId !== $id) {
            return false; // new session: session_start() already sent the hardened cookie
        }

        $mark = $session[self::COOKIE_MARK] ?? null;

        return $mark === null || ($https && $mark !== 'secure');
    }

    /* Issue a fresh session id after a privilege change (login), dropping the old one. */
    public static function regenerate(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE
            && !headers_sent()
            && session_regenerate_id(true);
    }
}

<?php
declare(strict_types=1);

namespace Api\System\Library\Security;

use Api\System\Library\Config;
use Api\System\Library\Http\Request;
use RuntimeException;

final class SessionCookieHelper
{
    private const DEFAULT_TTL_SECONDS = 2592000;

    /** @var array<int, string> */
    private const SKIP_RENEWAL_ROUTES = [
        '/api/v1/auth/login',
        '/api/v1/auth/logout',
        '/api/v1/auth/me',
        '/api/v1/security/2fa/verify',
        '/api/v1/mcp',
    ];

    public static function cookieName(Config $config): string
    {
        return trim((string)$config->get('security.auth.cookie.name', 'crm_api_session')) ?: 'crm_api_session';
    }

    public static function csrfCookieName(Config $config): string
    {
        return trim((string)$config->get('security.auth.csrf.cookie', 'crm_csrf_token')) ?: 'crm_csrf_token';
    }

    public static function cookiePath(Config $config): string
    {
        $path = trim((string)$config->get('security.auth.cookie.path', '/'));
        return $path !== '' ? $path : '/';
    }

    public static function cookieSameSite(Config $config): string
    {
        $raw = strtolower(trim((string)$config->get('security.auth.cookie.same_site', 'lax')));

        return match ($raw) {
            'strict' => 'Strict',
            'none' => 'None',
            'lax' => 'Lax',
            default => 'Lax',
        };
    }

    public static function cookieSecure(Config $config, Request $request): bool
    {
        $secureOnly = (bool)$config->get('security.auth.cookie.secure_only', true);
        if (!$secureOnly) {
            return false;
        }

        $https = strtolower((string)($request->server['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off' && $https !== '0') {
            return true;
        }

        $forwardedProto = strtolower((string)$request->header('X-Forwarded-Proto', ''));
        if ($forwardedProto === 'https') {
            return true;
        }

        // On plain HTTP LAN IPs (e.g. 192.168.x.x, 10.x.x.x), setting the Secure flag
        // causes browsers to reject the cookie per RFC 6265bis; treat only secure contexts as HTTPS.
        $host = strtolower((string)$request->header('Host', ''));
        $hostPart = explode(':', $host)[0];
        if ($hostPart === 'localhost' || $hostPart === '127.0.0.1' || $hostPart === '::1' || str_ends_with($hostPart, '.onion')) {
            return true;
        }

        return false;
    }

    public static function csrfTokenForSession(Config $config, string $sessionToken): string
    {
        $secret = trim((string)$config->get('security.auth.csrf.secret_key', ''));
        if ($secret === '') {
            throw new RuntimeException('CONFIG_SECURITY_CSRF_SECRET_REQUIRED');
        }

        return hash_hmac('sha256', $sessionToken, $secret);
    }

    public static function issueSessionCookie(Config $config, Request $request, string $token, int $ttlSeconds): void
    {
        if ($token === '') {
            return;
        }

        setcookie(self::cookieName($config), $token, [
            'expires' => time() + max(60, $ttlSeconds),
            'path' => self::cookiePath($config),
            'secure' => self::cookieSecure($config, $request),
            'httponly' => true,
            'samesite' => self::cookieSameSite($config),
        ]);
    }

    public static function issueCsrfCookie(Config $config, Request $request, string $token, int $ttlSeconds): void
    {
        if ($token === '') {
            return;
        }

        setcookie(self::csrfCookieName($config), $token, [
            'expires' => time() + max(60, $ttlSeconds),
            'path' => self::cookiePath($config),
            'secure' => self::cookieSecure($config, $request),
            'httponly' => false,
            'samesite' => self::cookieSameSite($config),
        ]);
    }

    public static function issueSessionAndCsrfCookies(Config $config, Request $request, string $sessionToken, int $ttlSeconds): string
    {
        if ($sessionToken === '') {
            return '';
        }

        self::issueSessionCookie($config, $request, $sessionToken, $ttlSeconds);
        $csrfToken = self::csrfTokenForSession($config, $sessionToken);
        self::issueCsrfCookie($config, $request, $csrfToken, $ttlSeconds);

        return $csrfToken;
    }

    public static function clearSessionCookies(Config $config, Request $request): void
    {
        $path = self::cookiePath($config);
        $secure = self::cookieSecure($config, $request);
        $sameSite = self::cookieSameSite($config);

        setcookie(self::cookieName($config), '', [
            'expires' => time() - 3600,
            'path' => $path,
            'secure' => $secure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);
        setcookie(self::csrfCookieName($config), '', [
            'expires' => time() - 3600,
            'path' => $path,
            'secure' => $secure,
            'httponly' => false,
            'samesite' => $sameSite,
        ]);
    }

    /** @param array<string,mixed>|null $auth */
    public static function shouldRenewRequestCookies(Config $config, Request $request, ?array $auth, string $routePath): bool
    {
        if (!is_array($auth) || $auth === []) {
            return false;
        }

        if (in_array($routePath, self::SKIP_RENEWAL_ROUTES, true)) {
            return false;
        }

        if (!empty($auth['impersonated_by_user_public_id'])) {
            return false;
        }

        $token = trim((string)($auth['auth_token'] ?? ''));
        if ($token === '') {
            return false;
        }

        $transport = (string)($auth['auth_transport'] ?? '');
        if ($transport === 'cookie') {
            return true;
        }

        if ($transport === 'bearer') {
            $cookieToken = trim((string)$request->cookie(self::cookieName($config), ''));
            return $cookieToken !== '' && hash_equals($token, $cookieToken);
        }

        return false;
    }

    /** @param array<string,mixed>|null $auth */
    public static function renewRequestCookiesIfEligible(Config $config, Request $request, ?array $auth, string $routePath): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        if (!self::shouldRenewRequestCookies($config, $request, $auth, $routePath)) {
            return;
        }

        $token = trim((string)($auth['auth_token'] ?? ''));
        $ttlSeconds = max(60, (int)($auth['expires_in'] ?? $config->get('security.auth.access_token_ttl', self::DEFAULT_TTL_SECONDS)));
        self::issueSessionAndCsrfCookies($config, $request, $token, $ttlSeconds);
    }
}

<?php
declare(strict_types=1);

// M-4 fix: suppress error output in production (shared hosting may default to On)
ini_set('display_errors', '0');
ini_set('error_reporting', E_ALL & ~E_DEPRECATED & ~E_STRICT);
ini_set('max_execution_time', '0');
ini_set('memory_limit', '512M');
set_time_limit(0);

// Compatibility polyfill for platforms without Argon2 support (e.g. Android/Termux)
if (!defined('PASSWORD_ARGON2ID')) {
    define('PASSWORD_ARGON2ID', PASSWORD_BCRYPT);
}
if (!defined('PASSWORD_ARGON2I')) {
    define('PASSWORD_ARGON2I', PASSWORD_BCRYPT);
}

$baseDir = __DIR__;
require_once $baseDir . '/system/I18n/EarlyResponse.php';

/**
 * Baseline web security headers.
 * CSP is enforced; set CRM_WEB_CSP_REPORT_ONLY=1 only for emergency rollout diagnostics.
 *
 * This block intentionally runs before any redirect, so that the unauthenticated
 * entry point has the same browser protections as every rendered web page.
 */
$isPublicFormRoute = (($_GET['route'] ?? '') === 'public-form');
$isDrawioViewRoute = (($_GET['route'] ?? '') === 'module-drawio' && !empty($_GET['view']));
$isDadataRoute = in_array(($_GET['route'] ?? ''), ['counterparty-detail'], true);
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    if (!$isPublicFormRoute) {
        header('X-Frame-Options: SAMEORIGIN');
    }
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
    header('Cross-Origin-Resource-Policy: same-origin');

    // SEC-007: Per-request CSP nonce and style-src without 'unsafe-inline'.
    // The nonce is generated and exposed to templates via $GLOBALS['crm_csp_nonce']
    // (Controller::render() copies it to $data['csp_nonce']).
    //
    // style-src: 'unsafe-inline' is removed — <style> tags require nonce.
    // style-src-attr: retains 'unsafe-inline' for style="" attributes (CSP Level 3).
    // This preserves backward compatibility with inline style attributes used by
    // Bootstrap components (progress bars, colors, widths) while hardening against
    // injected <style> blocks. Older browsers without style-src-attr support fall
    // back to style-src without 'unsafe-inline', blocking style="" attributes.
    //
    // To migrate fully: convert style="" attributes to CSS classes and remove
    // style-src-attr 'unsafe-inline'.
    $cspNonce = base64_encode(random_bytes(16));
    $GLOBALS['crm_csp_nonce'] = $cspNonce;

    $csp = implode('; ', [
        "default-src 'self'",
        "base-uri 'self'",
        "object-src 'none'",
        "frame-src 'self' https://embed.diagrams.net",
        $isPublicFormRoute
            ? "frame-ancestors *"
            : ($isDrawioViewRoute ? "frame-ancestors 'self'" : "frame-ancestors 'none'"),
        "img-src 'self' data: blob: https:",
        "font-src 'self' data: https:",
        "style-src 'self' https: 'nonce-{$cspNonce}'",
        "style-src-attr 'unsafe-inline'",
        "script-src 'self' 'nonce-{$cspNonce}'",
        // script-src-attr no longer needed — all inline event handlers
        // (onclick/onsubmit/onchange/onmouseenter/onmouseleave) have been
        // migrated to addEventListener / data-attribute delegation (M-7).
        // Adding it back = classic XSS vector unlocked.
        $isDadataRoute
            ? "connect-src 'self' https://suggestions.dadata.ru"
            : "connect-src 'self'",
        "worker-src 'self' blob:",
        "report-uri /api/index.php?route=api/v1/telemetry/csp-report",
    ]);
    header('Content-Security-Policy: ' . $csp);
}

// Keep in-flight web requests visible to the release mutex. The updater uses
// the same inode exclusively from its own entry point; regular web requests
// acquire it shared until request shutdown. This drains old PHP requests before
// a release changes files and rejects new requests during the exclusive phase.
$deploymentRoot = dirname(__DIR__);
$deploymentRuntimeConfigured = (getenv('DB_CONNECTION') || getenv('CRM_DB_DRIVER') || getenv('CRM_STORAGE_BASE'))
    || is_file($deploymentRoot . '/.env')
    || is_file($deploymentRoot . '/api/.env')
    || is_file($deploymentRoot . '/.env.local')
    || is_file($deploymentRoot . '/api/.env.local');
if ($deploymentRuntimeConfigured) {
    require_once $deploymentRoot . '/updater/src/State/DeploymentMutex.php';
    $requestDeploymentMutex = new \Updater\State\DeploymentMutex($deploymentRoot);
    $requestLockError = false;
    try {
        $requestLockAcquired = $requestDeploymentMutex->acquire(false);
    } catch (\Throwable) {
        $requestLockAcquired = false;
        $requestLockError = true;
    }
    if (!$requestLockAcquired) {
        http_response_code(503);
        header('Retry-After: 2');
        header('Content-Type: text/html; charset=utf-8');
        $message = $requestLockError
            ? 'The release safety lock is unavailable. No CRM operation was started; contact the administrator if this persists.'
            : 'A deployment or verification is in progress. Please retry shortly.';
        echo '<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>TropaTT</title></head><body><main role="alert"><h1>Temporarily unavailable</h1><p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p></main></body></html>';
        exit;
    }
}

$maintenanceFlag = dirname(__DIR__) . '/storage_api/maintenance.flag';
if (is_file($maintenanceFlag)) {
    // Guard 3 (maintenance hold): a failed update (e.g. partial DB migration)
    // leaves maintenance ON so the CRM is not served in a broken state. The
    // admin-updates page and its core/updates API must stay reachable so the
    // admin can roll back or retry. Everything else stays behind maintenance.
    // The list of reachable routes is shared with api/index.php through
    // MaintenancePolicy.php so the two entry points cannot drift.
    require_once dirname(__DIR__) . '/api/system/library/support/MaintenancePolicy.php';
    if (function_exists('tropatt_maintenance_auto_recover_if_abandoned')) {
        tropatt_maintenance_auto_recover_if_abandoned(dirname(__DIR__));
    }
    if (is_file($maintenanceFlag)) {
        $maintenanceRoute = trim((string)($_GET['route'] ?? ''), '/');
        $maintenanceState = json_decode((string)@file_get_contents($maintenanceFlag), true);
        $strictDeploymentMaintenance = is_array($maintenanceState)
            && ($maintenanceState['reason'] ?? null) === 'deployment_pipeline';
        $maintenanceRecoveryAllowed = tropatt_maintenance_policy_allows_request($strictDeploymentMaintenance);
        if (!$maintenanceRecoveryAllowed) {
            http_response_code(503);
            header('Content-Type: text/html; charset=utf-8');
            echo \Web\System\I18n\EarlyResponse::maintenancePage($baseDir);
            exit;
        }
    }
}

// Redirect to installer when .env is missing
$scriptFile = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$rootEnvFile = dirname(__DIR__) . '/.env';
$rootEnvLocal = dirname(__DIR__) . '/.env.local';
$envFile = dirname(__DIR__) . '/api/.env';
$envLocal = dirname(__DIR__) . '/api/.env.local';
$envIsSet = (getenv('DB_CONNECTION') || getenv('CRM_DB_DRIVER') || getenv('CRM_STORAGE_BASE'));
$hasConfig = $envIsSet || is_file($rootEnvFile) || is_file($rootEnvLocal) || is_file($envFile) || is_file($envLocal);
if ($scriptFile !== 'install.php' && !$hasConfig) {
    $webDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/web')), '/');
    if ($webDir === '.') {
        $webDir = '';
    }
    header('Location: ' . $webDir . '/install.php', true, 302);
    exit;
}

// SEC-011: Load global template helpers (e() html-escape) before any controller
// or template runs, so plain <?php open tags in templates can call e($x) without
// pulling in the class autoloader. The function_exists() guard inside the
// helpers file is idempotent.
require_once $baseDir . '/system/Core/helpers.php';

spl_autoload_register(static function (string $class) use ($baseDir): void {
    $prefixes = [
        'Web\\System\\' => $baseDir . '/system/',
        'Web\\Controller\\' => $baseDir . '/controller/',
    ];

    foreach ($prefixes as $prefix => $pathBase) {
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            continue;
        }

        $relative = substr($class, strlen($prefix));
        $relativePath = str_replace('\\', '/', $relative) . '.php';
        $fullPath = $pathBase . $relativePath;

        if (is_file($fullPath)) {
            require_once $fullPath;
        }
    }
});

$routes = require $baseDir . '/config/routes.php';

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$basePath = rtrim(str_replace('index.php', '', $scriptName), '/');

$route = $_GET['route'] ?? $_GET['_route_'] ?? null;
if ($route !== null && $route !== '') {
    $route = trim((string)$route, '/');
if ($route === 'settings') {
    $route = 'admin-settings';
}
    if (str_starts_with($route, 'web/')) {
        $route = substr($route, 4);
    }
}
$isPathDerived = false;
if ($route === null || $route === '') {
    $path = parse_url($requestUri, PHP_URL_PATH) ?? '/';
    if ($basePath !== '' && str_starts_with($path, $basePath)) {
        $path = substr($path, strlen($basePath));
    }
    $route = trim($path, '/');
    $isPathDerived = true;
}

$route = trim((string)$route, '/');
if ($route === 'settings') {
    $route = 'admin-settings';
}
// Canonical entry-point redirect: a path-derived request that resolves to
// 'index.php' (e.g. the root entry redirects to /web/index.php, or the user
// types /web/index.php by hand) is redirected to the clean base path
// (/web/), preserving any query string. Explicit ?route=index.php stays
// unknown on purpose (still 404). Other path-derived '.php' files (e.g.
// install.php) are served directly by the web server and never reach the
// router; if one does, strip the extension rather than 404 on the raw name.
if ($route === 'index.php' && $isPathDerived) {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $target = $basePath !== '' ? $basePath . '/' : '/';
    if ($query !== '') {
        $target .= '?' . $query;
    }
    header('Location: ' . $target, true, 302);
    exit;
}
if ($route !== '' && str_ends_with($route, '.php')) {
    $route = substr($route, 0, -4);
}
if ($route === '') {
    $route = 'dashboard';
}

// Short task links: /web/?task=TASK-155 is a stable, copyable address that
// redirects to the canonical task detail page. Only the default entry page is
// re-routed, so an explicit ?route= (including API calls) is never hijacked;
// the key itself is validated by TaskShortLinkController before any lookup.
$shortTaskParam = $_GET['task'] ?? null;
$shortTaskKey = is_string($shortTaskParam) ? trim($shortTaskParam) : '';
$explicitRouteParam = $_GET['route'] ?? $_GET['_route_'] ?? null;
$explicitRoute = is_string($explicitRouteParam) ? trim($explicitRouteParam) : '';
if ($shortTaskKey !== ''
    && $route === 'dashboard'
    && $explicitRoute === '') {
    $route = 'task';
}

// SEC-008: Hide install API endpoints after setup.
// Return 404 instead of leaking that the installer endpoint exists.
// The browser installer (web/install.php) is unaffected — it is served
// directly by the web server as a static file path.
if (str_starts_with($route, 'install/')) {
    http_response_code(404);
    exit;
}

// Handle API routes
if (str_starts_with($route, 'api/')) {
    // Rate-limit auth-sensitive endpoints before proxying to the API.
    // This ensures brute-force protection even when the request enters
    // through the web entry point (shared-hosting / nginx scenarios).
    $rateLimitedApiRoutes = [
        'api/v1/auth/login',
        'api/v1/security/password-reset',
        'api/v1/security/password-reset/request',
        'api/v1/security/password-reset/confirm',
        'api/v1/security/invitations/accept',
    ];
    $rateLimitCheck = in_array($route, $rateLimitedApiRoutes, true)
        ? webRateLimitCheck($route)
        : null;
    if ($rateLimitCheck !== null && $rateLimitCheck['blocked'] === true) {
        http_response_code(429);
        header('Content-Type: application/json; charset=utf-8');
        header('Retry-After: ' . $rateLimitCheck['retry_after']);
        echo json_encode([
            'success' => false,
            'code' => 'RATE_LIMITED',
            'message' => 'Too many requests. Please try again later.',
            'retry_after' => $rateLimitCheck['retry_after'],
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $qs = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REQUEST_URI'] = '/' . $route . ($qs !== '' ? '?' . $qs : '');
    $_GET['route'] = $route;
    include dirname(__DIR__) . '/api/index.php';
    exit;
}

/**
 * Simple file-based rate limiter for the web entry point.
 * Uses the same storage directory as AuthService's rate limiter.
 */
function webRateLimitCheck(string $route): ?array
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $dir = dirname(__DIR__) . '/storage_api/cache/rate_limits';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $fileName = $dir . '/crm_web_' . hash('sha256', $route . ':' . $ip) . '.counter';

    $now = time();
    $maxAttempts = 5;
    $windowSeconds = 300;
    $lockSeconds = 900;

    $fp = @fopen($fileName, 'c+');
    if (!$fp) {
        return null;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return null;
    }

    $raw = stream_get_contents($fp);
    $data = ($raw !== false && $raw !== '') ? @json_decode($raw, true) : null;
    if (!is_array($data)) {
        $data = ['count' => 0, 'window_start' => 0, 'blocked_until' => 0];
    }
    $data['count'] = (int)($data['count'] ?? 0);
    $data['window_start'] = (int)($data['window_start'] ?? 0);
    $data['blocked_until'] = (int)($data['blocked_until'] ?? 0);

    if ($data['blocked_until'] > $now) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return ['blocked' => true, 'retry_after' => $data['blocked_until'] - $now];
    }

    if (($now - $data['window_start']) > $windowSeconds) {
        $data = ['count' => 1, 'window_start' => $now, 'blocked_until' => 0];
    } else {
        $data['count']++;
        if ($data['count'] >= $maxAttempts) {
            $data['blocked_until'] = $now + $lockSeconds;
        }
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES));

    flock($fp, LOCK_UN);
    fclose($fp);

    if ($data['blocked_until'] > $now) {
        return ['blocked' => true, 'retry_after' => $data['blocked_until'] - $now];
    }
    return ['blocked' => false, 'retry_after' => 0];
}

/**
 * Create a PDO connection for the web entry point using the API database config.
 * Extracted to eliminate ~40 lines of duplicated connection logic between
 * crmWebApiSessionCookieIsValid and crmWebApiCheckAnyPermission.
 */
if (!function_exists('crmWebApiDbConnect')) {
function crmWebApiDbConnect(string $webBaseDir): ?PDO
{
    $apiBaseDir = dirname($webBaseDir) . '/api';
    $apiAutoloader = $apiBaseDir . '/system/library/support/Autoloader.php';
    if (!is_file($apiAutoloader)) {
        return null;
    }

    require_once $apiAutoloader;

    static $apiAutoloaderRegistered = false;
    if (!$apiAutoloaderRegistered) {
        $loader = new Api\System\Library\Support\Autoloader($apiBaseDir);
        $loader->register();
        $apiAutoloaderRegistered = true;
    }

    if (class_exists(Api\System\Library\Support\EnvLoader::class)) {
        Api\System\Library\Support\EnvLoader::loadFiles([
            dirname($apiBaseDir) . '/.env',
            $apiBaseDir . '/.env',
            dirname($apiBaseDir) . '/.env.local',
            $apiBaseDir . '/.env.local',
        ]);
    }

    $databaseConfigPath = $apiBaseDir . '/config/database.php';
    if (!is_file($databaseConfigPath)) {
        return null;
    }

    $databaseConfig = require $databaseConfigPath;
    if (!is_array($databaseConfig)) {
        return null;
    }

    $localDbConfigPath = $apiBaseDir . '/config/database.local.php';
    if (is_file($localDbConfigPath)) {
        $localOverride = require $localDbConfigPath;
        if (is_array($localOverride)) {
            $databaseConfig = array_replace_recursive($databaseConfig, $localOverride);
        }
    }

    $default = (string)($databaseConfig['default'] ?? 'sqlite');
    $connections = is_array($databaseConfig['connections'] ?? null) ? $databaseConfig['connections'] : [];
    $connection = is_array($connections[$default] ?? null) ? $connections[$default] : [];

    $driver = strtolower((string)($connection['driver'] ?? 'sqlite'));

    try {
        if ($driver === 'sqlite') {
            $databaseFile = (string)($connection['database'] ?? '');
            if ($databaseFile === '') {
                $storageBase = (string)(getenv('CRM_STORAGE_BASE') ?: dirname($apiBaseDir) . '/../storage_api');
                $databaseFile = rtrim($storageBase, '/\\') . '/temp/crm.sqlite';
            }
            if (!is_file($databaseFile)) {
                return null;
            }
            $pdo = new PDO('sqlite:' . $databaseFile);
        } elseif ($driver === 'mysql') {
            $pdo = new PDO(
                sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    (string)($connection['host'] ?? '127.0.0.1'),
                    (int)($connection['port'] ?? 3306),
                    (string)($connection['database'] ?? ''),
                    (string)($connection['charset'] ?? 'utf8mb4')
                ),
                (string)($connection['username'] ?? ''),
                (string)($connection['password'] ?? '')
            );
        } elseif ($driver === 'pgsql') {
            $pdo = new PDO(
                sprintf(
                    'pgsql:host=%s;port=%d;dbname=%s',
                    (string)($connection['host'] ?? '127.0.0.1'),
                    (int)($connection['port'] ?? 5432),
                    (string)($connection['database'] ?? '')
                ),
                (string)($connection['username'] ?? ''),
                (string)($connection['password'] ?? '')
            );
        } else {
            return null;
        }

        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (\Throwable $e) {
        \Api\System\Library\Support\AppLog::error('[index::crmWebApiDbConnect] ' . $e->getMessage());
        return null;
    }
}
}

function crmWebApiSessionCookieIsValid(string $sessionToken, string $webBaseDir): bool
{
    $sessionToken = trim($sessionToken);
    if ($sessionToken === '' || strlen($sessionToken) > 4096) {
        return false;
    }

    $pdo = crmWebApiDbConnect($webBaseDir);
    if ($pdo === null) {
        return false;
    }

    $tokenHash = hash('sha256', $sessionToken);
    $stmt = $pdo->prepare(
        'SELECT us.id
          FROM user_sessions us
          INNER JOIN users u ON u.id = us.user_id
          WHERE us.token_hash = :token_hash
            AND us.revoked_at IS NULL
            AND us.expires_at > :now
            AND u.is_active = 1
            AND u.deleted_at IS NULL
          LIMIT 1'
    );
    if ($stmt === false) {
        return false;
    }
    $stmt->execute([
        'token_hash' => $tokenHash,
        'now' => gmdate('Y-m-d H:i:s'),
    ]);

    return (bool)$stmt->fetchColumn();
}

/**
 * Cheap page-shell check mirroring the API's is_external gate (App::run(),
 * 'external_ok' route flag). External guest (client portal) sessions must not
 * even get the page shell for internal-only routes — see $externalAllowedRoutes.
 */
function crmWebApiIsExternalUser(string $sessionToken, string $webBaseDir): bool
{
    $sessionToken = trim($sessionToken);
    if ($sessionToken === '' || strlen($sessionToken) > 4096) {
        return false;
    }

    $pdo = crmWebApiDbConnect($webBaseDir);
    if ($pdo === null) {
        return false;
    }

    $tokenHash = hash('sha256', $sessionToken);
    $stmt = $pdo->prepare(
        'SELECT u.is_external
          FROM user_sessions us
          INNER JOIN users u ON u.id = us.user_id
          WHERE us.token_hash = :token_hash
            AND us.revoked_at IS NULL
            AND us.expires_at > :now
            AND u.is_active = 1
            AND u.deleted_at IS NULL
          LIMIT 1'
    );
    if ($stmt === false) {
        return false;
    }
    $stmt->execute([
        'token_hash' => $tokenHash,
        'now' => gmdate('Y-m-d H:i:s'),
    ]);

    return (int)$stmt->fetchColumn() === 1;
}

/**
 * External guest role for the current session: 'observer' (client) or
 * 'executor' (freelancer). Empty string for internal users / unknown.
 * Templates use it to decide which write controls to render — the observer
 * role is read-only, while the executor may log worklogs and upload files
 * (mirrors the API's external_write_ok / external_executor_ok gate).
 */
function crmWebApiExternalRole(string $sessionToken, string $webBaseDir): string
{
    $sessionToken = trim($sessionToken);
    if ($sessionToken === '' || strlen($sessionToken) > 4096) {
        return '';
    }

    $pdo = crmWebApiDbConnect($webBaseDir);
    if ($pdo === null) {
        return '';
    }

    $tokenHash = hash('sha256', $sessionToken);
    $stmt = $pdo->prepare(
        'SELECT u.external_role
          FROM user_sessions us
          INNER JOIN users u ON u.id = us.user_id
          WHERE us.token_hash = :token_hash
            AND us.revoked_at IS NULL
            AND us.expires_at > :now
            AND u.is_active = 1
            AND u.deleted_at IS NULL
            AND u.is_external = 1
          LIMIT 1'
    );
    if ($stmt === false) {
        return '';
    }
    $stmt->execute([
        'token_hash' => $tokenHash,
        'now' => gmdate('Y-m-d H:i:s'),
    ]);

    $role = (string)$stmt->fetchColumn();
    return $role === 'executor' ? 'executor' : ($role === 'observer' ? 'observer' : '');
}

/**
 * True when the session belongs to a root actor (users.is_root flag or the
 * super_admin role) — mirrors the root detection used by the API auth layer.
 * System log pages gate on this because every LogsController action is
 * root-only: a non-root holder of logs.view must get 403 at the shell
 * instead of a page whose every tab answers 403.
 */
function crmWebApiIsRootUser(string $sessionToken, string $webBaseDir): bool
{
    $sessionToken = trim($sessionToken);
    if ($sessionToken === '' || strlen($sessionToken) > 4096) {
        return false;
    }

    $pdo = crmWebApiDbConnect($webBaseDir);
    if ($pdo === null) {
        return false;
    }

    $tokenHash = hash('sha256', $sessionToken);
    $stmt = $pdo->prepare(
        'SELECT (u.is_root = 1 OR EXISTS (
                  SELECT 1
                    FROM user_roles ur
                    INNER JOIN roles r ON r.id = ur.role_id
                   WHERE ur.user_id = u.id
                     AND r.code = :root_role
                 )) AS is_root
           FROM user_sessions us
           INNER JOIN users u ON u.id = us.user_id
          WHERE us.token_hash = :token_hash
            AND us.revoked_at IS NULL
            AND us.expires_at > :now
            AND u.is_active = 1
            AND u.deleted_at IS NULL
          LIMIT 1'
    );
    if ($stmt === false) {
        return false;
    }
    $stmt->execute([
        'token_hash' => $tokenHash,
        'now' => gmdate('Y-m-d H:i:s'),
        'root_role' => 'super_admin',
    ]);

    $isRoot = $stmt->fetchColumn();
    return $isRoot !== false && (int)$isRoot === 1;
}

function crmWebApiCheckAnyPermission(string $sessionToken, array $permissions, string $webBaseDir): bool
{
    $sessionToken = trim($sessionToken);
    $permissions = array_values(array_unique(array_filter(array_map(
        static fn($permission): string => trim((string)$permission),
        $permissions
    ), static fn(string $permission): bool => $permission !== '')));

    if ($sessionToken === '' || strlen($sessionToken) > 4096 || $permissions === []) {
        return false;
    }

    $pdo = crmWebApiDbConnect($webBaseDir);
    if ($pdo === null) {
        return false;
    }

    $tokenHash = hash('sha256', $sessionToken);
    $now = gmdate('Y-m-d H:i:s');

    // Root role mirrors AuthService root detection: users with the super_admin
    // role bypass all permission checks even when the users is_root flag is
    // stale or missing (self-hosted installs may carry both). Other admin-like
    // roles must map their permissions through role_permissions — the same
    // source the API auth layer uses (see the permission query below).
    $rootRoles = ['super_admin'];
    $rootRolePlaceholders = [];
    foreach ($rootRoles as $i => $rootRole) {
        $rootRolePlaceholders[':root_role' . $i] = $rootRole;
    }

    // Root check: root user (flag or root role) bypasses all permission checks.
    // All placeholders are named: PDO rejects a mix of named and positional
    // parameters in a single statement (HY093).
    $sessionStmt = $pdo->prepare(
        'SELECT (u.is_root = 1 OR EXISTS (
                  SELECT 1
                    FROM user_roles ur
                    INNER JOIN roles r ON r.id = ur.role_id
                   WHERE ur.user_id = u.id
                     AND r.code IN (' . implode(',', array_keys($rootRolePlaceholders)) . ')
                )) AS is_root
          FROM user_sessions us
          INNER JOIN users u ON u.id = us.user_id
          WHERE us.token_hash = :token_hash
            AND us.revoked_at IS NULL
            AND us.expires_at > :now
            AND u.is_active = 1
            AND u.deleted_at IS NULL
          LIMIT 1'
    );
    if ($sessionStmt === false) {
        return false;
    }
    $sessionStmt->execute(array_merge(
        ['token_hash' => $tokenHash, 'now' => $now],
        $rootRolePlaceholders
    ));

    if ((bool)$sessionStmt->fetchColumn()) {
        return true;
    }

    // Any-listed permission grants access (same semantics as the API
    // withPermissionAny / MenuController gating). Named placeholders only.
    $permissionPlaceholders = [];
    foreach ($permissions as $i => $permission) {
        $permissionPlaceholders[':perm' . $i] = $permission;
    }

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) > 0
          FROM user_sessions us
          INNER JOIN users u ON u.id = us.user_id
          INNER JOIN user_roles ur ON ur.user_id = u.id
          INNER JOIN roles r ON r.id = ur.role_id
          INNER JOIN role_permissions rp ON rp.role_id = r.id
          INNER JOIN permissions p ON p.id = rp.permission_id
          WHERE us.token_hash = :token_hash
            AND us.revoked_at IS NULL
            AND us.expires_at > :now
            AND u.is_active = 1
            AND u.deleted_at IS NULL
            AND p.code IN (' . implode(',', array_keys($permissionPlaceholders)) . ')
          LIMIT 1'
    );
    if ($stmt === false) {
        return false;
    }

    $stmt->execute(array_merge(
        ['token_hash' => $tokenHash, 'now' => $now],
        $permissionPlaceholders
    ));

    return (bool)$stmt->fetchColumn();
}

function crmWebInitModuleSystem(string $webBaseDir, Web\System\Core\Router $router): void
{
    $projectRoot = dirname($webBaseDir);

    $apiAutoloaderFile = $projectRoot . '/api/system/library/support/Autoloader.php';
    if (!is_file($apiAutoloaderFile)) {
        return;
    }
    require_once $apiAutoloaderFile;

    if (!class_exists(\Api\System\Library\Support\Autoloader::class)) {
        return;
    }

    $apiAutoloader = new \Api\System\Library\Support\Autoloader($projectRoot . '/api');
    $apiAutoloader->register();

    if (class_exists(\Api\System\Library\Support\EnvLoader::class)) {
        \Api\System\Library\Support\EnvLoader::loadFiles([
            $projectRoot . '/.env',
            $projectRoot . '/api/.env',
            $projectRoot . '/.env.local',
        ]);
    }

    if (!class_exists(\Api\System\Library\Module\PluginManager::class)) {
        return;
    }

    $pluginManager = new \Api\System\Library\Module\PluginManager($projectRoot);
    $pluginManager->discover();

    $moduleAutoloader = new \Api\System\Library\Module\ModuleAutoloader($projectRoot);
    $moduleAutoloader->register();

    // Load only modules enabled in the registry (is_active = 1), mirroring the
    // API bootstrap. Disabled/uninstalled modules must not contribute assets
    // (css/js) or web routes to any page. If the DB or the registry table is
    // unavailable (fresh install, missing .env), fall back to loading every
    // discovered module so the installer and pre-install pages keep working.
    $registryReadOk = false;
    $activeModuleNames = [];
    $pdo = crmWebApiDbConnect($webBaseDir);
    if ($pdo !== null) {
        try {
            $stmt = $pdo->query('SELECT module_name FROM module_registry WHERE is_active = 1');
            $activeModuleNames = $stmt ? array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'module_name') : [];
            $registryReadOk = true;
        } catch (\Throwable $e) {
            \Api\System\Library\Support\AppLog::error('[web] module registry read failed, falling back to all modules: ' . $e->getMessage());
        }

        // Register server-side PHP error logging (web pages). Best-effort:
        // the service itself no-ops when the table does not exist yet.
        // Publish the application logger for web-side code: without it AppLog
        // falls back to \Api\System\Library\Support\AppLog::error(), which stock PHP-FPM discards.
        if (class_exists(\Api\System\Library\Support\AppLog::class)) {
            try {
                $apiBaseDir = dirname($webBaseDir) . '/api';
                $webLoggingConfig = new \Api\System\Library\Config();
                $webLoggingConfig->load($apiBaseDir . '/config/logging.php', 'logging');
                $webLoggingLocal = $apiBaseDir . '/config/logging.local.php';
                if (is_file($webLoggingLocal)) {
                    $webLoggingOverride = require $webLoggingLocal;
                    if (is_array($webLoggingOverride)) {
                        $webLoggingConfig->merge('logging', $webLoggingOverride);
                    }
                }
                \Api\System\Library\Support\AppLog::bootFromConfig($webLoggingConfig);
            } catch (\Throwable $e) {
                // best-effort — never block page rendering on logger setup
            }
        }

        if (class_exists(\Api\System\Library\Service\ServerErrorService::class)) {
            try {
                \Api\System\Library\Service\ServerErrorService::register($pdo);
            } catch (\Throwable $e) {
                // best-effort — never block page rendering on logger setup
            }
        }
    }

    $discovered = $pluginManager->getDiscovered();
    foreach ($discovered as $name => $manifest) {
        // Honor the registry whenever it was readable — an empty registry means
        // no modules are installed, so none should be loaded.
        if ($registryReadOk && !in_array($name, $activeModuleNames, true)) {
            continue;
        }
        $pluginManager->load($name);
        $moduleAutoloader->registerModule($manifest->name, $manifest->vendor);
    }

    $webHookManager = new Web\System\Hook\HookManager();
    Web\System\Core\Controller::setWebHookManager($webHookManager);

    $positionRegistry = new Web\System\Module\PositionRegistry();
    Web\System\Module\PositionRegistry::setInstance($positionRegistry);

    $assetManager = new Web\System\Module\ModuleAssetManager($pluginManager, $projectRoot);
    $assetManager->collect();

    Web\System\Core\Controller::setModuleAssets(
        $assetManager->getCssFiles(),
        $assetManager->getJsFiles(),
        $assetManager->getCssRoutes(),
        $assetManager->getJsRoutes()
    );

    $active = $pluginManager->getActive();
    foreach ($active as $name => $manifest) {
        if ($manifest->webRoutes !== null) {
            $moduleDir = $pluginManager->getModulesDir() . '/' . $manifest->name;
            $routeFile = $moduleDir . '/' . $manifest->webRoutes;
            $realModuleDir = realpath($moduleDir);
            $realRouteFile = realpath($routeFile);
            if ($realModuleDir !== false && $realRouteFile !== false
                && str_starts_with($realRouteFile, $realModuleDir . DIRECTORY_SEPARATOR)
                && is_file($realRouteFile)) {
                $moduleRoutes = require $realRouteFile;
                if (is_array($moduleRoutes) && $moduleRoutes !== []) {
                    $router->addRoutes($moduleRoutes);
                }
            }
        }

        // Content injection positions: manifest "positions" maps a position
        // name to a list of {renderer, priority} class::method strings.
        foreach ($manifest->positions as $positionName => $handlers) {
            if (!is_array($handlers)) {
                continue;
            }
            foreach ($handlers as $entry) {
                $renderer = Web\System\Module\ModuleExtensionResolver::resolveCallable(
                    $entry['renderer'] ?? ''
                );
                if ($renderer !== null) {
                    $positionKey = '';
                    if ((string)$positionName === 'task.detail.sidebar') {
                        $positionKey = trim((string)($entry['key'] ?? ''));
                        if ($positionKey === '') {
                            $positionKey = Web\System\Module\PositionRegistry::deriveBlockKey(
                                (string)($entry['renderer'] ?? '')
                            );
                        }
                    }
                    $positionRegistry->register((string)$positionName, $renderer, (int)($entry['priority'] ?? 10), $positionKey);
                }
            }
        }

        // Web hooks: manifest "web_hooks" maps a hook name to a list of
        // {handler, priority} class::method strings.
        foreach ($manifest->webHooks as $hookName => $handlers) {
            if (!is_array($handlers)) {
                continue;
            }
            foreach ($handlers as $entry) {
                $handler = Web\System\Module\ModuleExtensionResolver::resolveCallable(
                    $entry['handler'] ?? ''
                );
                if ($handler !== null) {
                    $webHookManager->register((string)$hookName, $handler, (int)($entry['priority'] ?? 10));
                }
            }
        }
    }
}

/**
 * Server-side route guard for protected pages.
 * Web remains an MPA shell; API auth/RBAC stays the source of truth for data access.
 */
$publicRoutes = [
    'login',
    'password-reset-request',
    'password-reset-confirm',
    'invitation-accept',
    'external-accept',
    // The sidebar/login logo has to render on the (unauthenticated) login
    // screen; the file name is 128 bits of randomness, so it is unguessable.
    'branding-logo',
    // Public intake forms are deliberately open to visitors; submissions are
    // validated and rate-limited by the crm.public-forms API module.
    'public-form',
];

$isPublic = in_array($route, $publicRoutes, true)
    || str_ends_with($route, '.css')
    || str_ends_with($route, '.js')
    || str_ends_with($route, '.svg')
    || str_ends_with($route, '.png')
    || str_ends_with($route, '.ico')
    || str_ends_with($route, '.woff2')
    || str_ends_with($route, '.woff')
    || str_ends_with($route, '.ttf')
    || str_ends_with($route, '.map');

// Server-side auth check for protected pages
if (!$isPublic) {
    $sessionCookieName = trim((string)(getenv('CRM_API_SESSION_COOKIE') ?: 'crm_api_session'));
    $sessionToken = trim((string)($_COOKIE[$sessionCookieName] ?? ''));

    $isAuthenticated = false;
    if ($sessionToken !== '') {
        $isAuthenticated = crmWebApiSessionCookieIsValid($sessionToken, $baseDir);
    }

    if (!$isAuthenticated) {
        $redirectRoute = 'dashboard';
        if (isset($routes[$route]) && $route !== 'login') {
            $redirectRoute = $route;
        }

        $loginEntry = str_replace('\\', '/', trim((string)($_SERVER['SCRIPT_NAME'] ?? '')));
        if ($loginEntry === '') {
            // Relative to this entry point so a subdirectory install keeps
            // working even when the server does not populate SCRIPT_NAME.
            $loginEntry = './index.php';
        } elseif (str_starts_with($loginEntry, '//')) {
            $loginEntry = '/' . ltrim($loginEntry, '/');
        }

        // Preserve deep-link parameters (?task=TASK-155, record ids, search
        // filters) across sign-in. Only scalar request parameters are carried;
        // routing/auth parameters are dropped and the login form re-applies the
        // rest after a successful sign-in. Without this a shared short task
        // link would drop its key and land the user on an empty page.
        $carryParams = $_GET;
        unset(
            $carryParams['route'],
            $carryParams['_route_'],
            $carryParams['redirect'],
            $carryParams['return_route'],
            $carryParams['redirect_query']
        );
        $carryParams = array_filter(
            $carryParams,
            static fn(mixed $value): bool => is_scalar($value) && trim((string)$value) !== ''
        );
        $carryQuery = http_build_query($carryParams);
        if ($carryQuery === '' || strlen($carryQuery) > 1000) {
            $carryQuery = '';
        }

        $loginUrl = $loginEntry . '?route=login&redirect=' . rawurlencode($redirectRoute);
        if ($carryQuery !== '') {
            $loginUrl .= '&redirect_query=' . rawurlencode($carryQuery);
        }
        header('Location: ' . $loginUrl, true, 302);
        exit;
    }
}

// Additional permission check for protected routes.
// Admin/privileged pages mirror their API routes' required_permissions so that
// a user without the underlying rights gets a 403 at the page shell instead of
// an empty page full of API errors. Any-listed permission grants access (like
// the API withPermissionAny / MenuController gating).
$adminRoutePermissions = [
    // Admin hub: it renders the users/roles summary, KPI widgets (logs.view)
    // and API-keys KPI (api_client.view), so any of those grants the shell.
    'admin' => ['user.view', 'role.view', 'logs.view', 'api_client.view'],
    'admin-users' => ['user.view'],
    'admin-roles' => ['role.view'],
    'admin-statuses' => ['task.manage'],
    'admin-priorities' => ['task.manage'],
    'admin-tags' => ['task.manage'],
    'admin-logs' => ['logs.view'],
    'admin-api-clients' => ['api_client.view'],
    'admin-settings' => ['settings.manage'],
    // SEC (2026-10 audit): installing a language pack is its own grantable
    // permission (language_pack.install), so the page opens for that holder
    // too; toggle/default/export/delete stay gated by settings.manage on the
    // API side.
    'admin-languages' => ['settings.manage', 'language_pack.install'],
    // Finance / rates (TZ 8.1, 8.2): page shell mirrors the API permission gate.
    'my-earnings' => ['finance.rate.view_own_payout'],
    'rate-cards' => ['finance.ratecard.manage'],
    // Jobs queue aggregates import/export/AI-job lists plus ops endpoints.
    'admin-jobs' => ['logs.view', 'import.manage', 'export.manage', 'ai.view_cron_results'],
    'admin-ai' => ['ai.admin'],
    'admin-workflow' => ['settings.manage'],
    'admin-agent-playbooks' => ['settings.manage'],
    'admin-agent-observability' => ['logs.view', 'settings.manage'],
    'project-lessons' => ['project.manage', 'project.view'],
    'admin-sla' => ['settings.manage'],
    'admin-custom-fields' => ['settings.manage'],
    'admin-calendar' => ['settings.manage'],
    // Knowledge admin pages map to the knowledge.admin permission seeded by
    // KnowledgeBaseMigration (see KnowledgeController::actorCanManagePermissions).
    'admin-knowledge' => ['knowledge.admin'],
    'admin-templates' => ['task.manage', 'project.manage'],
    'admin-webhooks' => ['webhook.manage'],
    // Recurring task templates live in the admin hub; their API is task-scoped.
    'recurring' => ['task.manage'],
    'admin-modules' => ['settings.manage', 'module.install'],
    'admin-modules-install' => ['module.install'],
    'admin-module-detail' => ['settings.manage', 'module.install'],
    'admin-updates' => ['settings.manage'],
    // Estimate sets/options are project-scoped: /api/v1/estimate-sets etc.
    // require project.manage (there is no estimate.* permission code).
    'admin-estimates' => ['project.manage'],
    'organizations' => ['organization.manage'],
    'recycle-bin' => ['recycle_bin.manage'],
    'approvals' => ['approval.manage'],
    'intake' => ['intake.view'],
    'intake-detail' => ['intake.view'],
    'project-modules' => ['project.manage'],
    // Core features gated by permissions: shell 403s when the API would deny.
    'ideas' => ['idea.view'],
    'specs' => ['spec.view'],
    'chat' => ['chat.use'],
    'module-ecommerce-gateway' => ['task.manage', 'project.manage'],
    'module-public-forms' => ['settings.view'],
];

if (isset($adminRoutePermissions[$route])) {
    $sessionCookieName = trim((string)(getenv('CRM_API_SESSION_COOKIE') ?: 'crm_api_session'));
    $sessionToken = trim((string)($_COOKIE[$sessionCookieName] ?? ''));
    $hasPermission = crmWebApiCheckAnyPermission($sessionToken, $adminRoutePermissions[$route], $baseDir);
    if (!$hasPermission) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo \Web\System\I18n\EarlyResponse::forbiddenPage($baseDir);
        exit;
    }
}

// System logs are strictly root-only (mirrors the is_root gate in every
// LogsController action): cross-user activity, infrastructure details and
// stack traces must never reach a non-root actor, even one holding logs.view.
if ($route === 'admin-logs') {
    $sessionCookieName = trim((string)(getenv('CRM_API_SESSION_COOKIE') ?: 'crm_api_session'));
    $logsSessionToken = trim((string)($_COOKIE[$sessionCookieName] ?? ''));
    if (!crmWebApiIsRootUser($logsSessionToken, $baseDir)) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo \Web\System\I18n\EarlyResponse::forbiddenPage($baseDir);
        exit;
    }
}

// External guest users (client portal): hard page-shell allowlist mirroring
// the API's is_external route gate (App::run(), 'external_ok'). Every other
// protected route — including ones with no entry in $adminRoutePermissions,
// like 'dashboard' or 'kanban' — 403s at the shell for an external actor so
// they never see internal page chrome, even before any API call runs.
$externalAllowedRoutes = ['projects', 'project-detail', 'tasks', 'task-detail', 'task', 'notifications', 'profile', 'my-earnings'];
$crmIsExternalUser = false;
$crmExternalRole = '';
if (!$isPublic) {
    $sessionCookieName = trim((string)(getenv('CRM_API_SESSION_COOKIE') ?: 'crm_api_session'));
    $sessionToken = trim((string)($_COOKIE[$sessionCookieName] ?? ''));
    $crmIsExternalUser = crmWebApiIsExternalUser($sessionToken, $baseDir);
    $crmExternalRole = crmWebApiExternalRole($sessionToken, $baseDir);

    if ($crmIsExternalUser && !in_array($route, $externalAllowedRoutes, true)) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo \Web\System\I18n\EarlyResponse::forbiddenPage($baseDir);
        exit;
    }
}

// Exposed to templates as $is_external_user (see Core\Controller::render()).
// Pages an external guest IS allowed to open still contain internal-only
// blocks — estimates, worklogs, activity, subtasks, AI, sticky notes. Their JS
// initialises from the DOM, so rendering those containers would fire a burst of
// requests the API answers with 403 and leave dead widgets on the page. The
// template skips them instead.
$GLOBALS['crm_is_external_user'] = $crmIsExternalUser;
$GLOBALS['crm_external_role'] = $crmExternalRole;

$router = new Web\System\Core\Router($routes, $baseDir);

crmWebInitModuleSystem($baseDir, $router);

try {
    $router->dispatch($route);
} catch (\Throwable $e) {
    // A page failed to render (PHP exception, DB hiccup, FPM blip). Instead of
    // a bare 500 screen, serve a lightweight recoverable page that retries the
    // navigation on its own a few times and then offers a manual refresh. The
    // service worker (/web/push-sw.js) already retries navigations before this
    // code even runs on browsers where it is registered; this catch is the
    // fallback for every other environment (no SW, first load, login page).
    \Api\System\Library\Support\AppLog::error('[web] page render failed (' . $route . '): ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo \Web\System\I18n\EarlyResponse::serverErrorPage($baseDir);
    exit;
}

<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Public OAuth 2.1 contract check (SQLite in-memory, no external services).
 *
 * Exercises the OAuth authorization server flow used by MCP clients:
 * discovery metadata, public PKCE S256 client registration, redirect and
 * resource validation, scope restriction (never root), hashed one-time codes
 * and tokens, token rotation and revocation.
 */

require_once __DIR__ . '/../system/library/support/Autoloader.php';

use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Service\OAuthService;
use Api\System\Library\Support\Autoloader;

$apiRoot = dirname(__DIR__);
(new Autoloader($apiRoot))->register();

$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};
$b64url = static fn(string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

try {
    $routes = require $apiRoot . '/config/routes.php';
    $byPattern = [];
    foreach ($routes as $route) {
        $byPattern[(string)($route['pattern'] ?? '')] = $route;
    }
    foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-authorization-server', '/oauth/register', '/oauth/token', '/oauth/revoke'] as $pattern) {
        $check(isset($byPattern[$pattern]), 'OAuth route is not registered: ' . $pattern);
    }

    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, public_id TEXT UNIQUE, login TEXT, email TEXT, full_name TEXT, locale TEXT DEFAULT "en-gb", is_root INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, is_external INTEGER DEFAULT 0, external_role TEXT DEFAULT "observer", deleted_at TEXT NULL)');
    $pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, public_id TEXT UNIQUE, code TEXT UNIQUE, title TEXT)');
    $pdo->exec('CREATE TABLE permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, public_id TEXT UNIQUE, code TEXT UNIQUE, title TEXT)');
    $pdo->exec('CREATE TABLE role_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, role_id INTEGER, permission_id INTEGER)');
    $pdo->exec('CREATE TABLE user_roles (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, role_id INTEGER)');
    $pdo->exec('CREATE TABLE oauth_clients (id INTEGER PRIMARY KEY AUTOINCREMENT, public_id TEXT UNIQUE, client_id TEXT UNIQUE, client_name TEXT, redirect_uris TEXT, grant_types TEXT, scopes TEXT NULL, token_endpoint_auth_method TEXT, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)');
    $pdo->exec('CREATE TABLE oauth_authorization_codes (id INTEGER PRIMARY KEY AUTOINCREMENT, public_id TEXT UNIQUE, code_hash TEXT UNIQUE, client_id TEXT, user_id INTEGER, redirect_uri TEXT, scope TEXT, code_challenge TEXT, code_challenge_method TEXT, resource TEXT, expires_at TEXT, consumed_at TEXT NULL, created_at TEXT)');
    $pdo->exec('CREATE TABLE oauth_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, public_id TEXT UNIQUE, client_id TEXT, user_id INTEGER, access_token_hash TEXT UNIQUE, refresh_token_hash TEXT NULL UNIQUE, scope TEXT, resource TEXT, access_expires_at TEXT, refresh_expires_at TEXT NULL, revoked_at TEXT NULL, created_at TEXT, updated_at TEXT)');

    $pdo->exec("INSERT INTO users (id, public_id, login, email, full_name, is_root, is_active, is_external) VALUES
        (1, 'usr_member', 'member', 'm@test', 'Member User', 0, 1, 0),
        (2, 'usr_root', 'root', 'root@test', 'Root User', 1, 1, 0)");
    $pdo->exec("INSERT INTO roles (id, public_id, code, title) VALUES (1, 'rol_member', 'member', 'Member')");
    $pdo->exec("INSERT INTO permissions (id, public_id, code, title) VALUES
        (1, 'prm_tv', 'task.view', 'Task view'), (2, 'prm_tm', 'task.manage', 'Task manage'),
        (3, 'prm_pv', 'project.view', 'Project view')");
    $pdo->exec('INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 1), (1, 3)');
    $pdo->exec('INSERT INTO user_roles (user_id, role_id) VALUES (1, 1)');

    $service = new OAuthService($pdo, new JsonLogger([]), 3600, 86400, 600);
    $base = 'https://crm.test';
    $member = ['id' => 1, 'is_root' => 0];
    $root = ['id' => 2, 'is_root' => 1];

    $prm = $service->protectedResourceMetadata($base, $base);
    $check(($prm['resource'] ?? '') === $base && ($prm['authorization_servers'] ?? []) === [$base], 'PRM advertises canonical resource and authorization server');
    $as = $service->authorizationServerMetadata($base);
    $check(($as['code_challenge_methods_supported'] ?? []) === ['S256'], 'AS metadata requires PKCE S256');
    $check(($as['token_endpoint_auth_methods_supported'] ?? []) === ['none'], 'AS metadata supports public clients only');
    $check(($as['authorization_response_iss_parameter_supported'] ?? false) === true, 'AS metadata advertises RFC 9207 iss');
    $check(in_array('task.view', $as['scopes_supported'] ?? [], true), 'AS metadata exposes known permission scopes');

    foreach (['http://evil.example/cb', 'javascript:alert(1)', 'https://client.example/cb#frag'] as $badUri) {
        $bad = $service->registerClient(['client_name' => 'Bad', 'redirect_uris' => [$badUri]]);
        $check(($bad['ok'] ?? true) === false && ($bad['error'] ?? '') === 'invalid_redirect_uri', 'unsafe redirect URI rejected: ' . $badUri);
    }
    $badAuth = $service->registerClient(['client_name' => 'Secret', 'redirect_uris' => ['https://client.example/cb'], 'token_endpoint_auth_method' => 'client_secret_basic']);
    $check(($badAuth['ok'] ?? true) === false, 'confidential auth method rejected');
    $badScope = $service->registerClient(['client_name' => 'BadScope', 'redirect_uris' => ['https://client.example/cb'], 'scope' => 'task.view unknown.scope']);
    $check(($badScope['ok'] ?? true) === false, 'unknown scope rejected at registration');

    $reg = $service->registerClient([
        'client_name' => 'CI PKCE Client',
        'redirect_uris' => ['http://localhost:8765/callback', 'https://client.example/cb'],
        'scope' => 'task.view project.view',
    ]);
    $check(($reg['ok'] ?? false) === true && str_starts_with((string)($reg['client']['client_id'] ?? ''), 'ocl_'), 'public PKCE client registers');
    $clientId = (string)($reg['client']['client_id'] ?? '');
    $redirect = 'http://localhost:8765/callback';
    $verifier = str_repeat('v', 64);
    $challenge = $b64url(hash('sha256', $verifier, true));
    $params = [
        'client_id' => $clientId, 'redirect_uri' => $redirect, 'response_type' => 'code',
        'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        'scope' => 'task.view project.view', 'state' => 'state-ci', 'resource' => $base,
    ];
    $valid = $service->validateAuthorizationRequest($params, $member, $base);
    $check(($valid['ok'] ?? false) === true && ($valid['scopes'] ?? []) === ['task.view', 'project.view'], 'valid PKCE authorization request accepted');
    $badRedirect = $service->validateAuthorizationRequest(array_merge($params, ['redirect_uri' => 'https://evil.example/cb']), $member, $base);
    $check(($badRedirect['ok'] ?? true) === false && ($badRedirect['redirect'] ?? null) === null, 'unregistered redirect URI rejected without redirect');
    $badResource = $service->validateAuthorizationRequest(array_merge($params, ['resource' => 'https://other.example']), $member, $base);
    $check(($badResource['ok'] ?? true) === false && ($badResource['error'] ?? '') === 'invalid_target', 'foreign resource indicator rejected');
    $forbiddenScope = $service->validateAuthorizationRequest(array_merge($params, ['scope' => 'task.view task.manage']), $member, $base);
    $check(($forbiddenScope['ok'] ?? true) === false && ($forbiddenScope['error'] ?? '') === 'invalid_scope', 'scope above user rights rejected');
    $rootScope = $service->validateAuthorizationRequest(array_merge($params, ['scope' => 'task.manage']), $root, $base);
    $check(($rootScope['ok'] ?? true) === false, 'root is constrained by client registered scopes');
    $defaultScope = $service->validateAuthorizationRequest(array_merge($params, ['scope' => '']), $member, $base);
    $check(($defaultScope['ok'] ?? false) === true && !in_array('task.manage', $defaultScope['scopes'] ?? [], true), 'empty scope defaults to read-only view scopes');

    $issued = $service->createAuthorizationCode($params, $member, $base);
    $check(($issued['ok'] ?? false) === true, 'authorization code issued');
    parse_str((string)parse_url((string)($issued['redirect'] ?? ''), PHP_URL_QUERY), $query);
    $code = (string)($query['code'] ?? '');
    $check(str_starts_with($code, 'oac_') && ($query['iss'] ?? '') === $base && ($query['state'] ?? '') === 'state-ci', 'authorization redirect includes code, state and RFC 9207 iss');
    $storedCode = (string)$pdo->query('SELECT code_hash FROM oauth_authorization_codes ORDER BY id DESC LIMIT 1')->fetchColumn();
    $check($storedCode !== $code && hash_equals($storedCode, hash('sha256', $code)), 'authorization code stored hashed only');

    $wrongVerifier = $service->exchangeAuthorizationCode([
        'code' => $code, 'client_id' => $clientId, 'redirect_uri' => $redirect, 'code_verifier' => str_repeat('x', 64),
    ], $base);
    $check(($wrongVerifier['ok'] ?? true) === false && ($wrongVerifier['error'] ?? '') === 'invalid_grant', 'wrong PKCE verifier rejected');
    $tokens = $service->exchangeAuthorizationCode([
        'code' => $code, 'client_id' => $clientId, 'redirect_uri' => $redirect, 'code_verifier' => $verifier,
    ], $base);
    $check(($tokens['ok'] ?? false) === true && str_starts_with((string)($tokens['body']['access_token'] ?? ''), 'oat_'), 'valid PKCE exchange issues access token');
    $access = (string)($tokens['body']['access_token'] ?? '');
    $refresh = (string)($tokens['body']['refresh_token'] ?? '');
    $storedToken = $pdo->query('SELECT access_token_hash, refresh_token_hash FROM oauth_tokens ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $check(($storedToken['access_token_hash'] ?? '') !== $access && ($storedToken['refresh_token_hash'] ?? '') !== $refresh, 'access and refresh tokens stored hashed only');
    $reused = $service->exchangeAuthorizationCode([
        'code' => $code, 'client_id' => $clientId, 'redirect_uri' => $redirect, 'code_verifier' => $verifier,
    ], $base);
    $check(($reused['ok'] ?? true) === false && ($reused['error'] ?? '') === 'invalid_grant', 'authorization code is single-use');

    $auth = $service->authenticateAccessToken($access, $base);
    $check(is_array($auth) && ($auth['user']['is_root'] ?? true) === false && ($auth['user']['permission_codes'] ?? []) === ['task.view', 'project.view'] && ($auth['user']['scope_restricted'] ?? false) === true, 'OAuth token resolves scope-restricted non-root actor');
    $check($service->authenticateAccessToken($access, 'https://evil.test') === null, 'OAuth token rejected for another resource origin');

    $rootReg = $service->registerClient(['client_name' => 'Root Client', 'redirect_uris' => ['https://root-client.example/cb'], 'scope' => 'task.manage']);
    $rootClientId = (string)($rootReg['client']['client_id'] ?? '');
    $rootParams = array_merge($params, ['client_id' => $rootClientId, 'redirect_uri' => 'https://root-client.example/cb', 'scope' => 'task.manage']);
    $rootIssued = $service->createAuthorizationCode($rootParams, $root, $base);
    parse_str((string)parse_url((string)($rootIssued['redirect'] ?? ''), PHP_URL_QUERY), $rootQuery);
    $rootTokens = $service->exchangeAuthorizationCode([
        'code' => (string)($rootQuery['code'] ?? ''), 'client_id' => $rootClientId,
        'redirect_uri' => 'https://root-client.example/cb', 'code_verifier' => $verifier,
    ], $base);
    $rootAuth = $service->authenticateAccessToken((string)($rootTokens['body']['access_token'] ?? ''), $base);
    $check(is_array($rootAuth) && ($rootAuth['user']['is_root'] ?? true) === false && ($rootAuth['user']['permission_codes'] ?? []) === ['task.manage'], 'root user OAuth token is scope-restricted and never root');

    $refreshed = $service->refreshToken(['grant_type' => 'refresh_token', 'refresh_token' => $refresh, 'client_id' => $clientId], $base);
    $check(($refreshed['ok'] ?? false) === true && ($refreshed['body']['access_token'] ?? '') !== $access, 'refresh rotates tokens');
    $newAccess = (string)($refreshed['body']['access_token'] ?? '');
    $check($service->authenticateAccessToken($access, $base) === null, 'old access token rejected after rotation');
    $replay = $service->refreshToken(['grant_type' => 'refresh_token', 'refresh_token' => $refresh, 'client_id' => $clientId], $base);
    $check(($replay['ok'] ?? true) === false && ($replay['error'] ?? '') === 'invalid_grant', 'refresh replay rejected');
    $missingClient = $service->refreshToken(['grant_type' => 'refresh_token', 'refresh_token' => (string)($refreshed['body']['refresh_token'] ?? '')], $base);
    $check(($missingClient['ok'] ?? true) === false && ($missingClient['error'] ?? '') === 'invalid_request', 'refresh requires client_id');
    $revoked = $service->revokeToken(['token' => $newAccess, 'client_id' => $clientId]);
    $check(($revoked['ok'] ?? false) === true && $service->authenticateAccessToken($newAccess, $base) === null, 'revoked access token rejected');

    $webRoutes = (string)file_get_contents(dirname($apiRoot) . '/web/config/routes.php');
    $check(str_contains($webRoutes, 'oauth-authorize') || str_contains($webRoutes, 'OAuthAuthorizeController'), 'OAuth consent page route is registered');
} catch (Throwable $e) {
    $failures[] = 'OAuth contract crashed: ' . $e->getMessage();
}

if ($failures !== []) {
    fwrite(STDERR, "[FAIL] OAuth 2.1 contract:\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

echo "[OK] OAuth 2.1 contract: discovery, public PKCE registration, redirect/resource/scope checks, hashed single-use codes/tokens, never-root tokens, rotation and revocation verified.\n";
exit(0);

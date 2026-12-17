<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Logger\JsonLogger;
use PDO;
use PDOException;

/**
 * Minimal OAuth 2.1 resource/authorization server for MCP clients.
 *
 * Public clients use Authorization Code + PKCE (S256). Redirect URIs are
 * restricted to HTTPS or loopback HTTP, authorization codes are single-use,
 * and access/refresh tokens are stored only as SHA-256 hashes. OAuth tokens
 * are always scope-restricted to the requested CRM permission codes (never
 * root) and are accepted only for the MCP endpoint.
 */
final class OAuthService
{
    public const CLIENT_PREFIX = 'ocl_';
    public const CODE_PREFIX = 'oac_';
    public const ACCESS_PREFIX = 'oat_';
    public const REFRESH_PREFIX = 'ort_';

    private readonly int $accessTtl;
    private readonly int $refreshTtl;
    private readonly int $codeTtl;
    private readonly mixed $cimdFetcher;
    private readonly int $cimdCacheTtl;
    private ?array $knownScopes = null;

    public function __construct(
        private readonly PDO $pdo,
        private readonly ?JsonLogger $logger = null,
        ?int $accessTtl = null,
        ?int $refreshTtl = null,
        ?int $codeTtl = null,
        ?callable $cimdFetcher = null,
        ?int $cimdCacheTtl = null
    ) {
        $this->accessTtl = $this->clamp($accessTtl ?? (int)(getenv('CRM_OAUTH_ACCESS_TTL') ?: 3600), 300, 86400);
        $this->refreshTtl = $this->clamp($refreshTtl ?? (int)(getenv('CRM_OAUTH_REFRESH_TTL') ?: 2592000), 3600, 7776000);
        $this->codeTtl = $this->clamp($codeTtl ?? (int)(getenv('CRM_OAUTH_CODE_TTL') ?: 600), 60, 1800);
        $this->cimdFetcher = $cimdFetcher;
        $this->cimdCacheTtl = $this->clamp($cimdCacheTtl ?? (int)(getenv('CRM_OAUTH_CIMD_CACHE_TTL') ?: 3600), 300, 86400);
    }

    private function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }

    /** @param array<string,mixed> $server @param array<string,mixed> $headers */
    public static function baseUrl(array $server, array $headers): string
    {
        $https = strtolower((string)($server['HTTPS'] ?? ''));
        $proto = ($https !== '' && $https !== 'off' && $https !== '0') ? 'https' : 'http';
        foreach ($headers as $name => $value) {
            if (strtolower((string)$name) === 'x-forwarded-proto') {
                $forwarded = strtolower(trim((string)(is_array($value) ? ($value[0] ?? '') : $value)));
                if (in_array($forwarded, ['http', 'https'], true)) {
                    $proto = $forwarded;
                }
                break;
            }
        }
        $host = '';
        foreach ($headers as $name => $value) {
            if (strtolower((string)$name) === 'host') {
                $host = trim((string)(is_array($value) ? ($value[0] ?? '') : $value));
                break;
            }
        }
        if ($host === '') {
            $host = trim((string)($server['HTTP_HOST'] ?? $server['SERVER_NAME'] ?? 'localhost'));
        }
        if ($host === '' || preg_match('/[\s\r\n]/', $host) === 1) {
            $host = 'localhost';
        }
        return rtrim($proto . '://' . $host, '/');
    }

    /** @return list<string> */
    public function allowedResources(string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');
        return array_values(array_unique([
            $base,
            $base . '/api/index.php',
            $base . '/api/index.php?route=api/v1/mcp',
            $base . '/api/v1/mcp',
        ]));
    }

    /** @return list<string> */
    public function knownScopes(): array
    {
        if ($this->knownScopes !== null) {
            return $this->knownScopes;
        }
        try {
            $stmt = $this->pdo->query('SELECT code FROM permissions WHERE code IS NOT NULL ORDER BY code ASC');
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            $this->knownScopes = array_values(array_unique(array_filter(array_map('strval', $rows), static fn(string $c): bool => $c !== '')));
        } catch (\Throwable) {
            $this->knownScopes = [];
        }
        return $this->knownScopes;
    }

    /** @return list<array{code:string,title:string}> */
    public function scopeCatalog(): array
    {
        try {
            $stmt = $this->pdo->query('SELECT code, title FROM permissions WHERE code IS NOT NULL ORDER BY code ASC');
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            $out = [];
            foreach ($rows as $row) {
                $code = trim((string)($row['code'] ?? ''));
                if ($code !== '') {
                    $out[] = ['code' => $code, 'title' => (string)($row['title'] ?? $code)];
                }
            }
            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed> */
    public function protectedResourceMetadata(string $resource, string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');
        return [
            'resource' => $resource,
            'resource_name' => 'TropaTT CRM MCP',
            'authorization_servers' => [$base],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => $this->knownScopes(),
            'resource_documentation' => $base . '/api/index.php?route=api/v1/mcp',
        ];
    }

    /** @return array<string,mixed> */
    public function authorizationServerMetadata(string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');
        return [
            'issuer' => $base,
            'authorization_endpoint' => $base . '/web/index.php?route=oauth-authorize',
            'client_id_metadata_document_supported' => true,
            'token_endpoint' => $base . '/api/index.php?route=oauth/token',
            'registration_endpoint' => $base . '/api/index.php?route=oauth/register',
            'revocation_endpoint' => $base . '/api/index.php?route=oauth/revoke',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'authorization_response_iss_parameter_supported' => true,
            'token_endpoint_auth_methods_supported' => ['none'],
            'revocation_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => $this->knownScopes(),
            'service_documentation' => $base . '/api/index.php?route=docs',
            'resource_indicators_supported' => true,
        ];
    }

    /**
     * Dynamic Client Registration (RFC 7591) for public PKCE clients. DCR is
     * kept as a compatibility path; clients only ever get public identifiers.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function registerClient(array $input): array
    {
        $name = trim((string)($input['client_name'] ?? ''));
        if ($name === '') {
            $name = 'MCP client';
        }
        $name = mb_substr($name, 0, 255);

        $redirectUris = $input['redirect_uris'] ?? null;
        if (!is_array($redirectUris) || $redirectUris === []) {
            return ['ok' => false, 'error' => 'invalid_redirect_uri', 'description' => 'redirect_uris must contain at least one URI.'];
        }
        $redirectUris = array_values(array_unique(array_map(static fn($u): string => trim((string)$u), $redirectUris)));
        if (count($redirectUris) > 10) {
            return ['ok' => false, 'error' => 'invalid_redirect_uri', 'description' => 'At most 10 redirect URIs are supported.'];
        }
        foreach ($redirectUris as $redirectUri) {
            if (!$this->isAllowedRedirectUri($redirectUri)) {
                return ['ok' => false, 'error' => 'invalid_redirect_uri', 'description' => 'Redirect URIs must use HTTPS or loopback HTTP and must not contain fragments.'];
            }
        }

        $authMethod = trim((string)($input['token_endpoint_auth_method'] ?? 'none'));
        if ($authMethod !== 'none') {
            return ['ok' => false, 'error' => 'invalid_client_metadata', 'description' => 'Only public clients with token_endpoint_auth_method=none and PKCE are supported.'];
        }

        $grantTypes = $input['grant_types'] ?? ['authorization_code', 'refresh_token'];
        if (!is_array($grantTypes)) {
            return ['ok' => false, 'error' => 'invalid_client_metadata', 'description' => 'grant_types must be an array.'];
        }
        $grantTypes = array_values(array_unique(array_map(static fn($g): string => trim((string)$g), $grantTypes)));
        $unsupportedGrants = array_diff($grantTypes, ['authorization_code', 'refresh_token']);
        if ($unsupportedGrants !== [] || !in_array('authorization_code', $grantTypes, true)) {
            return ['ok' => false, 'error' => 'invalid_client_metadata', 'description' => 'Supported grant types: authorization_code, refresh_token.'];
        }

        $responseTypes = $input['response_types'] ?? ['code'];
        if (is_array($responseTypes)) {
            $responseTypes = array_map(static fn($r): string => trim((string)$r), $responseTypes);
            if (array_diff($responseTypes, ['code']) !== []) {
                return ['ok' => false, 'error' => 'invalid_client_metadata', 'description' => 'Only response_type=code is supported.'];
            }
        }

        $scopes = null;
        $rawScopes = $input['scopes'] ?? $input['scope'] ?? null;
        if (is_string($rawScopes)) {
            $rawScopes = preg_split('/\s+/', trim($rawScopes)) ?: [];
        }
        if (is_array($rawScopes) && $rawScopes !== []) {
            $known = array_flip($this->knownScopes());
            $clean = [];
            foreach ($rawScopes as $scope) {
                $scope = trim((string)$scope);
                if ($scope === '') {
                    continue;
                }
                if (!isset($known[$scope])) {
                    return ['ok' => false, 'error' => 'invalid_client_metadata', 'description' => 'Unknown scope: ' . $scope];
                }
                $clean[] = $scope;
            }
            $scopes = array_values(array_unique($clean));
        }

        $now = gmdate('Y-m-d H:i:s');
        $publicId = 'oau_' . bin2hex(random_bytes(8));
        $clientId = self::CLIENT_PREFIX . bin2hex(random_bytes(16));
        $stmt = $this->pdo->prepare(
            'INSERT INTO oauth_clients
             (public_id, client_id, client_name, redirect_uris, grant_types, scopes, token_endpoint_auth_method, is_active, created_at, updated_at)
             VALUES (:public_id, :client_id, :client_name, :redirect_uris, :grant_types, :scopes, :auth_method, 1, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':public_id' => $publicId,
            ':client_id' => $clientId,
            ':client_name' => $name,
            ':redirect_uris' => json_encode($redirectUris, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':grant_types' => implode(' ', $grantTypes),
            ':scopes' => $scopes !== null ? json_encode($scopes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ':auth_method' => 'none',
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        $this->log('oauth_client_registered', ['client_id' => $clientId, 'redirect_hosts' => array_values(array_unique(array_map(static function (string $uri): string {
            $host = parse_url($uri, PHP_URL_HOST);
            return is_string($host) ? $host : '';
        }, $redirectUris)))]);

        return [
            'ok' => true,
            'client' => [
                'client_id' => $clientId,
                'client_id_issued_at' => time(),
                'client_name' => $name,
                'redirect_uris' => $redirectUris,
                'grant_types' => $grantTypes,
                'response_types' => ['code'],
                'token_endpoint_auth_method' => 'none',
                'scope' => $scopes !== null ? implode(' ', $scopes) : '',
            ],
        ];
    }

    public function isAllowedRedirectUri(string $uri): bool
    {
        $uri = trim($uri);
        if ($uri === '' || strlen($uri) > 1000 || str_contains($uri, '#')) {
            return false;
        }
        $parts = parse_url($uri);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower(trim((string)($parts['host'] ?? '')));
        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if ($scheme === 'https') {
            return true;
        }
        if ($scheme === 'http') {
            return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
        }
        return false;
    }

    /** @return array<string,mixed>|null */
    public function getClient(string $clientId): ?array
    {
        if ($clientId === '' || strlen($clientId) > 512) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM oauth_clients WHERE client_id = :client_id LIMIT 1');
        $stmt->execute([':client_id' => $clientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            if (!self::isCimdClientId($clientId)) {
                return null;
            }
            return $this->resolveCimdClient($clientId);
        }
        if ((int)($row['is_active'] ?? 0) !== 1) {
            // Explicitly revoked/deactivated clients (including CIMD URLs) stay revoked.
            return null;
        }
        if (str_starts_with($clientId, 'https://')) {
            $cachedHost = strtolower((string)(parse_url($clientId, PHP_URL_HOST) ?? ''));
            if (!$this->isCimdHostAllowed($cachedHost)) {
                return null;
            }
            if ($this->isCimdCacheExpired($row)) {
                return $this->resolveCimdClient($clientId, $row);
            }
        }
        return $this->decodeClientRow($row);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decodeClientRow(array $row): array
    {
        $row['redirect_uris'] = json_decode((string)($row['redirect_uris'] ?? '[]'), true) ?: [];
        $row['scopes'] = isset($row['scopes']) && $row['scopes'] !== null
            ? (json_decode((string)$row['scopes'], true) ?: [])
            : null;
        return $row;
    }

    /** @param array<string,mixed> $row */
    private function isCimdCacheExpired(array $row): bool
    {
        $updated = strtotime((string)($row['updated_at'] ?? '') . ' UTC');
        if ($updated === false) {
            return true;
        }
        return (time() - $updated) >= $this->cimdCacheTtl;
    }

    /**
     * Syntactic validation for Client ID Metadata Document URLs: HTTPS with a
     * path component, no fragment/userinfo, no dot segments, no localhost/IP
     * literals (SSRF defense happens again at fetch time).
     */
    public static function isCimdClientId(string $clientId): bool
    {
        if ($clientId === '' || trim($clientId) !== $clientId || strlen($clientId) > 512
            || !str_starts_with($clientId, 'https://')) {
            return false;
        }
        $parts = parse_url($clientId);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return false;
        }
        $host = strtolower(trim((string)($parts['host'] ?? '')));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')
            || preg_match('/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/', $host) !== 1
            || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return false;
        }
        $path = (string)($parts['path'] ?? '');
        if ($path === '' || $path === '/' || str_contains($path, '\\')) {
            return false;
        }
        $decodedPath = rawurldecode($path);
        if (str_contains($decodedPath, '\\')) {
            return false;
        }
        foreach (explode('/', $decodedPath) as $segment) {
            if ($segment === '.' || $segment === '..') {
                return false;
            }
        }
        if (isset($parts['port']) && ((int)$parts['port'] < 1 || (int)$parts['port'] > 65535)) {
            return false;
        }
        return true;
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        $lower = strtolower($ip);
        if ($lower === '::1' || $lower === '::' || str_starts_with($lower, '127.')
            || str_starts_with($lower, '169.254.') || str_starts_with($lower, '0.')) {
            return false;
        }
        return true;
    }

    /**
     * Optional trust policy for CIMD metadata hosts via
     * CRM_OAUTH_CIMD_ALLOWED_HOSTS (comma separated exact hosts, ".example.com"
     * for domain+subdomains, or "*.example.com" for subdomains only). Empty
     * allowlist permits any syntactically valid public HTTPS host.
     */
    public function isCimdHostAllowed(string $host): bool
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return false;
        }
        $raw = getenv('CRM_OAUTH_CIMD_ALLOWED_HOSTS');
        if ($raw === false || trim((string)$raw) === '') {
            return true;
        }
        foreach (explode(',', (string)$raw) as $entry) {
            $entry = strtolower(trim($entry));
            if ($entry === '') {
                continue;
            }
            if (str_starts_with($entry, '*.')) {
                $suffix = substr($entry, 1);
                if (str_ends_with($host, $suffix) && $host !== substr($suffix, 1)) {
                    return true;
                }
                continue;
            }
            if (str_starts_with($entry, '.')) {
                $apex = substr($entry, 1);
                if ($host === $apex || str_ends_with($host, $entry)) {
                    return true;
                }
                continue;
            }
            if ($host === $entry) {
                return true;
            }
        }
        return false;
    }

    /**
     * Fetch and cache CIMD client metadata. Existing revoked/inactive rows are
     * never reactivated; fetch or validation failures fail closed (null).
     *
     * @param array<string,mixed>|null $existingRow
     * @return array<string,mixed>|null
     */
    private function resolveCimdClient(string $url, ?array $existingRow = null): ?array
    {
        $metadata = $this->fetchCimdMetadata($url);
        if ($metadata === null) {
            return null;
        }
        $now = gmdate('Y-m-d H:i:s');
        try {
            if ($existingRow !== null) {
                $update = $this->pdo->prepare(
                    'UPDATE oauth_clients
                     SET client_name = :client_name, redirect_uris = :redirect_uris, grant_types = :grant_types,
                         scopes = :scopes, token_endpoint_auth_method = :auth_method, updated_at = :updated_at
                     WHERE id = :id AND is_active = 1'
                );
                $update->execute([
                    ':client_name' => $metadata['client_name'],
                    ':redirect_uris' => json_encode($metadata['redirect_uris'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':grant_types' => implode(' ', $metadata['grant_types']),
                    ':scopes' => $metadata['scopes'] !== null ? json_encode($metadata['scopes'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    ':auth_method' => 'none',
                    ':updated_at' => $now,
                    ':id' => (int)$existingRow['id'],
                ]);
                $rowId = (int)$existingRow['id'];
            } else {
                $insert = $this->pdo->prepare(
                    'INSERT INTO oauth_clients
                     (public_id, client_id, client_name, redirect_uris, grant_types, scopes, token_endpoint_auth_method, is_active, created_at, updated_at)
                     VALUES (:public_id, :client_id, :client_name, :redirect_uris, :grant_types, :scopes, :auth_method, 1, :created_at, :updated_at)'
                );
                $insert->execute([
                    ':public_id' => 'oau_' . bin2hex(random_bytes(8)),
                    ':client_id' => $url,
                    ':client_name' => $metadata['client_name'],
                    ':redirect_uris' => json_encode($metadata['redirect_uris'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':grant_types' => implode(' ', $metadata['grant_types']),
                    ':scopes' => $metadata['scopes'] !== null ? json_encode($metadata['scopes'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    ':auth_method' => 'none',
                    ':created_at' => $now,
                    ':updated_at' => $now,
                ]);
                $rowId = (int)$this->pdo->lastInsertId();
            }
            $fetch = $this->pdo->prepare('SELECT * FROM oauth_clients WHERE id = :id LIMIT 1');
            $fetch->execute([':id' => $rowId]);
            $row = $fetch->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || (int)($row['is_active'] ?? 0) !== 1) {
                return null;
            }
            $this->log('oauth_cimd_client_resolved', ['client_host' => (string)(parse_url($url, PHP_URL_HOST) ?? ''), 'fetched' => true]);
            return $this->decodeClientRow($row);
        } catch (Throwable) {
            // Possible unique-race with a concurrent resolve: reuse the active row.
            try {
                $stmt = $this->pdo->prepare('SELECT * FROM oauth_clients WHERE client_id = :client_id AND is_active = 1 LIMIT 1');
                $stmt->execute([':client_id' => $url]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return is_array($row) ? $this->decodeClientRow($row) : null;
            } catch (Throwable) {
                return null;
            }
        }
    }

    /** @return array<string,mixed>|null */
    private function fetchCimdMetadata(string $url): ?array
    {
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        if (!$this->isCimdHostAllowed($host)) {
            return null;
        }
        if ($this->cimdFetcher !== null) {
            try {
                $raw = ($this->cimdFetcher)($url);
            } catch (Throwable) {
                return null;
            }
        } else {
            $raw = $this->fetchCimdDocument($url);
        }
        if (!is_string($raw) || $raw === '' || strlen($raw) > 5120) {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return null;
        }
        if (($data['client_id'] ?? null) !== $url) {
            return null;
        }
        $name = is_string($data['client_name'] ?? null) ? trim($data['client_name']) : '';
        if ($name === '' || mb_strlen($name) > 255) {
            return null;
        }
        $redirectUris = $data['redirect_uris'] ?? null;
        if (!is_array($redirectUris) || $redirectUris === []) {
            return null;
        }
        $redirectUris = array_values(array_unique(array_map(static fn($u): string => trim((string)$u), $redirectUris)));
        if (count($redirectUris) > 10) {
            return null;
        }
        foreach ($redirectUris as $redirectUri) {
            if (!$this->isAllowedRedirectUri($redirectUri)) {
                return null;
            }
        }
        $authMethod = $data['token_endpoint_auth_method'] ?? 'none';
        if (!is_string($authMethod) || $authMethod !== 'none') {
            return null;
        }
        $grantTypes = $data['grant_types'] ?? ['authorization_code', 'refresh_token'];
        if (!is_array($grantTypes)) {
            return null;
        }
        $grantTypes = array_values(array_unique(array_map(static fn($g): string => trim((string)$g), $grantTypes)));
        if ($grantTypes === [] || array_diff($grantTypes, ['authorization_code', 'refresh_token']) !== []
            || !in_array('authorization_code', $grantTypes, true)) {
            return null;
        }
        if (array_key_exists('response_types', $data)) {
            $responseTypes = is_array($data['response_types']) ? $data['response_types'] : null;
            if ($responseTypes === null) {
                return null;
            }
            foreach ($responseTypes as $rt) {
                if ((string)$rt !== 'code') {
                    return null;
                }
            }
        }
        $scopes = null;
        $known = array_flip($this->knownScopes());
        $rawScopes = $data['scopes'] ?? $data['scope'] ?? null;
        if (is_string($rawScopes)) {
            $rawScopes = preg_split('/\s+/', trim($rawScopes)) ?: [];
        }
        if (is_array($rawScopes)) {
            $clean = [];
            foreach ($rawScopes as $scope) {
                $scope = trim((string)$scope);
                if ($scope !== '' && isset($known[$scope])) {
                    $clean[] = $scope;
                }
            }
            $scopes = $clean === [] ? null : array_values(array_unique($clean));
        }
        return [
            'client_id' => $url,
            'client_name' => mb_substr($name, 0, 255),
            'redirect_uris' => $redirectUris,
            'grant_types' => $grantTypes,
            'scopes' => $scopes,
            'token_endpoint_auth_method' => 'none',
        ];
    }

    private function fetchCimdDocument(string $url): ?string
    {
        if (!self::isCimdClientId($url) || !function_exists('curl_init')) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }
        $host = strtolower((string)($parts['host'] ?? ''));
        $port = isset($parts['port']) ? (int)$parts['port'] : 443;
        $resolved = $this->resolvePublicIp($host);
        if ($resolved === null) {
            return null;
        }
        $resolveTarget = str_contains($resolved, ':') ? '[' . $resolved . ']' : $resolved;
        $body = '';
        $tooBig = false;
        $write = static function ($ch, string $chunk) use (&$body, &$tooBig): int {
            if (strlen($body) + strlen($chunk) > 5120) {
                $tooBig = true;
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        };
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        $options = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => $write,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'TropaTT-CRM/1.0',
            CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $resolveTarget],
        ];
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $options);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($errno !== 0 || $status !== 200 || $tooBig || $body === '') {
            return null;
        }
        return $body;
    }

    private function resolvePublicIp(string $host): ?string
    {
        if ($host === '' || self::isCimdClientId('https://' . $host . '/x') === false) {
            return null;
        }
        $ips = [];
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (is_string($record['ip'] ?? null)) {
                        $ips[] = $record['ip'];
                    }
                    if (is_string($record['ipv6'] ?? null)) {
                        $ips[] = $record['ipv6'];
                    }
                }
            }
        }
        if ($ips === []) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = $v4;
            }
        }
        $ips = array_values(array_unique($ips));
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return null;
            }
        }
        return $ips[0];
    }

    /**
     * Paginated OAuth client inventory for root administration.
     *
     * @param array<string,mixed> $filters q, status (active|inactive|all), limit, page
     * @return array<string,mixed>
     */
    public function listClients(array $filters = []): array
    {
        $limit = max(1, min(100, (int)($filters['limit'] ?? 50)));
        $page = max(1, (int)($filters['page'] ?? 1));
        $offset = ($page - 1) * $limit;
        $where = [];
        $params = [];
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_substr($q, 0, 120));
            $like = '%' . $escaped . '%';
            $where[] = "(client_name LIKE :q_name ESCAPE '!' OR client_id LIKE :q_client ESCAPE '!' OR public_id LIKE :q_public ESCAPE '!')";
            $params[':q_name'] = $like;
            $params[':q_client'] = $like;
            $params[':q_public'] = $like;
        }
        $status = strtolower(trim((string)($filters['status'] ?? 'all')));
        if ($status === 'active') {
            $where[] = 'is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'is_active = 0';
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $now = gmdate('Y-m-d H:i:s');
        try {
            $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM oauth_clients' . $whereSql);
            $countStmt->execute($params);
            $total = (int)$countStmt->fetchColumn();

            $sql = 'SELECT public_id, client_id, client_name, redirect_uris, grant_types, scopes,
                           token_endpoint_auth_method, is_active, created_at, updated_at,
                           (SELECT COUNT(*) FROM oauth_tokens t
                             WHERE t.client_id = oauth_clients.client_id
                               AND t.revoked_at IS NULL
                               AND t.refresh_expires_at IS NOT NULL
                               AND t.refresh_expires_at > :now_tokens) AS active_tokens
                    FROM oauth_clients' . $whereSql . ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
            $queryParams = $params;
            $queryParams[':now_tokens'] = $now;
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($queryParams);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return ['items' => [], 'total' => 0, 'page' => $page, 'limit' => $limit, 'table_exists' => false];
        }

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'public_id' => (string)$row['public_id'],
                'client_id' => (string)$row['client_id'],
                'client_name' => (string)$row['client_name'],
                'redirect_uris' => json_decode((string)($row['redirect_uris'] ?? '[]'), true) ?: [],
                'grant_types' => preg_split('/\s+/', trim((string)($row['grant_types'] ?? ''))) ?: [],
                'scopes' => isset($row['scopes']) && $row['scopes'] !== null ? (json_decode((string)$row['scopes'], true) ?: []) : null,
                'token_endpoint_auth_method' => (string)($row['token_endpoint_auth_method'] ?? 'none'),
                'is_active' => (bool)($row['is_active'] ?? false),
                'active_tokens' => (int)($row['active_tokens'] ?? 0),
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_at' => (string)($row['updated_at'] ?? ''),
            ];
        }
        return ['items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit, 'table_exists' => true];
    }

    /**
     * Deactivate an OAuth client and revoke all of its outstanding tokens and
     * authorization codes. Accepts either the public_id or client_id.
     *
     * @return array<string,mixed>
     */
    public function revokeClient(string $identifier): array
    {
        $identifier = trim($identifier);
        if ($identifier === '' || strlen($identifier) > 128) {
            return ['ok' => false, 'error' => 'invalid_request', 'description' => 'OAuth client public_id or client_id is required.'];
        }
        $stmt = $this->pdo->prepare('SELECT id, public_id, client_id, client_name, is_active FROM oauth_clients WHERE public_id = :public_id OR client_id = :client_id LIMIT 1');
        $stmt->execute([':public_id' => $identifier, ':client_id' => $identifier]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['ok' => false, 'error' => 'not_found', 'description' => 'OAuth client not found.'];
        }
        $clientId = (string)$row['client_id'];
        $now = gmdate('Y-m-d H:i:s');
        $revokedTokens = 0;
        $revokedCodes = 0;
        try {
            $ownTransaction = !$this->pdo->inTransaction();
            if ($ownTransaction) {
                $this->pdo->beginTransaction();
            }
            $this->pdo->prepare('UPDATE oauth_clients SET is_active = 0, updated_at = :updated_at WHERE id = :id')
                ->execute([':updated_at' => $now, ':id' => (int)$row['id']]);
            $tokenStmt = $this->pdo->prepare('UPDATE oauth_tokens SET revoked_at = :revoked_at, updated_at = :updated_at WHERE client_id = :client_id AND revoked_at IS NULL');
            $tokenStmt->execute([':revoked_at' => $now, ':updated_at' => $now, ':client_id' => $clientId]);
            $revokedTokens = $tokenStmt->rowCount();
            $codeStmt = $this->pdo->prepare('DELETE FROM oauth_authorization_codes WHERE client_id = :client_id');
            $codeStmt->execute([':client_id' => $clientId]);
            $revokedCodes = $codeStmt->rowCount();
            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (Throwable) {
            try {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable) {
            }
            return ['ok' => false, 'error' => 'server_error', 'description' => 'Could not revoke OAuth client.'];
        }
        $this->log('oauth_client_revoked', ['client_id' => $clientId, 'revoked_tokens' => $revokedTokens]);
        return [
            'ok' => true,
            'client' => [
                'public_id' => (string)$row['public_id'],
                'client_id' => $clientId,
                'client_name' => (string)$row['client_name'],
                'is_active' => false,
            ],
            'revoked_tokens' => $revokedTokens,
            'revoked_codes' => $revokedCodes,
        ];
    }

    /**
     * Validate an authorization request. Returns a normalized request or an
     * error with an optional safe redirect URL (only after client+redirect
     * validation succeeds).
     *
     * @param array<string,mixed> $params
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    public function validateAuthorizationRequest(array $params, array $user, string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');
        $clientId = trim((string)($params['client_id'] ?? ''));
        $client = $this->getClient($clientId);
        if ($client === null) {
            return ['ok' => false, 'redirect' => null, 'error' => 'invalid_client', 'description' => 'Unknown or inactive OAuth client.'];
        }
        $redirectUri = trim((string)($params['redirect_uri'] ?? ''));
        if ($redirectUri === '' && count((array)$client['redirect_uris']) === 1) {
            $redirectUri = (string)$client['redirect_uris'][0];
        }
        if (!in_array($redirectUri, (array)$client['redirect_uris'], true)) {
            return ['ok' => false, 'redirect' => null, 'error' => 'invalid_request', 'description' => 'redirect_uri is not registered for this client.'];
        }
        $clientGrants = preg_split('/\s+/', trim((string)($client['grant_types'] ?? ''))) ?: [];
        if (!in_array('authorization_code', $clientGrants, true)) {
            return $this->authError($redirectUri, '', 'unauthorized_client', 'OAuth client is not allowed to use the authorization_code grant.', $base);
        }
        $state = isset($params['state']) && is_scalar($params['state']) ? (string)$params['state'] : '';
        if (strlen($state) > 1000) {
            return $this->authError($redirectUri, '', 'invalid_request', 'state is too long.', $base);
        }
        $responseType = trim((string)($params['response_type'] ?? ''));
        if ($responseType !== 'code') {
            return $this->authError($redirectUri, $state, 'unsupported_response_type', 'Only response_type=code is supported.', $base);
        }
        $challenge = trim((string)($params['code_challenge'] ?? ''));
        $method = strtoupper(trim((string)($params['code_challenge_method'] ?? 'S256')));
        if ($method !== 'S256') {
            return $this->authError($redirectUri, $state, 'invalid_request', 'code_challenge_method must be S256.', $base);
        }
        if (preg_match('/\A[A-Za-z0-9_-]{43,128}\z/', $challenge) !== 1) {
            return $this->authError($redirectUri, $state, 'invalid_request', 'code_challenge must be a valid base64url SHA-256 verifier digest.', $base);
        }

        $resource = trim((string)($params['resource'] ?? ''));
        if (strlen($resource) > 512) {
            return $this->authError($redirectUri, $state, 'invalid_target', 'The requested resource indicator is too long.', $base);
        }
        if ($resource === '') {
            $resource = $base;
        } else {
            $resource = rtrim($resource, '/');
            if (!in_array($resource, $this->allowedResources($base), true)) {
                return $this->authError($redirectUri, $state, 'invalid_target', 'The requested resource is not served by this OAuth server.', $base);
            }
        }

        $requestedScopes = $this->parseScopeString((string)($params['scope'] ?? ''));
        $scopeResult = $this->resolveGrantedScopes($requestedScopes, $client, $user);
        if (!$scopeResult['ok']) {
            return $this->authError($redirectUri, $state, 'invalid_scope', (string)($scopeResult['description'] ?? 'Scope is not allowed.'), $base);
        }

        return [
            'ok' => true,
            'client' => $client,
            'client_id' => (string)$client['client_id'],
            'client_name' => (string)$client['client_name'],
            'client_host' => str_starts_with((string)$client['client_id'], 'https://')
                ? (string)(parse_url((string)$client['client_id'], PHP_URL_HOST) ?? '')
                : '',
            'issuer' => $base,
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'resource' => $resource,
            'scopes' => $scopeResult['scopes'],
            'scope' => implode(' ', $scopeResult['scopes']),
        ];
    }

    /** @param array<string,mixed> $params @param array<string,mixed> $user @return array<string,mixed> */
    public function createAuthorizationCode(array $params, array $user, string $baseUrl): array
    {
        $validated = $this->validateAuthorizationRequest($params, $user, $baseUrl);
        if (!($validated['ok'] ?? false)) {
            return $validated;
        }
        $code = self::CODE_PREFIX . bin2hex(random_bytes(32));
        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $this->codeTtl);
        $stmt = $this->pdo->prepare(
            'INSERT INTO oauth_authorization_codes
             (public_id, code_hash, client_id, user_id, redirect_uri, scope, code_challenge, code_challenge_method, resource, expires_at, consumed_at, created_at)
             VALUES (:public_id, :code_hash, :client_id, :user_id, :redirect_uri, :scope, :challenge, :method, :resource, :expires_at, NULL, :created_at)'
        );
        $stmt->execute([
            ':public_id' => 'oacp_' . bin2hex(random_bytes(8)),
            ':code_hash' => hash('sha256', $code),
            ':client_id' => (string)$validated['client_id'],
            ':user_id' => (int)($user['id'] ?? 0),
            ':redirect_uri' => (string)$validated['redirect_uri'],
            ':scope' => (string)$validated['scope'],
            ':challenge' => (string)$validated['code_challenge'],
            ':method' => 'S256',
            ':resource' => (string)$validated['resource'],
            ':expires_at' => $expiresAt,
            ':created_at' => $now,
        ]);
        $this->log('oauth_code_issued', [
            'client_id' => (string)$validated['client_id'],
            'user_id' => (int)($user['id'] ?? 0),
            'scope' => (string)$validated['scope'],
        ]);
        $query = ['code' => $code];
        if (($validated['issuer'] ?? '') !== '') {
            $query['iss'] = (string)$validated['issuer'];
        }
        if (($validated['state'] ?? '') !== '') {
            $query['state'] = $validated['state'];
        }
        return [
            'ok' => true,
            'redirect' => $this->appendQuery((string)$validated['redirect_uri'], $query),
            'validated' => $validated,
        ];
    }

    /** @param array<string,mixed> $validated @return array<string,mixed> */
    public function denyAuthorization(array $validated, string $description = 'The user denied the authorization request.'): array
    {
        $query = ['error' => 'access_denied', 'error_description' => $description];
        if (($validated['issuer'] ?? '') !== '') {
            $query['iss'] = (string)$validated['issuer'];
        }
        if (($validated['state'] ?? '') !== '') {
            $query['state'] = $validated['state'];
        }
        return ['ok' => true, 'redirect' => $this->appendQuery((string)$validated['redirect_uri'], $query)];
    }

    /**
     * Exchange an authorization code (PKCE S256) for access/refresh tokens.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function exchangeAuthorizationCode(array $input, string $baseUrl): array
    {
        $code = trim((string)($input['code'] ?? ''));
        $clientId = trim((string)($input['client_id'] ?? ''));
        $redirectUri = trim((string)($input['redirect_uri'] ?? ''));
        $verifier = trim((string)($input['code_verifier'] ?? ''));
        if ($code === '' || $clientId === '' || $redirectUri === '' || $verifier === '') {
            return $this->oauthError('invalid_request', 'code, client_id, redirect_uri and code_verifier are required.');
        }
        if (preg_match('/\A[A-Za-z0-9._~-]{43,128}\z/', $verifier) !== 1) {
            return $this->oauthError('invalid_grant', 'Invalid code_verifier.');
        }
        $client = $this->getClient($clientId);
        if ($client === null) {
            return $this->oauthError('invalid_client', 'Unknown or inactive OAuth client.');
        }
        $clientGrants = preg_split('/\s+/', trim((string)($client['grant_types'] ?? ''))) ?: [];
        if (!in_array('authorization_code', $clientGrants, true)) {
            return $this->oauthError('unauthorized_client', 'OAuth client is not allowed to use the authorization_code grant.');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM oauth_authorization_codes WHERE code_hash = :code_hash LIMIT 1');
        $stmt->execute([':code_hash' => hash('sha256', $code)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return $this->oauthError('invalid_grant', 'Authorization code is invalid.');
        }
        if (($row['consumed_at'] ?? null) !== null || (string)$row['expires_at'] <= gmdate('Y-m-d H:i:s')) {
            return $this->oauthError('invalid_grant', 'Authorization code is expired or already used.');
        }
        if (!hash_equals((string)$row['client_id'], $clientId) || !hash_equals((string)$row['redirect_uri'], $redirectUri)) {
            return $this->oauthError('invalid_grant', 'Authorization code does not match the client or redirect_uri.');
        }
        $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (!hash_equals((string)$row['code_challenge'], $expectedChallenge)) {
            return $this->oauthError('invalid_grant', 'PKCE verification failed.');
        }
        if (!in_array((string)$row['resource'], $this->allowedResources($baseUrl), true)) {
            return $this->oauthError('invalid_target', 'Authorization code resource is not valid for this server.');
        }
        $now = gmdate('Y-m-d H:i:s');
        $consume = $this->pdo->prepare('UPDATE oauth_authorization_codes SET consumed_at = :now WHERE id = :id AND consumed_at IS NULL');
        $consume->execute([':now' => $now, ':id' => (int)$row['id']]);
        if ($consume->rowCount() !== 1) {
            return $this->oauthError('invalid_grant', 'Authorization code was already used.');
        }
        $issued = $this->issueTokens($clientId, (int)$row['user_id'], (string)$row['scope'], (string)$row['resource']);
        if (!($issued['ok'] ?? false)) {
            return $issued;
        }
        if (random_int(1, 64) === 1) {
            $this->purgeExpired();
        }
        return $issued;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function refreshToken(array $input, string $baseUrl): array
    {
        $refresh = trim((string)($input['refresh_token'] ?? ''));
        $clientId = trim((string)($input['client_id'] ?? ''));
        if ($refresh === '' || !str_starts_with($refresh, self::REFRESH_PREFIX)) {
            return $this->oauthError('invalid_grant', 'refresh_token is required.');
        }
        if ($clientId === '') {
            return $this->oauthError('invalid_request', 'client_id is required for refresh_token grant.');
        }
        $refreshHash = hash('sha256', $refresh);
        $stmt = $this->pdo->prepare('SELECT * FROM oauth_tokens WHERE refresh_token_hash = :hash LIMIT 1');
        $stmt->execute([':hash' => $refreshHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || ($row['revoked_at'] ?? null) !== null) {
            return $this->oauthError('invalid_grant', 'Refresh token is invalid or revoked.');
        }
        if (!hash_equals((string)$row['client_id'], $clientId)) {
            return $this->oauthError('invalid_grant', 'Refresh token does not belong to this client.');
        }
        if (empty($row['refresh_expires_at']) || (string)$row['refresh_expires_at'] <= gmdate('Y-m-d H:i:s')) {
            return $this->oauthError('invalid_grant', 'Refresh token has expired.');
        }
        $client = $this->getClient((string)$row['client_id']);
        if ($client === null) {
            return $this->oauthError('invalid_client', 'OAuth client is inactive.');
        }
        $clientGrants = preg_split('/\s+/', trim((string)($client['grant_types'] ?? ''))) ?: [];
        if (!in_array('refresh_token', $clientGrants, true)) {
            return $this->oauthError('unauthorized_client', 'OAuth client is not allowed to use the refresh_token grant.');
        }
        if (!in_array((string)$row['resource'], $this->allowedResources($baseUrl), true)) {
            return $this->oauthError('invalid_target', 'Token resource is not valid for this server.');
        }
        $user = $this->loadUser((int)$row['user_id']);
        if ($user === null) {
            return $this->oauthError('invalid_grant', 'User is inactive.');
        }

        $accessToken = self::ACCESS_PREFIX . bin2hex(random_bytes(32));
        $newRefresh = self::REFRESH_PREFIX . bin2hex(random_bytes(32));
        $now = gmdate('Y-m-d H:i:s');
        $accessExpires = gmdate('Y-m-d H:i:s', time() + $this->accessTtl);
        $refreshExpires = gmdate('Y-m-d H:i:s', time() + $this->refreshTtl);
        $update = $this->pdo->prepare(
            'UPDATE oauth_tokens
             SET access_token_hash = :access_hash,
                 refresh_token_hash = :refresh_hash,
                 access_expires_at = :access_expires,
                 refresh_expires_at = :refresh_expires,
                 updated_at = :updated_at
             WHERE id = :id AND revoked_at IS NULL AND refresh_token_hash = :old_refresh_hash'
        );
        $update->execute([
            ':access_hash' => hash('sha256', $accessToken),
            ':refresh_hash' => hash('sha256', $newRefresh),
            ':access_expires' => $accessExpires,
            ':refresh_expires' => $refreshExpires,
            ':updated_at' => $now,
            ':id' => (int)$row['id'],
            ':old_refresh_hash' => $refreshHash,
        ]);
        if ($update->rowCount() !== 1) {
            return $this->oauthError('invalid_grant', 'Refresh token is no longer active.');
        }
        $this->log('oauth_token_refreshed', ['client_id' => (string)$row['client_id'], 'user_id' => (int)$row['user_id']]);
        return [
            'ok' => true,
            'status' => 200,
            'body' => [
                'access_token' => $accessToken,
                'token_type' => 'Bearer',
                'expires_in' => $this->accessTtl,
                'refresh_token' => $newRefresh,
                'scope' => (string)$row['scope'],
            ],
        ];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function revokeToken(array $input): array
    {
        $token = trim((string)($input['token'] ?? ''));
        $clientId = trim((string)($input['client_id'] ?? ''));
        if ($token === '') {
            return ['ok' => true];
        }
        $hash = hash('sha256', $token);
        $stmt = $this->pdo->prepare('SELECT id, client_id FROM oauth_tokens WHERE access_token_hash = :access_hash OR refresh_token_hash = :refresh_hash LIMIT 1');
        $stmt->execute([':access_hash' => $hash, ':refresh_hash' => $hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['ok' => true];
        }
        if ($clientId !== '' && !hash_equals((string)$row['client_id'], $clientId)) {
            return ['ok' => true];
        }
        $now = gmdate('Y-m-d H:i:s');
        $update = $this->pdo->prepare('UPDATE oauth_tokens SET revoked_at = :now, updated_at = :updated_at WHERE id = :id AND revoked_at IS NULL');
        $update->execute([':now' => $now, ':updated_at' => $now, ':id' => (int)$row['id']]);
        $this->log('oauth_token_revoked', ['client_id' => (string)$row['client_id']]);
        return ['ok' => true];
    }

    /**
     * Resolve a bearer access token for the MCP route. Returns the same shape
     * as AuthService/ApiClientService authenticate() or null when invalid.
     *
     * @return array<string,mixed>|null
     */
    public function authenticateAccessToken(string $token, string $baseUrl): ?array
    {
        if (!str_starts_with($token, self::ACCESS_PREFIX) || strlen($token) > 256) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT t.id, t.public_id, t.client_id, t.user_id, t.scope, t.resource, t.access_expires_at, t.refresh_expires_at,
                    u.public_id AS user_public_id, u.login, u.email, u.full_name, u.locale, u.is_root, u.is_active, u.is_external, u.external_role
             FROM oauth_tokens t
             INNER JOIN users u ON u.id = t.user_id
             INNER JOIN oauth_clients c ON c.client_id = t.client_id AND c.is_active = 1
             WHERE t.access_token_hash = :hash
               AND t.revoked_at IS NULL
               AND t.access_expires_at > :now
               AND u.is_active = 1
               AND u.is_external = 0
               AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $now = gmdate('Y-m-d H:i:s');
        $stmt->execute([':hash' => hash('sha256', $token), ':now' => $now]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $resource = rtrim((string)$row['resource'], '/');
        if (!in_array($resource, $this->allowedResources($baseUrl), true)) {
            return null;
        }
        $userId = (int)$row['user_id'];
        $basePermissions = $this->userPermissionCodes($userId, (bool)$row['is_root']);
        $isRootBase = $basePermissions === ['*'];
        $scopeCodes = $this->parseScopeString((string)$row['scope']);
        $effective = [];
        foreach ($scopeCodes as $code) {
            if ($isRootBase || in_array($code, $basePermissions, true)) {
                $effective[] = $code;
            }
        }
        $effective = array_values(array_unique($effective));
        if ($effective === []) {
            return null;
        }
        $expiresTs = strtotime((string)$row['access_expires_at'] . ' UTC');
        $user = [
            'id' => $userId,
            'public_id' => (string)$row['user_public_id'],
            'login' => (string)$row['login'],
            'email' => (string)$row['email'],
            'full_name' => (string)$row['full_name'],
            'locale' => (string)$row['locale'],
            'is_root' => false,
            'is_active' => true,
            'is_external' => false,
            'external_role' => 'observer',
            'roles' => [],
            'permission_codes' => $effective,
            'scope_restricted' => true,
            'oauth_client_id' => (string)$row['client_id'],
            'oauth_token_public_id' => (string)$row['public_id'],
            // Treat the OAuth token as the credential identity for REST
            // concurrency preconditions, MCP quotas and audit summaries.
            'api_key_public_id' => 'oauth:' . (string)$row['public_id'],
        ];
        return [
            'session_public_id' => null,
            'expires_at' => (string)$row['access_expires_at'],
            'expires_in' => $expiresTs !== false ? max(0, $expiresTs - time()) : $this->accessTtl,
            'user' => $user,
        ];
    }

    /** @return list<string> */
    public function userPermissionCodes(int $userId, bool $isRoot = false): array
    {
        try {
            if ($isRoot) {
                return ['*'];
            }
            $roleStmt = $this->pdo->prepare(
                'SELECT r.code FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :user_id'
            );
            $roleStmt->execute([':user_id' => $userId]);
            $roles = array_map('strval', $roleStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
            if (in_array('super_admin', $roles, true)) {
                return ['*'];
            }
            $stmt = $this->pdo->prepare(
                'SELECT DISTINCT p.code
                 FROM user_roles ur
                 INNER JOIN roles r ON r.id = ur.role_id
                 INNER JOIN role_permissions rp ON rp.role_id = r.id
                 INNER JOIN permissions p ON p.id = rp.permission_id
                 WHERE ur.user_id = :user_id'
            );
            $stmt->execute([':user_id' => $userId]);
            return array_values(array_unique(array_filter(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []))));
        } catch (\Throwable) {
            return $isRoot ? ['*'] : [];
        }
    }

    /** @return list<string> */
    private function defaultReadScopes(?array $client, array $user): array
    {
        $known = $this->knownScopes();
        $clientScopes = $client !== null && is_array($client['scopes'] ?? null) && $client['scopes'] !== []
            ? $client['scopes']
            : null;
        $userPerms = $this->userPermissionCodes((int)($user['id'] ?? 0), (bool)($user['is_root'] ?? false));
        $isRoot = $userPerms === ['*'];
        $candidates = $clientScopes ?? array_values(array_filter($known, static fn(string $code): bool => str_ends_with($code, '.view')));
        $result = [];
        foreach ($candidates as $code) {
            if ($isRoot || in_array($code, $userPerms, true)) {
                $result[] = $code;
            }
        }
        return array_values(array_unique($result));
    }

    /**
     * @param list<string> $requested
     * @param array<string,mixed> $client
     * @param array<string,mixed> $user
     * @return array{ok:bool,scopes?:list<string>,description?:string}
     */
    private function resolveGrantedScopes(array $requested, array $client, array $user): array
    {
        $known = array_flip($this->knownScopes());
        $clientScopes = is_array($client['scopes'] ?? null) && $client['scopes'] !== [] ? $client['scopes'] : null;
        $scopes = $requested === [] ? $this->defaultReadScopes($client, $user) : $requested;
        if ($scopes === []) {
            return ['ok' => false, 'description' => 'No valid scope could be granted; request explicit *.view or *.manage scopes.'];
        }
        $userPerms = $this->userPermissionCodes((int)($user['id'] ?? 0), (bool)($user['is_root'] ?? false));
        $isRoot = $userPerms === ['*'];
        foreach ($scopes as $scope) {
            if (!isset($known[$scope])) {
                return ['ok' => false, 'description' => 'Unknown scope: ' . $scope];
            }
            if ($clientScopes !== null && !in_array($scope, $clientScopes, true)) {
                return ['ok' => false, 'description' => 'Scope is not registered for this client: ' . $scope];
            }
            if (!$isRoot && !in_array($scope, $userPerms, true)) {
                return ['ok' => false, 'description' => 'Scope is not granted to the current user: ' . $scope];
            }
        }
        return ['ok' => true, 'scopes' => array_values(array_unique($scopes))];
    }

    /** @return list<string> */
    private function parseScopeString(string $scope): array
    {
        $parts = preg_split('/\s+/', trim($scope)) ?: [];
        $result = [];
        foreach ($parts as $part) {
            $part = trim((string)$part);
            if ($part !== '') {
                $result[] = $part;
            }
        }
        return array_values(array_unique($result));
    }

    /** @return array{ok:bool,status?:int,body?:array<string,mixed>,error?:string,error_description?:string} */
    private function issueTokens(string $clientId, int $userId, string $scope, string $resource): array
    {
        $user = $this->loadUser($userId);
        if ($user === null) {
            return $this->oauthError('invalid_grant', 'User is inactive.');
        }
        $accessToken = self::ACCESS_PREFIX . bin2hex(random_bytes(32));
        $refreshToken = self::REFRESH_PREFIX . bin2hex(random_bytes(32));
        $now = gmdate('Y-m-d H:i:s');
        $accessExpires = gmdate('Y-m-d H:i:s', time() + $this->accessTtl);
        $refreshExpires = gmdate('Y-m-d H:i:s', time() + $this->refreshTtl);
        $stmt = $this->pdo->prepare(
            'INSERT INTO oauth_tokens
             (public_id, client_id, user_id, access_token_hash, refresh_token_hash, scope, resource, access_expires_at, refresh_expires_at, revoked_at, created_at, updated_at)
             VALUES (:public_id, :client_id, :user_id, :access_hash, :refresh_hash, :scope, :resource, :access_expires, :refresh_expires, NULL, :created_at, :updated_at)'
        );
        try {
            $stmt->execute([
                ':public_id' => 'otk_' . bin2hex(random_bytes(8)),
                ':client_id' => $clientId,
                ':user_id' => $userId,
                ':access_hash' => hash('sha256', $accessToken),
                ':refresh_hash' => hash('sha256', $refreshToken),
                ':scope' => $scope,
                ':resource' => $resource,
                ':access_expires' => $accessExpires,
                ':refresh_expires' => $refreshExpires,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
        } catch (PDOException) {
            return $this->oauthError('server_error', 'Could not persist OAuth token.');
        }
        $this->log('oauth_token_issued', ['client_id' => $clientId, 'user_id' => $userId, 'scope' => $scope]);
        return [
            'ok' => true,
            'status' => 200,
            'body' => [
                'access_token' => $accessToken,
                'token_type' => 'Bearer',
                'expires_in' => $this->accessTtl,
                'refresh_token' => $refreshToken,
                'scope' => $scope,
            ],
        ];
    }

    /** @return array<string,mixed>|null */
    private function loadUser(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, public_id, is_root, is_active, is_external, deleted_at FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || (int)($row['is_active'] ?? 0) !== 1 || (int)($row['is_external'] ?? 0) === 1 || !empty($row['deleted_at'])) {
            return null;
        }
        return $row;
    }

    private function purgeExpired(): void
    {
        try {
            $now = gmdate('Y-m-d H:i:s');
            $this->pdo->prepare('DELETE FROM oauth_authorization_codes WHERE expires_at < :cutoff')
                ->execute([':cutoff' => gmdate('Y-m-d H:i:s', time() - 86400)]);
            $this->pdo->prepare(
                'DELETE FROM oauth_tokens
                 WHERE (refresh_expires_at IS NOT NULL AND refresh_expires_at < :refresh_cutoff)
                    OR (refresh_expires_at IS NULL AND access_expires_at < :access_cutoff)'
            )->execute([
                ':refresh_cutoff' => gmdate('Y-m-d H:i:s', time() - 86400),
                ':access_cutoff' => gmdate('Y-m-d H:i:s', time() - 86400),
            ]);
            // Keep inactive CIMD URL clients so an explicit revocation cannot
            // be bypassed by re-registering the same HTTPS metadata URL.
            $this->pdo->prepare("DELETE FROM oauth_clients WHERE is_active = 0 AND updated_at < :inactive_cutoff AND client_id NOT LIKE 'https://%'")
                ->execute([':inactive_cutoff' => gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
        } catch (\Throwable) {
            // Opportunistic cleanup only.
        }
    }

    /** @return array<string,mixed> */
    private function authError(string $redirectUri, string $state, string $error, string $description, ?string $issuer = null): array
    {
        $query = ['error' => $error, 'error_description' => $description];
        if ($issuer !== null && $issuer !== '') {
            $query['iss'] = $issuer;
        }
        if ($state !== '') {
            $query['state'] = $state;
        }
        return [
            'ok' => false,
            'redirect' => $this->appendQuery($redirectUri, $query),
            'error' => $error,
            'description' => $description,
        ];
    }

    /** @return array{ok:false,status:int,error:string,error_description:string} */
    private function oauthError(string $error, string $description, int $status = 400): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $error, 'error_description' => $description];
    }

    /** @param array<string,mixed> $query */
    private function appendQuery(string $uri, array $query): string
    {
        if ($query === []) {
            return $uri;
        }
        return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<string,mixed> $context */
    private function log(string $event, array $context = []): void
    {
        if ($this->logger === null) {
            return;
        }
        try {
            $this->logger->audit(['action' => $event] + $context);
        } catch (\Throwable) {
        }
    }
}

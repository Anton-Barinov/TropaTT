<?php
declare(strict_types=1);

namespace Api\Controller\OAuth;

use Api\Controller\Common\BaseController;
use Api\System\Library\Http\RawJsonResponse;
use Api\System\Library\Service\OAuthService;

/**
 * OAuth 2.1 endpoints for MCP clients: Protected Resource Metadata (RFC 9728),
 * Authorization Server Metadata (RFC 8414), Dynamic Client Registration
 * (RFC 7591 compatibility), token exchange/refresh (PKCE S256) and revocation.
 */
final class OAuthController extends BaseController
{
    private function service(): OAuthService
    {
        if ($this->container->has('service.oauth')) {
            $service = $this->container->get('service.oauth');
            if ($service instanceof OAuthService) {
                return $service;
            }
        }
        $logger = $this->container->has('logger') ? $this->container->get('logger') : null;
        return new OAuthService(
            $this->container->get('db.pdo'),
            $logger instanceof \Api\System\Library\Logger\JsonLogger ? $logger : null
        );
    }

    private function baseUrl(): string
    {
        $request = $this->request();
        return OAuthService::baseUrl($request->server, $request->headers);
    }

    private function oauthError(string $error, string $description, int $status = 400, array $headers = []): RawJsonResponse
    {
        return new RawJsonResponse(
            ['error' => $error, 'error_description' => $description],
            $status,
            array_merge(['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'], $headers)
        );
    }

    public function protectedResourceMetadata(): RawJsonResponse
    {
        $base = $this->baseUrl();
        $resource = $base;
        $path = strtolower(rtrim($this->request()->path, '/'));
        if (str_ends_with($path, '/api/index.php') || str_ends_with($path, '/api')) {
            $resource = $base . '/api/index.php';
        }
        return new RawJsonResponse(
            $this->service()->protectedResourceMetadata($resource, $base),
            200,
            [
                'Cache-Control' => 'public, max-age=300',
                'Access-Control-Allow-Origin' => '*',
            ]
        );
    }

    public function authorizationServerMetadata(): RawJsonResponse
    {
        return new RawJsonResponse(
            $this->service()->authorizationServerMetadata($this->baseUrl()),
            200,
            [
                'Cache-Control' => 'public, max-age=300',
                'Access-Control-Allow-Origin' => '*',
            ]
        );
    }

    public function register(): RawJsonResponse
    {
        $limit = $this->checkIpRateLimit('oauth_register', 10, 60, 300);
        if (($limit['blocked'] ?? false) === true) {
            return $this->oauthError('temporarily_unavailable', 'Too many client registration requests.', 429, [
                'Retry-After' => (string)max(1, (int)($limit['retry_after'] ?? 60)),
            ]);
        }
        $input = $this->request()->allInput();
        $result = $this->service()->registerClient($input);
        if (!($result['ok'] ?? false)) {
            return $this->oauthError(
                (string)($result['error'] ?? 'invalid_client_metadata'),
                (string)($result['description'] ?? 'Client registration failed.'),
                400
            );
        }
        return new RawJsonResponse(
            $result['client'] ?? [],
            201,
            ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']
        );
    }

    public function token(): RawJsonResponse
    {
        $input = $this->request()->allInput();
        $grantType = trim((string)($input['grant_type'] ?? ''));
        $service = $this->service();
        if ($grantType === 'authorization_code') {
            $result = $service->exchangeAuthorizationCode($input, $this->baseUrl());
        } elseif ($grantType === 'refresh_token') {
            $result = $service->refreshToken($input, $this->baseUrl());
        } else {
            return $this->oauthError('unsupported_grant_type', 'Supported grant types: authorization_code, refresh_token.');
        }
        if (!($result['ok'] ?? false)) {
            return $this->oauthError(
                (string)($result['error'] ?? 'invalid_grant'),
                (string)($result['error_description'] ?? 'Token request failed.'),
                (int)($result['status'] ?? 400)
            );
        }
        return new RawJsonResponse(
            $result['body'] ?? [],
            200,
            ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']
        );
    }

    public function revoke(): RawJsonResponse
    {
        $input = $this->request()->allInput();
        $this->service()->revokeToken($input);
        return new RawJsonResponse(new \stdClass(), 200, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }
}

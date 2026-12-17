<?php
declare(strict_types=1);

namespace Web\Controller\Page;

use Api\System\Library\Service\OAuthService;
use PDO;
use Web\System\Core\Controller;

/**
 * OAuth 2.1 authorization consent page for MCP clients. Requires an active CRM
 * session; validates the client/redirect/PKCE/scopes, asks the user to approve
 * or deny, and redirects back with a single-use authorization code or error.
 */
final class OAuthAuthorizeController extends Controller
{
    public function index(): void
    {
        if (!function_exists('crmWebApiDbConnect')) {
            $this->renderError('OAuth authorization is unavailable.', 503);
            return;
        }
        $pdo = crmWebApiDbConnect($this->baseDir);
        if (!$pdo instanceof PDO) {
            $this->renderError('Database is unavailable.', 503);
            return;
        }

        $user = $this->currentUser($pdo);
        if ($user === null) {
            $this->renderError('Authentication is required to authorize this application.', 401);
            return;
        }
        if ((int)($user['is_external'] ?? 0) === 1) {
            $this->renderError('External portal accounts cannot authorize MCP clients.', 403);
            return;
        }

        $service = new OAuthService($pdo);
        $baseUrl = OAuthService::baseUrl($_SERVER, $this->requestHeaders());
        $isPost = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
        $input = $isPost ? $_POST : $_GET;

        if ($isPost) {
            $csrfCookie = trim((string)($_COOKIE[trim((string)(getenv('CRM_CSRF_COOKIE') ?: 'crm_csrf_token'))] ?? ''));
            $csrfForm = trim((string)($input['_csrf'] ?? ''));
            if ($csrfCookie === '' || $csrfForm === '' || !hash_equals($csrfCookie, $csrfForm)) {
                $this->renderError('Invalid CSRF token.', 403);
                return;
            }
        }

        $params = [];
        foreach ([
            'client_id', 'redirect_uri', 'response_type', 'code_challenge',
            'code_challenge_method', 'scope', 'state', 'resource',
        ] as $key) {
            if (isset($input[$key]) && is_scalar($input[$key])) {
                $params[$key] = (string)$input[$key];
            }
        }

        $validated = $service->validateAuthorizationRequest($params, $user, $baseUrl);
        if (!($validated['ok'] ?? false)) {
            if (!empty($validated['redirect']) && is_string($validated['redirect'])) {
                $this->redirect($validated['redirect']);
                return;
            }
            $this->renderError((string)($validated['description'] ?? 'Invalid authorization request.'), 400);
            return;
        }

        if ($isPost) {
            $decision = trim((string)($input['decision'] ?? ''));
            if ($decision === 'deny') {
                $denied = $service->denyAuthorization($validated);
                $this->redirect((string)($denied['redirect'] ?? ''));
                return;
            }
            if ($decision !== 'approve') {
                $this->renderError('Invalid decision.', 400);
                return;
            }
            $issued = $service->createAuthorizationCode($params, $user, $baseUrl);
            if (($issued['ok'] ?? false) && is_string($issued['redirect'] ?? null)) {
                $this->redirect((string)$issued['redirect']);
                return;
            }
            if (!empty($issued['redirect']) && is_string($issued['redirect'])) {
                $this->redirect((string)$issued['redirect']);
                return;
            }
            $this->renderError((string)($issued['description'] ?? 'Authorization failed.'), 400);
            return;
        }

        $scopes = [];
        foreach ((array)($validated['scopes'] ?? []) as $code) {
            $scopes[] = (string)$code;
        }
        $this->render('page/oauth_authorize', [
            'title' => 'TropaTT — OAuth authorization',
            'route' => 'oauth-authorize',
            'oauth' => $validated,
            'oauth_scopes' => $scopes,
            'oauth_csrf' => trim((string)($_COOKIE[trim((string)(getenv('CRM_CSRF_COOKIE') ?: 'crm_csrf_token'))] ?? '')),
            'oauth_user' => $user,
        ]);
    }

    /** @return array<string,mixed>|null */
    private function currentUser(PDO $pdo): ?array
    {
        $cookieName = trim((string)(getenv('CRM_API_SESSION_COOKIE') ?: 'crm_api_session'));
        $token = trim((string)($_COOKIE[$cookieName] ?? ''));
        if ($token === '' || strlen($token) > 4096) {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT u.id, u.public_id, u.login, u.full_name, u.is_root, u.is_external
             FROM user_sessions us
             INNER JOIN users u ON u.id = us.user_id
             WHERE us.token_hash = :token_hash
               AND us.revoked_at IS NULL
               AND us.expires_at > :now
               AND u.is_active = 1
               AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => hash('sha256', $token), ':now' => gmdate('Y-m-d H:i:s')]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed> */
    private function requestHeaders(): array
    {
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers) && $headers !== []) {
                return $headers;
            }
        }
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', strtolower(substr($key, 5)));
                $name = implode('-', array_map('ucfirst', explode('-', $name)));
                $headers[$name] = (string)$value;
            }
        }
        return $headers;
    }

    private function redirect(string $url): void
    {
        if ($url === '') {
            $this->renderError('Invalid redirect target.', 400);
            return;
        }
        header('Location: ' . $url, true, 302);
        exit;
    }

    private function renderError(string $message, int $status = 400): void
    {
        $this->render('page/oauth_authorize', [
            'title' => 'TropaTT — OAuth authorization',
            'route' => 'oauth-authorize',
            'oauth_error' => $message,
        ], $status);
    }
}

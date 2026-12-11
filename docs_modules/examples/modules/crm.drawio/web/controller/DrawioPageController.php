<?php
declare(strict_types=1);

namespace Module\Crm\Drawio\Controller;

use Module\Crm\Drawio\Repository\DrawioRepository;
use Web\System\Core\Controller;

final class DrawioPageController extends Controller
{
    public function index(): void
    {
        $imageId = trim((string)($_GET['image'] ?? ''));
        if ($imageId !== '') {
            $this->serveDiagramSvg($imageId);
            return;
        }
        $this->render(__DIR__ . '/../template/page/drawio.php', [
            'title' => 'Диаграммы draw.io',
            'route' => 'module-drawio',
        ]);
    }

    private function serveDiagramSvg(string $publicId): void
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{4,64}$/', $publicId)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Not found';
            return;
        }

        $cookieName = trim((string)(getenv('CRM_API_SESSION_COOKIE') ?: 'crm_api_session'));
        if ($cookieName === '') {
            $cookieName = 'crm_api_session';
        }
        $sessionToken = trim((string)($_COOKIE[$cookieName] ?? ''));
        if ($sessionToken === '' || strlen($sessionToken) > 4096 || !function_exists('crmWebApiDbConnect')) {
            http_response_code(401);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Unauthorized';
            return;
        }

        $pdo = crmWebApiDbConnect($this->baseDir);
        if ($pdo === null) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Service unavailable';
            return;
        }

        $stmt = $pdo->prepare(
            'SELECT u.id, u.is_root
             FROM user_sessions us
             INNER JOIN users u ON u.id = us.user_id
             WHERE us.token_hash = :token_hash
               AND us.revoked_at IS NULL
               AND us.expires_at > :now
               AND u.is_active = 1
               AND u.deleted_at IS NULL
               AND (u.is_external = 0 OR u.is_external IS NULL)
             LIMIT 1'
        );
        if ($stmt === false) {
            http_response_code(500);
            return;
        }
        $stmt->execute([
            'token_hash' => hash('sha256', $sessionToken),
            'now' => gmdate('Y-m-d H:i:s'),
        ]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($user)) {
            http_response_code(401);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Unauthorized';
            return;
        }

        if (!class_exists(DrawioRepository::class)) {
            require_once __DIR__ . '/../../api/repository/DrawioRepository.php';
        }
        $repo = new DrawioRepository($pdo);
        $svg = $repo->getDiagramSvgForUser($publicId, (int)$user['id'], !empty($user['is_root']));
        if ($svg === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Not found';
            return;
        }

        $svg = preg_replace('/color-scheme\s*:\s*light\s+dark\b/i', 'color-scheme: light', $svg) ?? $svg;

        header('Content-Type: image/svg+xml; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:;");
        header('Cache-Control: private, max-age=60');
        echo $svg;
    }
}

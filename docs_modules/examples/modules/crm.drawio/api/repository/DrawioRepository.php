<?php
declare(strict_types=1);

namespace Module\Crm\Drawio\Repository;

use PDO;

final class DrawioRepository
{
    private ?bool $hasSvgCol = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    private function ensureSvgColumn(): bool
    {
        if ($this->hasSvgCol !== null) {
            return $this->hasSvgCol;
        }
        try {
            $driver = strtolower((string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $cols = [];
                $q = $this->pdo->query("PRAGMA table_info('module_drawio_diagrams')");
                if ($q) {
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                        $cols[] = strtolower((string)($row['name'] ?? ''));
                    }
                }
                if ($cols !== [] && !in_array('svg_content', $cols, true)) {
                    $this->pdo->exec('ALTER TABLE module_drawio_diagrams ADD COLUMN svg_content TEXT NULL');
                    $cols[] = 'svg_content';
                }
                $this->hasSvgCol = in_array('svg_content', $cols, true);
            } else {
                $q = $this->pdo->query("SHOW COLUMNS FROM module_drawio_diagrams LIKE 'svg_content'");
                $exists = $q && $q->fetchColumn() !== false;
                if (!$exists) {
                    $this->pdo->exec('ALTER TABLE module_drawio_diagrams ADD COLUMN svg_content MEDIUMTEXT NULL');
                    $exists = true;
                }
                $this->hasSvgCol = $exists;
            }
        } catch (\Throwable) {
            $this->hasSvgCol = false;
        }
        return $this->hasSvgCol;
    }

    private function publicId(): string
    {
        return 'drw_' . bin2hex(random_bytes(10));
    }

    private function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listDiagrams(int $organizationId, ?string $pagePublicId = null): array
    {
        if ($organizationId <= 0) return [];
        $svgSelect = $this->ensureSvgColumn()
            ? ", (CASE WHEN svg_content IS NOT NULL AND svg_content != '' THEN 1 ELSE 0 END) AS has_svg"
            : ", 0 AS has_svg";
        if ($pagePublicId !== null && $pagePublicId !== '') {
            $stmt = $this->pdo->prepare("SELECT id, public_id, title, page_public_id, organization_id, created_by_user_id, created_at, updated_at{$svgSelect} FROM module_drawio_diagrams WHERE organization_id = :organization_id AND page_public_id = :page ORDER BY updated_at DESC LIMIT 500");
            $stmt->execute(['organization_id' => $organizationId, 'page' => $pagePublicId]);
        } else {
            $stmt = $this->pdo->prepare("SELECT id, public_id, title, page_public_id, organization_id, created_by_user_id, created_at, updated_at{$svgSelect} FROM module_drawio_diagrams WHERE organization_id = :organization_id ORDER BY updated_at DESC LIMIT 500");
            $stmt->execute(['organization_id' => $organizationId]);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $row['has_svg'] = !empty($row['has_svg']);
        }
        unset($row);
        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getDiagram(int $organizationId, string $publicId): ?array
    {
        if ($organizationId <= 0) return null;
        $svgSelect = $this->ensureSvgColumn() ? ', svg_content' : '';
        $stmt = $this->pdo->prepare("SELECT id, public_id, title, page_public_id, organization_id, xml_content{$svgSelect}, created_by_user_id, created_at, updated_at FROM module_drawio_diagrams WHERE organization_id = :organization_id AND public_id = :public_id LIMIT 1");
        $stmt->execute(['organization_id' => $organizationId, 'public_id' => $publicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createDiagram(array $data): array
    {
        $publicId = $this->publicId();
        $now = $this->now();
        $hasSvg = $this->ensureSvgColumn();
        if ($hasSvg) {
            $stmt = $this->pdo->prepare('INSERT INTO module_drawio_diagrams (public_id, organization_id, title, page_public_id, xml_content, svg_content, created_by_user_id, created_at, updated_at) VALUES (:public_id, :organization_id, :title, :page_public_id, :xml_content, :svg_content, :created_by_user_id, :created_at, :updated_at)');
            $stmt->execute([
                'public_id' => $publicId,
                'organization_id' => (int)$data['organization_id'],
                'title' => $data['title'],
                'page_public_id' => $data['page_public_id'] ?? null,
                'xml_content' => $data['xml_content'],
                'svg_content' => $data['svg_content'] ?? null,
                'created_by_user_id' => $data['created_by_user_id'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $stmt = $this->pdo->prepare('INSERT INTO module_drawio_diagrams (public_id, organization_id, title, page_public_id, xml_content, created_by_user_id, created_at, updated_at) VALUES (:public_id, :organization_id, :title, :page_public_id, :xml_content, :created_by_user_id, :created_at, :updated_at)');
            $stmt->execute([
                'public_id' => $publicId,
                'organization_id' => (int)$data['organization_id'],
                'title' => $data['title'],
                'page_public_id' => $data['page_public_id'] ?? null,
                'xml_content' => $data['xml_content'],
                'created_by_user_id' => $data['created_by_user_id'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        return $this->getDiagram((int)$data['organization_id'], $publicId) ?? ['public_id' => $publicId];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateDiagram(int $organizationId, string $publicId, array $data): void
    {
        $sets = [];
        if ($organizationId <= 0) return;
        $allowed = ['title', 'page_public_id', 'xml_content'];
        if ($this->ensureSvgColumn()) {
            $allowed[] = 'svg_content';
        }
        $params = ['public_id' => $publicId, 'organization_id' => $organizationId];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $sets[] = "$field = :$field";
                $params[$field] = $data[$field];
            }
        }
        if ($sets === []) {
            return;
        }
        $params['updated_at'] = $this->now();
        $sets[] = 'updated_at = :updated_at';
        $this->pdo->prepare('UPDATE module_drawio_diagrams SET ' . implode(', ', $sets) . ' WHERE organization_id = :organization_id AND public_id = :public_id')->execute($params);
    }

    public function deleteDiagram(int $organizationId, string $publicId): void
    {
        if ($organizationId <= 0) return;
        $this->pdo->prepare('DELETE FROM module_drawio_diagrams WHERE organization_id = :organization_id AND public_id = :public_id')->execute(['organization_id' => $organizationId, 'public_id' => $publicId]);
    }

    public function getDiagramSvgForUser(string $publicId, int $userId, bool $isRoot): ?string
    {
        if ($publicId === '' || $userId <= 0) {
            return null;
        }
        if (!$this->ensureSvgColumn()) {
            return null;
        }
        if ($isRoot) {
            $stmt = $this->pdo->prepare('SELECT svg_content FROM module_drawio_diagrams WHERE public_id = :public_id LIMIT 1');
            $stmt->execute(['public_id' => $publicId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT d.svg_content
                 FROM module_drawio_diagrams d
                 INNER JOIN organization_memberships om ON om.organization_id = d.organization_id AND om.user_id = :user_id
                 WHERE d.public_id = :public_id
                 LIMIT 1'
            );
            $stmt->execute(['public_id' => $publicId, 'user_id' => $userId]);
        }
        $svg = $stmt->fetchColumn();
        if (!is_string($svg) || trim($svg) === '') {
            return null;
        }
        return $svg;
    }
}

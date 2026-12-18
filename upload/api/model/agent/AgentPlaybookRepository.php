<?php
declare(strict_types=1);

namespace Api\Model\Agent;

use PDO;

/**
 * Workspace-scoped persistence for custom MCP playbook prompts.
 */
final class AgentPlaybookRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string,mixed>> */
    public function listByOrganization(int $organizationId, bool $includeDisabled = true): array
    {
        if ($organizationId <= 0) {
            return [];
        }
        $sql = 'SELECT * FROM agent_playbooks WHERE organization_id = :organization_id';
        if (!$includeDisabled) {
            $sql .= ' AND is_enabled = 1';
        }
        $sql .= ' ORDER BY title ASC, name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':organization_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findByOrganizationAndName(int $organizationId, string $name): ?array
    {
        if ($organizationId <= 0 || $name === '') {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT * FROM agent_playbooks WHERE organization_id = :organization_id AND name = :name LIMIT 1'
        );
        $stmt->execute([':organization_id' => $organizationId, ':name' => $name]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function findByOrganizationAndPublicId(int $organizationId, string $publicId): ?array
    {
        if ($organizationId <= 0 || $publicId === '') {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT * FROM agent_playbooks WHERE organization_id = :organization_id AND public_id = :public_id LIMIT 1'
        );
        $stmt->execute([':organization_id' => $organizationId, ':public_id' => $publicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @param array<string,mixed> $data */
    public function insert(array $data): string
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO agent_playbooks
             (public_id, organization_id, name, title, description, body_markdown, is_enabled, row_version,
              created_by_user_id, updated_by_user_id, created_at, updated_at)
             VALUES
             (:public_id, :organization_id, :name, :title, :description, :body_markdown, :is_enabled, 1,
              :created_by_user_id, :updated_by_user_id, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':public_id' => $data['public_id'],
            ':organization_id' => $data['organization_id'],
            ':name' => $data['name'],
            ':title' => $data['title'],
            ':description' => $data['description'],
            ':body_markdown' => $data['body_markdown'],
            ':is_enabled' => $data['is_enabled'],
            ':created_by_user_id' => $data['created_by_user_id'],
            ':updated_by_user_id' => $data['updated_by_user_id'],
            ':created_at' => $data['created_at'],
            ':updated_at' => $data['updated_at'],
        ]);
        return (string)$data['public_id'];
    }

    /**
     * @param array<string,mixed> $fields validated column => value pairs
     * @return array{status:string,row:?array<string,mixed>,current_row_version:?int}
     */
    public function updateByPublicId(
        int $organizationId,
        string $publicId,
        int $expectedRowVersion,
        array $fields,
        ?int $updatedByUserId,
        string $updatedAt
    ): array {
        if ($organizationId <= 0 || $publicId === '') {
            return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
        }
        if ($fields === []) {
            $current = $this->findByOrganizationAndPublicId($organizationId, $publicId);
            if ($current === null) {
                return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
            }
            if ((int)$current['row_version'] !== $expectedRowVersion) {
                return ['status' => 'conflict', 'row' => null, 'current_row_version' => (int)$current['row_version']];
            }
            return ['status' => 'ok', 'row' => $current, 'current_row_version' => $expectedRowVersion];
        }
        $sets = [];
        $params = [
            ':organization_id' => $organizationId,
            ':public_id' => $publicId,
            ':expected_row_version' => $expectedRowVersion,
            ':updated_by_user_id' => $updatedByUserId,
            ':updated_at' => $updatedAt,
        ];
        foreach ($fields as $column => $value) {
            $placeholder = ':set_' . $column;
            $sets[] = $column . ' = ' . $placeholder;
            $params[$placeholder] = $value;
        }
        $sets[] = 'row_version = row_version + 1';
        $sets[] = 'updated_by_user_id = :updated_by_user_id';
        $sets[] = 'updated_at = :updated_at';
        $stmt = $this->pdo->prepare(
            'UPDATE agent_playbooks SET ' . implode(', ', $sets)
            . ' WHERE organization_id = :organization_id AND public_id = :public_id'
            . ' AND row_version = :expected_row_version'
        );
        $stmt->execute($params);
        if ($stmt->rowCount() < 1) {
            $current = $this->findByOrganizationAndPublicId($organizationId, $publicId);
            if ($current === null) {
                return ['status' => 'not_found', 'row' => null, 'current_row_version' => null];
            }
            return ['status' => 'conflict', 'row' => null, 'current_row_version' => (int)$current['row_version']];
        }
        return [
            'status' => 'ok',
            'row' => $this->findByOrganizationAndPublicId($organizationId, $publicId),
            'current_row_version' => $expectedRowVersion + 1,
        ];
    }

    /** @param array<string,mixed> $data */
    public function insertVersion(array $data): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO agent_playbook_versions
             (public_id, playbook_id, organization_id, version, name, title, description, body_markdown,
              is_enabled, change_note, created_by_user_id, created_at)
             VALUES
             (:public_id, :playbook_id, :organization_id, :version, :name, :title, :description, :body_markdown,
              :is_enabled, :change_note, :created_by_user_id, :created_at)'
        );
        $stmt->execute([
            ':public_id' => $data['public_id'],
            ':playbook_id' => (int)$data['playbook_id'],
            ':organization_id' => (int)$data['organization_id'],
            ':version' => (int)$data['version'],
            ':name' => $data['name'],
            ':title' => $data['title'],
            ':description' => $data['description'],
            ':body_markdown' => $data['body_markdown'],
            ':is_enabled' => (int)$data['is_enabled'],
            ':change_note' => $data['change_note'] ?? null,
            ':created_by_user_id' => $data['created_by_user_id'] ?? null,
            ':created_at' => $data['created_at'],
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function listVersions(int $organizationId, int $playbookId): array
    {
        if ($organizationId <= 0 || $playbookId <= 0) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT * FROM agent_playbook_versions
             WHERE organization_id = :organization_id AND playbook_id = :playbook_id
             ORDER BY version DESC'
        );
        $stmt->execute([':organization_id' => $organizationId, ':playbook_id' => $playbookId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findVersion(int $organizationId, int $playbookId, int $version): ?array
    {
        if ($organizationId <= 0 || $playbookId <= 0 || $version < 1) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT * FROM agent_playbook_versions
             WHERE organization_id = :organization_id AND playbook_id = :playbook_id AND version = :version
             LIMIT 1'
        );
        $stmt->execute([':organization_id' => $organizationId, ':playbook_id' => $playbookId, ':version' => $version]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function deleteVersionsByPlaybookId(int $organizationId, int $playbookId): void
    {
        if ($organizationId <= 0 || $playbookId <= 0) {
            return;
        }
        $this->pdo->prepare(
            'DELETE FROM agent_playbook_versions WHERE organization_id = :organization_id AND playbook_id = :playbook_id'
        )->execute([':organization_id' => $organizationId, ':playbook_id' => $playbookId]);
    }

    public function deleteByPublicId(int $organizationId, string $publicId): bool
    {
        if ($organizationId <= 0 || $publicId === '') {
            return false;
        }
        $row = $this->findByOrganizationAndPublicId($organizationId, $publicId);
        if ($row === null) {
            return false;
        }
        $this->deleteVersionsByPlaybookId($organizationId, (int)($row['id'] ?? 0));
        $stmt = $this->pdo->prepare(
            'DELETE FROM agent_playbooks WHERE organization_id = :organization_id AND public_id = :public_id'
        );
        $stmt->execute([':organization_id' => $organizationId, ':public_id' => $publicId]);
        return $stmt->rowCount() > 0;
    }
}

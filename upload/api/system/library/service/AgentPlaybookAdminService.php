<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Agent\AgentPlaybookRepository;
use Api\System\Library\Logger\JsonLogger;
use InvalidArgumentException;
use PDOException;

/**
 * Workspace-scoped administration of custom MCP playbook prompts.
 *
 * Built-in prompt names are reserved and cannot be overridden. Custom prompts
 * expose one optional `context` argument and are returned by prompts/list and
 * prompts/get only while enabled.
 */
final class AgentPlaybookAdminService
{
    private const MAX_NAME = 64;
    private const MAX_TITLE = 160;
    private const MAX_DESCRIPTION = 500;
    private const MAX_BODY = 16000;

    public function __construct(
        private readonly AgentPlaybookRepository $repo,
        private readonly JsonLogger $logger,
        private readonly string $requestId,
    ) {
    }

    /** @return array<string,mixed> */
    public function list(int $organizationId): array
    {
        if ($organizationId <= 0) {
            return ['error' => 'PLAYBOOK_ACCESS_DENIED'];
        }
        $items = array_map(fn(array $row): array => $this->formatRow($row), $this->repo->listByOrganization($organizationId, true));
        return ['items' => $items];
    }

    /** @return array<string,mixed>|null */
    public function get(int $organizationId, string $publicId): ?array
    {
        if ($organizationId <= 0 || !$this->validPublicId($publicId)) {
            return null;
        }
        $row = $this->repo->findByOrganizationAndPublicId($organizationId, $publicId);
        return $row !== null ? $this->formatRow($row) : null;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function create(int $organizationId, int $actorId, array $input): array
    {
        if ($organizationId <= 0 || $actorId <= 0) {
            return ['error' => 'PLAYBOOK_ACCESS_DENIED'];
        }
        try {
            $name = $this->normalizeName($input['name'] ?? null);
            $this->rejectSecrets($name);
            if ((new AgentPlaybookService())->isBuiltinName($name)) {
                return ['error' => 'PLAYBOOK_NAME_RESERVED'];
            }
            $title = $this->normalizeText($input['title'] ?? null, self::MAX_TITLE, true, 'INVALID_PLAYBOOK_TITLE');
            $description = $this->normalizeText($input['description'] ?? null, self::MAX_DESCRIPTION, true, 'INVALID_PLAYBOOK_DESCRIPTION');
            $body = $this->normalizeText($input['body_markdown'] ?? null, self::MAX_BODY, true, 'INVALID_PLAYBOOK_BODY');
            $enabled = array_key_exists('is_enabled', $input)
                ? $this->normalizeEnabled($input['is_enabled'])
                : 1;
            if (AgentProfile::hardened()) {
                $enabled = 0;
            }
            if ($this->repo->findByOrganizationAndName($organizationId, $name) !== null) {
                return ['error' => 'PLAYBOOK_NAME_TAKEN'];
            }
            $changeNote = $this->normalizeChangeNote($input['change_note'] ?? null);
            $now = gmdate('Y-m-d H:i:s');
            $publicId = 'pbk_' . bin2hex(random_bytes(8));
            try {
                $this->repo->insert([
                    'public_id' => $publicId,
                    'organization_id' => $organizationId,
                    'name' => $name,
                    'title' => $title,
                    'description' => $description,
                    'body_markdown' => $body,
                    'is_enabled' => $enabled,
                    'created_by_user_id' => $actorId,
                    'updated_by_user_id' => $actorId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (PDOException $e) {
                if ((string)$e->getCode() === '23000' || (int)($e->errorInfo[1] ?? 0) === 1062) {
                    return ['error' => 'PLAYBOOK_NAME_TAKEN'];
                }
                throw $e;
            }
            $this->logger->info('agent_playbook_created', [
                'organization_id' => $organizationId,
                'actor_user_id' => $actorId,
                'public_id' => $publicId,
                'name' => $name,
                'request_id' => $this->requestId,
            ]);
            $row = $this->repo->findByOrganizationAndPublicId($organizationId, $publicId);
            if ($row !== null) {
                $this->snapshotVersion($organizationId, $row, 1, $actorId, $changeNote);
            }
            return ['playbook' => $this->formatRow($row ?? [])];
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function update(int $organizationId, int $actorId, string $publicId, int $expectedRowVersion, array $input): array
    {
        if ($organizationId <= 0 || $actorId <= 0) {
            return ['error' => 'PLAYBOOK_ACCESS_DENIED'];
        }
        if (!$this->validPublicId($publicId)) {
            return ['error' => 'INVALID_PLAYBOOK_ID'];
        }
        if ($expectedRowVersion < 1) {
            return ['error' => 'INVALID_PLAYBOOK_ROW_VERSION'];
        }
        try {
            $fields = [];
            if (array_key_exists('title', $input)) {
                $fields['title'] = $this->normalizeText($input['title'], self::MAX_TITLE, true, 'INVALID_PLAYBOOK_TITLE');
            }
            if (array_key_exists('description', $input)) {
                $fields['description'] = $this->normalizeText($input['description'], self::MAX_DESCRIPTION, true, 'INVALID_PLAYBOOK_DESCRIPTION');
            }
            if (array_key_exists('body_markdown', $input)) {
                $fields['body_markdown'] = $this->normalizeText($input['body_markdown'], self::MAX_BODY, true, 'INVALID_PLAYBOOK_BODY');
            }
            if (array_key_exists('is_enabled', $input)) {
                $fields['is_enabled'] = $this->normalizeEnabled($input['is_enabled']);
            }
            if (array_key_exists('name', $input)) {
                $current = $this->repo->findByOrganizationAndPublicId($organizationId, $publicId);
                if ($current !== null && trim((string)$input['name']) !== (string)$current['name']) {
                    return ['error' => 'INVALID_PLAYBOOK_UPDATE'];
                }
            }
            if ($fields === []) {
                return ['error' => 'INVALID_PLAYBOOK_UPDATE'];
            }
            $changeNote = $this->normalizeChangeNote($input['change_note'] ?? null);
            if (AgentProfile::hardened()) {
                $current = $this->repo->findByOrganizationAndPublicId($organizationId, $publicId);
                if ($current === null) {
                    return ['error' => 'PLAYBOOK_NOT_FOUND'];
                }
                if ((int)$current['row_version'] !== $expectedRowVersion) {
                    return ['error' => 'PLAYBOOK_VERSION_CONFLICT', 'current_row_version' => (int)$current['row_version']];
                }
                $edited = false;
                foreach (['title', 'description', 'body_markdown'] as $key) {
                    $edited = $edited || (isset($fields[$key]) && $fields[$key] !== $current[$key]);
                }
                if ($edited) {
                    $fields['is_enabled'] = 0;
                } elseif (!empty($fields['is_enabled']) && empty($current['is_enabled'])) {
                    if ($actorId === (int)($current['updated_by_user_id'] ?? $current['created_by_user_id'])) {
                        return ['error' => 'INVALID_PLAYBOOK_SELF_APPROVAL'];
                    }
                    foreach (['name', 'title', 'description', 'body_markdown'] as $key) {
                        $this->rejectSecrets((string)$current[$key]);
                    }
                } elseif (empty($current['is_enabled'])) {
                    return ['error' => 'INVALID_PLAYBOOK_UPDATE'];
                }
            }
            $result = $this->repo->updateByPublicId(
                $organizationId,
                $publicId,
                $expectedRowVersion,
                $fields,
                $actorId,
                gmdate('Y-m-d H:i:s')
            );
            if ($result['status'] === 'not_found') {
                return ['error' => 'PLAYBOOK_NOT_FOUND'];
            }
            if ($result['status'] === 'conflict') {
                return [
                    'error' => 'PLAYBOOK_VERSION_CONFLICT',
                    'current_row_version' => $result['current_row_version'],
                ];
            }
            if (is_array($result['row'] ?? null)) {
                $newVersion = (int)($result['row']['row_version'] ?? ($expectedRowVersion + 1));
                $this->snapshotVersion($organizationId, $result['row'], $newVersion, $actorId, $changeNote);
            }
            $this->logger->info('agent_playbook_updated', [
                'organization_id' => $organizationId,
                'actor_user_id' => $actorId,
                'public_id' => $publicId,
                'fields' => array_keys($fields),
                'request_id' => $this->requestId,
            ]);
            return ['playbook' => $this->formatRow($result['row'] ?? [])];
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public function delete(int $organizationId, int $actorId, string $publicId): bool
    {
        if ($organizationId <= 0 || $actorId <= 0 || !$this->validPublicId($publicId)) {
            return false;
        }
        $deleted = $this->repo->deleteByPublicId($organizationId, $publicId);
        if ($deleted) {
            $this->logger->info('agent_playbook_deleted', [
                'organization_id' => $organizationId,
                'actor_user_id' => $actorId,
                'public_id' => $publicId,
                'request_id' => $this->requestId,
            ]);
        }
        return $deleted;
    }

    /** @return array<string,mixed> */
    public function versions(int $organizationId, string $publicId): array
    {
        if ($organizationId <= 0 || !$this->validPublicId($publicId)) {
            return ['error' => 'INVALID_PLAYBOOK_ID'];
        }
        $row = $this->repo->findByOrganizationAndPublicId($organizationId, $publicId);
        if ($row === null) {
            return ['error' => 'PLAYBOOK_NOT_FOUND'];
        }
        $versions = array_map(
            fn(array $version): array => $this->formatVersion($version),
            $this->repo->listVersions($organizationId, (int)$row['id'])
        );
        return ['versions' => $versions, 'current_row_version' => (int)$row['row_version'], 'public_id' => $publicId];
    }

    /** @return array<string,mixed> */
    public function version(int $organizationId, string $publicId, int $version): array
    {
        if ($organizationId <= 0 || !$this->validPublicId($publicId)) {
            return ['error' => 'INVALID_PLAYBOOK_ID'];
        }
        if ($version < 1) {
            return ['error' => 'INVALID_PLAYBOOK_VERSION'];
        }
        $row = $this->repo->findByOrganizationAndPublicId($organizationId, $publicId);
        if ($row === null) {
            return ['error' => 'PLAYBOOK_NOT_FOUND'];
        }
        $snapshot = $this->repo->findVersion($organizationId, (int)$row['id'], $version);
        if ($snapshot === null) {
            return ['error' => 'PLAYBOOK_VERSION_NOT_FOUND'];
        }
        return ['version' => $this->formatVersion($snapshot), 'public_id' => $publicId];
    }

    /** @return array<string,mixed> */
    public function diff(int $organizationId, string $publicId, ?int $fromVersion, ?int $toVersion): array
    {
        if ($organizationId <= 0 || !$this->validPublicId($publicId)) {
            return ['error' => 'INVALID_PLAYBOOK_ID'];
        }
        $row = $this->repo->findByOrganizationAndPublicId($organizationId, $publicId);
        if ($row === null) {
            return ['error' => 'PLAYBOOK_NOT_FOUND'];
        }
        $all = $this->repo->listVersions($organizationId, (int)$row['id']);
        if ($all === []) {
            return ['error' => 'PLAYBOOK_VERSION_NOT_FOUND'];
        }
        $maxVersion = max(array_map(static fn(array $v): int => (int)$v['version'], $all));
        $toVersion = $toVersion ?? $maxVersion;
        $fromVersion = $fromVersion ?? max(1, $toVersion - 1);
        if ($fromVersion < 1 || $toVersion < 1) {
            return ['error' => 'INVALID_PLAYBOOK_VERSION'];
        }
        $old = $this->repo->findVersion($organizationId, (int)$row['id'], $fromVersion);
        $new = $this->repo->findVersion($organizationId, (int)$row['id'], $toVersion);
        if ($old === null || $new === null) {
            return ['error' => 'PLAYBOOK_VERSION_NOT_FOUND'];
        }
        $changes = [];
        $anyChanged = false;
        foreach (['title', 'description', 'body_markdown'] as $field) {
            $oldText = (string)($old[$field] ?? '');
            $newText = (string)($new[$field] ?? '');
            $changed = $oldText !== $newText;
            $anyChanged = $anyChanged || $changed;
            $changes[$field] = [
                'changed' => $changed,
                'diff' => $changed ? KnowledgeTextDiffService::lineDiff($oldText, $newText) : [],
            ];
        }
        $oldEnabled = (int)($old['is_enabled'] ?? 1) === 1;
        $newEnabled = (int)($new['is_enabled'] ?? 1) === 1;
        $enabledChanged = $oldEnabled !== $newEnabled;
        $anyChanged = $anyChanged || $enabledChanged;
        $changes['is_enabled'] = ['changed' => $enabledChanged, 'old' => $oldEnabled, 'new' => $newEnabled];
        return [
            'public_id' => $publicId,
            'from_version' => $fromVersion,
            'to_version' => $toVersion,
            'changed' => $anyChanged,
            'changes' => $changes,
            'from' => $this->formatVersion($old),
            'to' => $this->formatVersion($new),
        ];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function restore(int $organizationId, int $actorId, string $publicId, int $expectedRowVersion, int $version, array $input = []): array
    {
        if ($organizationId <= 0 || $actorId <= 0) {
            return ['error' => 'PLAYBOOK_ACCESS_DENIED'];
        }
        if (!$this->validPublicId($publicId)) {
            return ['error' => 'INVALID_PLAYBOOK_ID'];
        }
        if ($expectedRowVersion < 1 || $version < 1) {
            return ['error' => 'INVALID_PLAYBOOK_ROW_VERSION'];
        }
        $row = $this->repo->findByOrganizationAndPublicId($organizationId, $publicId);
        if ($row === null) {
            return ['error' => 'PLAYBOOK_NOT_FOUND'];
        }
        $snapshot = $this->repo->findVersion($organizationId, (int)$row['id'], $version);
        if ($snapshot === null) {
            return ['error' => 'PLAYBOOK_VERSION_NOT_FOUND'];
        }
        try {
            $note = $this->normalizeChangeNote($input['change_note'] ?? null);
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
        $restoreNote = trim('Restored from v' . $version . ($note !== null ? ': ' . $note : ''));
        return $this->update($organizationId, $actorId, $publicId, $expectedRowVersion, [
            'title' => (string)$snapshot['title'],
            'description' => (string)$snapshot['description'],
            'body_markdown' => (string)$snapshot['body_markdown'],
            'is_enabled' => (int)$snapshot['is_enabled'],
            'change_note' => $restoreNote,
        ]);
    }

    /** @param array<string,mixed> $row */
    private function snapshotVersion(int $organizationId, array $row, int $version, int $actorId, ?string $changeNote): void
    {
        $this->repo->insertVersion([
            'public_id' => 'pbv_' . bin2hex(random_bytes(8)),
            'playbook_id' => (int)($row['id'] ?? 0),
            'organization_id' => $organizationId,
            'version' => $version,
            'name' => (string)($row['name'] ?? ''),
            'title' => (string)($row['title'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'body_markdown' => (string)($row['body_markdown'] ?? ''),
            'is_enabled' => (int)($row['is_enabled'] ?? 1),
            'change_note' => $changeNote,
            'created_by_user_id' => $actorId,
            'created_at' => (string)($row['updated_at'] ?? gmdate('Y-m-d H:i:s')),
        ]);
    }

    private function normalizeChangeNote(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_PLAYBOOK_CHANGE_NOTE');
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (!mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0") || mb_strlen($value, 'UTF-8') > 500) {
            throw new InvalidArgumentException('INVALID_PLAYBOOK_CHANGE_NOTE');
        }
        $this->rejectSecrets($value);
        return $value;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function formatVersion(array $row): array
    {
        return [
            'public_id' => (string)($row['public_id'] ?? ''),
            'version' => (int)($row['version'] ?? 1),
            'name' => (string)($row['name'] ?? ''),
            'title' => (string)($row['title'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'body_markdown' => (string)($row['body_markdown'] ?? ''),
            'is_enabled' => ((int)($row['is_enabled'] ?? 0)) === 1,
            'change_note' => ($row['change_note'] ?? null) !== null ? (string)$row['change_note'] : null,
            'created_at' => (string)($row['created_at'] ?? ''),
        ];
    }

    private function normalizeName(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_PLAYBOOK_NAME');
        }
        $name = mb_strtolower(trim($value), 'UTF-8');
        if (strlen($name) > self::MAX_NAME || preg_match('/\A[a-z0-9][a-z0-9_-]{2,63}\z/', $name) !== 1) {
            throw new InvalidArgumentException('INVALID_PLAYBOOK_NAME');
        }
        return $name;
    }

    private function normalizeText(mixed $value, int $maxChars, bool $required, string $error): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException($error);
        }
        $value = trim($value);
        if ($value === '') {
            if ($required) {
                throw new InvalidArgumentException($error);
            }
            return '';
        }
        if (!mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0") || mb_strlen($value, 'UTF-8') > $maxChars) {
            throw new InvalidArgumentException($error);
        }
        $this->rejectSecrets($value);
        return $value;
    }

    private function rejectSecrets(string $value): void
    {
        $pattern = '~-----BEGIN [A-Z ]*PRIVATE KEY-----|\b(?:apk_|gh[pousr]_|github_pat_|sk-|xox[baprs]-)[A-Za-z0-9_-]{16,}|\bBearer\s+[A-Za-z0-9._+/=-]{16,}|\b(?:api[_-]?key|password|secret|access_token)\s*[:=]\s*["\']?[^\s"\']{12,}~i';
        if (preg_match($pattern, $value) !== 0) {
            throw new InvalidArgumentException('INVALID_PLAYBOOK_SECRET');
        }
    }

    private function normalizeEnabled(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if ($value === 1 || $value === '1' || $value === true) {
            return 1;
        }
        if ($value === 0 || $value === '0' || $value === false) {
            return 0;
        }
        throw new InvalidArgumentException('INVALID_PLAYBOOK_ENABLED');
    }

    private function validPublicId(string $publicId): bool
    {
        return preg_match('/\Apbk_[A-Za-z0-9]{1,60}\z/', $publicId) === 1;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function formatRow(array $row): array
    {
        return [
            'public_id' => (string)($row['public_id'] ?? ''),
            'name' => (string)($row['name'] ?? ''),
            'title' => (string)($row['title'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'body_markdown' => (string)($row['body_markdown'] ?? ''),
            'is_enabled' => ((int)($row['is_enabled'] ?? 0)) === 1,
            'row_version' => (int)($row['row_version'] ?? 1),
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }
}

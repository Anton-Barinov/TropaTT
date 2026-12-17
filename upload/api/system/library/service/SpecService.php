<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\System\Library\Support\Ulid;
use PDO;
use Throwable;

final class SpecService
{
    public const SPEC_STATUSES = ['active', 'deprecated'];
    public const CHANGE_STATUSES = ['draft', 'review', 'approved', 'in_progress', 'done', 'cancelled', 'archived'];
    public const STRENGTHS = ['must', 'should', 'may'];
    public const OPS = ['ADDED', 'MODIFIED', 'REMOVED'];

    private const TRANSITIONS = [
        'draft' => ['review', 'approved', 'in_progress', 'cancelled'],
        'review' => ['draft', 'approved', 'in_progress', 'cancelled'],
        'approved' => ['draft', 'review', 'in_progress', 'done', 'cancelled'],
        'in_progress' => ['draft', 'review', 'approved', 'done', 'cancelled'],
        'done' => ['approved', 'in_progress'],
        'cancelled' => ['draft', 'review', 'approved'],
        'archived' => [],
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly ?SpecMarkdownService $markdown = null
    ) {
    }

    private function md(): SpecMarkdownService
    {
        return $this->markdown ?? new SpecMarkdownService();
    }

    private function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private function orgId(array $actor): int
    {
        $id = (int)($actor['organization_id'] ?? 0);
        return $id > 0 ? $id : 0;
    }

    private function isRoot(array $actor): bool
    {
        return !empty($actor['is_root']);
    }

    private function readOrg(array $actor): ?int
    {
        $org = $this->orgId($actor);
        if ($org > 0) {
            return $org;
        }
        if ($this->isRoot($actor)) {
            return null;
        }
        throw new SpecException(
            'SPEC_WORKSPACE_REQUIRED',
            'An active workspace is required to access specifications. Select a workspace in the CRM or pass organization_public_id (list options with crm_list_available_organizations).',
            403
        );
    }

    private function writeOrg(array $actor): int
    {
        $org = $this->orgId($actor);
        if ($org > 0) {
            return $org;
        }
        throw new SpecException(
            'SPEC_WORKSPACE_REQUIRED',
            'Select a workspace before modifying specifications: pass organization_public_id (list options with crm_list_available_organizations) or select a workspace in the CRM.',
            403
        );
    }

    private function actorId(array $actor): int
    {
        $id = (int)($actor['id'] ?? 0);
        if ($id > 0) {
            return $id;
        }
        $publicId = trim((string)($actor['public_id'] ?? ''));
        if ($publicId === '') {
            return 0;
        }
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE public_id = :public_id LIMIT 1');
        $stmt->execute(['public_id' => $publicId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function textLength(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    private function filterString(array $input, string $key): string
    {
        $value = $input[$key] ?? null;
        return is_scalar($value) ? trim((string)$value) : '';
    }

    private function filterInt(array $input, string $key, int $default): int
    {
        $value = $input[$key] ?? null;
        if (!is_scalar($value) || is_bool($value) || trim((string)$value) === '' || !is_numeric($value)) {
            return $default;
        }
        return (int)$value;
    }

    /** @return array{0:int,1:int,2:int} */
    private function paginate(array $input, int $defaultLimit = 50): array
    {
        $page = $this->filterInt($input, 'page', 1);
        if ($page < 1) {
            $page = 1;
        }
        $limit = $this->filterInt($input, 'limit', $defaultLimit);
        if ($limit < 1) {
            $limit = $defaultLimit;
        }
        $limit = min(100, $limit);
        return [$page, $limit, ($page - 1) * $limit];
    }

    /** @param array<string,mixed> $errors */
    private function validationError(array $errors, string $message = 'Validation error.'): SpecException
    {
        return new SpecException('SPEC_VALIDATION_ERROR', $message, 422, $errors);
    }

    /** @param array<string,mixed> $errors */
    private function conflictError(string $message, array $errors = []): SpecException
    {
        return new SpecException('SPEC_CONFLICT', $message, 409, $errors);
    }

    private function notFound(string $code, string $message): SpecException
    {
        return new SpecException($code, $message, 404);
    }

    private function scalarString(mixed $value, string $field, int $max, string $label): string
    {
        if (is_array($value) || is_object($value)) {
            throw $this->validationError([$field => [$label . ' must be a string.']]);
        }
        $text = trim((string)$value);
        if ($this->textLength($text) > $max) {
            throw $this->validationError([$field => [$label . ' must not exceed ' . $max . ' characters.']]);
        }
        return $text;
    }

    private function requiredString(array $input, string $field, int $max, string $label): string
    {
        $text = $this->scalarString($input[$field] ?? '', $field, $max, $label);
        if ($text === '') {
            throw $this->validationError([$field => [$label . ' is required.']]);
        }
        return $text;
    }

    private function optionalString(array $input, string $field, int $max, string $label): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null) {
            return null;
        }
        $text = $this->scalarString($input[$field], $field, $max, $label);
        return $text === '' ? null : $text;
    }

    private function normalizeStrength(mixed $value, string $default = 'must'): string
    {
        $strength = $this->lower(trim((string)(is_scalar($value) ? $value : '')));
        if ($strength === '') {
            return $default;
        }
        if (!in_array($strength, self::STRENGTHS, true)) {
            throw $this->validationError(['strength' => ['strength must be one of: must, should, may.']]);
        }
        return $strength;
    }

    private function normalizeOp(mixed $value): string
    {
        $op = strtoupper(trim((string)(is_scalar($value) ? $value : '')));
        if (!in_array($op, self::OPS, true)) {
            throw $this->validationError(['op' => ['op must be one of: ADDED, MODIFIED, REMOVED.']]);
        }
        return $op;
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int)$value !== 0;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($normalized, ['0', 'false', 'no', 'off', ''], true)) {
                return false;
            }
        }
        if ($value === null) {
            return false;
        }
        throw $this->validationError(['is_done' => ['is_done must be a boolean.']]);
    }

    private function transliterate(string $value): string
    {
        static $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
            'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '',
            'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
            'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D', 'Е' => 'E', 'Ё' => 'E',
            'Ж' => 'Zh', 'З' => 'Z', 'И' => 'I', 'Й' => 'Y', 'К' => 'K', 'Л' => 'L', 'М' => 'M',
            'Н' => 'N', 'О' => 'O', 'П' => 'P', 'Р' => 'R', 'С' => 'S', 'Т' => 'T', 'У' => 'U',
            'Ф' => 'F', 'Х' => 'H', 'Ц' => 'Ts', 'Ч' => 'Ch', 'Ш' => 'Sh', 'Щ' => 'Sch', 'Ъ' => '',
            'Ы' => 'Y', 'Ь' => '', 'Э' => 'E', 'Ю' => 'Yu', 'Я' => 'Ya',
        ];
        return strtr($value, $map);
    }

    private function deriveSlug(string $source, string $prefix, int $max = 80): string
    {
        $slug = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $this->transliterate($source)));
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = $prefix . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
        }
        if (strlen($slug) > $max) {
            $slug = rtrim(substr($slug, 0, $max), '-');
        }
        return $slug;
    }

    /** @return array{slug:string,explicit:bool} */
    private function slugInput(mixed $raw, string $source, string $prefix, int $max = 80): array
    {
        if ($raw !== null && $raw !== '' && !is_scalar($raw)) {
            throw $this->validationError(['slug' => ['Slug must be a string.']]);
        }
        $value = trim((string)($raw ?? ''));
        if ($value === '') {
            return ['slug' => $this->deriveSlug($source, $prefix, $max), 'explicit' => false];
        }
        $normalized = strtolower($value);
        if (strlen($normalized) > $max || preg_match('/^[a-z0-9][a-z0-9._-]*$/', $normalized) !== 1) {
            throw $this->validationError([
                'slug' => ['Slug must contain only lowercase latin letters, digits, dots, dashes or underscores and must not exceed ' . $max . ' characters.'],
            ]);
        }
        return ['slug' => $normalized, 'explicit' => true];
    }

    private function ensureUniqueSlug(string $table, int $orgId, string $slug, bool $explicit, ?int $excludeId = null): string
    {
        $base = $slug;
        $candidate = $base;
        for ($i = 1; $i <= 50; $i++) {
            $sql = 'SELECT id FROM ' . $table . ' WHERE organization_id = :organization_id AND slug = :slug';
            $params = ['organization_id' => $orgId, 'slug' => $candidate];
            if ($excludeId !== null) {
                $sql .= ' AND id <> :exclude_id';
                $params['exclude_id'] = $excludeId;
            }
            $sql .= ' LIMIT 1';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            if ($stmt->fetchColumn() === false) {
                return $candidate;
            }
            if ($explicit) {
                throw new SpecException('SPEC_SLUG_TAKEN', 'A record with this slug already exists.', 409, [
                    'slug' => ['Slug "' . $slug . '" is already in use.'],
                ]);
            }
            $candidate = $base . '-' . ($i + 1);
            if (strlen($candidate) > 80) {
                $candidate = rtrim(substr($base, 0, 70), '-') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
            }
        }
        return $base . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
    }

    private function normalizeRequirementKey(mixed $raw, string $fallbackTitle): string
    {
        $value = trim((string)(is_scalar($raw) ? $raw : ''));
        $key = $value !== '' ? strtolower($value) : $this->deriveSlug($fallbackTitle, 'req', 64);
        if ($key === '' || strlen($key) > 96 || preg_match('/^[a-z0-9][a-z0-9._-]*$/', $key) !== 1) {
            throw $this->validationError([
                'requirement_key' => ['requirement_key must contain only lowercase latin letters, digits, dots, dashes or underscores and must not exceed 96 characters.'],
            ]);
        }
        return $key;
    }

    /** @return list<string> */
    private function normalizeLabels(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : explode(',', $raw);
        }
        if (!is_array($raw)) {
            throw $this->validationError(['labels' => ['labels must be an array of strings.']]);
        }
        $labels = [];
        foreach ($raw as $label) {
            if (!is_scalar($label)) {
                throw $this->validationError(['labels' => ['Each label must be a string.']]);
            }
            $clean = trim((string)$label);
            if ($clean === '') {
                continue;
            }
            if ($this->textLength($clean) > 40 || preg_match('/[\x00-\x1F\x7F]/', $clean) === 1) {
                throw $this->validationError(['labels' => ['Each label must not exceed 40 characters and must not contain control characters.']]);
            }
            $labels[] = $clean;
        }
        $labels = array_values(array_unique($labels));
        if (count($labels) > 20) {
            throw $this->validationError(['labels' => ['A change can have at most 20 labels.']]);
        }
        return $labels;
    }

    /** @return list<array{name:string,given:string,when:string,then:string}> */
    private function normalizeScenarios(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $raw = $decoded;
            } else {
                throw $this->validationError(['scenarios' => ['scenarios must be an array.']]);
            }
        }
        if (!is_array($raw)) {
            throw $this->validationError(['scenarios' => ['scenarios must be an array.']]);
        }
        if (count($raw) > 50) {
            throw $this->validationError(['scenarios' => ['A requirement can have at most 50 scenarios.']]);
        }
        $scenarios = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                throw $this->validationError(['scenarios' => ['Each scenario must be an object.']]);
            }
            $values = [];
            foreach (['name', 'given', 'when', 'then'] as $field) {
                $fieldValue = $item[$field] ?? '';
                if (is_array($fieldValue) || is_object($fieldValue)) {
                    throw $this->validationError(['scenarios' => ['Scenario ' . $field . ' must be a string.']]);
                }
                $clean = trim((string)$fieldValue);
                if ($this->textLength($clean) > 2000) {
                    throw $this->validationError(['scenarios' => ['Scenario ' . $field . ' must not exceed 2000 characters.']]);
                }
                $values[$field] = $clean;
            }
            if ($values['name'] === '' && $values['given'] === '' && $values['when'] === '' && $values['then'] === '') {
                continue;
            }
            if ($values['name'] === '') {
                throw $this->validationError(['scenarios' => ['Each scenario requires a name.']]);
            }
            $scenarios[] = $values;
        }
        return $scenarios;
    }

    /** @return list<array<string,mixed>> */
    private function decodeScenarios(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values($raw);
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }

    /** @return list<string> */
    private function decodeLabels(mixed $raw): array
    {
        return $this->decodeStringList($raw);
    }

    /** @return list<string> */
    private function decodeStringList(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_map('strval', $raw));
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_map('strval', $decoded));
    }

    /** @return array<string,mixed> */
    private function decodeObject(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function encodeJson(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = (string)$value;
        return $text === '' ? null : $text;
    }

    private function resolveProjectId(mixed $rawProjectPublicId, int $orgId): ?int
    {
        if ($rawProjectPublicId === null || $rawProjectPublicId === '') {
            return null;
        }
        if (!is_scalar($rawProjectPublicId)) {
            throw $this->validationError(['project_public_id' => ['project_public_id must be a string.']]);
        }
        $publicId = trim((string)$rawProjectPublicId);
        if ($publicId === '') {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id FROM projects WHERE public_id = :public_id AND organization_id = :organization_id LIMIT 1');
        $stmt->execute(['public_id' => $publicId, 'organization_id' => $orgId]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw $this->validationError(['project_public_id' => ['Project not found in the active workspace.']]);
        }
        return (int)$id;
    }

    private function assertRowVersion(array $row, array $input): void
    {
        if (!array_key_exists('row_version', $input) || $input['row_version'] === null || $input['row_version'] === '') {
            return;
        }
        if (!is_numeric($input['row_version']) || (int)$input['row_version'] !== (int)($row['row_version'] ?? 0)) {
            throw new SpecException(
                'SPEC_VERSION_CONFLICT',
                'This record was changed by another user. Reload and try again.',
                409,
                ['row_version' => ['row_version does not match the current record version.']],
                (int)($row['row_version'] ?? 0)
            );
        }
    }

    private function assertChangeEditable(array $change): void
    {
        if ((string)($change['status'] ?? '') === 'archived') {
            throw new SpecException('SPEC_ALREADY_ARCHIVED', 'Archived changes are read-only.', 409);
        }
    }

    /**
     * @template T
     * @param callable():T $callback
     * @return T
     */
    private function transaction(callable $callback): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $callback();
        }
        $this->pdo->beginTransaction();
        try {
            $result = $callback();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function appendEvent(?int $changeId, ?int $specId, int $actorId, string $eventType, array $payload, int $orgId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO spec_change_events (public_id, organization_id, change_id, spec_id, actor_user_id, event_type, payload_json, created_at)
             VALUES (:public_id, :organization_id, :change_id, :spec_id, :actor_user_id, :event_type, :payload_json, :created_at)'
        );
        $stmt->execute([
            'public_id' => Ulid::generate('spe'),
            'organization_id' => $orgId,
            'change_id' => $changeId,
            'spec_id' => $specId,
            'actor_user_id' => $actorId > 0 ? $actorId : null,
            'event_type' => $eventType,
            'payload_json' => $this->encodeJson($payload),
            'created_at' => $this->now(),
        ]);
    }

    private function touchChange(int $changeId, int $orgId, int $actorId, string $now): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE spec_changes
             SET row_version = row_version + 1, updated_at = :updated_at, updated_by_user_id = :updated_by
             WHERE id = :id AND organization_id = :organization_id'
        );
        $stmt->execute([
            'updated_at' => $now,
            'updated_by' => $actorId > 0 ? $actorId : null,
            'id' => $changeId,
            'organization_id' => $orgId,
        ]);
    }

    /** @return array<string,mixed> */
    private function changeMeta(int $changeId, int $orgId): array
    {
        $stmt = $this->pdo->prepare('SELECT public_id, status, row_version, updated_at FROM spec_changes WHERE id = :id AND organization_id = :organization_id LIMIT 1');
        $stmt->execute(['id' => $changeId, 'organization_id' => $orgId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'public_id' => (string)($row['public_id'] ?? ''),
            'status' => (string)($row['status'] ?? ''),
            'row_version' => (int)($row['row_version'] ?? 1),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }

    /** @return array<string,mixed>|null */
    private function findSpecRow(string $publicId, ?int $org): ?array
    {
        $sql = 'SELECT s.*, p.public_id AS project_public_id, p.title AS project_title,
                       cu.public_id AS created_by_user_public_id, cu.full_name AS created_by_user_name,
                       uu.public_id AS updated_by_user_public_id, uu.full_name AS updated_by_user_name
                FROM specifications s
                LEFT JOIN projects p ON p.id = s.project_id AND p.organization_id = s.organization_id
                LEFT JOIN users cu ON cu.id = s.created_by_user_id
                LEFT JOIN users uu ON uu.id = s.updated_by_user_id
                WHERE s.public_id = :public_id';
        $params = ['public_id' => $publicId];
        if ($org !== null) {
            $sql .= ' AND s.organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return array<string,mixed>|null */
    private function findChangeRow(string $publicId, ?int $org): ?array
    {
        $sql = 'SELECT c.*, p.public_id AS project_public_id, p.title AS project_title,
                       cu.public_id AS created_by_user_public_id, cu.full_name AS created_by_user_name,
                       uu.public_id AS updated_by_user_public_id, uu.full_name AS updated_by_user_name,
                       au.public_id AS archived_by_user_public_id, au.full_name AS archived_by_user_name
                FROM spec_changes c
                LEFT JOIN projects p ON p.id = c.project_id AND p.organization_id = c.organization_id
                LEFT JOIN users cu ON cu.id = c.created_by_user_id
                LEFT JOIN users uu ON uu.id = c.updated_by_user_id
                LEFT JOIN users au ON au.id = c.archived_by_user_id
                WHERE c.public_id = :public_id';
        $params = ['public_id' => $publicId];
        if ($org !== null) {
            $sql .= ' AND c.organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function formatSpecRow(array $row): array
    {
        return [
            'public_id' => (string)$row['public_id'],
            'slug' => (string)$row['slug'],
            'title' => (string)$row['title'],
            'purpose_markdown' => $this->nullableString($row['purpose_markdown'] ?? null),
            'status' => (string)$row['status'],
            'revision' => (int)($row['revision'] ?? 1),
            'requirement_count' => (int)($row['requirement_count'] ?? 0),
            'project_public_id' => $this->nullableString($row['project_public_id'] ?? null),
            'project_title' => $this->nullableString($row['project_title'] ?? null),
            'created_by_user_public_id' => $this->nullableString($row['created_by_user_public_id'] ?? null),
            'created_by_user_name' => $this->nullableString($row['created_by_user_name'] ?? null),
            'updated_by_user_public_id' => $this->nullableString($row['updated_by_user_public_id'] ?? null),
            'updated_by_user_name' => $this->nullableString($row['updated_by_user_name'] ?? null),
            'created_at' => (string)$row['created_at'],
            'updated_at' => (string)$row['updated_at'],
            'row_version' => (int)($row['row_version'] ?? 1),
            'open_changes_count' => (int)($row['open_changes_count'] ?? 0),
        ];
    }

    private function formatRequirementRow(array $row): array
    {
        return [
            'public_id' => (string)$row['public_id'],
            'requirement_key' => (string)$row['requirement_key'],
            'title' => (string)$row['title'],
            'strength' => (string)$row['strength'],
            'statement_markdown' => (string)$row['statement_markdown'],
            'scenarios' => $this->decodeScenarios($row['scenarios_json'] ?? null),
            'position' => (int)($row['position'] ?? 0),
            'revision' => (int)($row['revision'] ?? 1),
            'source_change_public_id' => $this->nullableString($row['source_change_public_id'] ?? null),
            'created_at' => isset($row['created_at']) ? (string)$row['created_at'] : null,
            'updated_at' => isset($row['updated_at']) ? (string)$row['updated_at'] : null,
        ];
    }

    private function formatChangeRow(array $row, bool $detail = false): array
    {
        $payload = [
            'public_id' => (string)$row['public_id'],
            'slug' => (string)$row['slug'],
            'title' => (string)$row['title'],
            'summary' => $this->nullableString($row['summary'] ?? null),
            'labels' => $this->decodeLabels($row['labels_json'] ?? null),
            'status' => (string)$row['status'],
            'project_public_id' => $this->nullableString($row['project_public_id'] ?? null),
            'project_title' => $this->nullableString($row['project_title'] ?? null),
            'task_total' => (int)($row['task_total'] ?? 0),
            'task_done' => (int)($row['task_done'] ?? 0),
            'delta_total' => (int)($row['delta_total'] ?? 0),
            'target_total' => (int)($row['target_total'] ?? 0),
            'archived_at' => $this->nullableString($row['archived_at'] ?? null),
            'created_by_user_public_id' => $this->nullableString($row['created_by_user_public_id'] ?? null),
            'created_by_user_name' => $this->nullableString($row['created_by_user_name'] ?? null),
            'updated_by_user_public_id' => $this->nullableString($row['updated_by_user_public_id'] ?? null),
            'updated_by_user_name' => $this->nullableString($row['updated_by_user_name'] ?? null),
            'archived_by_user_public_id' => $this->nullableString($row['archived_by_user_public_id'] ?? null),
            'archived_by_user_name' => $this->nullableString($row['archived_by_user_name'] ?? null),
            'created_at' => (string)$row['created_at'],
            'updated_at' => (string)$row['updated_at'],
            'row_version' => (int)($row['row_version'] ?? 1),
            'revision' => (int)($row['row_version'] ?? 1),
        ];
        if ($detail) {
            $payload['intent'] = $this->nullableString($row['intent'] ?? null);
            $payload['scope_in'] = $this->nullableString($row['scope_in'] ?? null);
            $payload['scope_out'] = $this->nullableString($row['scope_out'] ?? null);
            $payload['approach'] = $this->nullableString($row['approach'] ?? null);
            $payload['design_markdown'] = $this->nullableString($row['design_markdown'] ?? null);
            $archive = $this->decodeObject($row['archive_json'] ?? null);
            $payload['archive'] = !empty($row['archived_at'])
                ? [
                    'at' => (string)$row['archived_at'],
                    'applied' => is_array($archive['applied'] ?? null) ? $archive['applied'] : [],
                ]
                : null;
            $payload['archive_markdown'] = $this->nullableString($row['archive_markdown'] ?? null);
        }
        return $payload;
    }

    private function formatTaskRow(array $row): array
    {
        return [
            'public_id' => (string)$row['public_id'],
            'title' => (string)$row['title'],
            'details' => $this->nullableString($row['details'] ?? null),
            'is_done' => (bool)($row['is_done'] ?? false),
            'sort_order' => (int)($row['sort_order'] ?? 0),
            'linked_task_public_id' => $this->nullableString($row['linked_task_public_id'] ?? null),
            'created_by_user_public_id' => $this->nullableString($row['created_by_user_public_id'] ?? null),
            'created_by_user_name' => $this->nullableString($row['created_by_user_name'] ?? null),
            'updated_by_user_public_id' => $this->nullableString($row['updated_by_user_public_id'] ?? null),
            'updated_by_user_name' => $this->nullableString($row['updated_by_user_name'] ?? null),
            'created_at' => isset($row['created_at']) ? (string)$row['created_at'] : null,
            'updated_at' => isset($row['updated_at']) ? (string)$row['updated_at'] : null,
        ];
    }

    private function formatEventRow(array $row): array
    {
        return [
            'public_id' => (string)$row['public_id'],
            'event_type' => (string)$row['event_type'],
            'payload' => $this->decodeObject($row['payload_json'] ?? null),
            'actor_user_public_id' => $this->nullableString($row['actor_user_public_id'] ?? null),
            'actor_user_name' => $this->nullableString($row['actor_user_name'] ?? null),
            'change_public_id' => $this->nullableString($row['change_public_id'] ?? null),
            'change_title' => $this->nullableString($row['change_title'] ?? null),
            'spec_public_id' => $this->nullableString($row['spec_public_id'] ?? null),
            'spec_title' => $this->nullableString($row['spec_title'] ?? null),
            'created_at' => (string)$row['created_at'],
        ];
    }

    /** @return list<array<string,mixed>> */
    private function loadSpecRequirements(int $specId, ?int $org): array
    {
        $sql = 'SELECT r.*, sc.public_id AS source_change_public_id
                FROM spec_requirements r
                LEFT JOIN spec_changes sc ON sc.id = r.source_change_id AND sc.organization_id = r.organization_id
                WHERE r.spec_id = :spec_id';
        $params = ['spec_id' => $specId];
        if ($org !== null) {
            $sql .= ' AND r.organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $sql .= ' ORDER BY r.position ASC, r.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $items[] = $this->formatRequirementRow($row);
        }
        return $items;
    }

    /** @return array<string,mixed> */
    private function buildSpecDetail(array $specRow, ?int $org): array
    {
        $specId = (int)$specRow['id'];
        $payload = $this->formatSpecRow($specRow);
        $requirements = $this->loadSpecRequirements($specId, $org);
        $payload['requirement_count'] = count($requirements);
        $changes = [];
        $sql = 'SELECT DISTINCT c.public_id, c.slug, c.title, c.status, c.updated_at, t.target_slug
                FROM spec_change_targets t
                INNER JOIN spec_changes c ON c.id = t.change_id AND c.organization_id = t.organization_id
                WHERE t.spec_id = :spec_id AND c.status <> :archived_status';
        $params = ['spec_id' => $specId, 'archived_status' => 'archived'];
        if ($org !== null) {
            $sql .= ' AND c.organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $sql .= ' ORDER BY c.updated_at DESC LIMIT 20';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $changes[] = [
                'public_id' => (string)$row['public_id'],
                'slug' => (string)$row['slug'],
                'title' => (string)$row['title'],
                'status' => (string)$row['status'],
                'target_slug' => (string)$row['target_slug'],
                'updated_at' => (string)$row['updated_at'],
            ];
        }
        $payload['open_changes_count'] = count($changes);
        return [
            'spec' => $payload,
            'requirements' => $requirements,
            'changes' => $changes,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function loadTasks(int $changeId, ?int $org): array
    {
        $sql = 'SELECT t.id, t.public_id, t.title, t.details, t.is_done, t.sort_order,
                       t.created_at, t.updated_at,
                       lt.public_id AS linked_task_public_id,
                       cu.public_id AS created_by_user_public_id, cu.full_name AS created_by_user_name,
                       uu.public_id AS updated_by_user_public_id, uu.full_name AS updated_by_user_name
                FROM spec_change_tasks t
                LEFT JOIN tasks lt ON lt.id = t.linked_task_id AND lt.organization_id = t.organization_id
                LEFT JOIN users cu ON cu.id = t.created_by_user_id
                LEFT JOIN users uu ON uu.id = t.updated_by_user_id
                WHERE t.change_id = :change_id';
        $params = ['change_id' => $changeId];
        if ($org !== null) {
            $sql .= ' AND t.organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $sql .= ' ORDER BY t.sort_order ASC, t.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $tasks = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tasks[] = $this->formatTaskRow($row);
        }
        return $tasks;
    }

    /** @return array{total:int,done:int} */
    private function taskProgress(int $changeId, int $org): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN is_done = 1 THEN 1 ELSE 0 END), 0) AS done
             FROM spec_change_tasks WHERE change_id = :change_id AND organization_id = :organization_id'
        );
        $stmt->execute(['change_id' => $changeId, 'organization_id' => $org]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['total' => (int)($row['total'] ?? 0), 'done' => (int)($row['done'] ?? 0)];
    }

    /** @return list<array<string,mixed>> */
    private function loadTargetsPayload(int $changeId, ?int $org, bool $withInternal = false): array
    {
        $sql = 'SELECT t.id, t.public_id, t.spec_id, t.target_slug, t.title, t.purpose_markdown, t.sort_order,
                       s.public_id AS spec_public_id, s.slug AS spec_slug, s.title AS spec_title,
                       s.status AS spec_status, s.revision AS spec_revision
                FROM spec_change_targets t
                LEFT JOIN specifications s ON s.id = t.spec_id AND s.organization_id = t.organization_id
                WHERE t.change_id = :change_id';
        $params = ['change_id' => $changeId];
        if ($org !== null) {
            $sql .= ' AND t.organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $sql .= ' ORDER BY t.sort_order ASC, t.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $targets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $this->buildTargetsPayload($targets, $org, $withInternal);
    }

    /** @return list<array<string,mixed>> */
    private function buildTargetsPayload(array $targets, ?int $org, bool $withInternal = false): array
    {
        if ($targets === []) {
            return [];
        }
        $targetIds = [];
        $specIds = [];
        foreach ($targets as $target) {
            $targetIds[] = (int)$target['id'];
            $specId = (int)($target['spec_id'] ?? 0);
            if ($specId > 0) {
                $specIds[$specId] = true;
            }
        }
        $requirements = [];
        if ($specIds !== []) {
            $in = implode(',', array_map('intval', array_keys($specIds)));
            $reqSql = 'SELECT id, public_id, spec_id, requirement_key, revision FROM spec_requirements WHERE spec_id IN (' . $in . ')';
            if ($org !== null) {
                $reqSql .= ' AND organization_id = ' . (int)$org;
            }
            foreach ($this->pdo->query($reqSql)->fetchAll(PDO::FETCH_ASSOC) ?: [] as $req) {
                $requirements[(int)$req['spec_id']][(string)$req['requirement_key']] = $req;
            }
        }
        $deltasByTarget = [];
        if ($targetIds !== []) {
            $in = implode(',', array_map('intval', $targetIds));
            $deltaSql = 'SELECT id, public_id, target_id, op, requirement_key, title, strength, statement_markdown,
                                scenarios_json, base_requirement_id, base_requirement_revision, sort_order
                         FROM spec_change_deltas WHERE target_id IN (' . $in . ')';
            if ($org !== null) {
                $deltaSql .= ' AND organization_id = ' . (int)$org;
            }
            $deltaSql .= ' ORDER BY sort_order ASC, id ASC';
            foreach ($this->pdo->query($deltaSql)->fetchAll(PDO::FETCH_ASSOC) ?: [] as $delta) {
                $deltasByTarget[(int)$delta['target_id']][] = $delta;
            }
        }
        $output = [];
        foreach ($targets as $target) {
            $targetId = (int)$target['id'];
            $specId = (int)($target['spec_id'] ?? 0);
            $deltas = [];
            foreach ($deltasByTarget[$targetId] ?? [] as $delta) {
                $op = (string)$delta['op'];
                $key = (string)$delta['requirement_key'];
                $base = ($specId > 0 && isset($requirements[$specId][$key])) ? $requirements[$specId][$key] : null;
                $conflict = null;
                if ($op === 'ADDED') {
                    if ($specId > 0 && $base !== null) {
                        $conflict = 'requirement_exists';
                    }
                } elseif ($specId <= 0) {
                    $conflict = 'spec_missing';
                } elseif ($base === null) {
                    $conflict = 'requirement_missing';
                } elseif ($delta['base_requirement_id'] !== null && (int)$delta['base_requirement_id'] !== (int)$base['id']) {
                    $conflict = 'requirement_changed';
                } elseif ($delta['base_requirement_revision'] !== null && (int)$base['revision'] !== (int)$delta['base_requirement_revision']) {
                    $conflict = 'requirement_changed';
                }
                $deltaPayload = [
                    'public_id' => (string)$delta['public_id'],
                    'op' => $op,
                    'requirement_key' => $key,
                    'title' => (string)$delta['title'],
                    'strength' => (string)$delta['strength'],
                    'statement_markdown' => $this->nullableString($delta['statement_markdown'] ?? null),
                    'scenarios' => $this->decodeScenarios($delta['scenarios_json'] ?? null),
                    'base_requirement_public_id' => $base !== null ? (string)$base['public_id'] : null,
                    'base_requirement_revision' => $delta['base_requirement_revision'] !== null ? (int)$delta['base_requirement_revision'] : null,
                    'conflict' => $conflict,
                    'sort_order' => (int)($delta['sort_order'] ?? 0),
                ];
                if ($withInternal) {
                    $deltaPayload['base_requirement_id'] = $delta['base_requirement_id'] !== null ? (int)$delta['base_requirement_id'] : null;
                }
                $deltas[] = $deltaPayload;
            }
            $output[] = [
                'public_id' => (string)$target['public_id'],
                'target_slug' => (string)$target['target_slug'],
                'spec_public_id' => $this->nullableString($target['spec_public_id'] ?? null),
                'spec_slug' => $this->nullableString($target['spec_slug'] ?? null),
                'spec_title' => $this->nullableString($target['spec_title'] ?? null),
                'spec_status' => $this->nullableString($target['spec_status'] ?? null),
                'spec_revision' => $target['spec_revision'] !== null ? (int)$target['spec_revision'] : null,
                'title' => $this->nullableString($target['title'] ?? null) ?? $this->nullableString($target['spec_title'] ?? null) ?? (string)$target['target_slug'],
                'purpose_markdown' => $this->nullableString($target['purpose_markdown'] ?? null),
                'sort_order' => (int)($target['sort_order'] ?? 0),
                'deltas' => $deltas,
            ];
        }
        return $output;
    }

    /** @return array<string,mixed>|null */
    private function findTargetRow(int $targetId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.id, t.public_id, t.spec_id, t.target_slug, t.title, t.purpose_markdown, t.sort_order,
                    s.public_id AS spec_public_id, s.slug AS spec_slug, s.title AS spec_title,
                    s.status AS spec_status, s.revision AS spec_revision
             FROM spec_change_targets t
             LEFT JOIN specifications s ON s.id = t.spec_id AND s.organization_id = t.organization_id
             WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $targetId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return array<string,mixed> */
    private function loadChangeDetail(array $row, ?int $org, bool $withEvents = true, int $eventLimit = 50): array
    {
        $changeId = (int)$row['id'];
        $payload = $this->formatChangeRow($row, true);
        $targets = $this->loadTargetsPayload($changeId, $org);
        $tasks = $this->loadTasks($changeId, $org);
        $payload['targets'] = $targets;
        $payload['tasks'] = $tasks;
        $deltaTotal = 0;
        foreach ($targets as $target) {
            $deltaTotal += count($target['deltas']);
        }
        $payload['target_total'] = count($targets);
        $payload['delta_total'] = $deltaTotal;
        $payload['task_total'] = count($tasks);
        $done = 0;
        foreach ($tasks as $task) {
            if (!empty($task['is_done'])) {
                $done++;
            }
        }
        $payload['task_done'] = $done;
        if ($withEvents) {
            $limit = max(1, min(200, $eventLimit));
            $sql = 'SELECT e.public_id, e.event_type, e.payload_json, e.created_at,
                           u.public_id AS actor_user_public_id, u.full_name AS actor_user_name
                    FROM spec_change_events e
                    LEFT JOIN users u ON u.id = e.actor_user_id
                    WHERE e.change_id = :change_id';
            $params = ['change_id' => $changeId];
            if ($org !== null) {
                $sql .= ' AND e.organization_id = :organization_id';
                $params['organization_id'] = $org;
            }
            $sql .= ' ORDER BY e.id DESC LIMIT ' . $limit;
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $events = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $eventRow) {
                $events[] = $this->formatEventRow($eventRow);
            }
            $payload['events'] = $events;
        }
        return $payload;
    }

    public function overview(array $actor): array
    {
        $org = $this->readOrg($actor);
        $orgWhere = $org !== null ? ' WHERE organization_id = :org' : '';

        $specStmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN status = \'active\' THEN 1 ELSE 0 END), 0) AS active,
                    COALESCE(SUM(CASE WHEN status = \'active\' THEN requirement_count ELSE 0 END), 0) AS requirements
             FROM specifications' . $orgWhere
        );
        $specStmt->execute($org !== null ? ['org' => $org] : []);
        $specStats = $specStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $changeStmt = $this->pdo->prepare('SELECT status, COUNT(*) AS total FROM spec_changes' . $orgWhere . ' GROUP BY status');
        $changeStmt->execute($org !== null ? ['org' => $org] : []);
        $byStatus = array_fill_keys(self::CHANGE_STATUSES, 0);
        foreach ($changeStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $status = (string)$row['status'];
            if (isset($byStatus[$status])) {
                $byStatus[$status] = (int)$row['total'];
            }
        }
        $activeChanges = 0;
        foreach ($byStatus as $status => $count) {
            if ($status !== 'archived') {
                $activeChanges += $count;
            }
        }

        $taskSql = 'SELECT COUNT(*) AS total,
                           COALESCE(SUM(CASE WHEN t.is_done = 1 THEN 1 ELSE 0 END), 0) AS done
                    FROM spec_change_tasks t
                    INNER JOIN spec_changes c ON c.id = t.change_id AND c.organization_id = t.organization_id
                    WHERE c.status <> \'archived\'';
        if ($org !== null) {
            $taskSql .= ' AND c.organization_id = :org';
        }
        $taskStmt = $this->pdo->prepare($taskSql);
        $taskStmt->execute($org !== null ? ['org' => $org] : []);
        $taskStats = $taskStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $recentSql = 'SELECT c.id, c.public_id, c.project_id, c.slug, c.title, c.summary, c.labels_json,
                             c.status, c.created_by_user_id, c.updated_by_user_id, c.archived_by_user_id,
                             c.archived_at, c.created_at, c.updated_at, c.row_version,
                             p.public_id AS project_public_id, p.title AS project_title,
                             cu.public_id AS created_by_user_public_id, cu.full_name AS created_by_user_name,
                             uu.public_id AS updated_by_user_public_id, uu.full_name AS updated_by_user_name,
                             au.public_id AS archived_by_user_public_id, au.full_name AS archived_by_user_name,
                             (SELECT COUNT(*) FROM spec_change_tasks t WHERE t.change_id = c.id) AS task_total,
                             (SELECT COUNT(*) FROM spec_change_tasks t WHERE t.change_id = c.id AND t.is_done = 1) AS task_done,
                             (SELECT COUNT(*) FROM spec_change_deltas d WHERE d.change_id = c.id) AS delta_total,
                             (SELECT COUNT(*) FROM spec_change_targets tg WHERE tg.change_id = c.id) AS target_total
                      FROM spec_changes c
                      LEFT JOIN projects p ON p.id = c.project_id AND p.organization_id = c.organization_id
                      LEFT JOIN users cu ON cu.id = c.created_by_user_id
                      LEFT JOIN users uu ON uu.id = c.updated_by_user_id
                      LEFT JOIN users au ON au.id = c.archived_by_user_id';
        if ($org !== null) {
            $recentSql .= ' WHERE c.organization_id = :org';
        }
        $recentSql .= ' ORDER BY c.updated_at DESC, c.id DESC LIMIT 6';
        $recentStmt = $this->pdo->prepare($recentSql);
        $recentStmt->execute($org !== null ? ['org' => $org] : []);
        $recentChanges = [];
        foreach ($recentStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $recentChanges[] = $this->formatChangeRow($row);
        }
        $this->annotateConflictCounts($recentChanges, $org);

        $eventSql = 'SELECT e.public_id, e.event_type, e.payload_json, e.created_at,
                            u.public_id AS actor_user_public_id, u.full_name AS actor_user_name,
                            c.public_id AS change_public_id, c.title AS change_title,
                            s.public_id AS spec_public_id, s.title AS spec_title
                     FROM spec_change_events e
                     LEFT JOIN users u ON u.id = e.actor_user_id
                     LEFT JOIN spec_changes c ON c.id = e.change_id AND c.organization_id = e.organization_id
                     LEFT JOIN specifications s ON s.id = e.spec_id AND s.organization_id = e.organization_id';
        if ($org !== null) {
            $eventSql .= ' WHERE e.organization_id = :org';
        }
        $eventSql .= ' ORDER BY e.id DESC LIMIT 10';
        $eventStmt = $this->pdo->prepare($eventSql);
        $eventStmt->execute($org !== null ? ['org' => $org] : []);
        $recentEvents = [];
        foreach ($eventStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $recentEvents[] = $this->formatEventRow($row);
        }

        return [
            'stats' => [
                'specs' => (int)($specStats['total'] ?? 0),
                'active_specs' => (int)($specStats['active'] ?? 0),
                'requirements' => (int)($specStats['requirements'] ?? 0),
                'active_changes' => $activeChanges,
                'changes_by_status' => $byStatus,
                'open_tasks' => (int)($taskStats['total'] ?? 0),
                'done_tasks' => (int)($taskStats['done'] ?? 0),
            ],
            'recent_changes' => $recentChanges,
            'recent_events' => $recentEvents,
        ];
    }

    public function listSpecs(array $filters, array $actor): array
    {
        $org = $this->readOrg($actor);
        [$page, $limit, $offset] = $this->paginate($filters, 50);
        $where = [];
        $params = [];
        if ($org !== null) {
            $where[] = 's.organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $status = $this->filterString($filters, 'status');
        if ($status !== '') {
            if (!in_array($status, self::SPEC_STATUSES, true)) {
                throw $this->validationError(['status' => ['status must be one of: ' . implode(', ', self::SPEC_STATUSES) . '.']]);
            }
            $where[] = 's.status = :status';
            $params['status'] = $status;
        }
        $projectPublicId = $this->filterString($filters, 'project_public_id');
        if ($projectPublicId !== '') {
            $where[] = 'p.public_id = :project_public_id';
            $params['project_public_id'] = $projectPublicId;
        }
        $q = $this->filterString($filters, 'q');
        if ($q !== '') {
            if ($this->textLength($q) > 200) {
                throw $this->validationError(['q' => ['Search query must not exceed 200 characters.']]);
            }
            $needle = $this->lower($q);
            $where[] = '(INSTR(LOWER(s.title), :q_title) > 0 OR INSTR(LOWER(COALESCE(s.purpose_markdown, \'\')), :q_purpose) > 0 OR INSTR(LOWER(s.slug), :q_slug) > 0)';
            $params['q_title'] = $needle;
            $params['q_purpose'] = $needle;
            $params['q_slug'] = $needle;
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM specifications s
             LEFT JOIN projects p ON p.id = s.project_id AND p.organization_id = s.organization_id' . $whereSql
        );
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = 'SELECT s.id, s.public_id, s.project_id, s.slug, s.title, s.purpose_markdown, s.status, s.revision,
                       s.requirement_count, s.created_by_user_id, s.updated_by_user_id, s.created_at, s.updated_at,
                       s.row_version,
                       p.public_id AS project_public_id, p.title AS project_title,
                       cu.public_id AS created_by_user_public_id, cu.full_name AS created_by_user_name,
                       uu.public_id AS updated_by_user_public_id, uu.full_name AS updated_by_user_name,
                       (SELECT COUNT(DISTINCT c.id) FROM spec_change_targets t
                        INNER JOIN spec_changes c ON c.id = t.change_id AND c.organization_id = t.organization_id
                        WHERE t.spec_id = s.id AND c.status <> \'archived\') AS open_changes_count
                FROM specifications s
                LEFT JOIN projects p ON p.id = s.project_id AND p.organization_id = s.organization_id
                LEFT JOIN users cu ON cu.id = s.created_by_user_id
                LEFT JOIN users uu ON uu.id = s.updated_by_user_id' . $whereSql . '
                ORDER BY s.updated_at DESC, s.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $items[] = $this->formatSpecRow($row);
        }
        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => $total > 0 ? (int)ceil($total / $limit) : 0,
            ],
        ];
    }

    public function createSpec(array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        $title = $this->requiredString($input, 'title', 255, 'Title');
        $purpose = $this->optionalString($input, 'purpose_markdown', 200000, 'Purpose');
        if (array_key_exists('status', $input) && !is_scalar($input['status'])) {
            throw $this->validationError(['status' => ['status must be a string.']]);
        }
        $status = $this->lower(trim((string)($input['status'] ?? 'active')));
        if ($status === '') {
            $status = 'active';
        }
        if (!in_array($status, self::SPEC_STATUSES, true)) {
            throw $this->validationError(['status' => ['status must be one of: ' . implode(', ', self::SPEC_STATUSES) . '.']]);
        }
        $projectId = array_key_exists('project_public_id', $input)
            ? $this->resolveProjectId($input['project_public_id'], $org)
            : null;
        $slugInput = $this->slugInput($input['slug'] ?? null, $title, 'spec', 120);
        $slug = $this->ensureUniqueSlug('specifications', $org, $slugInput['slug'], $slugInput['explicit']);

        $specId = 0;
        try {
            $this->transaction(function () use ($org, $actorId, $title, $purpose, $status, $projectId, $slug, &$specId): void {
                $now = $this->now();
                $stmt = $this->pdo->prepare(
                    'INSERT INTO specifications (public_id, organization_id, project_id, slug, title, purpose_markdown, status, revision, requirement_count, created_by_user_id, updated_by_user_id, created_at, updated_at, row_version)
                     VALUES (:public_id, :organization_id, :project_id, :slug, :title, :purpose_markdown, :status, 1, 0, :created_by_user_id, :updated_by_user_id, :created_at, :updated_at, 1)'
                );
                $stmt->execute([
                    'public_id' => Ulid::generate('sps'),
                    'organization_id' => $org,
                    'project_id' => $projectId,
                    'slug' => $slug,
                    'title' => $title,
                    'purpose_markdown' => $purpose,
                    'status' => $status,
                    'created_by_user_id' => $actorId > 0 ? $actorId : null,
                    'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $specId = (int)$this->pdo->lastInsertId();
                $this->appendEvent(null, $specId, $actorId, 'spec_created', ['title' => $title, 'slug' => $slug], $org);
            });
        } catch (\PDOException $e) {
            if ($this->isUniqueViolation($e)) {
                throw new SpecException('SPEC_SLUG_TAKEN', 'A specification with this slug already exists.', 409, [
                    'slug' => ['Slug is already in use.'],
                ]);
            }
            throw $e;
        }

        $row = $this->findSpecRowById($specId);
        if (!$row) {
            throw $this->notFound('SPEC_NOT_FOUND', 'Specification not found.');
        }
        return $this->buildSpecDetail($row, $org);
    }

    /** @return array<string,mixed>|null */
    private function findSpecRowById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.*, p.public_id AS project_public_id, p.title AS project_title,
                    cu.public_id AS created_by_user_public_id, cu.full_name AS created_by_user_name,
                    uu.public_id AS updated_by_user_public_id, uu.full_name AS updated_by_user_name
             FROM specifications s
             LEFT JOIN projects p ON p.id = s.project_id AND p.organization_id = s.organization_id
             LEFT JOIN users cu ON cu.id = s.created_by_user_id
             LEFT JOIN users uu ON uu.id = s.updated_by_user_id
             WHERE s.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getSpec(string $publicId, array $actor): array
    {
        $org = $this->readOrg($actor);
        $row = $this->findSpecRow($publicId, $org);
        if (!$row) {
            throw $this->notFound('SPEC_NOT_FOUND', 'Specification not found.');
        }
        return $this->buildSpecDetail($row, $org);
    }

    public function updateSpec(string $publicId, array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        $this->transaction(function () use ($publicId, $input, $org, $actorId): void {
            $row = $this->findSpecRow($publicId, $org);
            if (!$row) {
                throw $this->notFound('SPEC_NOT_FOUND', 'Specification not found.');
            }
            $this->assertRowVersion($row, $input);
            $sets = [];
            $params = ['id' => (int)$row['id'], 'organization_id' => $org, 'row_version' => (int)$row['row_version'], 'updated_at' => $this->now(), 'updated_by' => $actorId > 0 ? $actorId : null];
            if (array_key_exists('title', $input)) {
                $sets[] = 'title = :title';
                $params['title'] = $this->requiredString($input, 'title', 255, 'Title');
            }
            if (array_key_exists('purpose_markdown', $input)) {
                $sets[] = 'purpose_markdown = :purpose_markdown';
                $params['purpose_markdown'] = $this->optionalString($input, 'purpose_markdown', 200000, 'Purpose');
            }
            if (array_key_exists('status', $input)) {
                if (!is_scalar($input['status'])) {
                    throw $this->validationError(['status' => ['status must be a string.']]);
                }
                $status = $this->lower(trim((string)$input['status']));
                if (!in_array($status, self::SPEC_STATUSES, true)) {
                    throw $this->validationError(['status' => ['status must be one of: ' . implode(', ', self::SPEC_STATUSES) . '.']]);
                }
                $sets[] = 'status = :status';
                $params['status'] = $status;
            }
            if (array_key_exists('project_public_id', $input)) {
                $sets[] = 'project_id = :project_id';
                $params['project_id'] = $this->resolveProjectId($input['project_public_id'], $org);
            }
            if ($sets === []) {
                return;
            }
            $sets[] = 'updated_by_user_id = :updated_by';
            $sets[] = 'updated_at = :updated_at';
            $sets[] = 'row_version = row_version + 1';
            $stmt = $this->pdo->prepare(
                'UPDATE specifications SET ' . implode(', ', $sets) . '
                 WHERE id = :id AND organization_id = :organization_id AND row_version = :row_version'
            );
            $stmt->execute($params);
            if ($stmt->rowCount() !== 1) {
                throw new SpecException('SPEC_VERSION_CONFLICT', 'This specification was changed by another user. Reload and try again.', 409, [], (int)($row['row_version'] ?? 0));
            }
            $this->appendEvent(null, (int)$row['id'], $actorId, 'spec_updated', ['title' => (string)($params['title'] ?? $row['title'])], $org);
        });
        $fresh = $this->findSpecRow($publicId, $org);
        if (!$fresh) {
            throw $this->notFound('SPEC_NOT_FOUND', 'Specification not found.');
        }
        return $this->buildSpecDetail($fresh, $org);
    }

    public function listChanges(array $filters, array $actor): array
    {
        $org = $this->readOrg($actor);
        [$page, $limit, $offset] = $this->paginate($filters, 100);
        $where = [];
        $params = [];
        if ($org !== null) {
            $where[] = 'c.organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $status = $this->filterString($filters, 'status');
        if ($status !== '') {
            if (!in_array($status, self::CHANGE_STATUSES, true)) {
                throw $this->validationError(['status' => ['status must be one of: ' . implode(', ', self::CHANGE_STATUSES) . '.']]);
            }
            $where[] = 'c.status = :status';
            $params['status'] = $status;
        } elseif (empty($filters['include_archived']) || !$this->boolValue($filters['include_archived'] ?? false)) {
            $where[] = 'c.status <> :not_archived';
            $params['not_archived'] = 'archived';
        }
        $projectPublicId = $this->filterString($filters, 'project_public_id');
        if ($projectPublicId !== '') {
            $where[] = 'p.public_id = :project_public_id';
            $params['project_public_id'] = $projectPublicId;
        }
        $specPublicId = $this->filterString($filters, 'spec_public_id');
        if ($specPublicId !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM spec_change_targets st
                               INNER JOIN specifications sp ON sp.id = st.spec_id AND sp.organization_id = st.organization_id
                               WHERE st.change_id = c.id AND sp.public_id = :spec_public_id)';
            $params['spec_public_id'] = $specPublicId;
        }
        $label = $this->filterString($filters, 'label');
        if ($label !== '') {
            if ($this->textLength($label) > 40) {
                throw $this->validationError(['label' => ['Label must not exceed 40 characters.']]);
            }
            $where[] = 'INSTR(COALESCE(c.labels_json, \'\'), :label_needle) > 0';
            $params['label_needle'] = $this->encodeJson($label);
        }
        $q = $this->filterString($filters, 'q');
        if ($q !== '') {
            if ($this->textLength($q) > 200) {
                throw $this->validationError(['q' => ['Search query must not exceed 200 characters.']]);
            }
            $needle = $this->lower($q);
            $where[] = '(INSTR(LOWER(c.title), :q_title) > 0 OR INSTR(LOWER(COALESCE(c.summary, \'\')), :q_summary) > 0 OR INSTR(LOWER(c.slug), :q_slug) > 0)';
            $params['q_title'] = $needle;
            $params['q_summary'] = $needle;
            $params['q_slug'] = $needle;
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM spec_changes c
             LEFT JOIN projects p ON p.id = c.project_id AND p.organization_id = c.organization_id' . $whereSql
        );
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = 'SELECT c.id, c.public_id, c.project_id, c.slug, c.title, c.summary, c.labels_json, c.status,
                       c.created_by_user_id, c.updated_by_user_id, c.archived_by_user_id, c.archived_at,
                       c.created_at, c.updated_at, c.row_version,
                       p.public_id AS project_public_id, p.title AS project_title,
                       cu.public_id AS created_by_user_public_id, cu.full_name AS created_by_user_name,
                       uu.public_id AS updated_by_user_public_id, uu.full_name AS updated_by_user_name,
                       au.public_id AS archived_by_user_public_id, au.full_name AS archived_by_user_name,
                       (SELECT COUNT(*) FROM spec_change_tasks t WHERE t.change_id = c.id) AS task_total,
                       (SELECT COUNT(*) FROM spec_change_tasks t WHERE t.change_id = c.id AND t.is_done = 1) AS task_done,
                       (SELECT COUNT(*) FROM spec_change_deltas d WHERE d.change_id = c.id) AS delta_total,
                       (SELECT COUNT(*) FROM spec_change_targets tg WHERE tg.change_id = c.id) AS target_total
                FROM spec_changes c
                LEFT JOIN projects p ON p.id = c.project_id AND p.organization_id = c.organization_id
                LEFT JOIN users cu ON cu.id = c.created_by_user_id
                LEFT JOIN users uu ON uu.id = c.updated_by_user_id
                LEFT JOIN users au ON au.id = c.archived_by_user_id' . $whereSql . '
                ORDER BY c.updated_at DESC, c.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $items[] = $this->formatChangeRow($row);
        }
        $this->annotateConflictCounts($items, $org);
        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => $total > 0 ? (int)ceil($total / $limit) : 0,
            ],
        ];
    }

    /** @param list<array<string,mixed>> $items */
    private function annotateConflictCounts(array &$items, ?int $org): void
    {
        if ($items === []) {
            return;
        }
        foreach ($items as &$item) {
            $item['conflict_count'] = 0;
        }
        unset($item);
        $changePublicIds = [];
        foreach ($items as $index => $item) {
            if ((string)($item['status'] ?? '') === 'archived') {
                continue;
            }
            $publicId = (string)($item['public_id'] ?? '');
            if ($publicId !== '') {
                $changePublicIds[$publicId] = $index;
            }
        }
        if ($changePublicIds === []) {
            return;
        }
        $placeholders = [];
        $params = [];
        $counter = 0;
        foreach (array_keys($changePublicIds) as $publicId) {
            $name = 'cp' . $counter++;
            $placeholders[] = ':' . $name;
            $params[$name] = $publicId;
        }
        $sql = 'SELECT id, public_id FROM spec_changes WHERE public_id IN (' . implode(',', $placeholders) . ')';
        if ($org !== null) {
            $sql .= ' AND organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $idToPublic = [];
        $idToIndex = [];
        $changeIds = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $changeId = (int)$row['id'];
            $changeIds[] = $changeId;
            $idToPublic[$changeId] = (string)$row['public_id'];
            $idToIndex[$changeId] = $changePublicIds[(string)$row['public_id']] ?? null;
        }
        if ($changeIds === []) {
            return;
        }
        $deltaSql = 'SELECT d.change_id, d.op, d.requirement_key, d.base_requirement_id, d.base_requirement_revision, t.spec_id
                     FROM spec_change_deltas d
                     INNER JOIN spec_change_targets t ON t.id = d.target_id AND t.organization_id = d.organization_id
                     WHERE d.change_id IN (' . implode(',', array_map('intval', $changeIds)) . ')';
        if ($org !== null) {
            $deltaSql .= ' AND d.organization_id = ' . (int)$org;
        }
        $deltaStmt = $this->pdo->query($deltaSql);
        $deltas = $deltaStmt ? ($deltaStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        if ($deltas === []) {
            return;
        }
        $specIds = [];
        foreach ($deltas as $delta) {
            $specId = (int)($delta['spec_id'] ?? 0);
            if ($specId > 0) {
                $specIds[$specId] = true;
            }
        }
        $requirements = [];
        if ($specIds !== []) {
            $reqSql = 'SELECT id, spec_id, requirement_key, revision FROM spec_requirements WHERE spec_id IN (' . implode(',', array_map('intval', array_keys($specIds))) . ')';
            if ($org !== null) {
                $reqSql .= ' AND organization_id = ' . (int)$org;
            }
            $reqStmt = $this->pdo->query($reqSql);
            foreach ($reqStmt ? ($reqStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $req) {
                $requirements[(int)$req['spec_id']][(string)$req['requirement_key']] = [
                    'id' => (int)$req['id'],
                    'revision' => (int)$req['revision'],
                ];
            }
        }
        foreach ($deltas as $delta) {
            $changeId = (int)$delta['change_id'];
            $index = $idToIndex[$changeId] ?? null;
            if ($index === null) {
                continue;
            }
            $op = (string)$delta['op'];
            $key = (string)$delta['requirement_key'];
            $specId = (int)($delta['spec_id'] ?? 0);
            $baseId = $delta['base_requirement_id'];
            $baseRevision = $delta['base_requirement_revision'];
            $conflict = false;
            if ($op === 'ADDED') {
                $conflict = $specId > 0 && isset($requirements[$specId][$key]);
            } else {
                $current = $specId > 0 ? ($requirements[$specId][$key] ?? null) : null;
                if ($specId <= 0 || $current === null) {
                    $conflict = true;
                } elseif ($baseId !== null && (int)$baseId !== $current['id']) {
                    $conflict = true;
                } elseif ($baseRevision !== null && (int)$baseRevision !== $current['revision']) {
                    $conflict = true;
                }
            }
            if ($conflict) {
                $items[$index]['conflict_count'] = (int)($items[$index]['conflict_count'] ?? 0) + 1;
            }
        }
    }

    public function createChange(array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        $title = $this->requiredString($input, 'title', 255, 'Title');
        $summary = $this->optionalString($input, 'summary', 500, 'Summary');
        $intent = $this->optionalString($input, 'intent', 200000, 'Intent');
        $scopeIn = $this->optionalString($input, 'scope_in', 200000, 'Scope in');
        $scopeOut = $this->optionalString($input, 'scope_out', 200000, 'Scope out');
        $approach = $this->optionalString($input, 'approach', 200000, 'Approach');
        $design = $this->optionalString($input, 'design_markdown', 200000, 'Design');
        $labels = array_key_exists('labels', $input) ? $this->normalizeLabels($input['labels']) : [];
        $projectId = array_key_exists('project_public_id', $input)
            ? $this->resolveProjectId($input['project_public_id'], $org)
            : null;
        $slugInput = $this->slugInput($input['slug'] ?? null, $title, 'change', 100);
        $slug = $this->ensureUniqueSlug('spec_changes', $org, $slugInput['slug'], $slugInput['explicit']);

        $changeId = 0;
        try {
            $this->transaction(function () use ($org, $actorId, $title, $summary, $intent, $scopeIn, $scopeOut, $approach, $design, $labels, $projectId, $slug, &$changeId): void {
                $now = $this->now();
                $stmt = $this->pdo->prepare(
                    'INSERT INTO spec_changes (public_id, organization_id, project_id, slug, title, summary, intent, scope_in, scope_out, approach, design_markdown, labels_json, status, created_by_user_id, updated_by_user_id, created_at, updated_at, row_version)
                     VALUES (:public_id, :organization_id, :project_id, :slug, :title, :summary, :intent, :scope_in, :scope_out, :approach, :design_markdown, :labels_json, :status, :created_by_user_id, :updated_by_user_id, :created_at, :updated_at, 1)'
                );
                $stmt->execute([
                    'public_id' => Ulid::generate('spc'),
                    'organization_id' => $org,
                    'project_id' => $projectId,
                    'slug' => $slug,
                    'title' => $title,
                    'summary' => $summary,
                    'intent' => $intent,
                    'scope_in' => $scopeIn,
                    'scope_out' => $scopeOut,
                    'approach' => $approach,
                    'design_markdown' => $design,
                    'labels_json' => $this->encodeJson($labels),
                    'status' => 'draft',
                    'created_by_user_id' => $actorId > 0 ? $actorId : null,
                    'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $changeId = (int)$this->pdo->lastInsertId();
                $this->appendEvent($changeId, null, $actorId, 'change_created', ['title' => $title, 'slug' => $slug], $org);
            });
        } catch (\PDOException $e) {
            if ($this->isUniqueViolation($e)) {
                throw new SpecException('SPEC_SLUG_TAKEN', 'A change with this slug already exists.', 409, [
                    'slug' => ['Slug is already in use.'],
                ]);
            }
            throw $e;
        }
        $row = $this->findChangeRowById($changeId);
        if (!$row) {
            throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
        }
        return ['change' => $this->loadChangeDetail($row, $org)];
    }

    /** @return array<string,mixed>|null */
    private function findChangeRowById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, p.public_id AS project_public_id, p.title AS project_title,
                    cu.public_id AS created_by_user_public_id, cu.full_name AS created_by_user_name,
                    uu.public_id AS updated_by_user_public_id, uu.full_name AS updated_by_user_name,
                    au.public_id AS archived_by_user_public_id, au.full_name AS archived_by_user_name
             FROM spec_changes c
             LEFT JOIN projects p ON p.id = c.project_id AND p.organization_id = c.organization_id
             LEFT JOIN users cu ON cu.id = c.created_by_user_id
             LEFT JOIN users uu ON uu.id = c.updated_by_user_id
             LEFT JOIN users au ON au.id = c.archived_by_user_id
             WHERE c.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function isUniqueViolation(\PDOException $e): bool
    {
        $sqlState = (string)$e->getCode();
        $driverCode = isset($e->errorInfo[1]) ? (string)$e->errorInfo[1] : '';
        $message = $e->getMessage();
        return $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === '1062'
            || $driverCode === '19'
            || str_contains($message, 'UNIQUE constraint failed')
            || str_contains($message, 'Duplicate entry');
    }

    public function getChange(string $publicId, array $actor): array
    {
        $org = $this->readOrg($actor);
        $row = $this->findChangeRow($publicId, $org);
        if (!$row) {
            throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
        }
        return ['change' => $this->loadChangeDetail($row, $org)];
    }

    public function updateChange(string $publicId, array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        $this->transaction(function () use ($publicId, $input, $org, $actorId): void {
            $row = $this->findChangeRow($publicId, $org);
            if (!$row) {
                throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
            }
            $this->assertChangeEditable($row);
            $this->assertRowVersion($row, $input);
            $sets = [];
            $params = [
                'id' => (int)$row['id'],
                'organization_id' => $org,
                'row_version' => (int)$row['row_version'],
                'updated_at' => $this->now(),
                'updated_by' => $actorId > 0 ? $actorId : null,
            ];
            $changedFields = [];
            $textFields = [
                'title' => [255, 'Title', true],
                'summary' => [500, 'Summary', false],
                'intent' => [200000, 'Intent', false],
                'scope_in' => [200000, 'Scope in', false],
                'scope_out' => [200000, 'Scope out', false],
                'approach' => [200000, 'Approach', false],
                'design_markdown' => [200000, 'Design', false],
            ];
            foreach ($textFields as $field => [$max, $label, $required]) {
                if (!array_key_exists($field, $input)) {
                    continue;
                }
                $sets[] = $field . ' = :' . $field;
                $params[$field] = $required
                    ? $this->requiredString($input, $field, $max, $label)
                    : $this->optionalString($input, $field, $max, $label);
                $changedFields[] = $field;
            }
            if (array_key_exists('labels', $input)) {
                $sets[] = 'labels_json = :labels_json';
                $params['labels_json'] = $this->encodeJson($this->normalizeLabels($input['labels']));
                $changedFields[] = 'labels';
            }
            if (array_key_exists('project_public_id', $input)) {
                $sets[] = 'project_id = :project_id';
                $params['project_id'] = $this->resolveProjectId($input['project_public_id'], $org);
                $changedFields[] = 'project';
            }
            $statusChange = null;
            if (array_key_exists('status', $input)) {
                if (!is_scalar($input['status'])) {
                    throw $this->validationError(['status' => ['status must be a string.']]);
                }
                $newStatus = $this->lower(trim((string)$input['status']));
                if (!in_array($newStatus, self::CHANGE_STATUSES, true)) {
                    throw $this->validationError(['status' => ['status must be one of: ' . implode(', ', self::CHANGE_STATUSES) . '.']]);
                }
                if ($newStatus === 'archived') {
                    throw $this->validationError(['status' => ['Use the archive action to archive a change.']]);
                }
                $oldStatus = (string)$row['status'];
                if ($newStatus !== $oldStatus) {
                    $allowed = self::TRANSITIONS[$oldStatus] ?? [];
                    if (!in_array($newStatus, $allowed, true)) {
                        throw new SpecException(
                            'SPEC_INVALID_TRANSITION',
                            'Invalid status transition.',
                            422,
                            ['status' => ['Cannot move change from "' . $oldStatus . '" to "' . $newStatus . '".']]
                        );
                    }
                    $sets[] = 'status = :status';
                    $params['status'] = $newStatus;
                    $statusChange = ['from' => $oldStatus, 'to' => $newStatus];
                }
            }
            if ($sets === [] && $statusChange === null) {
                return;
            }
            $sets[] = 'updated_by_user_id = :updated_by';
            $sets[] = 'updated_at = :updated_at';
            $sets[] = 'row_version = row_version + 1';
            $stmt = $this->pdo->prepare(
                'UPDATE spec_changes SET ' . implode(', ', $sets) . '
                 WHERE id = :id AND organization_id = :organization_id AND row_version = :row_version'
            );
            $stmt->execute($params);
            if ($stmt->rowCount() !== 1) {
                throw new SpecException('SPEC_VERSION_CONFLICT', 'This change was modified by another user. Reload and try again.', 409, [], (int)($row['row_version'] ?? 0));
            }
            if ($changedFields !== []) {
                $this->appendEvent((int)$row['id'], null, $actorId, 'change_updated', ['fields' => $changedFields], $org);
            }
            if ($statusChange !== null) {
                $this->appendEvent((int)$row['id'], null, $actorId, 'status_changed', $statusChange, $org);
            }
        });
        $fresh = $this->findChangeRow($publicId, $org);
        if (!$fresh) {
            throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
        }
        return ['change' => $this->loadChangeDetail($fresh, $org)];
    }

    public function changeEvents(string $publicId, array $filters, array $actor): array
    {
        $org = $this->readOrg($actor);
        $row = $this->findChangeRow($publicId, $org);
        if (!$row) {
            throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
        }
        $limit = $this->filterInt($filters, 'limit', 100);
        if ($limit < 1) {
            $limit = 100;
        }
        $limit = min(200, $limit);
        $sql = 'SELECT e.public_id, e.event_type, e.payload_json, e.created_at,
                       u.public_id AS actor_user_public_id, u.full_name AS actor_user_name
                FROM spec_change_events e
                LEFT JOIN users u ON u.id = e.actor_user_id
                WHERE e.change_id = :change_id';
        $params = ['change_id' => (int)$row['id']];
        if ($org !== null) {
            $sql .= ' AND e.organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $sql .= ' ORDER BY e.id DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $eventRow) {
            $items[] = $this->formatEventRow($eventRow);
        }
        return ['items' => $items];
    }

    public function saveTarget(string $changePublicId, array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        $result = $this->transaction(function () use ($changePublicId, $input, $org, $actorId): array {
            $change = $this->findChangeRow($changePublicId, $org);
            if (!$change) {
                throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
            }
            $this->assertChangeEditable($change);

            $specRow = null;
            $rawSpecPublicId = trim((string)(is_scalar($input['spec_public_id'] ?? null) ? ($input['spec_public_id'] ?? '') : ''));
            if (array_key_exists('spec_public_id', $input) && $input['spec_public_id'] !== null && !is_scalar($input['spec_public_id'])) {
                throw $this->validationError(['spec_public_id' => ['spec_public_id must be a string.']]);
            }
            if ($rawSpecPublicId !== '') {
                $specRow = $this->findSpecRow($rawSpecPublicId, $org);
                if (!$specRow) {
                    throw $this->notFound('SPEC_NOT_FOUND', 'Specification not found.');
                }
            }

            $rawTargetSlug = '';
            if (array_key_exists('target_slug', $input) && $input['target_slug'] !== null) {
                if (!is_scalar($input['target_slug'])) {
                    throw $this->validationError(['target_slug' => ['target_slug must be a string.']]);
                }
                $rawTargetSlug = trim((string)$input['target_slug']);
            }
            $titleRaw = '';
            if (array_key_exists('title', $input) && $input['title'] !== null) {
                $titleRaw = $this->scalarString($input['title'], 'title', 255, 'Title');
            }
            $purposeProvided = array_key_exists('purpose_markdown', $input);
            $purposeRaw = null;
            if ($purposeProvided && $input['purpose_markdown'] !== null) {
                $purposeRaw = $this->scalarString($input['purpose_markdown'], 'purpose_markdown', 200000, 'Purpose');
                if ($purposeRaw === '') {
                    $purposeRaw = null;
                }
            }

            if ($rawTargetSlug !== '') {
                $slugInput = $this->slugInput($rawTargetSlug, $rawTargetSlug, 'spec', 120);
                $targetSlug = $slugInput['slug'];
                if ($specRow !== null && $targetSlug !== (string)$specRow['slug']) {
                    throw $this->validationError(['target_slug' => ['target_slug must match the slug of the linked specification.']]);
                }
            } elseif ($specRow !== null) {
                $targetSlug = (string)$specRow['slug'];
            } elseif ($titleRaw !== '') {
                $targetSlug = $this->deriveSlug($titleRaw, 'spec', 100);
            } else {
                throw $this->validationError(['target_slug' => ['target_slug, spec_public_id or title is required.']]);
            }

            $existingStmt = $this->pdo->prepare(
                'SELECT id, spec_id, title, purpose_markdown, sort_order FROM spec_change_targets
                 WHERE change_id = :change_id AND target_slug = :target_slug AND organization_id = :organization_id LIMIT 1'
            );
            $existingStmt->execute(['change_id' => (int)$change['id'], 'target_slug' => $targetSlug, 'organization_id' => $org]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            $now = $this->now();

            if ($existing !== null) {
                $targetId = (int)$existing['id'];
                if ($specRow !== null && $existing['spec_id'] !== null && (int)$existing['spec_id'] !== (int)$specRow['id']) {
                    throw $this->conflictError('Target is already linked to another specification.', [
                        'target_slug' => ['Target "' . $targetSlug . '" is linked to a different specification.'],
                    ]);
                }
                $specId = $existing['spec_id'] !== null ? (int)$existing['spec_id'] : null;
                if ($specRow !== null && $specId === null) {
                    $specId = (int)$specRow['id'];
                }
                if ($specId === null) {
                    $autoSpec = $this->pdo->prepare('SELECT id FROM specifications WHERE organization_id = :organization_id AND slug = :slug LIMIT 1');
                    $autoSpec->execute(['organization_id' => $org, 'slug' => $targetSlug]);
                    $autoId = $autoSpec->fetchColumn();
                    if ($autoId !== false) {
                        $specId = (int)$autoId;
                    }
                }
                $title = $titleRaw !== '' ? $titleRaw : ($existing['title'] !== null && $existing['title'] !== '' ? (string)$existing['title'] : null);
                $purpose = $purposeProvided ? $purposeRaw : $existing['purpose_markdown'];
                if ($title === null && $specId !== null) {
                    $specLinked = $this->findSpecRowById($specId);
                    $title = $specLinked ? (string)$specLinked['title'] : null;
                }
                $title = $title ?? $targetSlug;
                $update = $this->pdo->prepare(
                    'UPDATE spec_change_targets SET spec_id = :spec_id, title = :title, purpose_markdown = :purpose_markdown, updated_at = :updated_at
                     WHERE id = :id AND organization_id = :organization_id'
                );
                $update->execute([
                    'spec_id' => $specId,
                    'title' => $title,
                    'purpose_markdown' => $purpose,
                    'updated_at' => $now,
                    'id' => $targetId,
                    'organization_id' => $org,
                ]);
                $mode = 'updated';
            } else {
                $specId = $specRow !== null ? (int)$specRow['id'] : null;
                if ($specId === null) {
                    $autoSpec = $this->pdo->prepare('SELECT id FROM specifications WHERE organization_id = :organization_id AND slug = :slug LIMIT 1');
                    $autoSpec->execute(['organization_id' => $org, 'slug' => $targetSlug]);
                    $autoId = $autoSpec->fetchColumn();
                    if ($autoId !== false) {
                        $specId = (int)$autoId;
                    }
                }
                if ($specRow !== null) {
                    $defaultTitle = (string)$specRow['title'];
                    $defaultPurpose = $this->nullableString($specRow['purpose_markdown'] ?? null);
                } elseif ($specId !== null) {
                    $specLinked = $this->findSpecRowById($specId);
                    $defaultTitle = $specLinked ? (string)$specLinked['title'] : $targetSlug;
                    $defaultPurpose = $specLinked ? $this->nullableString($specLinked['purpose_markdown'] ?? null) : null;
                } else {
                    $defaultTitle = $targetSlug;
                    $defaultPurpose = null;
                }
                $title = $titleRaw !== '' ? $titleRaw : $defaultTitle;
                $purpose = $purposeProvided ? $purposeRaw : $defaultPurpose;
                $sortStmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM spec_change_targets WHERE change_id = :change_id AND organization_id = :organization_id');
                $sortStmt->execute(['change_id' => (int)$change['id'], 'organization_id' => $org]);
                $sortOrder = (int)$sortStmt->fetchColumn() + 1;
                $insert = $this->pdo->prepare(
                    'INSERT INTO spec_change_targets (public_id, organization_id, change_id, spec_id, target_slug, title, purpose_markdown, sort_order, created_at, updated_at)
                     VALUES (:public_id, :organization_id, :change_id, :spec_id, :target_slug, :title, :purpose_markdown, :sort_order, :created_at, :updated_at)'
                );
                $insert->execute([
                    'public_id' => Ulid::generate('spt'),
                    'organization_id' => $org,
                    'change_id' => (int)$change['id'],
                    'spec_id' => $specId,
                    'target_slug' => $targetSlug,
                    'title' => $title,
                    'purpose_markdown' => $purpose,
                    'sort_order' => $sortOrder,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $targetId = (int)$this->pdo->lastInsertId();
                $mode = 'created';
            }
            $this->touchChange((int)$change['id'], $org, $actorId, $now);
            $this->appendEvent((int)$change['id'], null, $actorId, 'target_saved', [
                'mode' => $mode,
                'target_slug' => $targetSlug,
            ], $org);
            $targetRow = $this->findTargetRow($targetId);
            $payloadList = $this->buildTargetsPayload($targetRow !== null ? [$targetRow] : [], $org);
            return [
                'target' => $payloadList[0] ?? null,
                'change' => $this->changeMeta((int)$change['id'], $org),
            ];
        });
        return $result;
    }

    public function deleteTarget(string $targetPublicId, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        return $this->transaction(function () use ($targetPublicId, $org, $actorId): array {
            $stmt = $this->pdo->prepare(
                'SELECT t.id, t.change_id, t.target_slug, c.status AS change_status
                 FROM spec_change_targets t
                 INNER JOIN spec_changes c ON c.id = t.change_id AND c.organization_id = t.organization_id
                 WHERE t.public_id = :public_id AND t.organization_id = :organization_id LIMIT 1'
            );
            $stmt->execute(['public_id' => $targetPublicId, 'organization_id' => $org]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw $this->notFound('SPEC_TARGET_NOT_FOUND', 'Change target not found.');
            }
            if ((string)$row['change_status'] === 'archived') {
                throw new SpecException('SPEC_ALREADY_ARCHIVED', 'Archived changes are read-only.', 409);
            }
            $targetId = (int)$row['id'];
            $changeId = (int)$row['change_id'];
            $now = $this->now();
            $del = $this->pdo->prepare('DELETE FROM spec_change_deltas WHERE target_id = :target_id AND organization_id = :organization_id');
            $del->execute(['target_id' => $targetId, 'organization_id' => $org]);
            $delTarget = $this->pdo->prepare('DELETE FROM spec_change_targets WHERE id = :id AND organization_id = :organization_id');
            $delTarget->execute(['id' => $targetId, 'organization_id' => $org]);
            $this->touchChange($changeId, $org, $actorId, $now);
            $this->appendEvent($changeId, null, $actorId, 'target_removed', ['target_slug' => (string)$row['target_slug']], $org);
            return [
                'deleted' => true,
                'public_id' => $targetPublicId,
                'change' => $this->changeMeta($changeId, $org),
            ];
        });
    }

    public function saveDelta(string $targetPublicId, array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        return $this->transaction(function () use ($targetPublicId, $input, $org, $actorId): array {
            $stmt = $this->pdo->prepare(
                'SELECT t.id, t.public_id, t.change_id, t.spec_id, t.target_slug, t.title AS target_title,
                        c.status AS change_status, c.public_id AS change_public_id
                 FROM spec_change_targets t
                 INNER JOIN spec_changes c ON c.id = t.change_id AND c.organization_id = t.organization_id
                 WHERE t.public_id = :public_id AND t.organization_id = :organization_id LIMIT 1'
            );
            $stmt->execute(['public_id' => $targetPublicId, 'organization_id' => $org]);
            $target = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$target) {
                throw $this->notFound('SPEC_TARGET_NOT_FOUND', 'Change target not found.');
            }
            if ((string)$target['change_status'] === 'archived') {
                throw new SpecException('SPEC_ALREADY_ARCHIVED', 'Archived changes are read-only.', 409);
            }
            $targetId = (int)$target['id'];
            $changeId = (int)$target['change_id'];
            $specId = $target['spec_id'] !== null ? (int)$target['spec_id'] : null;
            $op = $this->normalizeOp($input['op'] ?? '');

            $rawTitle = array_key_exists('title', $input) && $input['title'] !== null
                ? $this->scalarString($input['title'], 'title', 255, 'Title')
                : '';
            $rawStatementProvided = array_key_exists('statement_markdown', $input) && $input['statement_markdown'] !== null;
            $rawStatement = $rawStatementProvided
                ? $this->scalarString($input['statement_markdown'], 'statement_markdown', 200000, 'Statement')
                : '';
            $scenariosProvided = array_key_exists('scenarios', $input);
            $inputScenarios = $scenariosProvided ? $this->normalizeScenarios($input['scenarios']) : null;
            $strengthProvided = array_key_exists('strength', $input)
                && is_scalar($input['strength'] ?? '')
                && trim((string)($input['strength'] ?? '')) !== '';

            $rawKey = array_key_exists('requirement_key', $input) && $input['requirement_key'] !== null ? $input['requirement_key'] : '';
            if (array_key_exists('requirement_key', $input) && $input['requirement_key'] !== null && !is_scalar($input['requirement_key'])) {
                throw $this->validationError(['requirement_key' => ['requirement_key must be a string.']]);
            }
            $rawKey = trim((string)$rawKey);

            $base = null;
            if ($specId !== null) {
                $baseStmt = $this->pdo->prepare('SELECT id, public_id, title, strength, statement_markdown, scenarios_json, revision FROM spec_requirements WHERE spec_id = :spec_id AND requirement_key = :requirement_key AND organization_id = :organization_id LIMIT 1');
            } else {
                $baseStmt = null;
            }

            $existing = $this->pdo->prepare('SELECT * FROM spec_change_deltas WHERE target_id = :target_id AND requirement_key = :requirement_key AND organization_id = :organization_id LIMIT 1');

            if ($rawKey === '') {
                if ($op !== 'ADDED') {
                    throw $this->validationError(['requirement_key' => ['requirement_key is required for MODIFIED and REMOVED operations.']]);
                }
                $titleForKey = $rawTitle !== '' ? $rawTitle : $rawStatement;
                if ($titleForKey === '') {
                    throw $this->validationError(['title' => ['Title is required for ADDED requirements.']]);
                }
                $requirementKey = $this->normalizeRequirementKey('', $titleForKey);
            } else {
                $requirementKey = $this->normalizeRequirementKey($rawKey, $rawTitle);
            }

            $existing->execute(['target_id' => $targetId, 'requirement_key' => $requirementKey, 'organization_id' => $org]);
            $existingRow = $existing->fetch(PDO::FETCH_ASSOC) ?: null;
            $sameOpExisting = ($existingRow !== null && (string)$existingRow['op'] === $op) ? $existingRow : null;

            if ($specId !== null && $baseStmt !== null) {
                $baseStmt->execute(['spec_id' => $specId, 'requirement_key' => $requirementKey, 'organization_id' => $org]);
                $baseRow = $baseStmt->fetch(PDO::FETCH_ASSOC);
                $base = $baseRow ?: null;
            }

            $baseRevisionId = null;
            $baseRevision = null;
            if ($op === 'ADDED') {
                if ($specId !== null && $base !== null) {
                    throw $this->conflictError('Requirement "' . $requirementKey . '" already exists in the target specification.', [
                        'requirement_key' => ['A requirement with key "' . $requirementKey . '" already exists in the specification.'],
                        'conflict' => 'requirement_exists',
                    ]);
                }
                $title = $rawTitle !== '' ? $rawTitle : (string)($sameOpExisting['title'] ?? '');
                if ($title === '') {
                    throw $this->validationError(['title' => ['Title is required for ADDED requirements.']]);
                }
                $statement = $rawStatement !== '' ? $rawStatement : (string)($sameOpExisting['statement_markdown'] ?? '');
                if ($statement === '') {
                    throw $this->validationError(['statement_markdown' => ['Statement is required for ADDED requirements.']]);
                }
                $strength = $strengthProvided
                    ? $this->normalizeStrength($input['strength'])
                    : $this->normalizeStrength($sameOpExisting['strength'] ?? 'must');
                if ($scenariosProvided) {
                    $scenarios = $inputScenarios ?? [];
                } elseif ($sameOpExisting !== null) {
                    $scenarios = $this->decodeScenarios($sameOpExisting['scenarios_json'] ?? null);
                } else {
                    $scenarios = [];
                }
            } else {
                if ($specId === null || $base === null) {
                    throw new SpecException(
                        'SPEC_REQUIREMENT_NOT_FOUND',
                        'Base requirement "' . $requirementKey . '" was not found in the target specification.',
                        422,
                        ['requirement_key' => ['Base requirement "' . $requirementKey . '" does not exist.']]
                    );
                }
                $baseRevisionId = (int)$base['id'];
                $baseRevision = (int)$base['revision'];
                $title = $rawTitle !== '' ? $rawTitle : (string)(($sameOpExisting !== null && (string)($sameOpExisting['title'] ?? '') !== '') ? $sameOpExisting['title'] : $base['title']);
                if ($op === 'MODIFIED') {
                    if ($rawStatementProvided && $rawStatement !== '') {
                        $statement = $rawStatement;
                    } elseif ($sameOpExisting !== null && trim((string)($sameOpExisting['statement_markdown'] ?? '')) !== '') {
                        $statement = (string)$sameOpExisting['statement_markdown'];
                    } else {
                        $statement = (string)$base['statement_markdown'];
                    }
                    $statement = trim($statement);
                    if ($statement === '') {
                        $statement = (string)$base['statement_markdown'];
                    }
                    $strength = $strengthProvided
                        ? $this->normalizeStrength($input['strength'])
                        : $this->normalizeStrength($sameOpExisting['strength'] ?? ($base['strength'] ?? 'must'));
                    if ($scenariosProvided) {
                        $scenarios = $inputScenarios ?? [];
                    } elseif ($sameOpExisting !== null) {
                        $scenarios = $this->decodeScenarios($sameOpExisting['scenarios_json'] ?? null);
                    } else {
                        $scenarios = $this->decodeScenarios($base['scenarios_json'] ?? null);
                    }
                } else {
                    if ($rawStatementProvided) {
                        $statement = $rawStatement;
                    } elseif ($sameOpExisting !== null) {
                        $statement = (string)($sameOpExisting['statement_markdown'] ?? '');
                    } else {
                        $statement = '';
                    }
                    $strength = $strengthProvided
                        ? $this->normalizeStrength($input['strength'])
                        : $this->normalizeStrength($base['strength'] ?? 'must');
                    $scenarios = [];
                }
                $statement = trim($statement);
            }

            $now = $this->now();
            $statementValue = $statement === '' ? null : $statement;
            $scenariosJson = $this->encodeJson($scenarios);
            $sortOrder = 0;
            if ($existingRow !== null) {
                $deltaId = (int)$existingRow['id'];
                $publicId = (string)$existingRow['public_id'];
                $sortOrder = (int)($existingRow['sort_order'] ?? 1440);
                $update = $this->pdo->prepare(
                    'UPDATE spec_change_deltas
                     SET op = :op, title = :title, strength = :strength, statement_markdown = :statement_markdown,
                         scenarios_json = :scenarios_json, base_requirement_id = :base_requirement_id,
                         base_requirement_revision = :base_requirement_revision, updated_at = :updated_at
                     WHERE id = :id AND target_id = :target_id AND organization_id = :organization_id'
                );
                $update->execute([
                    'op' => $op,
                    'title' => $title,
                    'strength' => $strength,
                    'statement_markdown' => $statementValue,
                    'scenarios_json' => $scenariosJson,
                    'base_requirement_id' => $baseRevisionId,
                    'base_requirement_revision' => $baseRevision,
                    'updated_at' => $now,
                    'id' => $deltaId,
                    'target_id' => $targetId,
                    'organization_id' => $org,
                ]);
            } else {
                $sortStmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM spec_change_deltas WHERE target_id = :target_id AND organization_id = :organization_id');
                $sortStmt->execute(['target_id' => $targetId, 'organization_id' => $org]);
                $sortOrder = (int)$sortStmt->fetchColumn() + 1;
                $publicId = Ulid::generate('spd');
                $insert = $this->pdo->prepare(
                    'INSERT INTO spec_change_deltas (public_id, organization_id, change_id, target_id, op, requirement_key, title, strength, statement_markdown, scenarios_json, base_requirement_id, base_requirement_revision, sort_order, created_at, updated_at)
                     VALUES (:public_id, :organization_id, :change_id, :target_id, :op, :requirement_key, :title, :strength, :statement_markdown, :scenarios_json, :base_requirement_id, :base_requirement_revision, :sort_order, :created_at, :updated_at)'
                );
                $insert->execute([
                    'public_id' => $publicId,
                    'organization_id' => $org,
                    'change_id' => $changeId,
                    'target_id' => $targetId,
                    'op' => $op,
                    'requirement_key' => $requirementKey,
                    'title' => $title,
                    'strength' => $strength,
                    'statement_markdown' => $statementValue,
                    'scenarios_json' => $scenariosJson,
                    'base_requirement_id' => $baseRevisionId,
                    'base_requirement_revision' => $baseRevision,
                    'sort_order' => $sortOrder,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $this->touchChange($changeId, $org, $actorId, $now);
            $this->appendEvent($changeId, null, $actorId, 'delta_saved', [
                'op' => $op,
                'requirement_key' => $requirementKey,
                'target_slug' => (string)$target['target_slug'],
                'public_id' => $publicId,
            ], $org);
            $targetRow = $this->findTargetRow($targetId);
            $targetPayload = $targetRow !== null ? ($this->buildTargetsPayload([$targetRow], $org)[0] ?? null) : null;
            $deltaPayload = null;
            if (is_array($targetPayload)) {
                foreach ($targetPayload['deltas'] as $candidate) {
                    if (($candidate['public_id'] ?? '') === $publicId) {
                        $deltaPayload = $candidate;
                        break;
                    }
                }
            }
            return [
                'delta' => $deltaPayload,
                'change' => $this->changeMeta($changeId, $org),
            ];
        });
    }

    public function deleteDelta(string $deltaPublicId, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        return $this->transaction(function () use ($deltaPublicId, $org, $actorId): array {
            $stmt = $this->pdo->prepare(
                'SELECT d.id, d.change_id, d.requirement_key, d.op, d.target_id, c.status AS change_status
                 FROM spec_change_deltas d
                 INNER JOIN spec_changes c ON c.id = d.change_id AND c.organization_id = d.organization_id
                 WHERE d.public_id = :public_id AND d.organization_id = :organization_id LIMIT 1'
            );
            $stmt->execute(['public_id' => $deltaPublicId, 'organization_id' => $org]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw $this->notFound('SPEC_DELTA_NOT_FOUND', 'Change delta not found.');
            }
            if ((string)$row['change_status'] === 'archived') {
                throw new SpecException('SPEC_ALREADY_ARCHIVED', 'Archived changes are read-only.', 409);
            }
            $changeId = (int)$row['change_id'];
            $now = $this->now();
            $del = $this->pdo->prepare('DELETE FROM spec_change_deltas WHERE id = :id AND organization_id = :organization_id');
            $del->execute(['id' => (int)$row['id'], 'organization_id' => $org]);
            $this->touchChange($changeId, $org, $actorId, $now);
            $this->appendEvent($changeId, null, $actorId, 'delta_removed', [
                'op' => (string)$row['op'],
                'requirement_key' => (string)$row['requirement_key'],
            ], $org);
            return [
                'deleted' => true,
                'public_id' => $deltaPublicId,
                'change' => $this->changeMeta($changeId, $org),
            ];
        });
    }

    public function addTask(string $changePublicId, array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        return $this->transaction(function () use ($changePublicId, $input, $org, $actorId): array {
            $change = $this->findChangeRow($changePublicId, $org);
            if (!$change) {
                throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
            }
            $this->assertChangeEditable($change);
            $changeId = (int)$change['id'];
            $title = $this->requiredString($input, 'title', 255, 'Title');
            $details = $this->optionalString($input, 'details', 5000, 'Details');
            $isDone = array_key_exists('is_done', $input) ? $this->boolValue($input['is_done']) : false;
            $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM spec_change_tasks WHERE change_id = :change_id AND organization_id = :organization_id');
            $countStmt->execute(['change_id' => $changeId, 'organization_id' => $org]);
            if ((int)$countStmt->fetchColumn() >= 500) {
                throw $this->validationError(['title' => ['A change can have at most 500 tasks.']]);
            }
            if (array_key_exists('sort_order', $input) && $input['sort_order'] !== null && $input['sort_order'] !== '') {
                if (!is_numeric($input['sort_order'])) {
                    throw $this->validationError(['sort_order' => ['sort_order must be an integer.']]);
                }
                $sortOrder = (int)$input['sort_order'];
            } else {
                $sortStmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM spec_change_tasks WHERE change_id = :change_id AND organization_id = :organization_id');
                $sortStmt->execute(['change_id' => $changeId, 'organization_id' => $org]);
                $sortOrder = (int)$sortStmt->fetchColumn() + 1;
            }
            $now = $this->now();
            $publicId = Ulid::generate('spk');
            $stmt = $this->pdo->prepare(
                'INSERT INTO spec_change_tasks (public_id, organization_id, change_id, title, details, is_done, linked_task_id, sort_order, created_by_user_id, updated_by_user_id, created_at, updated_at)
                 VALUES (:public_id, :organization_id, :change_id, :title, :details, :is_done, NULL, :sort_order, :created_by_user_id, :updated_by_user_id, :created_at, :updated_at)'
            );
            $stmt->execute([
                'public_id' => $publicId,
                'organization_id' => $org,
                'change_id' => $changeId,
                'title' => $title,
                'details' => $details,
                'is_done' => $isDone ? 1 : 0,
                'sort_order' => $sortOrder,
                'created_by_user_id' => $actorId > 0 ? $actorId : null,
                'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $taskId = (int)$this->pdo->lastInsertId();
            $this->touchChange($changeId, $org, $actorId, $now);
            $this->appendEvent($changeId, null, $actorId, 'task_added', ['title' => $title, 'public_id' => $publicId], $org);
            $tasks = $this->loadTasks($changeId, $org);
            $taskPayload = null;
            foreach ($tasks as $task) {
                if (($task['public_id'] ?? '') === $publicId) {
                    $taskPayload = $task;
                    break;
                }
            }
            return [
                'task' => $taskPayload,
                'progress' => $this->taskProgress($changeId, $org),
                'change' => $this->changeMeta($changeId, $org),
            ];
        });
    }

    public function updateTask(string $taskPublicId, array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        return $this->transaction(function () use ($taskPublicId, $input, $org, $actorId): array {
            $stmt = $this->pdo->prepare(
                'SELECT t.id, t.change_id, t.title, t.details, t.is_done, t.sort_order, c.status AS change_status
                 FROM spec_change_tasks t
                 INNER JOIN spec_changes c ON c.id = t.change_id AND c.organization_id = t.organization_id
                 WHERE t.public_id = :public_id AND t.organization_id = :organization_id LIMIT 1'
            );
            $stmt->execute(['public_id' => $taskPublicId, 'organization_id' => $org]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw $this->notFound('SPEC_TASK_NOT_FOUND', 'Change task not found.');
            }
            if ((string)$row['change_status'] === 'archived') {
                throw new SpecException('SPEC_ALREADY_ARCHIVED', 'Archived changes are read-only.', 409);
            }
            $sets = [];
            $params = ['id' => (int)$row['id'], 'organization_id' => $org, 'updated_at' => $this->now()];
            if (array_key_exists('title', $input)) {
                $sets[] = 'title = :title';
                $params['title'] = $this->requiredString($input, 'title', 255, 'Title');
            }
            if (array_key_exists('details', $input)) {
                $sets[] = 'details = :details';
                $params['details'] = $this->optionalString($input, 'details', 5000, 'Details');
            }
            if (array_key_exists('is_done', $input)) {
                $sets[] = 'is_done = :is_done';
                $params['is_done'] = $this->boolValue($input['is_done']) ? 1 : 0;
            }
            if (array_key_exists('sort_order', $input)) {
                if (!is_numeric($input['sort_order'])) {
                    throw $this->validationError(['sort_order' => ['sort_order must be an integer.']]);
                }
                $sets[] = 'sort_order = :sort_order';
                $params['sort_order'] = (int)$input['sort_order'];
            }
            if ($sets === []) {
                return [
                    'task' => $this->findTaskPayload($taskPublicId, (int)$row['change_id'], $org),
                    'progress' => $this->taskProgress((int)$row['change_id'], $org),
                    'change' => $this->changeMeta((int)$row['change_id'], $org),
                ];
            }
            $sets[] = 'updated_by_user_id = :updated_by';
            $sets[] = 'updated_at = :updated_at';
            $params['updated_by'] = $actorId > 0 ? $actorId : null;
            $update = $this->pdo->prepare(
                'UPDATE spec_change_tasks SET ' . implode(', ', $sets) . ' WHERE id = :id AND organization_id = :organization_id'
            );
            $update->execute($params);
            $changeId = (int)$row['change_id'];
            $this->touchChange($changeId, $org, $actorId, $params['updated_at']);
            if (array_key_exists('is_done', $input) && (bool)$params['is_done'] !== (bool)$row['is_done']) {
                $this->appendEvent($changeId, null, $actorId, 'task_toggled', [
                    'title' => (string)($params['title'] ?? $row['title']),
                    'is_done' => (bool)$params['is_done'],
                ], $org);
            } else {
                $this->appendEvent($changeId, null, $actorId, 'task_updated', [
                    'title' => (string)($params['title'] ?? $row['title']),
                ], $org);
            }
            return [
                'task' => $this->findTaskPayload($taskPublicId, $changeId, $org),
                'progress' => $this->taskProgress($changeId, $org),
                'change' => $this->changeMeta($changeId, $org),
            ];
        });
    }

    /** @return array<string,mixed>|null */
    private function findTaskPayload(string $taskPublicId, int $changeId, int $org): ?array
    {
        foreach ($this->loadTasks($changeId, $org) as $task) {
            if (($task['public_id'] ?? '') === $taskPublicId) {
                return $task;
            }
        }
        return null;
    }

    public function deleteTask(string $taskPublicId, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        return $this->transaction(function () use ($taskPublicId, $org, $actorId): array {
            $stmt = $this->pdo->prepare(
                'SELECT t.id, t.change_id, t.title, c.status AS change_status
                 FROM spec_change_tasks t
                 INNER JOIN spec_changes c ON c.id = t.change_id AND c.organization_id = t.organization_id
                 WHERE t.public_id = :public_id AND t.organization_id = :organization_id LIMIT 1'
            );
            $stmt->execute(['public_id' => $taskPublicId, 'organization_id' => $org]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw $this->notFound('SPEC_TASK_NOT_FOUND', 'Change task not found.');
            }
            if ((string)$row['change_status'] === 'archived') {
                throw new SpecException('SPEC_ALREADY_ARCHIVED', 'Archived changes are read-only.', 409);
            }
            $changeId = (int)$row['change_id'];
            $now = $this->now();
            $del = $this->pdo->prepare('DELETE FROM spec_change_tasks WHERE id = :id AND organization_id = :organization_id');
            $del->execute(['id' => (int)$row['id'], 'organization_id' => $org]);
            $this->touchChange($changeId, $org, $actorId, $now);
            $this->appendEvent($changeId, null, $actorId, 'task_removed', ['title' => (string)$row['title']], $org);
            return [
                'deleted' => true,
                'public_id' => $taskPublicId,
                'progress' => $this->taskProgress($changeId, $org),
                'change' => $this->changeMeta($changeId, $org),
            ];
        });
    }

    public function exportSpecMarkdown(string $publicId, array $actor): array
    {
        $detail = $this->getSpec($publicId, $actor);
        $markdown = $this->md()->renderSpec($detail['spec'], $detail['requirements']);
        return [
            'markdown' => $markdown,
            'spec_public_id' => $detail['spec']['public_id'],
            'slug' => $detail['spec']['slug'],
            'title' => $detail['spec']['title'],
        ];
    }

    public function exportChangeMarkdown(string $publicId, array $actor): array
    {
        $org = $this->readOrg($actor);
        $row = $this->findChangeRow($publicId, $org);
        if (!$row) {
            throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
        }
        if ((string)$row['status'] === 'archived' && !empty($row['archive_markdown'])) {
            $markdown = (string)$row['archive_markdown'];
        } else {
            $detail = $this->loadChangeDetail($row, $org, false);
            $markdown = $this->md()->renderChange($detail, $detail['targets'], $detail['tasks']);
        }
        return [
            'markdown' => $markdown,
            'change_public_id' => (string)$row['public_id'],
            'slug' => (string)$row['slug'],
            'title' => (string)$row['title'],
        ];
    }

    public function importSpecMarkdown(array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        $rawMarkdown = $input['markdown'] ?? '';
        if (!is_string($rawMarkdown) || trim($rawMarkdown) === '') {
            throw $this->validationError(['markdown' => ['markdown is required.']]);
        }
        if (strlen($rawMarkdown) > 512000) {
            throw $this->validationError(['markdown' => ['markdown must not exceed 512 KB.']]);
        }
        $parsed = $this->md()->parseSpec($rawMarkdown);
        $inputTitle = array_key_exists('title', $input) ? $this->scalarString($input['title'], 'title', 255, 'Title') : '';
        $title = $inputTitle !== '' ? $inputTitle : trim((string)($parsed['title'] ?? ''));
        if ($title === '') {
            throw $this->validationError(['markdown' => ['Specification title is required (# Title heading or title field).']]);
        }
        if ($this->textLength($title) > 255) {
            throw $this->validationError(['title' => ['Title must not exceed 255 characters.']]);
        }
        $purposeRaw = trim((string)($parsed['purpose_markdown'] ?? ''));
        $purpose = $purposeRaw === '' ? null : $this->scalarString($purposeRaw, 'purpose_markdown', 200000, 'Purpose');
        $parsedRequirements = $parsed['requirements'] ?? [];
        if (!is_array($parsedRequirements)) {
            $parsedRequirements = [];
        }
        if (count($parsedRequirements) > 500) {
            throw $this->validationError(['markdown' => ['A specification can contain at most 500 requirements.']]);
        }
        $requirements = [];
        $seenKeys = [];
        $position = 0;
        foreach ($parsedRequirements as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            $reqTitle = trim((string)($item['title'] ?? ''));
            if ($reqTitle === '') {
                throw $this->validationError(['markdown' => ['Requirement #' . ($index + 1) . ' is missing a title.']]);
            }
            if ($this->textLength($reqTitle) > 255) {
                throw $this->validationError(['markdown' => ['Requirement title must not exceed 255 characters.']]);
            }
            $keyRaw = trim((string)($item['requirement_key'] ?? ''));
            $key = $this->normalizeRequirementKey($keyRaw, $reqTitle);
            if (isset($seenKeys[$key])) {
                throw $this->validationError(['markdown' => ['Duplicate requirement key "' . $key . '" in imported Markdown.']]);
            }
            $seenKeys[$key] = true;
            $statement = trim((string)($item['statement_markdown'] ?? ''));
            if ($statement === '') {
                throw $this->validationError(['markdown' => ['Requirement "' . $key . '" is missing a statement.']]);
            }
            if ($this->textLength($statement) > 200000) {
                throw $this->validationError(['markdown' => ['Requirement statement must not exceed 200000 characters.']]);
            }
            $strength = $this->normalizeStrength($item['strength'] ?? 'must');
            $scenarios = array_slice($this->normalizeScenarios($item['scenarios'] ?? []), 0, 50);
            $requirements[] = [
                'requirement_key' => $key,
                'title' => $reqTitle,
                'strength' => $strength,
                'statement_markdown' => $statement,
                'scenarios' => $scenarios,
                'position' => $position++,
            ];
        }
        $projectId = array_key_exists('project_public_id', $input)
            ? $this->resolveProjectId($input['project_public_id'], $org)
            : null;
        $slugInput = $this->slugInput($input['slug'] ?? null, $title, 'spec', 120);
        $slug = $this->ensureUniqueSlug('specifications', $org, $slugInput['slug'], $slugInput['explicit']);

        $specPublicId = Ulid::generate('sps');
        $specId = 0;
        try {
            $this->transaction(function () use ($org, $actorId, $title, $purpose, $projectId, $slug, $requirements, $specPublicId, &$specId): void {
                $now = $this->now();
                $stmt = $this->pdo->prepare(
                    'INSERT INTO specifications (public_id, organization_id, project_id, slug, title, purpose_markdown, status, revision, requirement_count, created_by_user_id, updated_by_user_id, created_at, updated_at, row_version)
                     VALUES (:public_id, :organization_id, :project_id, :slug, :title, :purpose_markdown, :status, 1, :requirement_count, :created_by_user_id, :updated_by_user_id, :created_at, :updated_at, 1)'
                );
                $stmt->execute([
                    'public_id' => $specPublicId,
                    'organization_id' => $org,
                    'project_id' => $projectId,
                    'slug' => $slug,
                    'title' => $title,
                    'purpose_markdown' => $purpose,
                    'status' => 'active',
                    'requirement_count' => count($requirements),
                    'created_by_user_id' => $actorId > 0 ? $actorId : null,
                    'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $specId = (int)$this->pdo->lastInsertId();
                $insertReq = $this->pdo->prepare(
                    'INSERT INTO spec_requirements (public_id, organization_id, spec_id, requirement_key, title, strength, statement_markdown, scenarios_json, position, revision, source_change_id, created_by_user_id, updated_by_user_id, created_at, updated_at)
                     VALUES (:public_id, :organization_id, :spec_id, :requirement_key, :title, :strength, :statement_markdown, :scenarios_json, :position, 1, NULL, :created_by_user_id, :updated_by_user_id, :created_at, :updated_at)'
                );
                foreach ($requirements as $requirement) {
                    $insertReq->execute([
                        'public_id' => Ulid::generate('spr'),
                        'organization_id' => $org,
                        'spec_id' => $specId,
                        'requirement_key' => $requirement['requirement_key'],
                        'title' => $requirement['title'],
                        'strength' => $requirement['strength'],
                        'statement_markdown' => $requirement['statement_markdown'],
                        'scenarios_json' => $this->encodeJson($requirement['scenarios']),
                        'position' => $requirement['position'],
                        'created_by_user_id' => $actorId > 0 ? $actorId : null,
                        'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                $this->appendEvent(null, $specId, $actorId, 'spec_imported', [
                    'title' => $title,
                    'slug' => $slug,
                    'requirements' => count($requirements),
                ], $org);
            });
        } catch (\PDOException $e) {
            if ($this->isUniqueViolation($e)) {
                throw new SpecException('SPEC_SLUG_TAKEN', 'A specification with this slug already exists.', 409, [
                    'slug' => ['Slug is already in use.'],
                ]);
            }
            throw $e;
        }
        $row = $this->findSpecRowById($specId);
        if (!$row) {
            throw $this->notFound('SPEC_NOT_FOUND', 'Specification not found.');
        }
        return $this->buildSpecDetail($row, $org);
    }

    public function archiveChange(string $publicId, array $input, array $actor): array
    {
        $org = $this->writeOrg($actor);
        $actorId = $this->actorId($actor);
        return $this->transaction(function () use ($publicId, $input, $org, $actorId): array {
            $change = $this->findChangeRow($publicId, $org);
            if (!$change) {
                throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
            }
            if ((string)$change['status'] === 'archived') {
                throw new SpecException('SPEC_ALREADY_ARCHIVED', 'Change is already archived.', 409);
            }
            $expectedRowVersion = array_key_exists('row_version', $input) && $input['row_version'] !== null && $input['row_version'] !== ''
                ? (int)$input['row_version']
                : (int)$change['row_version'];
            if ($expectedRowVersion !== (int)$change['row_version']) {
                throw new SpecException('SPEC_VERSION_CONFLICT', 'This change was modified by another user. Reload and try again.', 409, [
                    'row_version' => ['row_version does not match the current change version.'],
                ], (int)($change['row_version'] ?? 0));
            }
            $force = !empty($input['force']) || !empty($input['allow_incomplete_tasks']);
            $tasks = $this->loadTasks((int)$change['id'], $org);
            $pendingTasks = array_values(array_filter($tasks, static fn(array $task): bool => empty($task['is_done'])));
            if ($pendingTasks !== [] && !$force) {
                $ids = array_map(static fn(array $task): string => (string)$task['public_id'], $pendingTasks);
                throw new SpecException(
                    'SPEC_TASKS_INCOMPLETE',
                    'Some implementation tasks are still open.',
                    422,
                    ['tasks' => $ids]
                );
            }

            $targets = $this->loadTargetsPayload((int)$change['id'], $org, true);
            $deltaCount = 0;
            foreach ($targets as $target) {
                $deltaCount += count($target['deltas']);
            }
            if ($deltaCount === 0) {
                throw new SpecException('SPEC_NO_DELTAS', 'Change has no specification deltas to archive.', 422, [
                    'deltas' => ['Add at least one ADDED, MODIFIED or REMOVED requirement before archiving.'],
                ]);
            }

            $conflicts = [];
            $plans = [];
            foreach ($targets as $target) {
                $deltas = $target['deltas'];
                if ($deltas === []) {
                    continue;
                }
                $specId = $target['spec_public_id'] !== null ? (int)($this->idByPublicId('specifications', (string)$target['spec_public_id'], $org) ?? 0) : 0;
                $targetId = (int)($this->idByPublicId('spec_change_targets', (string)$target['public_id'], $org) ?? 0);
                if ($targetId <= 0) {
                    throw $this->conflictError('Target record disappeared during archive.', ['target' => [(string)$target['target_slug']]]);
                }
                $targetSlug = (string)$target['target_slug'];
                if ($specId <= 0) {
                    $existingSpecId = $this->specIdBySlug($targetSlug, $org);
                    if ($existingSpecId !== null) {
                        $specId = $existingSpecId;
                    }
                }
                $existing = $specId > 0;
                $requirementsByKey = [];
                if ($existing) {
                    $reqStmt = $this->pdo->prepare('SELECT id, public_id, requirement_key, title, strength, statement_markdown, scenarios_json, position, revision FROM spec_requirements WHERE spec_id = :spec_id AND organization_id = :organization_id');
                    $reqStmt->execute(['spec_id' => $specId, 'organization_id' => $org]);
                    foreach ($reqStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $reqRow) {
                        $requirementsByKey[(string)$reqRow['requirement_key']] = $reqRow;
                    }
                }
                $ops = [];
                foreach ($deltas as $delta) {
                    $op = (string)$delta['op'];
                    $key = (string)$delta['requirement_key'];
                    if (!in_array($op, self::OPS, true)) {
                        $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'invalid_operation'];
                        continue;
                    }
                    if ($op === 'ADDED') {
                        if ($existing && isset($requirementsByKey[$key])) {
                            $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'requirement_exists'];
                            continue;
                        }
                        if (trim((string)($delta['title'] ?? '')) === '' || trim((string)($delta['statement_markdown'] ?? '')) === '') {
                            $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'invalid_delta'];
                            continue;
                        }
                        $ops[] = ['type' => 'ADDED', 'delta' => $delta];
                    } elseif ($op === 'MODIFIED') {
                        if (!$existing || !isset($requirementsByKey[$key])) {
                            $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'requirement_missing'];
                            continue;
                        }
                        $base = $requirementsByKey[$key];
                        if (($delta['base_requirement_id'] ?? null) !== null && (int)$delta['base_requirement_id'] !== (int)$base['id']) {
                            $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'requirement_changed'];
                            continue;
                        }
                        if (($delta['base_requirement_revision'] ?? null) !== null && (int)$delta['base_requirement_revision'] !== (int)$base['revision']) {
                            $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'requirement_changed'];
                            continue;
                        }
                        if (trim((string)($delta['title'] ?? '')) === '' || trim((string)($delta['statement_markdown'] ?? '')) === '') {
                            $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'invalid_delta'];
                            continue;
                        }
                        $ops[] = ['type' => 'MODIFIED', 'delta' => $delta];
                    } else {
                        if (!$existing || !isset($requirementsByKey[$key])) {
                            $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'requirement_missing'];
                            continue;
                        }
                        $base = $requirementsByKey[$key];
                        if (($delta['base_requirement_id'] ?? null) !== null && (int)$delta['base_requirement_id'] !== (int)$base['id']) {
                            $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'requirement_changed'];
                            continue;
                        }
                        if (($delta['base_requirement_revision'] ?? null) !== null && (int)$delta['base_requirement_revision'] !== (int)$base['revision']) {
                            $conflicts[] = ['target_slug' => $targetSlug, 'requirement_key' => $key, 'reason' => 'requirement_changed'];
                            continue;
                        }
                        $ops[] = ['type' => 'REMOVED', 'delta' => $delta];
                    }
                }
                $plans[] = [
                    'target_id' => $targetId,
                    'target_slug' => $targetSlug,
                    'spec_id' => $specId,
                    'existing' => $existing,
                    'title' => (string)($target['title'] ?? $targetSlug),
                    'purpose_markdown' => $target['purpose_markdown'] ?? null,
                    'requirements' => $requirementsByKey,
                    'ops' => $ops,
                ];
            }
            if ($conflicts !== []) {
                $reasons = array_values(array_unique(array_map(static fn(array $c): string => (string)$c['reason'], $conflicts)));
                throw new SpecException(
                    'SPEC_CONFLICT',
                    'Specification conflict detected before archive: ' . implode(', ', $reasons) . '.',
                    409,
                    ['conflicts' => $conflicts]
                );
            }

            $now = $this->now();
            $applied = [];
            $targetsForMarkdown = [];
            foreach ($plans as $plan) {
                $specId = $plan['spec_id'];
                $createdSpec = false;
                if (!$plan['existing']) {
                    $specPublicId = Ulid::generate('sps');
                    $insertSpec = $this->pdo->prepare(
                        'INSERT INTO specifications (public_id, organization_id, project_id, slug, title, purpose_markdown, status, revision, requirement_count, created_by_user_id, updated_by_user_id, created_at, updated_at, row_version)
                         VALUES (:public_id, :organization_id, :project_id, :slug, :title, :purpose_markdown, :status, 0, 0, :created_by_user_id, :updated_by_user_id, :created_at, :updated_at, 1)'
                    );
                    try {
                        $insertSpec->execute([
                            'public_id' => $specPublicId,
                            'organization_id' => $org,
                            'project_id' => $change['project_id'] !== null ? (int)$change['project_id'] : null,
                            'slug' => $plan['target_slug'],
                            'title' => $plan['title'] !== '' ? $plan['title'] : $plan['target_slug'],
                            'purpose_markdown' => $plan['purpose_markdown'],
                            'status' => 'active',
                            'created_by_user_id' => $actorId > 0 ? $actorId : null,
                            'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    } catch (\PDOException $e) {
                        if ($this->isUniqueViolation($e)) {
                            throw new SpecException('SPEC_CONFLICT', 'Specification slug "' . $plan['target_slug'] . '" was created during archive.', 409, [
                                'conflicts' => [['target_slug' => $plan['target_slug'], 'requirement_key' => '', 'reason' => 'spec_slug_conflict']],
                            ]);
                        }
                        throw $e;
                    }
                    $specId = (int)$this->pdo->lastInsertId();
                    $createdSpec = true;
                    $plan['existing'] = true;
                } else {
                    $specPublicId = '';
                }
                $specRow = $this->findSpecRowById($specId);
                if (!$specRow) {
                    throw $this->conflictError('Target specification no longer exists.', ['spec' => [$plan['target_slug']]]);
                }
                $specPublicId = (string)$specRow['public_id'];
                $specTitle = (string)$specRow['title'];
                $initialRevision = $createdSpec ? 1 : (int)$specRow['revision'];
                $requirementsByKey = $plan['requirements'];
                $maxPos = 0;
                foreach ($requirementsByKey as $req) {
                    $maxPos = max($maxPos, (int)$req['position']);
                }
                $nextPosition = $maxPos + 1;
                $counts = ['added' => 0, 'modified' => 0, 'removed' => 0];
                $deltaMarkdownRows = [];
                foreach ($plan['ops'] as $opPlan) {
                    $delta = $opPlan['delta'];
                    $type = $opPlan['type'];
                    $key = (string)$delta['requirement_key'];
                    $scenarios = is_array($delta['scenarios'] ?? null) ? array_values($delta['scenarios']) : [];
                    $scenariosJson = $this->encodeJson($scenarios);
                    $deltaMarkdownRows[] = [
                        'op' => $type,
                        'requirement_key' => $key,
                        'title' => (string)$delta['title'],
                        'strength' => (string)($delta['strength'] ?? 'must'),
                        'statement_markdown' => $this->nullableString($delta['statement_markdown'] ?? null),
                        'scenarios' => $scenarios,
                    ];
                    if ($type === 'ADDED') {
                        $insertReq = $this->pdo->prepare(
                            'INSERT INTO spec_requirements (public_id, organization_id, spec_id, requirement_key, title, strength, statement_markdown, scenarios_json, position, revision, source_change_id, created_by_user_id, updated_by_user_id, created_at, updated_at)
                             VALUES (:public_id, :organization_id, :spec_id, :requirement_key, :title, :strength, :statement_markdown, :scenarios_json, :position, 1, :source_change_id, :created_by_user_id, :updated_by_user_id, :created_at, :updated_at)'
                        );
                        try {
                            $insertReq->execute([
                                'public_id' => Ulid::generate('spr'),
                                'organization_id' => $org,
                                'spec_id' => $specId,
                                'requirement_key' => $key,
                                'title' => (string)$delta['title'],
                                'strength' => (string)($delta['strength'] ?? 'must'),
                                'statement_markdown' => (string)$delta['statement_markdown'],
                                'scenarios_json' => $scenariosJson,
                                'position' => $nextPosition++,
                                'source_change_id' => (int)$change['id'],
                                'created_by_user_id' => $actorId > 0 ? $actorId : null,
                                'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        } catch (\PDOException $e) {
                            if ($this->isUniqueViolation($e)) {
                                throw new SpecException('SPEC_CONFLICT', 'Requirement "' . $key . '" was added during archive.', 409, [
                                    'conflicts' => [['target_slug' => $plan['target_slug'], 'requirement_key' => $key, 'reason' => 'requirement_exists']],
                                ]);
                            }
                            throw $e;
                        }
                        $newId = (int)$this->pdo->lastInsertId();
                        $requirementsByKey[$key] = [
                            'id' => $newId,
                            'requirement_key' => $key,
                            'position' => $nextPosition - 1,
                            'revision' => 1,
                        ];
                        $counts['added']++;
                    } elseif ($type === 'MODIFIED') {
                        $base = $requirementsByKey[$key];
                        $updateReq = $this->pdo->prepare(
                            'UPDATE spec_requirements
                             SET title = :title, strength = :strength, statement_markdown = :statement_markdown,
                                 scenarios_json = :scenarios_json, revision = revision + 1,
                                 source_change_id = :source_change_id, updated_by_user_id = :updated_by_user_id, updated_at = :updated_at
                             WHERE id = :id AND revision = :base_revision AND organization_id = :organization_id'
                        );
                        $updateReq->execute([
                            'title' => (string)$delta['title'],
                            'strength' => (string)($delta['strength'] ?? 'must'),
                            'statement_markdown' => (string)$delta['statement_markdown'],
                            'scenarios_json' => $scenariosJson,
                            'source_change_id' => (int)$change['id'],
                            'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                            'updated_at' => $now,
                            'id' => (int)$base['id'],
                            'base_revision' => (int)$base['revision'],
                            'organization_id' => $org,
                        ]);
                        if ($updateReq->rowCount() !== 1) {
                            throw new SpecException('SPEC_CONFLICT', 'Requirement "' . $key . '" changed during archive.', 409, [
                                'conflicts' => [['target_slug' => $plan['target_slug'], 'requirement_key' => $key, 'reason' => 'requirement_changed']],
                            ]);
                        }
                        $requirementsByKey[$key]['revision'] = (int)$base['revision'] + 1;
                        $counts['modified']++;
                    } else {
                        $base = $requirementsByKey[$key];
                        $deleteReq = $this->pdo->prepare('DELETE FROM spec_requirements WHERE id = :id AND revision = :base_revision AND organization_id = :organization_id');
                        $deleteReq->execute([
                            'id' => (int)$base['id'],
                            'base_revision' => (int)$base['revision'],
                            'organization_id' => $org,
                        ]);
                        if ($deleteReq->rowCount() !== 1) {
                            throw new SpecException('SPEC_CONFLICT', 'Requirement "' . $key . '" changed during archive.', 409, [
                                'conflicts' => [['target_slug' => $plan['target_slug'], 'requirement_key' => $key, 'reason' => 'requirement_changed']],
                            ]);
                        }
                        unset($requirementsByKey[$key]);
                        $counts['removed']++;
                    }
                }
                $newRevision = $createdSpec ? 1 : $initialRevision + 1;
                $updateSpec = $this->pdo->prepare(
                    'UPDATE specifications
                     SET revision = :revision, requirement_count = :requirement_count,
                         updated_by_user_id = :updated_by_user_id, updated_at = :updated_at, row_version = row_version + 1
                     WHERE id = :id AND organization_id = :organization_id'
                );
                $updateSpec->execute([
                    'revision' => $newRevision,
                    'requirement_count' => count($requirementsByKey),
                    'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                    'updated_at' => $now,
                    'id' => $specId,
                    'organization_id' => $org,
                ]);
                if (!$createdSpec) {
                    $linkTarget = $this->pdo->prepare('UPDATE spec_change_targets SET spec_id = :spec_id, updated_at = :updated_at WHERE id = :id AND organization_id = :organization_id');
                    $linkTarget->execute([
                        'spec_id' => $specId,
                        'updated_at' => $now,
                        'id' => $plan['target_id'],
                        'organization_id' => $org,
                    ]);
                } else {
                    $linkTarget = $this->pdo->prepare('UPDATE spec_change_targets SET spec_id = :spec_id, updated_at = :updated_at WHERE id = :id AND organization_id = :organization_id');
                    $linkTarget->execute([
                        'spec_id' => $specId,
                        'updated_at' => $now,
                        'id' => $plan['target_id'],
                        'organization_id' => $org,
                    ]);
                }
                $applied[] = [
                    'target_slug' => $plan['target_slug'],
                    'spec_public_id' => $specPublicId,
                    'spec_slug' => (string)$specRow['slug'],
                    'spec_title' => $specTitle,
                    'created' => $createdSpec,
                    'revision' => $newRevision,
                    'requirement_count' => count($requirementsByKey),
                    'added' => $counts['added'],
                    'modified' => $counts['modified'],
                    'removed' => $counts['removed'],
                ];
                $targetsForMarkdown[] = [
                    'target_slug' => $plan['target_slug'],
                    'spec_id' => $specPublicId,
                    'title' => $plan['title'],
                    'deltas' => $deltaMarkdownRows,
                ];
                $this->appendEvent(null, $specId, $actorId, 'spec_updated_from_change', [
                    'change_public_id' => (string)$change['public_id'],
                    'target_slug' => $plan['target_slug'],
                    'revision' => $newRevision,
                ], $org);
            }

            $archiveMarkdown = $this->md()->renderChange(
                array_merge($this->formatChangeRow($change, true), [
                    'status' => 'archived',
                    'revision' => (int)$change['row_version'] + 1,
                    'labels' => $this->decodeLabels($change['labels_json'] ?? null),
                ]),
                $targetsForMarkdown,
                $tasks
            );
            $archiveJson = [
                'archived_at' => $now,
                'archived_by_user_id' => $actorId > 0 ? $actorId : null,
                'applied' => $applied,
                'force' => $pendingTasks !== [] && $force,
                'pending_task_public_ids' => array_map(static fn(array $task): string => (string)$task['public_id'], $pendingTasks),
            ];
            $finalize = $this->pdo->prepare(
                'UPDATE spec_changes
                 SET status = :archived_status, archived_at = :archived_at, archived_by_user_id = :archived_by_user_id,
                     archive_json = :archive_json, archive_markdown = :archive_markdown,
                     updated_by_user_id = :updated_by_user_id, updated_at = :updated_at, row_version = row_version + 1
                 WHERE id = :id AND organization_id = :organization_id AND status <> :archived_guard AND row_version = :expected_row_version'
            );
            $finalize->execute([
                'archived_status' => 'archived',
                'archived_at' => $now,
                'archived_by_user_id' => $actorId > 0 ? $actorId : null,
                'archive_json' => $this->encodeJson($archiveJson),
                'archive_markdown' => $archiveMarkdown,
                'updated_by_user_id' => $actorId > 0 ? $actorId : null,
                'updated_at' => $now,
                'id' => (int)$change['id'],
                'organization_id' => $org,
                'archived_guard' => 'archived',
                'expected_row_version' => $expectedRowVersion,
            ]);
            if ($finalize->rowCount() !== 1) {
                throw new SpecException('SPEC_VERSION_CONFLICT', 'This change was modified while archiving. Reload and try again.', 409, [], (int)($change['row_version'] ?? 0));
            }
            $this->appendEvent((int)$change['id'], null, $actorId, 'change_archived', [
                'applied' => $applied,
                'force' => $pendingTasks !== [] && $force,
            ], $org);
            $fresh = $this->findChangeRow($publicId, $org);
            if (!$fresh) {
                throw $this->notFound('SPEC_CHANGE_NOT_FOUND', 'Change not found.');
            }
            return [
                'archived' => true,
                'change' => $this->loadChangeDetail($fresh, $org),
                'applied' => $applied,
                'markdown' => $archiveMarkdown,
            ];
        });
    }

    private function idByPublicId(string $table, string $publicId, ?int $org): ?int
    {
        $allowed = ['specifications', 'spec_changes', 'spec_change_targets'];
        if (!in_array($table, $allowed, true)) {
            return null;
        }
        $sql = 'SELECT id FROM ' . $table . ' WHERE public_id = :public_id';
        $params = ['public_id' => $publicId];
        if ($org !== null) {
            $sql .= ' AND organization_id = :organization_id';
            $params['organization_id'] = $org;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int)$id : null;
    }

    private function specIdBySlug(string $slug, int $org): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM specifications WHERE organization_id = :organization_id AND slug = :slug LIMIT 1');
        $stmt->execute(['organization_id' => $org, 'slug' => $slug]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int)$id : null;
    }
}

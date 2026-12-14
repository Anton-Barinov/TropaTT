<?php
declare(strict_types=1);

namespace Web\System\Core;

/**
 * Resolves short task addresses (?task=TASK-155) to canonical task public ids.
 *
 * Task keys are globally unique (uq_tasks_task_key), so a key identifies one
 * task without an organization hint. The lookup still verifies that the
 * session actor may see the task's organization; final project/task level
 * access control stays in the API, which authorizes every data read.
 */
final class TaskLinkResolver
{
    /** Same key shape TaskService::getByTaskKey accepts. */
    private const KEY_PATTERN = '/^[A-Z][A-Z0-9]{1,9}-[1-9][0-9]*$/';
    private const PUBLIC_ID_PATTERN = '/^tsk_[A-Z0-9]{1,40}$/i';

    /**
     * Normalize user input to a safe lookup column and value.
     *
     * @return array{column: 'task_key'|'public_id', value: string}|null
     */
    public static function normalize(string $lookup): ?array
    {
        $lookup = trim($lookup);
        if ($lookup === '' || strlen($lookup) > 64) {
            return null;
        }

        $key = strtoupper($lookup);
        if (preg_match(self::KEY_PATTERN, $key) === 1) {
            return ['column' => 'task_key', 'value' => $key];
        }
        if (preg_match(self::PUBLIC_ID_PATTERN, $lookup) === 1) {
            return ['column' => 'public_id', 'value' => 'tsk_' . strtoupper(substr($lookup, 4))];
        }

        return null;
    }

    /**
     * Resolve a key or public id for an authenticated session.
     *
     * External (client portal) actors are allowed to resolve: they may only
     * reach tasks the API exposes to them, and the canonical URL itself
     * carries no task data.
     */
    public static function resolvePublicId(\PDO $pdo, string $sessionToken, string $lookup): ?string
    {
        $row = self::find($pdo, $sessionToken, $lookup, true);

        return $row !== null ? (string)($row['public_id'] ?? '') : null;
    }

    /**
     * Task metadata for the pre-rendered document title.
     *
     * Fail closed: external actors get no server-side preview so a client user
     * can never read a task title outside the API-authorized payload.
     *
     * @return array{public_id: string, task_key: string, task_key_prefix: string, task_sequence_number: int, title: string}|null
     */
    public static function titlePreview(\PDO $pdo, string $sessionToken, string $lookup): ?array
    {
        $row = self::find($pdo, $sessionToken, $lookup, false);
        if ($row === null) {
            return null;
        }

        return [
            'public_id' => (string)($row['public_id'] ?? ''),
            'task_key' => (string)($row['task_key'] ?? ''),
            'task_key_prefix' => (string)($row['task_key_prefix'] ?? ''),
            'task_sequence_number' => (int)($row['task_sequence_number'] ?? 0),
            'title' => (string)($row['title'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function find(\PDO $pdo, string $sessionToken, string $lookup, bool $allowExternal): ?array
    {
        $normalized = self::normalize($lookup);
        $sessionToken = trim($sessionToken);
        if ($normalized === null || $sessionToken === '' || strlen($sessionToken) > 4096) {
            return null;
        }

        $column = $normalized['column'] === 'task_key' ? 't.task_key' : 't.public_id';
        // Pre-organization installs have no tasks.organization_id: keep the
        // legacy unscoped behavior there instead of turning every short link
        // into a 404.
        $scopeClause = '';
        if (self::hasOrganizationColumn($pdo)) {
            $externalClause = $allowExternal ? ' OR u.is_external = 1' : '';
            $scopeClause = ' AND (u.is_root = 1' . $externalClause
                . ' OR t.organization_id IS NULL'
                . ' OR EXISTS (SELECT 1 FROM organization_memberships om'
                . ' WHERE om.user_id = u.id AND om.organization_id = t.organization_id))';
        }
        $sql = 'SELECT t.public_id, t.task_key, t.task_key_prefix, t.task_sequence_number, t.title'
            . ' FROM user_sessions us'
            . ' INNER JOIN users u ON u.id = us.user_id'
            . ' INNER JOIN tasks t ON ' . $column . ' = :lookup'
            . ' WHERE us.token_hash = :token_hash'
            . ' AND us.revoked_at IS NULL'
            . ' AND us.expires_at > :now'
            . ' AND u.is_active = 1'
            . ' AND u.deleted_at IS NULL'
            . ' AND t.deleted_at IS NULL'
            . $scopeClause
            . ' LIMIT 1';

        try {
            $stmt = $pdo->prepare($sql);
            if ($stmt === false) {
                return null;
            }
            $stmt->execute([
                'lookup' => $normalized['value'],
                'token_hash' => hash('sha256', $sessionToken),
                'now' => gmdate('Y-m-d H:i:s'),
            ]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return null;
        }

        return is_array($row) ? $row : null;
    }

    private static function hasOrganizationColumn(\PDO $pdo): bool
    {
        static $columns = [];
        $key = spl_object_id($pdo);
        if (array_key_exists($key, $columns)) {
            return $columns[$key];
        }

        try {
            if ((string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $stmt = $pdo->query('PRAGMA table_info(tasks)');
                foreach ($stmt !== false ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [] as $row) {
                    if ((string)($row['name'] ?? '') === 'organization_id') {
                        return $columns[$key] = true;
                    }
                }

                return $columns[$key] = false;
            }

            $stmt = $pdo->prepare(
                'SELECT 1 FROM information_schema.columns'
                . ' WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column LIMIT 1'
            );
            if ($stmt === false) {
                return $columns[$key] = false;
            }
            $stmt->execute(['table' => 'tasks', 'column' => 'organization_id']);

            return $columns[$key] = $stmt->fetchColumn() !== false;
        } catch (\Throwable) {
            return $columns[$key] = false;
        }
    }
}

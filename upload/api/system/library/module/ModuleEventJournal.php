<?php
declare(strict_types=1);

namespace Api\System\Library\Module;

use PDO;
use Throwable;

/**
 * Writes domain facts for every active module that can consume them.
 *
 * The write happens with the same PDO connection and (when the caller owns
 * one) inside the mutation transaction. A failure when the table or the
 * module registry is unavailable is non-fatal: the core mutation must never
 * depend on a third-party module's schema. When the row can be written it is
 * guaranteed to survive a process crash after commit.
 */
final class ModuleEventJournal
{
    /** @var array<int,string>|null */
    private static ?array $activeModules = null;

    /** @return array<int,string> */
    public static function activeModules(PDO $pdo): array
    {
        if (self::$activeModules !== null) {
            return self::$activeModules;
        }
        try {
            $rows = $pdo->query("SELECT module_name FROM module_registry WHERE is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
            $modules = [];
            foreach ($rows as $name) {
                $name = trim((string)$name);
                if ($name !== '' && preg_match('/^[a-z0-9][a-z0-9._-]{0,189}$/', $name) === 1) {
                    $modules[] = $name;
                }
            }
            self::$activeModules = $modules;
        } catch (Throwable) {
            self::$activeModules = [];
        }

        return self::$activeModules;
    }

    public static function resetCache(): void
    {
        self::$activeModules = null;
    }

    /**
     * @param array{
     *   old_assignee_id?:int|null,
     *   new_assignee_id?:int|null,
     *   assignment_version?:int,
     *   actor_id?:int|null,
     *   author_id?:int|null,
     *   comment_public_id?:string|null,
     *   changed_fields?:array<int,string>,
     *   origin?:string,
     *   occurred_at?:string
     * } $data
     */
    public static function record(
        ?PDO $pdo,
        string $entityType,
        string $entityPublicId,
        int $organizationId,
        string $kind,
        string $actionKey,
        array $data = []
    ): void {
        if ($pdo === null || $organizationId <= 0) {
            return;
        }
        $entityType = strtolower(trim($entityType));
        $kind = strtolower(trim($kind));
        if (!in_array($entityType, ['task', 'project'], true)
            || !in_array($kind, ['create', 'update', 'comment', 'archive'], true)) {
            return;
        }
        $entityPublicId = trim($entityPublicId);
        $actionKey = trim($actionKey);
        if ($entityPublicId === '' || $actionKey === '' || strlen($actionKey) > 64) {
            return;
        }
        $modules = self::activeModules($pdo);
        if ($modules === []) {
            return;
        }

        try {
            $changed = array_values(array_unique(array_filter(array_map(
                static fn(mixed $field): string => substr(trim((string)$field), 0, 32),
                (array)($data['changed_fields'] ?? [])
            ))));
            $now = gmdate('Y-m-d H:i:s');
            $operationId = bin2hex(random_bytes(16));
            $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $verb = $driver === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
            $sql = "{$verb} INTO module_event_journal
                (module_name, organization_id, operation_id, entity_type, entity_public_id, kind, action_key,
                 old_assignee_id, new_assignee_id, assignment_version, actor_id, author_id, comment_public_id,
                 changed_fields, origin, occurred_at, state, created_at)
                VALUES (:module_name, :organization_id, :operation_id, :entity_type, :entity_public_id, :kind, :action_key,
                 :old_assignee_id, :new_assignee_id, :assignment_version, :actor_id, :author_id, :comment_public_id,
                 :changed_fields, :origin, :occurred_at, 'pending', :created_at)";
            $stmt = $pdo->prepare($sql);
            foreach ($modules as $module) {
                $stmt->execute([
                    'module_name' => $module,
                    'organization_id' => $organizationId,
                    'operation_id' => $operationId,
                    'entity_type' => $entityType,
                    'entity_public_id' => $entityPublicId,
                    'kind' => $kind,
                    'action_key' => $actionKey,
                    'old_assignee_id' => isset($data['old_assignee_id']) ? (int)$data['old_assignee_id'] : null,
                    'new_assignee_id' => isset($data['new_assignee_id']) ? (int)$data['new_assignee_id'] : null,
                    'assignment_version' => max(0, (int)($data['assignment_version'] ?? 0)),
                    'actor_id' => isset($data['actor_id']) ? (int)$data['actor_id'] : null,
                    'author_id' => isset($data['author_id']) ? (int)$data['author_id'] : null,
                    'comment_public_id' => isset($data['comment_public_id']) && $data['comment_public_id'] !== ''
                        ? (string)$data['comment_public_id']
                        : null,
                    'changed_fields' => $changed === [] ? null : json_encode($changed, JSON_UNESCAPED_UNICODE),
                    'origin' => substr(trim((string)($data['origin'] ?? 'web')), 0, 32),
                    'occurred_at' => (string)($data['occurred_at'] ?? $now),
                    'created_at' => $now,
                ]);
            }
        } catch (Throwable) {
            // Missing table (older core), read-only replica or a module
            // registry outage must not roll back the CRM mutation.
        }
    }
}

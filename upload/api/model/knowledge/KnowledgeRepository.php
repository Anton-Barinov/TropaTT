<?php
declare(strict_types=1);

namespace Api\Model\Knowledge;

use Api\System\Library\Support\AppLog;
use PDO;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Support\LikeEscaper;

final class KnowledgeRepository
{
    private const PAGE_TYPES = [
        'article',
        'instruction',
        'regulation',
        'faq',
        'checklist',
        'runbook',
        'meeting_note',
        'decision',
        'client_note',
        'project_note',
        'onboarding',
    ];

    private const ACCESS_RANK = [
        'view' => 10,
        'comment' => 20,
        'edit' => 30,
        'manage' => 40,
        'owner' => 50,
    ];

    /** null = not probed yet; guards installs that have not run the trash migration. */
    private ?bool $spaceTrashSupported = null;

    /** null = not probed yet; guards installs that predate the hierarchy migration. */
    private ?bool $spaceParentSupported = null;

    public function __construct(
        private readonly PDO $pdo,
        private readonly ?\Api\System\Library\Module\DomainEventPublisher $events = null
    ) {
    }

    /**
     * Emit a canonical domain event for a page mutation that has already
     * committed.
     *
     * The publisher lives in the repository layer because page mutations are
     * reached from the web UI, REST and MCP through this single class, so all
     * three entry points produce exactly one event per successful mutation.
     * Delivery failures are swallowed: a broken subscriber must never fail the
     * write that produced the event.
     *
     * @param array<string, mixed>|null $page Row as returned by pageRaw()/page().
     * @param array<string, mixed>|null $actor Authenticated actor when the caller has one.
     * @param array<string, mixed> $extra
     */
    private function publishPageEvent(string $event, ?array $page, ?int $actorId = null, ?array $actor = null, array $extra = []): void
    {
        if ($this->events === null || !is_array($page) || $page === []) {
            return;
        }

        $organizationId = (int)($page['organization_id'] ?? 0) > 0 ? (int)$page['organization_id'] : null;
        $actorContext = (is_array($actor) && $actor !== []) ? $actor : [
            'public_id' => $this->userPublicId($actorId),
            'organization_id' => $organizationId,
        ];

        $payload = [
            'page_public_id' => (string)($page['public_id'] ?? ''),
            'space_public_id' => $page['space_public_id'] ?? null,
            'title' => (string)($page['title'] ?? ''),
            'slug' => $page['slug'] ?? null,
            'page_type' => $page['page_type'] ?? null,
            'status' => $page['status'] ?? null,
            'owner_user_id' => isset($page['owner_user_id']) ? (int)$page['owner_user_id'] : null,
            'last_editor_user_id' => isset($page['last_editor_user_id']) ? (int)$page['last_editor_user_id'] : null,
            'published_at' => $page['published_at'] ?? null,
            'updated_at' => $page['updated_at'] ?? null,
        ] + $extra;

        try {
            $this->events->publish($event, $payload, $actorContext, $organizationId);
        } catch (\Throwable) {
            // Observability only — never break the mutation that just landed.
        }
    }

    /** Minimal user lookup for the envelope when only a numeric id is known. */
    private function userPublicId(?int $userId): ?string
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT public_id FROM users WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $userId]);
            $value = $stmt->fetchColumn();
            return $value === false || $value === null ? null : (string)$value;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * True when knowledge_spaces has the recycle-bin column. Installations that
     * have not applied KnowledgeSpacesTrashMigration yet keep working (nothing is
     * filtered) instead of throwing on every listing.
     */
    private function spaceTrashSupported(): bool
    {
        if ($this->spaceTrashSupported !== null) {
            return $this->spaceTrashSupported;
        }
        try {
            $this->pdo->query('SELECT deleted_at FROM knowledge_spaces LIMIT 1');
            $this->spaceTrashSupported = true;
        } catch (\Throwable $e) {
            $this->spaceTrashSupported = false;
        }
        return $this->spaceTrashSupported;
    }

    /**
     * True when knowledge_spaces has the hierarchy column. Older schema revisions
     * (before sections could nest) keep working without parent-aware queries.
     */
    private function spaceParentSupported(): bool
    {
        if ($this->spaceParentSupported !== null) {
            return $this->spaceParentSupported;
        }
        try {
            $this->pdo->query('SELECT parent_id FROM knowledge_spaces LIMIT 1');
            $this->spaceParentSupported = true;
        } catch (\Throwable $e) {
            $this->spaceParentSupported = false;
        }
        return $this->spaceParentSupported;
    }

    public function overview(array $filters = [], ?array $actor = null): array
    {
        $actorId = $this->actorUserId($actor);
        $draftFilters = ['status' => 'draft', 'limit' => 8, 'sort' => 'updated_at', 'order' => 'DESC'];
        if ($actorId > 0) {
            // "My drafts" on the dashboard must contain the actor's own drafts;
            // editors can still browse every accessible draft in the KB list.
            $draftFilters['owner_user_id'] = $actorId;
        }
        return [
            'spaces' => $this->spaces(['include_archived' => !empty($filters['include_archived'])], $actor),
            'recent' => $this->pages(['limit' => 8, 'sort' => 'updated_at', 'order' => 'DESC'], $actor),
            'popular' => $this->popular(8, $actor),
            'drafts' => $this->pages($draftFilters, $actor),
            'review_queue' => $this->pages(['status' => 'review', 'limit' => 8, 'sort' => 'updated_at', 'order' => 'DESC'], $actor),
            'outdated' => $this->outdated(8, $actor),
            'totals' => $this->totals($actor),
        ];
    }

    public function spaces(array $filters = [], ?array $actor = null): array
    {
        $includeArchived = !empty($filters['include_archived']);
        $where = $includeArchived ? ['1=1'] : ['s.is_archived = 0'];
        $params = [];
        [$aclSql, $aclParams] = $this->spaceAccessSql('s', $actor, (string)($filters['min_access'] ?? 'view'));
        $where[] = $aclSql;
        $params += $aclParams;
        $stmt = $this->pdo->prepare(
            'SELECT s.*, '
            . '(SELECT COUNT(*) FROM knowledge_pages p WHERE p.space_id = s.id AND p.deleted_at IS NULL) AS pages_count '
            . 'FROM knowledge_spaces s WHERE ' . implode(' AND ', $where)
            . ' ORDER BY s.sort_order ASC, s.title ASC'
        );
        $stmt->execute($params);
        $spaces = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $idToPublic = [];
        $missingParentIds = [];
        foreach ($spaces as $s) {
            $idToPublic[(int)$s['id']] = (string)$s['public_id'];
        }
        foreach ($spaces as &$space) {
            $space['pages_count'] = (int)($space['pages_count'] ?? 0);
            $space['is_archived'] = (int)($space['is_archived'] ?? 0);
            $space['parent_id'] = isset($space['parent_id']) && $space['parent_id'] !== null ? (int)$space['parent_id'] : null;
            $pid = $space['parent_id'];
            if ($pid !== null) {
                if (isset($idToPublic[$pid])) {
                    $space['parent_public_id'] = $idToPublic[$pid];
                } else {
                    $missingParentIds[$pid] = true;
                    $space['parent_public_id'] = null;
                }
            } else {
                $space['parent_public_id'] = null;
            }
        }
        unset($space);
        if (!empty($missingParentIds)) {
            $missingStmt = $this->pdo->prepare('SELECT id, public_id FROM knowledge_spaces WHERE id IN (' . implode(',', array_map('intval', array_keys($missingParentIds))) . ')');
            $missingStmt->execute();
            $resolvedMissing = $missingStmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
            foreach ($spaces as &$space) {
                $pid = $space['parent_id'];
                if ($pid !== null && isset($resolvedMissing[$pid])) {
                    $space['parent_public_id'] = (string)$resolvedMissing[$pid];
                }
            }
            unset($space);
        }

        return $spaces;
    }

    public function spacesTree(array $filters = [], ?array $actor = null): array
    {
        $flat = $this->spaces($filters, $actor);
        $byId = [];
        foreach ($flat as $s) {
            $s['children'] = [];
            $byId[(int)$s['id']] = $s;
        }
        $roots = [];
        foreach ($byId as $id => &$space) {
            $pid = $space['parent_id'];
            if ($pid !== null && isset($byId[$pid])) {
                $byId[$pid]['children'][] = &$space;
            } else {
                $roots[] = &$space;
            }
        }
        unset($space);
        return $roots;
    }

    public function createSpace(array $payload, ?int $actorId, ?array $actor = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $publicId = $this->publicId('kbs');
        $title = trim((string)($payload['title'] ?? ''));
        $slug = $this->uniqueSlug('knowledge_spaces', $this->slug((string)($payload['slug'] ?? $title), 'space'), null);
        $parentId = null;
        if (!empty($payload['parent_public_id'])) {
            // Resolve the parent with the actor's own access: a null-actor lookup
            // hides every non-public space, so naming a private parent silently
            // created the child at the root instead of under it.
            $parent = $this->resolveSpace((string)$payload['parent_public_id'], $actor, 'view');
            $parentId = $parent ? (int)$parent['id'] : null;
        } elseif (!empty($payload['parent_id'])) {
            $parentId = (int)$payload['parent_id'];
        }
        $hasParentCol = $this->columnExists('knowledge_spaces', 'parent_id');
        $organizationId = (int)($actor['organization_id'] ?? 0);
        $scopeColumn = $organizationId > 0 && $this->columnExists('knowledge_spaces', 'organization_id');
        if ($hasParentCol && $scopeColumn) {
            $stmt = $this->pdo->prepare('INSERT INTO knowledge_spaces (public_id, organization_id, title, slug, description, icon, color, owner_user_id, visibility, default_access_level, parent_id, sort_order, created_at, updated_at) VALUES (:public_id, :organization_id, :title, :slug, :description, :icon, :color, :owner_user_id, :visibility, :default_access_level, :parent_id, :sort_order, :created_at, :updated_at)');
            $params = [
                'public_id' => $publicId,
                'organization_id' => $organizationId,
                'title' => $title,
                'slug' => $slug,
                'description' => $this->nullableText($payload['description'] ?? null),
                'icon' => $this->nullableShort($payload['icon'] ?? 'book-open', 64),
                'color' => $this->nullableShort($payload['color'] ?? '#0f8f72', 32),
                'owner_user_id' => $actorId,
                'visibility' => $this->choice((string)($payload['visibility'] ?? 'private'), ['public', 'restricted', 'private'], 'private'),
                'default_access_level' => $this->choice((string)($payload['default_access_level'] ?? 'view'), ['view', 'comment', 'edit'], 'view'),
                'parent_id' => $parentId,
                'sort_order' => (int)($payload['sort_order'] ?? 100),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        } elseif ($scopeColumn) {
            $stmt = $this->pdo->prepare('INSERT INTO knowledge_spaces (public_id, organization_id, title, slug, description, icon, color, owner_user_id, visibility, default_access_level, sort_order, created_at, updated_at) VALUES (:public_id, :organization_id, :title, :slug, :description, :icon, :color, :owner_user_id, :visibility, :default_access_level, :sort_order, :created_at, :updated_at)');
            $params = [
                'public_id' => $publicId,
                'organization_id' => $organizationId,
                'title' => $title,
                'slug' => $slug,
                'description' => $this->nullableText($payload['description'] ?? null),
                'icon' => $this->nullableShort($payload['icon'] ?? 'book-open', 64),
                'color' => $this->nullableShort($payload['color'] ?? '#0f8f72', 32),
                'owner_user_id' => $actorId,
                'visibility' => $this->choice((string)($payload['visibility'] ?? 'private'), ['public', 'restricted', 'private'], 'private'),
                'default_access_level' => $this->choice((string)($payload['default_access_level'] ?? 'view'), ['view', 'comment', 'edit'], 'view'),
                'sort_order' => (int)($payload['sort_order'] ?? 100),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        } elseif ($hasParentCol) {
            $stmt = $this->pdo->prepare('INSERT INTO knowledge_spaces (public_id, title, slug, description, icon, color, owner_user_id, visibility, default_access_level, parent_id, sort_order, created_at, updated_at) VALUES (:public_id, :title, :slug, :description, :icon, :color, :owner_user_id, :visibility, :default_access_level, :parent_id, :sort_order, :created_at, :updated_at)');
            $params = [
                'public_id' => $publicId,
                'title' => $title,
                'slug' => $slug,
                'description' => $this->nullableText($payload['description'] ?? null),
                'icon' => $this->nullableShort($payload['icon'] ?? 'book-open', 64),
                'color' => $this->nullableShort($payload['color'] ?? '#0f8f72', 32),
                'owner_user_id' => $actorId,
                'visibility' => $this->choice((string)($payload['visibility'] ?? 'private'), ['public', 'restricted', 'private'], 'private'),
                'default_access_level' => $this->choice((string)($payload['default_access_level'] ?? 'view'), ['view', 'comment', 'edit'], 'view'),
                'parent_id' => $parentId,
                'sort_order' => (int)($payload['sort_order'] ?? 100),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        } else {
            $stmt = $this->pdo->prepare('INSERT INTO knowledge_spaces (public_id, title, slug, description, icon, color, owner_user_id, visibility, default_access_level, sort_order, created_at, updated_at) VALUES (:public_id, :title, :slug, :description, :icon, :color, :owner_user_id, :visibility, :default_access_level, :sort_order, :created_at, :updated_at)');
            $params = [
                'public_id' => $publicId,
                'title' => $title,
                'slug' => $slug,
                'description' => $this->nullableText($payload['description'] ?? null),
                'icon' => $this->nullableShort($payload['icon'] ?? 'book-open', 64),
                'color' => $this->nullableShort($payload['color'] ?? '#0f8f72', 32),
                'owner_user_id' => $actorId,
                'visibility' => $this->choice((string)($payload['visibility'] ?? 'private'), ['public', 'restricted', 'private'], 'private'),
                'default_access_level' => $this->choice((string)($payload['default_access_level'] ?? 'view'), ['view', 'comment', 'edit'], 'view'),
                'sort_order' => (int)($payload['sort_order'] ?? 100),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $stmt->execute($params);
        return $this->spaceRaw($publicId) ?? [];
    }

    /**
     * Fetch a knowledge space by public_id without ACL filtering.
     * Used after create/update to guarantee the caller can read what they just wrote.
     */
    private function spaceRaw(string $publicId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.*, (SELECT COUNT(*) FROM knowledge_pages p WHERE p.space_id = s.id AND p.deleted_at IS NULL) AS pages_count '
            . 'FROM knowledge_spaces s WHERE s.public_id = :public_id LIMIT 1'
        );
        $stmt->execute(['public_id' => $publicId]);
        $space = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($space)) {
            return null;
        }
        $space['pages_count'] = (int)($space['pages_count'] ?? 0);
        $space['parent_id'] = isset($space['parent_id']) && $space['parent_id'] !== null ? (int)$space['parent_id'] : null;
        if ($space['parent_id'] !== null) {
            $parentStmt = $this->pdo->prepare('SELECT public_id FROM knowledge_spaces WHERE id = :id LIMIT 1');
            $parentStmt->execute(['id' => (int)$space['parent_id']]);
            $space['parent_public_id'] = $parentStmt->fetchColumn() ?: null;
        } else {
            $space['parent_public_id'] = null;
        }
        return $space;
    }

    /**
     * @param bool|null $trashed false = live spaces only (default), true = recycle-bin only,
     *                          null = any state (used by bin operations).
     */
    public function space(string $publicId, ?array $actor = null, string $minAccess = 'view', ?bool $trashed = false): ?array
    {
        [$aclSql, $aclParams] = $this->spaceAccessSql('s', $actor, $minAccess, $trashed);
        $stmt = $this->pdo->prepare(
            "SELECT s.*, (SELECT COUNT(*) FROM knowledge_pages p WHERE p.space_id = s.id AND p.deleted_at IS NULL) AS pages_count "
            . "FROM knowledge_spaces s WHERE s.public_id = :public_id AND {$aclSql} LIMIT 1"
        );
        $stmt->execute(['public_id' => $publicId] + $aclParams);
        $space = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($space)) {
            return null;
        }
        $space['pages_count'] = (int)($space['pages_count'] ?? 0);
        $space['parent_id'] = isset($space['parent_id']) && $space['parent_id'] !== null ? (int)$space['parent_id'] : null;
        if ($space['parent_id'] !== null) {
            $parentStmt = $this->pdo->prepare('SELECT public_id FROM knowledge_spaces WHERE id = :id LIMIT 1');
            $parentStmt->execute(['id' => (int)$space['parent_id']]);
            $space['parent_public_id'] = $parentStmt->fetchColumn() ?: null;
        } else {
            $space['parent_public_id'] = null;
        }
        return $space;
    }

    private function lockWorkspaceMembership(?array $actor, int $organizationId): bool
    {
        if (!is_array($actor) || !empty($actor['is_root'])) return true;
        $userId = $this->actorUserId($actor);
        if ($userId < 1 || !$this->tableExists('organization_memberships')) return false;
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare('UPDATE organization_memberships SET organization_id = organization_id WHERE organization_id = :organization AND user_id = :user');
            $stmt->execute(['organization' => $organizationId, 'user' => $userId]);
            return $stmt->rowCount() > 0;
        }
        if ($driver === 'sqlsrv') {
            $stmt = $this->pdo->prepare('SELECT TOP 1 user_id FROM organization_memberships WITH (UPDLOCK, HOLDLOCK) WHERE organization_id = :organization AND user_id = :user');
        } else {
            $stmt = $this->pdo->prepare('SELECT user_id FROM organization_memberships WHERE organization_id = :organization AND user_id = :user LIMIT 1 FOR UPDATE');
        }
        $stmt->execute(['organization' => $organizationId, 'user' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    private function tableExists(string $table): bool
    {
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        try {
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
                $stmt->execute(['table' => $table]);
            } elseif ($driver === 'mysql') {
                $stmt = $this->pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1');
                $stmt->execute(['table' => $table]);
            } elseif ($driver === 'pgsql') {
                $stmt = $this->pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = :table LIMIT 1');
                $stmt->execute(['table' => $table]);
            } elseif ($driver === 'sqlsrv') {
                $stmt = $this->pdo->prepare('SELECT TOP 1 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = SCHEMA_NAME() AND TABLE_NAME = :table');
                $stmt->execute(['table' => $table]);
            } else {
                return false;
            }
            return $stmt->fetchColumn() !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        // Table/column names in this helper are internal constants, never request data.
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query('PRAGMA table_info(' . $table . ')');
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $col) {
                    if (strcasecmp((string)($col['name'] ?? ''), $column) === 0) return true;
                }
                return false;
            }
            if ($driver === 'mysql') {
                $stmt = $this->pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column LIMIT 1');
            } elseif ($driver === 'pgsql') {
                $stmt = $this->pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = :table AND column_name = :column LIMIT 1');
            } elseif ($driver === 'sqlsrv') {
                $stmt = $this->pdo->prepare('SELECT TOP 1 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = SCHEMA_NAME() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
            } else {
                return false;
            }
            $stmt->execute(['table' => $table, 'column' => $column]);
            return $stmt->fetchColumn() !== false;
        } catch (\Throwable $e) {
            AppLog::error('[KnowledgeRepository::columnExists] DB prepare: ' . $e->getMessage());
            return false;
        }
    }

    public function updateSpace(string $publicId, array $payload, ?array $actor = null): array|string|null
    {
        $current = $this->space($publicId, $actor, 'manage');
        if (!$current) {
            return null;
        }
        if (isset($payload['row_version']) && (int)$payload['row_version'] !== (int)($current['row_version'] ?? 1)) {
            return 'ROW_VERSION_CONFLICT';
        }

        $parentUpdated = false;
        $newParentId = null;
        $hasParentCol = $this->columnExists('knowledge_spaces', 'parent_id');

        if ($hasParentCol && (array_key_exists('parent_public_id', $payload) || array_key_exists('parent_id', $payload))) {
            $parentUpdated = true;
            $parentVal = array_key_exists('parent_public_id', $payload)
                ? $payload['parent_public_id']
                : $payload['parent_id'];
            if ($parentVal !== null && $parentVal !== '' && $parentVal !== 0 && $parentVal !== '0') {
                if (!empty($payload['parent_public_id'])) {
                    $parent = $this->resolveSpace((string)$payload['parent_public_id'], $actor, 'view');
                } else {
                    $parentLookup = $this->pdo->prepare('SELECT public_id FROM knowledge_spaces WHERE id = :id LIMIT 1');
                    $parentLookup->execute(['id' => (int)$payload['parent_id']]);
                    $parentPub = $parentLookup->fetchColumn();
                    $parent = $parentPub !== false ? $this->resolveSpace((string)$parentPub, $actor, 'view') : null;
                }
                if (!$parent) {
                    return 'PARENT_NOT_FOUND';
                }
                $targetParentId = (int)$parent['id'];
                $currentId = (int)$current['id'];
                if ($targetParentId === $currentId) {
                    return 'CYCLE_DETECTED';
                }
                // Verify organization scope if applicable
                $organizationId = (int)($actor['organization_id'] ?? 0);
                if ($organizationId > 0 && isset($parent['organization_id']) && (int)$parent['organization_id'] !== $organizationId) {
                    return 'PARENT_NOT_FOUND';
                }
                // Check if targetParentId is a descendant of currentId to prevent circular nesting
                $cursor = $targetParentId;
                $visited = [$currentId => true];
                while ($cursor > 0) {
                    if (isset($visited[$cursor])) {
                        return 'CYCLE_DETECTED';
                    }
                    $visited[$cursor] = true;
                    $stmt = $this->pdo->prepare('SELECT parent_id FROM knowledge_spaces WHERE id = :id LIMIT 1');
                    $stmt->execute(['id' => $cursor]);
                    $next = $stmt->fetchColumn();
                    $cursor = ($next !== false && $next !== null) ? (int)$next : 0;
                }
                $newParentId = $targetParentId;
            } else {
                $newParentId = null;
            }
        }

        $set = [
            'title' => trim((string)($payload['title'] ?? $current['title'])),
            'description' => $this->nullableText($payload['description'] ?? $current['description'] ?? null),
            'icon' => $this->nullableShort($payload['icon'] ?? $current['icon'] ?? null, 64),
            'color' => $this->nullableShort($payload['color'] ?? $current['color'] ?? null, 32),
            'visibility' => $this->choice((string)($payload['visibility'] ?? $current['visibility'] ?? 'public'), ['public', 'restricted', 'private'], 'public'),
            'default_access_level' => $this->choice((string)($payload['default_access_level'] ?? $current['default_access_level'] ?? 'view'), ['view', 'comment', 'edit'], 'view'),
            'sort_order' => (int)($payload['sort_order'] ?? $current['sort_order'] ?? 100),
            'updated_at' => gmdate('Y-m-d H:i:s'),
            'public_id' => $publicId,
        ];
        $fields = [
            'title = :title',
            'description = :description',
            'icon = :icon',
            'color = :color',
            'visibility = :visibility',
            'default_access_level = :default_access_level',
            'sort_order = :sort_order',
            'row_version = row_version + 1',
            'updated_at = :updated_at',
        ];
        if (!empty($payload['slug'])) {
            $set['slug'] = $this->uniqueSlug('knowledge_spaces', $this->slug((string)$payload['slug'], 'space'), (int)$current['id']);
            $fields[] = 'slug = :slug';
        }
        if ($parentUpdated) {
            $set['parent_id'] = $newParentId;
            $fields[] = 'parent_id = :parent_id';
        }
        $sql = 'UPDATE knowledge_spaces SET ' . implode(', ', $fields) . ' WHERE public_id = :public_id';
        $this->pdo->prepare($sql)->execute($set);
        return $this->space($publicId, $actor);
    }

    public function spacePermissions(string $publicId, ?array $actor = null): array
    {
        // Resolve with the actor's own access: a null-actor lookup hides every
        // non-public space, so the owner of a private space saw an empty
        // permission list while the grants were there (same root cause as
        // addSpacePermission()).
        $space = $this->space($publicId, $actor);
        if (!$space) {
            return [];
        }
        $stmt = $this->pdo->prepare('
            SELECT p.id AS permission_key, p.subject_type, p.subject_id, p.access_level, p.created_at,
                   u.public_id AS user_public_id, COALESCE(u.full_name, u.login, u.public_id) AS user_name,
                   r.public_id AS role_public_id, r.title AS role_title,
                   t.public_id AS team_public_id, t.title AS team_title,
                   d.public_id AS department_public_id, d.title AS department_title
            FROM knowledge_space_permissions p
            LEFT JOIN users u ON u.id = p.subject_id AND p.subject_type = \'user\'
            LEFT JOIN roles r ON r.id = p.subject_id AND p.subject_type = \'role\'
            LEFT JOIN teams t ON t.id = p.subject_id AND p.subject_type = \'team\'
            LEFT JOIN departments d ON d.id = p.subject_id AND p.subject_type = \'department\'
            WHERE p.space_id = :space_id
            ORDER BY p.created_at DESC
        ');
        $stmt->execute(['space_id' => (int)$space['id']]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function addSpacePermission(string $publicId, string $subjectType, int $subjectId, string $accessLevel, ?int $actorId, string $subjectPublicId = '', ?array $actor = null): ?array
    {
        // Resolve the space with the actor's own access instead of an anonymous
        // lookup: the ACL filter hides every non-public space from a null actor,
        // so `space($publicId)` made a grant on a private space impossible — the
        // one case the feature exists for. Granting still requires `manage` on the
        // space, which callers check as well (REST: requireSpaceOwnerOrAdmin,
        // MCP: the knowledge permission plus this lookup).
        $space = $this->space($publicId, $actor, 'manage');
        if (!$space) {
            return null;
        }
        $allowedTypes = ['user', 'role', 'team', 'department'];
        if (!in_array($subjectType, $allowedTypes, true)) {
            return null;
        }
        $resolvedSubjectId = $this->resolvePermissionSubjectId($subjectType, $subjectId, $subjectPublicId);
        if ($resolvedSubjectId <= 0) {
            return null;
        }
        $allowedLevels = ['view', 'comment', 'edit', 'manage', 'owner'];
        $accessLevel = $this->choice($accessLevel, $allowedLevels, 'view');

        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('INSERT INTO knowledge_space_permissions (space_id, subject_type, subject_id, access_level, created_by_user_id, created_at) VALUES (:space_id, :subject_type, :subject_id, :access_level, :created_by_user_id, :created_at)');
        $stmt->execute([
            'space_id' => (int)$space['id'],
            'subject_type' => $subjectType,
            'subject_id' => $resolvedSubjectId,
            'access_level' => $accessLevel,
            'created_by_user_id' => $actorId,
            'created_at' => $now,
        ]);
        $id = (int)$this->pdo->lastInsertId();

        $this->pdo->prepare('UPDATE knowledge_spaces SET permissions_version = permissions_version + 1, updated_at = :updated_at WHERE id = :id')->execute(['updated_at' => $now, 'id' => (int)$space['id']]);

        $stmt = $this->pdo->prepare('
            SELECT p.id AS permission_key, p.subject_type, p.subject_id, p.access_level, p.created_at,
                   u.public_id AS user_public_id, COALESCE(u.full_name, u.login, u.public_id) AS user_name,
                   r.public_id AS role_public_id, r.title AS role_title,
                   t.public_id AS team_public_id, t.title AS team_title,
                   d.public_id AS department_public_id, d.title AS department_title
            FROM knowledge_space_permissions p
            LEFT JOIN users u ON u.id = p.subject_id AND p.subject_type = \'user\'
            LEFT JOIN roles r ON r.id = p.subject_id AND p.subject_type = \'role\'
            LEFT JOIN teams t ON t.id = p.subject_id AND p.subject_type = \'team\'
            LEFT JOIN departments d ON d.id = p.subject_id AND p.subject_type = \'department\'
            WHERE p.id = :id
        ');
        $stmt->execute(['id' => $id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    /**
     * Resolve a space permission by its subject instead of its internal id.
     *
     * The API deliberately exposes no internal permission id, so a client that
     * only knows public identifiers must still be able to revoke a grant it made.
     */
    public function findSpacePermissionIdBySubject(string $spacePublicId, string $subjectType, string $subjectPublicId): ?int
    {
        $subjectTable = match ($subjectType) {
            'user' => 'users',
            'role' => 'roles',
            'team' => 'teams',
            'department' => 'departments',
            default => null,
        };
        if ($subjectTable === null || $spacePublicId === '' || $subjectPublicId === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT p.id FROM knowledge_space_permissions p'
            . ' JOIN knowledge_spaces s ON s.id = p.space_id'
            . ' JOIN ' . $subjectTable . ' sub ON sub.id = p.subject_id'
            . ' WHERE s.public_id = :space AND p.subject_type = :type AND sub.public_id = :subject'
            . ' LIMIT 1'
        );
        $stmt->execute(['space' => $spacePublicId, 'type' => $subjectType, 'subject' => $subjectPublicId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int)$id;
    }

    /**
     * Resolve a page permission by public identifiers so API clients can
     * revoke a grant without access to internal database IDs.
     */
    public function findPagePermissionIdBySubject(string $pagePublicId, string $subjectType, string $subjectPublicId): ?int
    {
        $subjectTable = match ($subjectType) {
            'user' => 'users',
            'role' => 'roles',
            'team' => 'teams',
            'department' => 'departments',
            default => null,
        };
        if ($subjectTable === null || $pagePublicId === '' || $subjectPublicId === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT perm.id FROM knowledge_page_permissions perm'
            . ' JOIN knowledge_pages page ON page.id = perm.page_id'
            . ' JOIN ' . $subjectTable . ' subject ON subject.id = perm.subject_id'
            . ' WHERE page.public_id = :page AND perm.subject_type = :type AND subject.public_id = :subject'
            . ' LIMIT 1'
        );
        $stmt->execute(['page' => $pagePublicId, 'type' => $subjectType, 'subject' => $subjectPublicId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int)$id;
    }

    public function getSpacePublicIdByPermissionId(int $permissionId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT s.public_id FROM knowledge_space_permissions p JOIN knowledge_spaces s ON s.id = p.space_id WHERE p.id = :id LIMIT 1');
        $stmt->execute(['id' => $permissionId]);
        return ($val = $stmt->fetchColumn()) !== false ? (string)$val : null;
    }

    public function getPagePublicIdByPermissionId(int $permissionId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT p.public_id FROM knowledge_page_permissions perm JOIN knowledge_pages p ON p.id = perm.page_id WHERE perm.id = :id LIMIT 1');
        $stmt->execute(['id' => $permissionId]);
        return ($val = $stmt->fetchColumn()) !== false ? (string)$val : null;
    }

    public function removeSpacePermission(int $permissionId): bool
    {
        $lookup = $this->pdo->prepare('SELECT space_id FROM knowledge_space_permissions WHERE id = :id LIMIT 1');
        $lookup->execute(['id' => $permissionId]);
        $spaceId = $lookup->fetchColumn();
        if ($spaceId === false) {
            return false;
        }

        $stmt = $this->pdo->prepare('DELETE FROM knowledge_space_permissions WHERE id = :id');
        $stmt->execute(['id' => $permissionId]);
        if ($stmt->rowCount() > 0) {
            $now = gmdate('Y-m-d H:i:s');
            $this->pdo->prepare('UPDATE knowledge_spaces SET permissions_version = permissions_version + 1, updated_at = :updated_at WHERE id = :space_id')->execute([
                'updated_at' => $now,
                'space_id' => (int)$spaceId,
            ]);
            return true;
        }
        return false;
    }

    public function pagePermissions(string $publicId): array
    {
        $page = $this->pageIdentity($publicId);
        if (!$page) {
            return [];
        }
        $stmt = $this->pdo->prepare('
            SELECT p.id AS permission_key, p.subject_type, p.subject_id, p.access_level, p.created_at,
                   u.public_id AS user_public_id, COALESCE(u.full_name, u.login, u.public_id) AS user_name,
                   r.public_id AS role_public_id, r.title AS role_title,
                   t.public_id AS team_public_id, t.title AS team_title,
                   d.public_id AS department_public_id, d.title AS department_title
            FROM knowledge_page_permissions p
            LEFT JOIN users u ON u.id = p.subject_id AND p.subject_type = \'user\'
            LEFT JOIN roles r ON r.id = p.subject_id AND p.subject_type = \'role\'
            LEFT JOIN teams t ON t.id = p.subject_id AND p.subject_type = \'team\'
            LEFT JOIN departments d ON d.id = p.subject_id AND p.subject_type = \'department\'
            WHERE p.page_id = :page_id
            ORDER BY p.created_at DESC
        ');
        $stmt->execute(['page_id' => (int)$page['id']]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function addPagePermission(string $publicId, string $subjectType, int $subjectId, string $accessLevel, ?int $actorId, string $subjectPublicId = ''): ?array
    {
        $page = $this->pageIdentity($publicId);
        if (!$page) {
            return null;
        }
        $allowedTypes = ['user', 'role', 'team', 'department'];
        if (!in_array($subjectType, $allowedTypes, true)) {
            return null;
        }
        $resolvedSubjectId = $this->resolvePermissionSubjectId($subjectType, $subjectId, $subjectPublicId);
        if ($resolvedSubjectId <= 0) {
            return null;
        }
        $allowedLevels = ['view', 'comment', 'edit', 'manage', 'owner'];
        $accessLevel = $this->choice($accessLevel, $allowedLevels, 'view');

        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('INSERT INTO knowledge_page_permissions (page_id, subject_type, subject_id, access_level, created_by_user_id, created_at) VALUES (:page_id, :subject_type, :subject_id, :access_level, :created_by_user_id, :created_at)');
        $stmt->execute([
            'page_id' => (int)$page['id'],
            'subject_type' => $subjectType,
            'subject_id' => $resolvedSubjectId,
            'access_level' => $accessLevel,
            'created_by_user_id' => $actorId,
            'created_at' => $now,
        ]);
        $id = (int)$this->pdo->lastInsertId();

        $this->pdo->prepare('UPDATE knowledge_pages SET updated_at = :updated_at WHERE id = :id')->execute(['updated_at' => $now, 'id' => (int)$page['id']]);

        $stmt = $this->pdo->prepare('
            SELECT p.id AS permission_key, p.subject_type, p.subject_id, p.access_level, p.created_at,
                   u.public_id AS user_public_id, COALESCE(u.full_name, u.login, u.public_id) AS user_name,
                   r.public_id AS role_public_id, r.title AS role_title,
                   t.public_id AS team_public_id, t.title AS team_title,
                   d.public_id AS department_public_id, d.title AS department_title
            FROM knowledge_page_permissions p
            LEFT JOIN users u ON u.id = p.subject_id AND p.subject_type = \'user\'
            LEFT JOIN roles r ON r.id = p.subject_id AND p.subject_type = \'role\'
            LEFT JOIN teams t ON t.id = p.subject_id AND p.subject_type = \'team\'
            LEFT JOIN departments d ON d.id = p.subject_id AND p.subject_type = \'department\'
            WHERE p.id = :id
        ');
        $stmt->execute(['id' => $id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    public function removePagePermission(int $permissionId): bool
    {
        $lookup = $this->pdo->prepare('SELECT page_id FROM knowledge_page_permissions WHERE id = :id LIMIT 1');
        $lookup->execute(['id' => $permissionId]);
        $pageId = $lookup->fetchColumn();
        if ($pageId === false) {
            return false;
        }

        $stmt = $this->pdo->prepare('DELETE FROM knowledge_page_permissions WHERE id = :id');
        $stmt->execute(['id' => $permissionId]);
        if ($stmt->rowCount() > 0) {
            $this->pdo->prepare('UPDATE knowledge_pages SET updated_at = :updated_at WHERE id = :page_id')->execute([
                'updated_at' => gmdate('Y-m-d H:i:s'),
                'page_id' => (int)$pageId,
            ]);
            return true;
        }
        return false;
    }

    public function archiveSpace(string $publicId, bool $archived, ?array $actor = null): bool
    {
        $space = $this->space($publicId, $actor, 'manage');
        if (!$space) {
            return false;
        }
        $stmt = $this->pdo->prepare('UPDATE knowledge_spaces SET is_archived = :archived, row_version = row_version + 1, updated_at = :updated_at WHERE public_id = :public_id');
        $stmt->execute(['archived' => $archived ? 1 : 0, 'updated_at' => gmdate('Y-m-d H:i:s'), 'public_id' => $publicId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Permanently delete a knowledge space (issue #18). Used for sections that were
     * already moved to the recycle bin and purged from there, but it also accepts a
     * live section so callers keep working.
     *
     * Deleting a space is destructive, so its contents must be handled explicitly
     * instead of silently disappearing:
     *   - 'reassign_space_public_id'  — move live pages into that space;
     *   - 'reassign_parent_public_id' — move child sub-spaces under that parent ('' = root);
     *   - 'cascade'                   — soft-delete the pages and remove the whole sub-tree.
     *
     * @return array|string|null summary array, an error code string, or null when the space is not visible.
     */
    public function purgeSpace(string $publicId, array $options = [], ?array $actor = null): array|string|null
    {
        $space = $this->space($publicId, $actor, 'manage', null);
        if (!$space) {
            return null;
        }
        if (!empty($space['is_system'])) {
            return 'SYSTEM_SPACE';
        }

        $spaceId = (int)$space['id'];
        $hasParentCol = array_key_exists('parent_id', $space);
        $descendantIds = $hasParentCol ? $this->spaceDescendantIds($spaceId) : [];
        $cascade = !empty($options['cascade']);

        $targetPagesSpaceId = null;
        if (!empty($options['reassign_space_public_id'])) {
            $target = $this->space((string)$options['reassign_space_public_id'], $actor, 'edit');
            $targetId = $target ? (int)$target['id'] : 0;
            if ($targetId === 0 || $targetId === $spaceId || in_array($targetId, $descendantIds, true)) {
                return 'INVALID_REASSIGN_TARGET';
            }
            $targetPagesSpaceId = $targetId;
        }

        // An explicitly present (but empty) parent means "move the children to the root".
        $moveChildSpaces = array_key_exists('reassign_parent_public_id', $options);
        $targetParentSpaceId = null;
        if ($moveChildSpaces && (string)$options['reassign_parent_public_id'] !== '') {
            $target = $this->space((string)$options['reassign_parent_public_id'], $actor, 'manage');
            $targetId = $target ? (int)$target['id'] : 0;
            if ($targetId === 0 || $targetId === $spaceId || in_array($targetId, $descendantIds, true)) {
                return 'INVALID_REASSIGN_TARGET';
            }
            $targetParentSpaceId = $targetId;
        }

        $childSpaces = $hasParentCol ? $this->spaceChildIds($spaceId) : [];
        $pageStmt = $this->pdo->prepare('SELECT COUNT(*) FROM knowledge_pages WHERE space_id = :space_id AND deleted_at IS NULL');
        $pageStmt->execute(['space_id' => $spaceId]);
        $childPages = (int)$pageStmt->fetchColumn();

        if (!$cascade) {
            if ($childPages > 0 && $targetPagesSpaceId === null) {
                return 'HAS_CHILDREN';
            }
            if ($childSpaces !== [] && !$moveChildSpaces) {
                return 'HAS_CHILDREN';
            }
        }

        $now = gmdate('Y-m-d H:i:s');
        $summary = ['spaces_deleted' => 0, 'pages_moved' => 0, 'pages_deleted' => 0, 'spaces_moved' => 0];

        $this->pdo->beginTransaction();
        try {
            if ($cascade) {
                $subtree = array_merge([$spaceId], $descendantIds);
                $placeholders = implode(',', array_fill(0, count($subtree), '?'));
                $stmt = $this->pdo->prepare("UPDATE knowledge_pages SET deleted_at = ?, row_version = row_version + 1, updated_at = ? WHERE deleted_at IS NULL AND space_id IN ({$placeholders})");
                $stmt->execute(array_merge([$now, $now], $subtree));
                $summary['pages_deleted'] = $stmt->rowCount();
                $this->deleteSearchIndexRows($subtree);
                $this->deleteSpacePermissionRows($subtree);
                $deleteOrder = array_reverse($subtree);
                $placeholders = implode(',', array_fill(0, count($deleteOrder), '?'));
                $stmt = $this->pdo->prepare("DELETE FROM knowledge_spaces WHERE id IN ({$placeholders})");
                $stmt->execute($deleteOrder);
                $summary['spaces_deleted'] = $stmt->rowCount();
            } else {
                if ($childPages > 0) {
                    $stmt = $this->pdo->prepare('UPDATE knowledge_pages SET space_id = :target, row_version = row_version + 1, updated_at = :now WHERE space_id = :space_id AND deleted_at IS NULL');
                    $stmt->execute(['target' => $targetPagesSpaceId, 'now' => $now, 'space_id' => $spaceId]);
                    $summary['pages_moved'] = $stmt->rowCount();
                    $this->moveSearchIndexRows($spaceId, (int)$targetPagesSpaceId);
                }
                if ($childSpaces !== []) {
                    $stmt = $this->pdo->prepare('UPDATE knowledge_spaces SET parent_id = :parent, row_version = row_version + 1, updated_at = :now WHERE parent_id = :space_id');
                    $stmt->execute(['parent' => $targetParentSpaceId, 'now' => $now, 'space_id' => $spaceId]);
                    $summary['spaces_moved'] = $stmt->rowCount();
                }
                $this->deleteSpacePermissionRows([$spaceId]);
                $stmt = $this->pdo->prepare('DELETE FROM knowledge_spaces WHERE id = ?');
                $stmt->execute([$spaceId]);
                $summary['spaces_deleted'] = $stmt->rowCount();
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $summary;
    }

    /**
     * Move a section (and its whole sub-tree) to the recycle bin instead of
     * destroying it. "Dangerous" only in the sense that it hides content, so the
     * section can be restored later; permanent removal happens with purgeSpace().
     *
     * @return array{spaces_trashed:int,pages_hidden:int}|string|null
     */
    public function trashSpace(string $publicId, ?array $actor = null): array|string|null
    {
        $space = $this->space($publicId, $actor, 'manage');
        if (!$space) {
            return null;
        }
        if (!empty($space['is_system'])) {
            return 'SYSTEM_SPACE';
        }

        $spaceId = (int)$space['id'];
        $hasParentCol = array_key_exists('parent_id', $space);
        $ids = array_merge([$spaceId], $hasParentCol ? $this->spaceDescendantIds($spaceId) : []);
        $now = gmdate('Y-m-d H:i:s');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("UPDATE knowledge_spaces SET deleted_at = ?, row_version = row_version + 1, updated_at = ? WHERE deleted_at IS NULL AND id IN ({$placeholders})");
            $stmt->execute(array_merge([$now, $now], $ids));
            $trashed = $stmt->rowCount();

            $pageStmt = $this->pdo->prepare("SELECT COUNT(*) FROM knowledge_pages WHERE deleted_at IS NULL AND space_id IN ({$placeholders})");
            $pageStmt->execute($ids);
            $pagesHidden = (int)$pageStmt->fetchColumn();

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['spaces_trashed' => $trashed, 'pages_hidden' => $pagesHidden];
    }

    /**
     * Restore a section and its sub-tree from the recycle bin. When the parent
     * section is still in the bin the restored section becomes a root section,
     * so nothing reappears under a hidden parent.
     *
     * @return array{spaces_restored:int,detached:bool}|null
     */
    public function restoreTrashedSpace(string $publicId, ?array $actor = null): ?array
    {
        $space = $this->space($publicId, $actor, 'manage', true);
        if (!$space) {
            return null;
        }

        $spaceId = (int)$space['id'];
        $hasParentCol = array_key_exists('parent_id', $space);
        $ids = array_merge([$spaceId], $hasParentCol ? $this->spaceDescendantIds($spaceId) : []);
        $now = gmdate('Y-m-d H:i:s');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("UPDATE knowledge_spaces SET deleted_at = NULL, row_version = row_version + 1, updated_at = ? WHERE id IN ({$placeholders})");
            $stmt->execute(array_merge([$now], $ids));
            $restored = $stmt->rowCount();

            $detached = false;
            $parentId = (int)($space['parent_id'] ?? 0);
            if ($hasParentCol && $parentId > 0) {
                $parentStmt = $this->pdo->prepare('SELECT deleted_at FROM knowledge_spaces WHERE id = ?');
                $parentStmt->execute([$parentId]);
                $parentDeletedAt = $parentStmt->fetchColumn();
                if ($parentDeletedAt !== false && $parentDeletedAt !== null) {
                    $this->pdo->prepare('UPDATE knowledge_spaces SET parent_id = NULL WHERE id = ?')->execute([$spaceId]);
                    $detached = true;
                }
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['spaces_restored' => $restored, 'detached' => $detached];
    }

    /** Sections currently held in the recycle bin, newest removal first. */
    public function trashedSpaces(array $filters = [], ?array $actor = null): array
    {
        $limit = min(200, max(1, (int)($filters['limit'] ?? 100)));
        [$aclSql, $aclParams] = $this->spaceAccessSql('s', $actor, (string)($filters['min_access'] ?? 'view'), true);
        $stmt = $this->pdo->prepare(
            'SELECT s.*, '
            . '(SELECT COUNT(*) FROM knowledge_pages p WHERE p.space_id = s.id AND p.deleted_at IS NULL) AS pages_count, '
            . '(SELECT COUNT(*) FROM knowledge_spaces c WHERE c.parent_id = s.id AND c.deleted_at IS NOT NULL) AS trashed_children_count '
            . "FROM knowledge_spaces s WHERE {$aclSql} ORDER BY s.deleted_at DESC, s.title ASC LIMIT {$limit}"
        );
        $stmt->execute($aclParams);
        $spaces = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($spaces as &$space) {
            $space['pages_count'] = (int)($space['pages_count'] ?? 0);
            $space['trashed_children_count'] = (int)($space['trashed_children_count'] ?? 0);
            $space['parent_id'] = isset($space['parent_id']) ? (int)$space['parent_id'] : null;
        }
        unset($space);
        return $spaces;
    }

    /**
     * Decorates recycle-bin rows with the automatic removal schedule for a retention
     * window, so the UI can say when a section disappears on its own.
     *
     * A retention of 0 (or less) keeps sections forever: the rows come back without
     * a schedule instead of pretending they expire.
     *
     * @param list<array<string,mixed>> $spaces rows from trashedSpaces()
     * @param int $retentionDays window in days; <= 0 = kept forever
     * @return array{retention_days:int,items:list<array<string,mixed>>}
     */
    public static function withPurgeSchedule(array $spaces, int $retentionDays, ?int $nowTs = null): array
    {
        $nowTs ??= time();
        $items = [];

        foreach ($spaces as $space) {
            $space['purge_at'] = null;
            $space['days_left'] = null;

            $deletedAt = trim((string)($space['deleted_at'] ?? ''));
            if ($retentionDays > 0 && $deletedAt !== '') {
                $deletedTs = strtotime($deletedAt . ' UTC');
                if ($deletedTs === false) {
                    $deletedTs = strtotime($deletedAt);
                }
                if ($deletedTs !== false) {
                    $purgeTs = $deletedTs + ($retentionDays * 86400);
                    $space['purge_at'] = gmdate('Y-m-d H:i:s', $purgeTs);
                    $space['days_left'] = max(0, (int)ceil(($purgeTs - $nowTs) / 86400));
                }
            }

            $items[] = $space;
        }

        return ['retention_days' => $retentionDays, 'items' => $items];
    }

    /**
     * Permanently remove recycle-bin sections whose retention window has elapsed.
     *
     * Unattended system sweep: there is no operator to pick a reassignment target,
     * so expired sections are purged together with their whole sub-tree (cascade).
     * Only "root" trashed sections are selected — a trashed child whose parent is
     * itself trashed is already covered by the parent's cascade.
     *
     * @param int $retentionDays How long a section may stay in the bin; <= 0 disables the sweep.
     * @return array{enabled:bool,cutoff:?string,spaces_purged:int,pages_deleted:int,skipped:int}
     */
    public function purgeExpiredTrashedSpaces(int $retentionDays = 30, ?array $actor = null): array
    {
        $summary = [
            'enabled' => $retentionDays > 0,
            'cutoff' => null,
            'spaces_purged' => 0,
            'pages_deleted' => 0,
            'skipped' => 0,
        ];

        if ($retentionDays <= 0 || !$this->spaceTrashSupported()) {
            return $summary;
        }

        $cutoff = gmdate('Y-m-d H:i:s', time() - ($retentionDays * 86400));
        $summary['cutoff'] = $cutoff;

        $parentGuard = '';
        if ($this->spaceParentSupported()) {
            $parentGuard = 'AND (s.parent_id IS NULL OR s.parent_id = 0 OR NOT EXISTS ('
                . 'SELECT 1 FROM knowledge_spaces parent WHERE parent.id = s.parent_id AND parent.deleted_at IS NOT NULL))';
        }

        $stmt = $this->pdo->prepare(
            "SELECT s.public_id, s.is_system FROM knowledge_spaces s "
            . "WHERE s.deleted_at IS NOT NULL AND s.deleted_at < :cutoff {$parentGuard} "
            . 'ORDER BY s.deleted_at ASC, s.id ASC'
        );
        $stmt->execute(['cutoff' => $cutoff]);
        $expired = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // System sections can never be deleted, and a reminder sweep runs without
        // a logged-in operator — use a synthetic root actor that bypasses the ACL.
        $systemActor = $actor ?? ['is_root' => true];

        foreach ($expired as $row) {
            if (!empty($row['is_system'])) {
                $summary['skipped']++;
                continue;
            }
            $result = $this->purgeSpace((string)$row['public_id'], ['cascade' => true], $systemActor);
            if (is_array($result)) {
                $summary['spaces_purged'] += (int)($result['spaces_deleted'] ?? 0);
                $summary['pages_deleted'] += (int)($result['pages_deleted'] ?? 0);
            } else {
                // Already removed by a parent's cascade, or no longer visible.
                $summary['skipped']++;
            }
        }

        return $summary;
    }

    /** Direct child space ids (one level below the given space). */
    private function spaceChildIds(int $spaceId): array
    {
        $stmt = $this->pdo->prepare('SELECT id FROM knowledge_spaces WHERE parent_id = :parent_id');
        $stmt->execute(['parent_id' => $spaceId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /** All descendant space ids (breadth-first, cycle-safe). */
    private function spaceDescendantIds(int $spaceId): array
    {
        $found = [];
        $frontier = [$spaceId];
        while ($frontier !== []) {
            $placeholders = implode(',', array_fill(0, count($frontier), '?'));
            $stmt = $this->pdo->prepare("SELECT id FROM knowledge_spaces WHERE parent_id IN ({$placeholders})");
            $stmt->execute($frontier);
            $frontier = [];
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $candidate) {
                $candidate = (int)$candidate;
                if ($candidate !== $spaceId && !in_array($candidate, $found, true)) {
                    $found[] = $candidate;
                    $frontier[] = $candidate;
                }
            }
        }
        return $found;
    }

    private function deleteSpacePermissionRows(array $spaceIds): void
    {
        if ($spaceIds === []) {
            return;
        }
        try {
            $placeholders = implode(',', array_fill(0, count($spaceIds), '?'));
            $this->pdo->prepare("DELETE FROM knowledge_space_permissions WHERE space_id IN ({$placeholders})")->execute($spaceIds);
        } catch (\Throwable $e) {
            // Table missing on legacy installs — the space row still has to go.
        }
    }

    private function deleteSearchIndexRows(array $spaceIds): void
    {
        if ($spaceIds === []) {
            return;
        }
        try {
            $placeholders = implode(',', array_fill(0, count($spaceIds), '?'));
            $this->pdo->prepare("DELETE FROM knowledge_search_index WHERE space_id IN ({$placeholders})")->execute($spaceIds);
        } catch (\Throwable $e) {
            // Search index is rebuilt by the reindex action.
        }
    }

    private function moveSearchIndexRows(int $fromSpaceId, int $toSpaceId): void
    {
        try {
            $this->pdo->prepare('UPDATE knowledge_search_index SET space_id = :to WHERE space_id = :from')
                ->execute(['to' => $toSpaceId, 'from' => $fromSpaceId]);
        } catch (\Throwable $e) {
            // Search index is rebuilt by the reindex action.
        }
    }

    public function tree(string $spacePublicId, int $depth = 10, ?array $actor = null): array
    {
        static $cache = [];
        $actorId = $this->actorUserId($actor);
        $cacheKey = $spacePublicId . '|' . $actorId;
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }
        $space = $this->space($spacePublicId, $actor);
        if (!$space) {
            return [];
        }
        [$aclSql, $aclParams] = $this->pageAccessSql('p', 's', $actor, 'view');
        $stmt = $this->pdo->prepare("SELECT p.*, s.public_id AS space_public_id, s.title AS space_title FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id WHERE p.space_id = :space_id AND p.deleted_at IS NULL AND {$aclSql} ORDER BY COALESCE(p.parent_id, 0), p.sort_order ASC, p.title ASC");
        $stmt->execute(['space_id' => (int)$space['id']] + $aclParams);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = $this->buildTree($rows, null, 0, max(1, $depth));
        $cache[$cacheKey] = $result;
        return $result;
    }

    public function pages(array $filters = [], ?array $actor = null): array
    {
        [$where, $params] = $this->pageWhere($filters, $actor);
        $limit = min(100, max(1, (int)($filters['limit'] ?? 30)));
        $page = max(1, (int)($filters['page'] ?? 1));
        $offset = ($page - 1) * $limit;
        $sort = in_array((string)($filters['sort'] ?? ''), ['title', 'created_at', 'updated_at', 'published_at', 'views_count'], true) ? (string)$filters['sort'] : 'updated_at';
        $order = strtoupper((string)($filters['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        try {
            $stmt = $this->pdo->prepare("SELECT p.*, s.public_id AS space_public_id, s.title AS space_title FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id WHERE {$where} ORDER BY p.{$sort} {$order}, p.public_id {$order} LIMIT {$limit} OFFSET {$offset}");
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            // Safe fallback if fulltext MATCH fails on shared hosting, missing FT-index or boolean mode syntax
            if (isset($params['q_ft'])) {
                unset($params['q_ft']);
                $like = '%' . (string)($filters['q'] ?? '') . '%';
                $fallbackWhere = str_replace(
                    'MATCH(p.title, p.content_text) AGAINST(:q_ft IN BOOLEAN MODE)',
                    '(p.title LIKE :fallback_q OR p.content_text LIKE :fallback_q OR s.title LIKE :fallback_q)',
                    $where
                );
                $params['fallback_q'] = $like;
                $stmt = $this->pdo->prepare("SELECT p.*, s.public_id AS space_public_id, s.title AS space_title FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id WHERE {$fallbackWhere} ORDER BY p.{$sort} {$order}, p.public_id {$order} LIMIT {$limit} OFFSET {$offset}");
                $stmt->execute($params);
                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
            throw $e;
        }
    }

    public function createPage(array $payload, ?int $actorId, ?array $actor = null): array
    {
        $space = $this->resolveSpace((string)($payload['space_public_id'] ?? $payload['space_id'] ?? ''), $actor, 'edit');
        if (!$space) {
            $spaces = $this->spaces(['min_access' => 'edit'], $actor);
            $space = $spaces[0] ?? null;
        }
        if (!$space) {
            throw new \RuntimeException('Knowledge space with edit access is required');
        }
        $parent = $this->resolvePage((string)($payload['parent_public_id'] ?? ''), $actor, 'edit');
        $title = trim((string)($payload['title'] ?? ''));
        $html = $this->sanitizeHtml((string)($payload['content_html'] ?? $payload['content'] ?? ''));
        $now = gmdate('Y-m-d H:i:s');
        $publicId = $this->publicId('kbp');
        $organizationId = (int)($actor['organization_id'] ?? 0);
        $scopeColumn = $organizationId > 0 && $this->columnExists('knowledge_pages', 'organization_id');
        $stmt = $this->pdo->prepare($scopeColumn
            ? 'INSERT INTO knowledge_pages (public_id, organization_id, space_id, parent_id, title, slug, page_type, status, content_html, content_text, content_json, excerpt, owner_user_id, last_editor_user_id, sort_order, path, depth, client_visible, created_at, updated_at) VALUES (:public_id, :organization_id, :space_id, :parent_id, :title, :slug, :page_type, :status, :content_html, :content_text, :content_json, :excerpt, :owner_user_id, :last_editor_user_id, :sort_order, :path, :depth, :client_visible, :created_at, :updated_at)'
            : 'INSERT INTO knowledge_pages (public_id, space_id, parent_id, title, slug, page_type, status, content_html, content_text, content_json, excerpt, owner_user_id, last_editor_user_id, sort_order, path, depth, client_visible, created_at, updated_at) VALUES (:public_id, :space_id, :parent_id, :title, :slug, :page_type, :status, :content_html, :content_text, :content_json, :excerpt, :owner_user_id, :last_editor_user_id, :sort_order, :path, :depth, :client_visible, :created_at, :updated_at)');
        $stmt->execute([
            'public_id' => $publicId,
            ...($scopeColumn ? ['organization_id' => $organizationId] : []),
            'space_id' => (int)$space['id'],
            'parent_id' => $parent ? (int)$parent['id'] : null,
            'title' => $title,
            'slug' => $this->uniquePageSlug((int)$space['id'], $this->slug((string)($payload['slug'] ?? $title), 'page'), null),
            'page_type' => $this->choice((string)($payload['page_type'] ?? 'article'), self::PAGE_TYPES, 'article'),
            'status' => $this->choice((string)($payload['status'] ?? 'draft'), ['draft', 'review', 'published', 'archived', 'needs_update'], 'draft'),
            'content_html' => $html,
            'content_text' => $this->contentText($html),
            'content_json' => isset($payload['content_json']) ? json_encode($payload['content_json'], JSON_UNESCAPED_UNICODE) : null,
            'excerpt' => $this->excerpt($html),
            'owner_user_id' => $actorId,
            'last_editor_user_id' => $actorId,
            'sort_order' => (int)($payload['sort_order'] ?? $this->nextPageSort((int)$space['id'], $parent ? (int)$parent['id'] : null)),
            'path' => '',
            'depth' => $parent ? ((int)($parent['depth'] ?? 0) + 1) : 0,
            'client_visible' => (int)($payload['client_visible'] ?? 0),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $page = $this->pageRaw($publicId) ?? [];
        $this->refreshPagePath((int)$page['id']);
        $this->refreshChildrenCount($parent ? (int)$parent['id'] : null);
        if (($page['status'] ?? '') === 'published') {
            $this->legacyAddVersion($publicId, $actorId, 'Initial publish');
        }
        $finalPage = $this->pageRaw($publicId) ?? $page;
        $this->publishPageEvent(ModuleEvents::KNOWLEDGE_PAGE_CREATED, $finalPage, $actorId, $actor);
        return $finalPage;
    }

    /**
     * Fetch a knowledge page by public_id without ACL filtering.
     * Used after create/update to guarantee the caller can read what they just wrote.
     */
    private function pageRaw(string $publicId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.*, s.public_id AS space_public_id, s.title AS space_title, u.full_name AS author_name "
            . "FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id "
            . "LEFT JOIN users u ON u.id = p.owner_user_id "
            . "WHERE p.public_id = :public_id AND p.deleted_at IS NULL LIMIT 1"
        );
        $stmt->execute(['public_id' => $publicId]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($page) ? $page : null;
    }

    public function page(string $publicId, ?array $actor = null, string $minAccess = 'view'): ?array
    {
        [$aclSql, $aclParams] = $this->pageAccessSql('p', 's', $actor, $minAccess);
        $stmt = $this->pdo->prepare("SELECT p.*, s.public_id AS space_public_id, s.title AS space_title, u.full_name AS author_name FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id LEFT JOIN users u ON u.id = p.owner_user_id WHERE p.public_id = :public_id AND p.deleted_at IS NULL AND {$aclSql} LIMIT 1");
        $stmt->execute(['public_id' => $publicId] + $aclParams);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($page) ? $page : null;
    }

    public function recordView(string $pagePublicId, ?int $userId, string $source = 'direct', ?array $actor = null): void
    {
        $page = $this->page($pagePublicId, $actor);
        if (!$page) {
            return;
        }
        $stmt = $this->pdo->prepare('INSERT INTO knowledge_page_views (page_id, user_id, source, viewed_at) VALUES (:page_id, :user_id, :source, :viewed_at)');
        $stmt->execute([
            'page_id' => (int)$page['id'],
            'user_id' => $userId,
            'source' => mb_substr($source !== '' ? $source : 'direct', 0, 32),
            'viewed_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->pdo->prepare('UPDATE knowledge_pages SET views_count = views_count + 1 WHERE id = :id')->execute(['id' => (int)$page['id']]);
    }

    public function updatePage(string $publicId, array $payload, ?int $actorId, ?array $actor = null): array|string|null
    {
        $current = $this->page($publicId, $actor, 'edit');
        if (!$current) {
            return null;
        }
        if (isset($payload['row_version']) && (int)$payload['row_version'] !== (int)($current['row_version'] ?? 1)) {
            return 'ROW_VERSION_CONFLICT';
        }
        $html = array_key_exists('content_html', $payload) || array_key_exists('content', $payload)
            ? $this->sanitizeHtml((string)($payload['content_html'] ?? $payload['content'] ?? ''))
            : (string)($current['content_html'] ?? '');
        $space = isset($payload['space_public_id']) ? $this->resolveSpace((string)$payload['space_public_id'], $actor, 'edit') : null;
        $parent = array_key_exists('parent_public_id', $payload) ? $this->resolvePage((string)$payload['parent_public_id'], $actor, 'edit') : false;
        $params = [
            'title' => trim((string)($payload['title'] ?? $current['title'])),
            'space_id' => $space ? (int)$space['id'] : (int)$current['space_id'],
            'parent_id' => $parent === false ? ($current['parent_id'] ?? null) : ($parent ? (int)$parent['id'] : null),
            'page_type' => $this->choice((string)($payload['page_type'] ?? $current['page_type'] ?? 'article'), self::PAGE_TYPES, 'article'),
            'status' => $this->choice((string)($payload['status'] ?? $current['status'] ?? 'draft'), ['draft', 'review', 'published', 'archived'], 'draft'),
            'content_html' => $html,
            'content_text' => $this->contentText($html),
            'content_json' => array_key_exists('content_json', $payload) ? json_encode($payload['content_json'], JSON_UNESCAPED_UNICODE) : ($current['content_json'] ?? null),
            'excerpt' => $this->excerpt($html),
            'last_editor_user_id' => $actorId,
            'review_due_at' => $this->nullableText($payload['review_due_at'] ?? $current['review_due_at'] ?? null),
            'sort_order' => (int)($payload['sort_order'] ?? $current['sort_order'] ?? 100),
            'depth' => $parent === false ? (int)($current['depth'] ?? 0) : ($parent ? ((int)($parent['depth'] ?? 0) + 1) : 0),
            'client_visible' => (int)(array_key_exists('client_visible', $payload) ? (int)$payload['client_visible'] : (int)($current['client_visible'] ?? 0)),
            'updated_at' => gmdate('Y-m-d H:i:s'),
            'public_id' => $publicId,
        ];        $this->pdo->prepare('UPDATE knowledge_pages SET title = :title, space_id = :space_id, parent_id = :parent_id, page_type = :page_type, status = :status, content_html = :content_html, content_text = :content_text, content_json = :content_json, excerpt = :excerpt, last_editor_user_id = :last_editor_user_id, review_due_at = :review_due_at, sort_order = :sort_order, depth = :depth, client_visible = :client_visible, row_version = row_version + 1, updated_at = :updated_at WHERE public_id = :public_id')->execute($params);
        $page = $this->page($publicId, $actor);
        if ($page) {
            $this->legacyAddVersion($publicId, $actorId, 'Updated page');
        }
        if ($page) {
            $this->refreshPagePath((int)$page['id']);
            $this->refreshChildrenCount(isset($current['parent_id']) ? (int)$current['parent_id'] : null);
            $this->refreshChildrenCount($page['parent_id'] !== null ? (int)$page['parent_id'] : null);
        }
        $updated = $this->page($publicId, $actor);
        if ($updated) {
            $this->publishPageEvent(
                ModuleEvents::KNOWLEDGE_PAGE_UPDATED,
                $updated,
                $actorId,
                $actor,
                ['changed_fields' => array_keys($params)]
            );
        }
        return $updated;
    }


    public function publish(string $publicId, ?int $actorId, string $summary = ''): ?array
    {
        $page = $this->pageRaw($publicId);
        if (!$page) {
            return null;
        }
        $now = gmdate('Y-m-d H:i:s');
        $defaultReviewDue = gmdate('Y-m-d H:i:s', time() + 90 * 86400); // 90 days from now
        $stmt = $this->pdo->prepare("UPDATE knowledge_pages SET status = 'published', review_status = 'approved', published_by_user_id = :actor, published_at = :published_at, reviewed_at = :reviewed_at, review_due_at = COALESCE(review_due_at, :default_review_due), row_version = row_version + 1, updated_at = :updated_at WHERE public_id = :public_id");
        $stmt->execute([
            'actor' => $actorId,
            'published_at' => $now,
            'reviewed_at' => $now,
            'default_review_due' => $defaultReviewDue,
            'updated_at' => $now,
            'public_id' => $publicId,
        ]);
        $this->legacyAddVersion($publicId, $actorId, $summary !== '' ? $summary : 'Published');
        $published = $this->pageRaw($publicId);
        $this->publishPageEvent(ModuleEvents::KNOWLEDGE_PAGE_PUBLISHED, $published, $actorId);
        return $published;
    }

    public function setStatus(string $publicId, string $status, ?int $actorId = null): ?array
    {
        $page = $this->pageRaw($publicId);
        if (!$page) {
            return null;
        }
        $stmt = $this->pdo->prepare('UPDATE knowledge_pages SET status = :status, review_status = :review_status, last_editor_user_id = :actor, row_version = row_version + 1, updated_at = :updated_at WHERE public_id = :public_id');
        $stmt->execute([
            'status' => $status,
            'review_status' => $status === 'review' ? 'pending' : ($status === 'archived' ? 'archived' : null),
            'actor' => $actorId,
            'updated_at' => gmdate('Y-m-d H:i:s'),
            'public_id' => $publicId,
        ]);
        $updated = $this->pageRaw($publicId);
        if ($updated) {
            // Lifecycle events keep their own names; every other status change
            // is a plain update carrying the resulting status.
            $event = $status === 'archived'
                ? ModuleEvents::KNOWLEDGE_PAGE_ARCHIVED
                : ($status === 'published' ? ModuleEvents::KNOWLEDGE_PAGE_PUBLISHED : ModuleEvents::KNOWLEDGE_PAGE_UPDATED);
            $this->publishPageEvent($event, $updated, $actorId);
        }
        return $updated;
    }

    public function deletePage(string $publicId, ?array $actor = null): bool
    {
        $page = $this->pageRaw($publicId);
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('UPDATE knowledge_pages SET deleted_at = :deleted_at, row_version = row_version + 1, updated_at = :updated_at WHERE public_id = :public_id');
        $stmt->execute([
            'deleted_at' => $now,
            'updated_at' => $now,
            'public_id' => $publicId,
        ]);
        $ok = $stmt->rowCount() > 0;
        if ($ok) {
            $actorId = isset($actor['id']) ? (int)$actor['id'] : null;
            $this->publishPageEvent(ModuleEvents::KNOWLEDGE_PAGE_DELETED, $page, $actorId, $actor);
        }
        return $ok;
    }

    public function duplicate(string $publicId, ?int $actorId, ?array $actor = null): ?array
    {
        $page = $this->page($publicId, $actor);
        if (!$page) {
            return null;
        }
        return $this->createPage([
            'space_public_id' => $page['space_public_id'],
            'parent_public_id' => null,
            'title' => 'Копия: ' . (string)$page['title'],
            'page_type' => $page['page_type'],
            'content_html' => $page['content_html'],
            'content_json' => $page['content_json'] ? json_decode((string)$page['content_json'], true) : null,
            'status' => 'draft',
        ], $actorId, $actor);
    }

    public function saveDraft(string $pagePublicId, array $payload, int $userId, ?array $actor = null): array
    {
        $page = $this->page($pagePublicId, $actor, 'edit');
        if (!$page) {
            throw new \RuntimeException('Knowledge page not found');
        }
        $existing = $this->draft($pagePublicId, $userId, $actor);
        $html = $this->sanitizeHtml((string)($payload['content_html'] ?? $payload['content'] ?? $page['content_html'] ?? ''));
        $now = gmdate('Y-m-d H:i:s');
        if ($existing) {
            $stmt = $this->pdo->prepare('UPDATE knowledge_drafts SET title = :title, content_html = :content_html, content_text = :content_text, content_json = :content_json, base_row_version = :base_row_version, autosaved_at = :autosaved_at, updated_at = :updated_at WHERE public_id = :public_id');
            $stmt->execute([
                'title' => trim((string)($payload['title'] ?? $page['title'])),
                'content_html' => $html,
                'content_text' => $this->contentText($html),
                'content_json' => isset($payload['content_json']) ? json_encode($payload['content_json'], JSON_UNESCAPED_UNICODE) : null,
                'base_row_version' => (int)($page['row_version'] ?? 1),
                'autosaved_at' => $now,
                'updated_at' => $now,
                'public_id' => $existing['public_id'],
            ]);
            return $this->draft($pagePublicId, $userId, $actor) ?? $existing;
        }
        $publicId = $this->publicId('kbd');
        $stmt = $this->pdo->prepare('INSERT INTO knowledge_drafts (public_id, page_id, user_id, title, content_html, content_text, content_json, base_row_version, autosaved_at, created_at, updated_at) VALUES (:public_id, :page_id, :user_id, :title, :content_html, :content_text, :content_json, :base_row_version, :autosaved_at, :created_at, :updated_at)');
        $stmt->execute([
            'public_id' => $publicId,
            'page_id' => (int)$page['id'],
            'user_id' => $userId,
            'title' => trim((string)($payload['title'] ?? $page['title'])),
            'content_html' => $html,
            'content_text' => $this->contentText($html),
            'content_json' => isset($payload['content_json']) ? json_encode($payload['content_json'], JSON_UNESCAPED_UNICODE) : null,
            'base_row_version' => (int)($page['row_version'] ?? 1),
            'autosaved_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return $this->draft($pagePublicId, $userId, $actor) ?? [];
    }

    public function draft(string $pagePublicId, int $userId, ?array $actor = null): ?array
    {
        $page = $this->page($pagePublicId, $actor, 'edit');
        if (!$page) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id, public_id, page_id, user_id, title, content_html, content_text, content_json, base_row_version, autosaved_at, created_at, updated_at FROM knowledge_drafts WHERE page_id = :page_id AND user_id = :user_id LIMIT 1');
        $stmt->execute(['page_id' => (int)$page['id'], 'user_id' => $userId]);
        $draft = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($draft) ? $draft : null;
    }

    public function deleteDraft(string $pagePublicId, int $userId, ?array $actor = null): bool
    {
        $page = $this->page($pagePublicId, $actor, 'edit');
        if (!$page) {
            return false;
        }
        $stmt = $this->pdo->prepare('DELETE FROM knowledge_drafts WHERE page_id = :page_id AND user_id = :user_id');
        $stmt->execute(['page_id' => (int)$page['id'], 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public function versions(string $pagePublicId): array
    {
        $page = $this->page($pagePublicId);
        if (!$page) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT id, public_id, page_public_id, version_number, title, change_type, change_note, created_by_display_name, content_hash, created_at FROM knowledge_page_versions WHERE page_id = :page_id AND deleted_at IS NULL ORDER BY version_number DESC');
        $stmt->execute(['page_id' => (int)$page['id']]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // Restore is now handled by KnowledgePageVersionController and service
    public function legacyRestoreVersion(string $pagePublicId, int $versionNumber, ?int $actorId, ?array $actor = null): ?array
    {
        $page = $this->page($pagePublicId, $actor, 'edit');
        if (!$page) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id, public_id, page_id, page_public_id, version_number, title, content, content_text, change_type, change_note, created_by_user_id, created_at FROM knowledge_page_versions WHERE page_id = :page_id AND version_number = :version_number AND deleted_at IS NULL LIMIT 1');
        $stmt->execute(['page_id' => (int)$page['id'], 'version_number' => $versionNumber]);
        $version = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($version)) {
            return null;
        }
        $this->updatePage($pagePublicId, [
            'title' => $version['title'],
            'content_html' => $version['content'] ?? '',
        ], $actorId, $actor);
        $this->legacyAddVersion($pagePublicId, $actorId, 'Restored version ' . $versionNumber);
        return $this->page($pagePublicId);
    }

    // Diff is now handled by KnowledgePageVersionController and service
    public function legacyDiff(string $pagePublicId, int $from, int $to): array
    {
        $versions = [];
        foreach ($this->versions($pagePublicId) as $version) {
            $versions[(int)$version['version_number']] = $version;
        }
        $a = $versions[$from] ?? null;
        $b = $versions[$to] ?? null;
        return [
            'from' => $a,
            'to' => $b,
            'text_changed' => $a && $b ? ((string)($a['content_text'] ?? '') !== (string)($b['content_text'] ?? '')) : false,
        ];
    }

    public function search(string $query, array $filters = [], ?array $actor = null): array
    {
        $query = trim($query);
        if ($query === '') {
            return $this->pages($filters + ['limit' => 20], $actor);
        }
        $filters['q'] = $query;
        return $this->pages($filters + ['limit' => 30], $actor);
    }

    /**
     * Search one page of the knowledge list and return counts for the same
     * filters without the selected status. The list uses those counts for its
     * status tabs, while the filtered total drives the pager.
     *
     * @return array{items: array, pagination: array{page:int,pages:int,total:int,limit:int}, status_counts: array<string,int>}
     */
    public function searchPage(string $query, array $filters = [], ?array $actor = null): array
    {
        $query = trim($query);
        if ($query !== '') {
            $filters['q'] = $query;
        }

        $limit = min(100, max(1, (int)($filters['limit'] ?? 20)));
        $page = max(1, (int)($filters['page'] ?? 1));
        $filters['limit'] = $limit;
        $filters['page'] = $page;

        [$where, $params] = $this->pageWhere($filters, $actor);
        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id WHERE {$where}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $statusFilters = $filters;
        unset($statusFilters['status'], $statusFilters['page'], $statusFilters['limit'], $statusFilters['sort'], $statusFilters['order']);
        [$statusWhere, $statusParams] = $this->pageWhere($statusFilters, $actor);
        $statusStmt = $this->pdo->prepare("SELECT p.status, COUNT(*) AS total FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id WHERE {$statusWhere} GROUP BY p.status");
        $statusStmt->execute($statusParams);
        $statusCounts = ['published' => 0, 'draft' => 0, 'review' => 0, 'needs_update' => 0, 'archived' => 0];
        foreach ($statusStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $status = (string)($row['status'] ?? '');
            if (array_key_exists($status, $statusCounts)) {
                $statusCounts[$status] = (int)$row['total'];
            }
        }

        return [
            'items' => $this->pages($filters, $actor),
            'pagination' => [
                'page' => $page,
                'pages' => max(1, (int)ceil($total / $limit)),
                'total' => $total,
                'limit' => $limit,
            ],
            'status_counts' => $statusCounts,
        ];
    }

    public function popular(int $limit = 10, ?array $actor = null): array
    {
        return $this->pages(['limit' => $limit, 'sort' => 'views_count', 'order' => 'DESC', 'status' => 'published'], $actor);
    }

    public function outdated(int $limit = 10, ?array $actor = null): array
    {
        $limit = max(1, min(100, $limit));
        [$aclSql, $aclParams] = $this->pageAccessSql('p', 's', $actor, 'view');
        $stmt = $this->pdo->prepare("SELECT p.*, s.public_id AS space_public_id, s.title AS space_title FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id WHERE p.deleted_at IS NULL AND p.status = 'published' AND p.review_due_at IS NOT NULL AND p.review_due_at < :now AND {$aclSql} ORDER BY p.review_due_at ASC LIMIT {$limit}");
        $stmt->execute(['now' => gmdate('Y-m-d H:i:s')] + $aclParams);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function templates(array $filters = [], ?array $actor = null): array
    {
        $where = 'is_active = 1';
        $params = [];
        if (!empty($filters['page_type'])) {
            $where .= ' AND page_type = :page_type';
            $params['page_type'] = (string)$filters['page_type'];
        }
        // ACL: non-root users see only global templates (space_id IS NULL)
        // and templates from spaces they have access to.
        if ($actor !== null && !$this->actorBypassesKnowledgeAcl($actor)) {
            [$spaceAclSql, $spaceAclParams] = $this->spaceAccessSql('ks', $actor, 'view');
            $params = array_merge($params, $spaceAclParams);
            $where .= " AND (t.space_id IS NULL OR EXISTS (
                SELECT 1 FROM knowledge_spaces ks
                WHERE ks.id = t.space_id AND ({$spaceAclSql})
            ))";
        }
        $stmt = $this->pdo->prepare("SELECT t.id, t.public_id, t.title, t.page_type, t.description, t.content_html, t.content_json, t.is_system, t.is_active, t.space_id, t.created_by_user_id, t.created_at, t.updated_at FROM knowledge_templates t WHERE {$where} ORDER BY t.is_system DESC, t.title ASC");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function createTemplate(array $payload, ?int $actorId): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $publicId = $this->publicId('kbt');
        $spaceId = !empty($payload['space_id']) ? (int)$payload['space_id'] : null;
        $stmt = $this->pdo->prepare('INSERT INTO knowledge_templates (public_id, title, page_type, description, content_html, content_json, is_system, is_active, space_id, created_by_user_id, created_at, updated_at) VALUES (:public_id, :title, :page_type, :description, :content_html, :content_json, 0, 1, :space_id, :created_by_user_id, :created_at, :updated_at)');
        $stmt->execute([
            'public_id' => $publicId,
            'title' => trim((string)($payload['title'] ?? '')),
            'page_type' => $this->choice((string)($payload['page_type'] ?? 'article'), self::PAGE_TYPES, 'article'),
            'description' => $this->nullableText($payload['description'] ?? null),
            'content_html' => $this->sanitizeHtml((string)($payload['content_html'] ?? '')),
            'content_json' => isset($payload['content_json']) ? json_encode($payload['content_json'], JSON_UNESCAPED_UNICODE) : null,
            'space_id' => $spaceId,
            'created_by_user_id' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return $this->template($publicId) ?? [];
    }

    public function template(string $publicId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, public_id, title, page_type, description, content_html, content_json, is_system, is_active, created_by_user_id, created_at, updated_at FROM knowledge_templates WHERE public_id = :public_id LIMIT 1');
        $stmt->execute(['public_id' => $publicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function linkEntity(string $pagePublicId, string $entityType, string $entityPublicId, string $relationType, ?int $actorId, ?array $actor = null): array
    {
        // Retain the authenticated ACL/workspace context during internal reads.
        $page = $this->page($pagePublicId, $actor);
        if (!$page) {
            throw new \RuntimeException('Knowledge page not found');
        }
        $relation = $relationType !== '' ? $relationType : 'related';
        $existing = $this->pdo->prepare('SELECT id, public_id, page_id, entity_type, entity_public_id, relation_type, created_by_user_id, created_at FROM knowledge_entity_links WHERE page_id = :page_id AND entity_type = :entity_type AND entity_public_id = :entity_public_id LIMIT 1');
        $existing->execute([
            'page_id' => (int)$page['id'],
            'entity_type' => $entityType,
            'entity_public_id' => $entityPublicId,
        ]);
        $existingLink = $existing->fetch(PDO::FETCH_ASSOC);
        if (is_array($existingLink)) {
            return $existingLink;
        }

        $publicId = $this->publicId('kbl');
        $stmt = $this->pdo->prepare('INSERT INTO knowledge_entity_links (public_id, page_id, entity_type, entity_public_id, relation_type, created_by_user_id, created_at) VALUES (:public_id, :page_id, :entity_type, :entity_public_id, :relation_type, :created_by_user_id, :created_at)');
        try {
            $stmt->execute([
                'public_id' => $publicId,
                'page_id' => (int)$page['id'],
                'entity_type' => $entityType,
                'entity_public_id' => $entityPublicId,
                'relation_type' => $relation,
                'created_by_user_id' => $actorId,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (\PDOException $e) {
            // A concurrent request may have won the unique page/entity race.
            $existing->execute([
                'page_id' => (int)$page['id'],
                'entity_type' => $entityType,
                'entity_public_id' => $entityPublicId,
            ]);
            $existingLink = $existing->fetch(PDO::FETCH_ASSOC);
            if (is_array($existingLink)) {
                return $existingLink;
            }
            throw $e;
        }
        $created = $this->pdo->prepare('SELECT id, public_id, page_id, entity_type, entity_public_id, relation_type, created_by_user_id, created_at FROM knowledge_entity_links WHERE public_id = :public_id LIMIT 1');
        $created->execute(['public_id' => $publicId]);
        return $created->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function links(string $pagePublicId, ?array $actor = null): array
    {
        $page = $this->page($pagePublicId, $actor);
        if (!$page) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT id, public_id, page_id, entity_type, entity_public_id, relation_type, created_by_user_id, created_at FROM knowledge_entity_links WHERE page_id = :page_id ORDER BY id DESC');
        $stmt->execute(['page_id' => (int)$page['id']]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function unlinkEntity(string $pagePublicId, string $linkPublicId, array $actor): void
    {
        $page = $this->page($pagePublicId, $actor, 'edit');
        if (!$page) {
            throw new \RuntimeException('Knowledge page not found');
        }
        $stmt = $this->pdo->prepare('DELETE FROM knowledge_entity_links WHERE public_id = :public_id AND page_id = :page_id');
        $stmt->execute([
            'public_id' => $linkPublicId,
            'page_id' => (int)$page['id'],
        ]);
        if ($stmt->rowCount() === 0) {
            throw new \RuntimeException('Knowledge link not found');
        }
    }

    public function linkContext(string $linkPublicId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT l.public_id, p.public_id AS page_public_id FROM knowledge_entity_links l JOIN knowledge_pages p ON p.id = l.page_id WHERE l.public_id = :public_id LIMIT 1');
        $stmt->execute(['public_id' => $linkPublicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function entityPages(string $entityType, string $entityPublicId, ?array $actor = null): array
    {
        // Legacy internal callers omit an actor; preserve their historical
        // behavior while authenticated callers receive actor-scoped results.
        if ($actor === null) {
            $stmt = $this->pdo->prepare("SELECT p.*, s.public_id AS space_public_id, s.title AS space_title, l.relation_type, l.public_id AS link_public_id FROM knowledge_entity_links l JOIN knowledge_pages p ON p.id = l.page_id JOIN knowledge_spaces s ON s.id = p.space_id WHERE l.entity_type = :entity_type AND l.entity_public_id = :entity_public_id AND p.deleted_at IS NULL AND s.visibility = 'public' ORDER BY p.updated_at DESC");
            $stmt->execute(['entity_type' => $entityType, 'entity_public_id' => $entityPublicId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        [$aclSql, $aclParams] = $this->pageAccessSql('p', 's', $actor, 'view');
        $stmt = $this->pdo->prepare("SELECT p.*, s.public_id AS space_public_id, s.title AS space_title, l.relation_type, l.public_id AS link_public_id FROM knowledge_entity_links l JOIN knowledge_pages p ON p.id = l.page_id JOIN knowledge_spaces s ON s.id = p.space_id WHERE l.entity_type = :entity_type AND l.entity_public_id = :entity_public_id AND p.deleted_at IS NULL AND {$aclSql} ORDER BY p.updated_at DESC");
        $stmt->execute(['entity_type' => $entityType, 'entity_public_id' => $entityPublicId] + $aclParams);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Resolve the team(s) related to an entity.
     * - 'project': the project's own team.
     * - 'task': the team of the task's project.
     * - 'client'/'counterparty': teams of the entity's projects (client and
     *   counterparty share the same public_id space after consolidation).
     * - 'contact': teams of the projects of the contact's counterparty/client/company.
     * Returns a list of distinct, non-empty team public_ids (possibly empty).
     */
    public function entityTeamPublicIds(string $entityType, string $entityPublicId): array
    {
        if ($entityType === 'project') {
            $stmt = $this->pdo->prepare("SELECT team_public_id FROM projects WHERE public_id = :id AND team_public_id IS NOT NULL AND team_public_id <> '' LIMIT 1");
            $stmt->execute(['id' => $entityPublicId]);
            $team = trim((string)($stmt->fetchColumn() ?: ''));
            return $team !== '' ? [$team] : [];
        }
        if ($entityType === 'task') {
            $stmt = $this->pdo->prepare("SELECT p.team_public_id FROM tasks t JOIN projects p ON p.id = t.project_id WHERE t.public_id = :id AND p.team_public_id IS NOT NULL AND p.team_public_id <> '' LIMIT 1");
            $stmt->execute(['id' => $entityPublicId]);
            $team = trim((string)($stmt->fetchColumn() ?: ''));
            return $team !== '' ? [$team] : [];
        }
        if ($entityType === 'client' || $entityType === 'counterparty') {
            $stmt = $this->pdo->prepare("SELECT DISTINCT team_public_id FROM projects WHERE client_public_id = :id AND team_public_id IS NOT NULL AND team_public_id <> '' ORDER BY team_public_id ASC");
            $stmt->execute(['id' => $entityPublicId]);
            return $this->columnList($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'team_public_id');
        }
        if ($entityType === 'contact') {
            $stmt = $this->pdo->prepare('SELECT counterparty_id, client_id, company_id FROM contacts WHERE public_id = :id LIMIT 1');
            $stmt->execute(['id' => $entityPublicId]);
            $contact = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $publicIds = [];
            foreach (['counterparty_id' => 'counterparties', 'client_id' => 'clients', 'company_id' => 'companies'] as $column => $table) {
                $referenceId = (int)($contact[$column] ?? 0);
                if ($referenceId <= 0) {
                    continue;
                }
                $ref = $this->pdo->prepare("SELECT public_id FROM {$table} WHERE id = :id LIMIT 1");
                $ref->execute(['id' => $referenceId]);
                $publicId = trim((string)($ref->fetchColumn() ?: ''));
                if ($publicId !== '') {
                    $publicIds[] = $publicId;
                }
            }
            $publicIds = array_values(array_unique($publicIds));
            if ($publicIds === []) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($publicIds), '?'));
            $stmt = $this->pdo->prepare("SELECT DISTINCT team_public_id FROM projects WHERE client_public_id IN ({$placeholders}) AND team_public_id IS NOT NULL AND team_public_id <> '' ORDER BY team_public_id ASC");
            $stmt->execute($publicIds);
            return $this->columnList($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'team_public_id');
        }
        return [];
    }

    /**
     * Single-team convenience wrapper: first related team ('' when none).
     */
    public function entityTeamPublicId(string $entityType, string $entityPublicId): string
    {
        $ids = $this->entityTeamPublicIds($entityType, $entityPublicId);
        return $ids[0] ?? '';
    }

    private function columnList(array $rows, string $column): array
    {
        return array_values(array_filter(array_map(
            fn(array $row): string => trim((string)($row[$column] ?? '')),
            $rows
        ), fn(string $value): bool => $value !== ''));
    }

    public function comments(string $pagePublicId, int $offset = 0, int $limit = 0): array
    {
        $page = $this->pageIdentity($pagePublicId);
        if (!$page) {
            return [];
        }
        $sql = 'SELECT c.*, u.public_id AS user_public_id, u.full_name AS user_name, pu.full_name AS parent_user_name FROM knowledge_comments c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN knowledge_comments pc ON pc.id = c.parent_id LEFT JOIN users pu ON pu.id = pc.user_id WHERE c.page_id = :page_id ORDER BY c.created_at ASC';
        $params = ['page_id' => (int)$page['id']];
        if ($limit > 0) {
            $sql .= ' LIMIT :limit OFFSET :offset';
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(':page_id', $params['page_id'], \PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function addComment(string $pagePublicId, string $body, int $userId, ?string $parentPublicId = null): ?array
    {
        $page = $this->pageIdentity($pagePublicId);
        if (!$page) {
            return null;
        }
        $parentId = null;
        if ($parentPublicId !== null) {
            $pStmt = $this->pdo->prepare('SELECT id FROM knowledge_comments WHERE public_id = :public_id AND page_id = :page_id LIMIT 1');
            $pStmt->execute(['public_id' => $parentPublicId, 'page_id' => (int)$page['id']]);
            $parentId = $pStmt->fetchColumn() ?: null;
        }
        $publicId = $this->publicId('kbc');
        $now = gmdate('Y-m-d H:i:s');
        $body = $this->sanitizeHtml($body);
        $stmt = $this->pdo->prepare('INSERT INTO knowledge_comments (public_id, page_id, parent_id, user_id, body, created_at, updated_at) VALUES (:public_id, :page_id, :parent_id, :user_id, :body, :created_at, :updated_at)');
        $stmt->execute([
            'public_id' => $publicId,
            'page_id' => (int)$page['id'],
            'parent_id' => $parentId,
            'user_id' => $userId,
            'body' => $body,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->pdo->prepare('UPDATE knowledge_pages SET comments_count = comments_count + 1 WHERE id = :id')->execute(['id' => (int)$page['id']]);
        $row = $this->comment($publicId);
        $row['user_public_id'] = null;
        $row['user_name'] = null;
        return $row;
    }

    public function comment(string $publicId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT c.*, u.public_id AS user_public_id, u.full_name AS user_name FROM knowledge_comments c LEFT JOIN users u ON u.id = c.user_id WHERE c.public_id = :public_id LIMIT 1');
        $stmt->execute(['public_id' => $publicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function commentPagePublicId(string $publicId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT p.public_id FROM knowledge_comments c JOIN knowledge_pages p ON p.id = c.page_id WHERE c.public_id = :public_id LIMIT 1');
        $stmt->execute(['public_id' => $publicId]);
        $pagePublicId = $stmt->fetchColumn();
        return $pagePublicId !== false ? (string)$pagePublicId : null;
    }

    public function deleteComment(string $publicId, int $userId): bool
    {
        $comment = $this->comment($publicId);
        if (!$comment) {
            return false;
        }
        $stmt = $this->pdo->prepare('DELETE FROM knowledge_comments WHERE public_id = :public_id AND user_id = :user_id');
        $stmt->execute(['public_id' => $publicId, 'user_id' => $userId]);
        if ($stmt->rowCount() > 0) {
            $this->pdo->prepare('UPDATE knowledge_pages SET comments_count = GREATEST(comments_count - 1, 0) WHERE id = :id')->execute(['id' => (int)$comment['page_id']]);
            return true;
        }
        return false;
    }

    public function resolveComment(string $publicId): bool
    {
        $stmt = $this->pdo->prepare('UPDATE knowledge_comments SET resolved_at = :resolved_at WHERE public_id = :public_id AND resolved_at IS NULL');
        $stmt->execute(['public_id' => $publicId, 'resolved_at' => gmdate('Y-m-d H:i:s')]);
        return $stmt->rowCount() > 0;
    }

    public function reopenComment(string $publicId): bool
    {
        $stmt = $this->pdo->prepare('UPDATE knowledge_comments SET resolved_at = NULL WHERE public_id = :public_id AND resolved_at IS NOT NULL');
        $stmt->execute(['public_id' => $publicId]);
        return $stmt->rowCount() > 0;
    }

    public function isPageFavorited(string $pagePublicId, int $userId): bool
    {
        $page = $this->page($pagePublicId);
        if (!$page) return false;
        $stmt = $this->pdo->prepare('SELECT id FROM favorites WHERE entity_type = :entity_type AND entity_public_id = :entity_public_id AND user_id = :user_id LIMIT 1');
        $stmt->execute(['entity_type' => 'knowledge_page', 'entity_public_id' => $pagePublicId, 'user_id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public function favoritePage(string $pagePublicId, int $userId, ?array $actor = null): ?string
    {
        $page = $this->page($pagePublicId, $actor, 'view');
        if (!$page) return null;
        $stmt = $this->pdo->prepare('SELECT public_id FROM favorites WHERE entity_type = :entity_type AND entity_public_id = :entity_public_id AND user_id = :user_id LIMIT 1');
        $stmt->execute(['entity_type' => 'knowledge_page', 'entity_public_id' => $pagePublicId, 'user_id' => $userId]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) {
            return (string)$existing;
        }
        $publicId = 'fav_' . strtoupper(bin2hex(random_bytes(10)));
        $stmt = $this->pdo->prepare('INSERT INTO favorites (public_id, user_id, entity_type, entity_public_id, created_at) VALUES (:public_id, :user_id, :entity_type, :entity_public_id, :created_at)');
        $stmt->execute(['public_id' => $publicId, 'user_id' => $userId, 'entity_type' => 'knowledge_page', 'entity_public_id' => $pagePublicId, 'created_at' => gmdate('Y-m-d H:i:s')]);
        return $publicId;
    }

    public function unfavoritePage(string $pagePublicId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM favorites WHERE entity_type = :entity_type AND entity_public_id = :entity_public_id AND user_id = :user_id');
        $stmt->execute(['entity_type' => 'knowledge_page', 'entity_public_id' => $pagePublicId, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public function favorites(int $userId, int $limit = 20, int $offset = 0, ?array $actor = null): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        [$aclSql, $aclParams] = $this->pageAccessSql('p', 's', $actor, 'view');
        $stmt = $this->pdo->prepare('SELECT p.id, p.public_id, p.title, p.status, p.page_type, p.updated_at, p.published_at, p.views_count, s.title AS space_title, s.public_id AS space_public_id
            FROM favorites f
            INNER JOIN knowledge_pages p ON p.public_id = f.entity_public_id AND p.deleted_at IS NULL
            LEFT JOIN knowledge_spaces s ON s.id = p.space_id
            WHERE f.entity_type = :entity_type AND f.user_id = :user_id AND ' . $aclSql . '
            ORDER BY f.created_at DESC
            LIMIT :limit OFFSET :offset');
        $stmt->bindValue(':entity_type', 'knowledge_page');
        $stmt->bindValue(':user_id', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
        foreach ($aclParams as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function suggest(string $query, int $limit = 10, ?array $actor = null): array
    {
        $limit = max(1, min(50, $limit));
        $q = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $query) . '%';
        [$aclSql, $aclParams] = $this->pageAccessSql('p', 's', $actor, 'view');
        $stmt = $this->pdo->prepare('SELECT p.public_id, p.title, p.page_type, s.title AS space_title, s.public_id AS space_public_id
            FROM knowledge_pages p
            LEFT JOIN knowledge_spaces s ON s.id = p.space_id
            WHERE p.deleted_at IS NULL AND p.status = :status AND (p.title LIKE :q_title OR p.content_text LIKE :q_content) AND ' . $aclSql . '
            ORDER BY p.views_count DESC, p.updated_at DESC
            LIMIT :limit');
        $stmt->bindValue(':status', 'published');
        $stmt->bindValue(':q_title', $q);
        $stmt->bindValue(':q_content', $q);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        foreach ($aclParams as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function analytics(?array $actor = null): array
    {
        [$pageAclSql, $pageAclParams] = $this->pageAccessSql('p', 's', $actor, 'view');
        [$spaceAclSql, $spaceAclParams] = $this->spaceAccessSql('s', $actor, 'view');
        $pageWhere = 'p.deleted_at IS NULL AND ' . $pageAclSql;
        $stmt = $this->pdo->prepare("SELECT
            COUNT(*) AS total_pages,
            COALESCE(SUM(CASE WHEN p.status = 'published' THEN 1 ELSE 0 END), 0) AS published,
            COALESCE(SUM(CASE WHEN p.status = 'draft' THEN 1 ELSE 0 END), 0) AS drafts,
            COALESCE(SUM(CASE WHEN p.status = 'review' THEN 1 ELSE 0 END), 0) AS review_queue,
            COALESCE(SUM(CASE WHEN p.status = 'archived' THEN 1 ELSE 0 END), 0) AS archived
            FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id WHERE {$pageWhere}
        ");
        $stmt->execute($pageAclParams);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        $stmt = $this->pdo->prepare("SELECT
            COALESCE(SUM(CASE WHEN s.is_archived = 0 THEN 1 ELSE 0 END), 0) AS active_spaces,
            COALESCE(SUM(CASE WHEN s.is_archived = 1 THEN 1 ELSE 0 END), 0) AS archived_spaces
            FROM knowledge_spaces s WHERE {$spaceAclSql}");
        $stmt->execute($spaceAclParams);
        $row += $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        foreach (['total_comments' => 'knowledge_comments', 'total_versions' => 'knowledge_page_versions', 'total_links' => 'knowledge_entity_links'] as $key => $table) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} child
                JOIN knowledge_pages p ON p.id = child.page_id
                JOIN knowledge_spaces s ON s.id = p.space_id WHERE {$pageWhere}");
            $stmt->execute($pageAclParams);
            $row[$key] = (int)$stmt->fetchColumn();
        }
        return $row;
    }

    public function pageSubscriberIds(string $pagePublicId): array
    {
        $stmt = $this->pdo->prepare('SELECT user_id FROM subscriptions WHERE entity_type = :entity_type AND entity_public_id = :entity_public_id');
        $stmt->execute(['entity_type' => 'knowledge_page', 'entity_public_id' => $pagePublicId]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function isPageSubscribed(string $pagePublicId, int $userId): bool
    {
        $page = $this->page($pagePublicId);
        if (!$page) return false;
        $stmt = $this->pdo->prepare('SELECT id FROM subscriptions WHERE entity_type = :entity_type AND entity_public_id = :entity_public_id AND user_id = :user_id LIMIT 1');
        $stmt->execute(['entity_type' => 'knowledge_page', 'entity_public_id' => $pagePublicId, 'user_id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public function subscribePage(string $pagePublicId, int $userId, ?array $actor = null): ?string
    {
        $page = $this->page($pagePublicId, $actor, 'view');
        if (!$page) return null;
        $stmt = $this->pdo->prepare('SELECT public_id FROM subscriptions WHERE entity_type = :entity_type AND entity_public_id = :entity_public_id AND user_id = :user_id LIMIT 1');
        $stmt->execute(['entity_type' => 'knowledge_page', 'entity_public_id' => $pagePublicId, 'user_id' => $userId]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) {
            return (string)$existing;
        }
        $publicId = 'sub_' . strtoupper(bin2hex(random_bytes(10)));
        $stmt = $this->pdo->prepare('INSERT INTO subscriptions (public_id, user_id, entity_type, entity_public_id, created_at) VALUES (:public_id, :user_id, :entity_type, :entity_public_id, :created_at)');
        $stmt->execute(['public_id' => $publicId, 'user_id' => $userId, 'entity_type' => 'knowledge_page', 'entity_public_id' => $pagePublicId, 'created_at' => gmdate('Y-m-d H:i:s')]);
        return $publicId;
    }

    public function unsubscribePage(string $pagePublicId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM subscriptions WHERE entity_type = :entity_type AND entity_public_id = :entity_public_id AND user_id = :user_id');
        $stmt->execute(['entity_type' => 'knowledge_page', 'entity_public_id' => $pagePublicId, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    private function legacyAddVersion(string $pagePublicId, ?int $actorId, string $summary): void
    {
        // Version snapshots are written by the version repository, not by hand:
        // the previous inline INSERT left `content_hash` empty and never advanced
        // `knowledge_pages.last_version_number`, so the page counter disagreed with
        // the versions that actually existed and identical saves kept duplicating
        // snapshots. The repository also rejects a save that changed nothing,
        // exactly like KnowledgePageVersionService::createVersionFromPage().
        (new KnowledgePageVersionRepository($this->pdo))
            ->recordSnapshot($pagePublicId, $actorId, $summary, 'update');
    }

    private function pageWhere(array $filters, ?array $actor = null): array
    {
        $where = ['p.deleted_at IS NULL', 's.is_archived = 0'];
        $params = [];
        [$aclSql, $aclParams] = $this->pageAccessSql('p', 's', $actor, (string)($filters['min_access'] ?? 'view'));
        $where[] = $aclSql;
        $params += $aclParams;
        if (!empty($filters['status'])) {
            $where[] = 'p.status = :status';
            $params['status'] = (string)$filters['status'];
        }
        if (!empty($filters['space_public_id'])) {
            $where[] = 's.public_id = :space_public_id';
            $params['space_public_id'] = (string)$filters['space_public_id'];
        }
        if (!empty($filters['page_type'])) {
            $where[] = 'p.page_type = :page_type';
            $params['page_type'] = (string)$filters['page_type'];
        }
        if (!empty($filters['owner_user_id'])) {
            $where[] = 'p.owner_user_id = :owner_user_id';
            $params['owner_user_id'] = (int)$filters['owner_user_id'];
        }
        if (!empty($filters['q'])) {
            $q = (string)$filters['q'];
            $like = '%' . $q . '%';
            if (strlen($q) >= 4) {
                // Strip all punctuation and MySQL BOOLEAN MODE operators (+ - < > ( ) ~ * " @), keep only unicode letters and numbers
                $words = preg_split('/[^\p{L}\p{N}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY);
                $terms = [];
                if (is_array($words)) {
                    foreach ($words as $w) {
                        $w = trim($w);
                        if (mb_strlen($w) >= 2) {
                            $terms[] = '+' . $w . '*';
                        }
                    }
                }
                if ($terms !== []) {
                    $where[] = 'MATCH(p.title, p.content_text) AGAINST(:q_ft IN BOOLEAN MODE)';
                    $params['q_ft'] = implode(' ', $terms);
                } else {
                    $where[] = '(p.title LIKE :q_title OR p.content_text LIKE :q_content OR s.title LIKE :q_space)';
                    $params['q_title'] = $like;
                    $params['q_content'] = $like;
                    $params['q_space'] = $like;
                }
            } else {
                $where[] = '(p.title LIKE :q_title OR p.content_text LIKE :q_content OR s.title LIKE :q_space)';
                $params['q_title'] = $like;
                $params['q_content'] = $like;
                $params['q_space'] = $like;
            }
        }
        if (!empty($filters['tag_public_id'])) {
            $where[] = 'EXISTS(SELECT 1 FROM entity_tags et2 INNER JOIN tags tg2 ON tg2.id = et2.tag_id WHERE et2.entity_type = :tag_entity_type AND et2.entity_public_id = p.public_id AND tg2.public_id = :tag_public_id)';
            $params['tag_entity_type'] = 'knowledge_page';
            $params['tag_public_id'] = (string)$filters['tag_public_id'];
        }
        return [implode(' AND ', $where), $params];
    }

    private function pageAccessSql(string $pageAlias, string $spaceAlias, ?array $actor, string $minAccess = 'view'): array
    {
        // Pages of a section that sits in the recycle bin stay hidden until it is restored.
        $stateSql = $this->spaceTrashSupported() ? $spaceAlias . '.deleted_at IS NULL' : '1=1';

        $scopeParams = [];
        $scopeSql = $this->organizationScopeSql($spaceAlias, $actor, $scopeParams);
        if ($this->actorBypassesKnowledgeAcl($actor)) {
            return [$scopeSql . ' AND ' . $stateSql, $scopeParams];
        }

        $actorId = $this->actorUserId($actor);
        $rank = $this->accessRank($minAccess);
        $roleIds = $actorId > 0 ? $this->actorRoleIds($actorId) : [];
        $organizationId = (int)($actor['organization_id'] ?? 0);
        $teamIds = $actorId > 0 ? $this->actorTeamIds($actorId, $organizationId > 0 ? $organizationId : null) : [];
        $departmentIds = $actorId > 0 ? $this->actorDepartmentIds($actorId, $organizationId > 0 ? $organizationId : null) : [];
        $ownOnly = $this->actorHasOwnOnlyKnowledgeScope($actor);
        $canReadUnpublished = $this->actorCanReadUnpublishedKnowledge($actor);
        $params = [
            'acl_space_perm_rank' => $rank,
            'acl_page_perm_rank' => $rank,
            'acl_space_owner_user_id' => $actorId,
            'acl_page_owner_user_id' => $actorId,
            'acl_space_perm_user_id' => $actorId,
            'acl_page_perm_user_id' => $actorId,
        ];
        if (!$ownOnly) {
            $params['acl_public_rank'] = $rank;
        }
        if (!$canReadUnpublished) {
            $params['acl_page_status_owner_user_id'] = $actorId;
        }

        $spaceRoleClause = '0=1';
        $pageRoleClause = '0=1';
        if ($roleIds !== []) {
            $spacePlaceholders = [];
            $pagePlaceholders = [];
            foreach ($roleIds as $index => $roleId) {
                $spaceKey = 'acl_space_role_' . $index;
                $pageKey = 'acl_page_role_' . $index;
                $spacePlaceholders[] = ':' . $spaceKey;
                $pagePlaceholders[] = ':' . $pageKey;
                $params[$spaceKey] = $roleId;
                $params[$pageKey] = $roleId;
            }
            $spaceRoleClause = 'perm.subject_type = \'role\' AND perm.subject_id IN (' . implode(',', $spacePlaceholders) . ')';
            $pageRoleClause = 'perm.subject_type = \'role\' AND perm.subject_id IN (' . implode(',', $pagePlaceholders) . ')';
        }

        $spaceTeamClause = '0=1';
        $pageTeamClause = '0=1';
        if ($teamIds !== []) {
            $spacePlaceholders = [];
            $pagePlaceholders = [];
            foreach ($teamIds as $index => $teamId) {
                $spaceKey = 'acl_space_team_' . $index;
                $pageKey = 'acl_page_team_' . $index;
                $spacePlaceholders[] = ':' . $spaceKey;
                $pagePlaceholders[] = ':' . $pageKey;
                $params[$spaceKey] = $teamId;
                $params[$pageKey] = $teamId;
            }
            $spaceTeamClause = 'perm.subject_type = \'team\' AND perm.subject_id IN (' . implode(',', $spacePlaceholders) . ')';
            $pageTeamClause = 'perm.subject_type = \'team\' AND perm.subject_id IN (' . implode(',', $pagePlaceholders) . ')';
        }

        $spaceDepartmentClause = '0=1';
        $pageDepartmentClause = '0=1';
        if ($departmentIds !== []) {
            $spacePlaceholders = [];
            $pagePlaceholders = [];
            foreach ($departmentIds as $index => $departmentId) {
                $spaceKey = 'acl_space_department_' . $index;
                $pageKey = 'acl_page_department_' . $index;
                $spacePlaceholders[] = ':' . $spaceKey;
                $pagePlaceholders[] = ':' . $pageKey;
                $params[$spaceKey] = $departmentId;
                $params[$pageKey] = $departmentId;
            }
            $spaceDepartmentClause = 'perm.subject_type = \'department\' AND perm.subject_id IN (' . implode(',', $spacePlaceholders) . ')';
            $pageDepartmentClause = 'perm.subject_type = \'department\' AND perm.subject_id IN (' . implode(',', $pagePlaceholders) . ')';
        }

        $rankSql = $this->accessRankSql('perm.access_level');
        $defaultRankSql = $this->accessRankSql($spaceAlias . '.default_access_level');
        $publicSql = $ownOnly
            ? '0=1'
            : "({$spaceAlias}.visibility = 'public' AND {$defaultRankSql} >= (0 + :acl_public_rank))";
        $publishedSql = $canReadUnpublished
            ? ''
            : "({$spaceAlias}.visibility <> 'public' OR {$pageAlias}.status = 'published' OR {$pageAlias}.owner_user_id = :acl_page_status_owner_user_id) AND ";
        $sql = "({$stateSql}) AND " . $publishedSql . "(
            {$publicSql}
            OR {$spaceAlias}.owner_user_id = :acl_space_owner_user_id
            OR {$pageAlias}.owner_user_id = :acl_page_owner_user_id
            OR EXISTS (
                SELECT 1 FROM knowledge_space_permissions perm
                WHERE perm.space_id = {$spaceAlias}.id
                  AND {$rankSql} >= (0 + :acl_space_perm_rank)
                  AND ((perm.subject_type = 'user' AND perm.subject_id = :acl_space_perm_user_id) OR ({$spaceRoleClause}) OR ({$spaceTeamClause}) OR ({$spaceDepartmentClause}))
            )
            OR EXISTS (
                SELECT 1 FROM knowledge_page_permissions perm
                WHERE perm.page_id = {$pageAlias}.id
                  AND {$rankSql} >= (0 + :acl_page_perm_rank)
                  AND ((perm.subject_type = 'user' AND perm.subject_id = :acl_page_perm_user_id) OR ({$pageRoleClause}) OR ({$pageTeamClause}) OR ({$pageDepartmentClause}))
            )
        )";

        return [$scopeSql . ' AND (' . $sql . ')', $scopeParams + $params];
    }

    private function spaceAccessSql(string $spaceAlias, ?array $actor, string $minAccess = 'view', ?bool $trashed = false): array
    {
        if (!$this->spaceTrashSupported()) {
            $stateSql = '1=1';
        } else {
            $stateSql = $trashed === null
                ? '1=1'
                : ($trashed
                    ? $spaceAlias . '.deleted_at IS NOT NULL'
                    : $spaceAlias . '.deleted_at IS NULL');
        }

        $scopeParams = [];
        $scopeSql = $this->organizationScopeSql($spaceAlias, $actor, $scopeParams);
        if ($this->actorBypassesKnowledgeAcl($actor)) {
            return [$scopeSql . ' AND ' . $stateSql, $scopeParams];
        }

        $actorId = $this->actorUserId($actor);
        $rank = $this->accessRank($minAccess);
        $roleIds = $actorId > 0 ? $this->actorRoleIds($actorId) : [];
        $organizationId = (int)($actor['organization_id'] ?? 0);
        $teamIds = $actorId > 0 ? $this->actorTeamIds($actorId, $organizationId > 0 ? $organizationId : null) : [];
        $departmentIds = $actorId > 0 ? $this->actorDepartmentIds($actorId, $organizationId > 0 ? $organizationId : null) : [];
        $ownOnly = $this->actorHasOwnOnlyKnowledgeScope($actor);
        $params = [
            'acl_space_owner_user_id' => $actorId,
            'acl_space_perm_rank' => $rank,
            'acl_space_perm_user_id' => $actorId,
        ];
        if (!$ownOnly) {
            $params['acl_space_public_rank'] = $rank;
        }

        $roleClause = '0=1';
        if ($roleIds !== []) {
            $placeholders = [];
            foreach ($roleIds as $index => $roleId) {
                $key = 'acl_space_role_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $roleId;
            }
            $roleClause = 'perm.subject_type = \'role\' AND perm.subject_id IN (' . implode(',', $placeholders) . ')';
        }

        $teamClause = '0=1';
        if ($teamIds !== []) {
            $placeholders = [];
            foreach ($teamIds as $index => $teamId) {
                $key = 'acl_space_team_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $teamId;
            }
            $teamClause = 'perm.subject_type = \'team\' AND perm.subject_id IN (' . implode(',', $placeholders) . ')';
        }

        $departmentClause = '0=1';
        if ($departmentIds !== []) {
            $placeholders = [];
            foreach ($departmentIds as $index => $departmentId) {
                $key = 'acl_space_department_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $departmentId;
            }
            $departmentClause = 'perm.subject_type = \'department\' AND perm.subject_id IN (' . implode(',', $placeholders) . ')';
        }

        $rankSql = $this->accessRankSql('perm.access_level');
        $defaultRankSql = $this->accessRankSql($spaceAlias . '.default_access_level');
        $publicSql = $ownOnly
            ? '0=1'
            : "({$spaceAlias}.visibility = 'public' AND {$defaultRankSql} >= (0 + :acl_space_public_rank))";
        $sql = "({$stateSql}) AND (
            {$publicSql}
            OR {$spaceAlias}.owner_user_id = :acl_space_owner_user_id
            OR EXISTS (
                SELECT 1 FROM knowledge_space_permissions perm
                WHERE perm.space_id = {$spaceAlias}.id
                  AND {$rankSql} >= (0 + :acl_space_perm_rank)
                  AND ((perm.subject_type = 'user' AND perm.subject_id = :acl_space_perm_user_id) OR ({$roleClause}) OR ({$teamClause}) OR ({$departmentClause}))
            )
        )";

        return [$scopeSql . ' AND (' . $sql . ')', $scopeParams + $params];
    }

    /** Add the active workspace boundary before ACL evaluation. */
    private function organizationScopeSql(string $alias, ?array $actor, array &$params): string
    {
        if (!class_exists(\Api\System\Library\Security\ActorPermission::class)) {
            require_once dirname(__DIR__, 2) . '/system/library/security/ActorPermission.php';
        }

        if (is_array($actor)) {
            if (\Api\System\Library\Security\ActorPermission::isPrivileged($actor)) {
                $organizationId = (int)($actor['organization_id'] ?? 0);
                if ($organizationId <= 0 || !$this->columnExists('knowledge_spaces', 'organization_id')) {
                    return '1=1';
                }
                $params['knowledge_organization_id'] = $organizationId;
                return $alias . '.organization_id = :knowledge_organization_id';
            }

            if (array_key_exists('organization_id', $actor) && (int)$actor['organization_id'] <= 0) {
                return '0=1';
            }
        }

        $organizationId = (int)($actor['organization_id'] ?? 0);
        if ($organizationId <= 0 || !$this->columnExists('knowledge_spaces', 'organization_id')) {
            return '1=1';
        }
        $params['knowledge_organization_id'] = $organizationId;
        return $alias . '.organization_id = :knowledge_organization_id';
    }

    private function actorBypassesKnowledgeAcl(?array $actor): bool
    {
        if (!$actor) {
            return false;
        }
        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }
        $permissions = array_map('strval', (array)($actor['permission_codes'] ?? []));
        return in_array('*', $permissions, true) || in_array('knowledge.admin', $permissions, true);
    }

    /**
     * knowledge.view opens every public space of the workspace. When a role
     * carries knowledge.own_only, only owned and explicitly granted spaces and
     * pages are visible; the public default branch is removed from both ACL
     * queries. Root/knowledge.admin keep the existing bypass.
     */
    private function actorHasOwnOnlyKnowledgeScope(?array $actor): bool
    {
        if (!is_array($actor) || $actor === []) {
            return false;
        }
        if (!class_exists(\Api\System\Library\Security\ActorPermission::class)) {
            require_once dirname(__DIR__, 2) . '/system/library/security/ActorPermission.php';
        }

        return \Api\System\Library\Security\ActorPermission::hasKnowledgeOwnOnlyScope($actor);
    }

    /**
     * Draft, review and archived pages are working material, not published
     * knowledge. Only actors that can actually edit/review/manage pages may
     * enumerate them; everybody else sees published pages plus their own
     * pages (the owner needs to continue working on a draft created by them).
     */
    private function actorCanReadUnpublishedKnowledge(?array $actor): bool
    {
        if (!is_array($actor) || $actor === []) {
            return false;
        }
        if ($this->actorBypassesKnowledgeAcl($actor)) {
            return true;
        }
        $codes = array_map('strval', (array)($actor['permission_codes'] ?? []));
        foreach (['knowledge.edit', 'knowledge.publish', 'knowledge.manage', 'knowledge.review'] as $code) {
            if (in_array($code, $codes, true)) {
                return true;
            }
        }
        return false;
    }

    private function actorUserId(?array $actor): int
    {
        if (!$actor) {
            return 0;
        }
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

    private function actorRoleIds(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT role_id FROM user_roles WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        return array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    }

    private function actorTeamIds(int $userId, ?int $organizationId = null): array
    {
        if ($userId <= 0) {
            return [];
        }
        static $cache = [];
        $cacheKey = $userId . ':' . (string)($organizationId ?? 0);
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }
        $sql = 'SELECT id FROM teams WHERE (manager_user_id = :uid1 OR created_by_user_id = :uid2 OR FIND_IN_SET(:uid3, COALESCE(member_user_ids, \'\')) > 0)';
        $params = ['uid1' => $userId, 'uid2' => $userId, 'uid3' => $userId];
        if ($organizationId !== null && $organizationId > 0) {
            $sql .= ' AND organization_id = :organization_id';
            $params['organization_id'] = $organizationId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $ids = array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
        $cache[$cacheKey] = $ids;
        return $ids;
    }

    private function actorDepartmentIds(int $userId, ?int $organizationId = null): array
    {
        if ($userId <= 0) {
            return [];
        }
        static $cache = [];
        $cacheKey = $userId . ':' . (string)($organizationId ?? 0);
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }
        $stmt = $this->pdo->prepare('SELECT id FROM departments WHERE manager_user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $cache[$cacheKey] = $ids;
        return $ids;
    }

    private function resolvePermissionSubjectId(string $subjectType, int $subjectId, string $subjectPublicId): int
    {
        if ($subjectId > 0) {
            return $subjectId;
        }
        $publicId = trim($subjectPublicId);
        if ($publicId === '') {
            return 0;
        }
        $tables = [
            'user' => 'users',
            'role' => 'roles',
            'team' => 'teams',
            'department' => 'departments',
        ];
        $table = $tables[$subjectType] ?? '';
        if ($table === '') {
            return 0;
        }
        $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE public_id = :public_id LIMIT 1");
        $stmt->execute(['public_id' => $publicId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function pageIdentity(string $publicId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, public_id, space_id FROM knowledge_pages WHERE public_id = :public_id AND deleted_at IS NULL LIMIT 1');
        $stmt->execute(['public_id' => $publicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function decodeIdList(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', $decoded), static fn(int $id): bool => $id > 0)));
    }

    private function accessRank(string $level): int
    {
        return self::ACCESS_RANK[$level] ?? self::ACCESS_RANK['view'];
    }

    private function accessRankSql(string $expr): string
    {
        return "CASE {$expr}
            WHEN 'owner' THEN 50
            WHEN 'manage' THEN 40
            WHEN 'edit' THEN 30
            WHEN 'comment' THEN 20
            WHEN 'view' THEN 10
            ELSE 0
        END";
    }

    private function buildTree(array $rows, ?int $parentId, int $level, int $maxDepth): array
    {
        if ($level >= $maxDepth) {
            return [];
        }
        $items = [];
        foreach ($rows as $row) {
            $rowParent = $row['parent_id'] === null ? null : (int)$row['parent_id'];
            if ($rowParent !== $parentId) {
                continue;
            }
            $row['children'] = $this->buildTree($rows, (int)$row['id'], $level + 1, $maxDepth);
            $items[] = $row;
        }
        return $items;
    }

    private function resolveSpace(string $publicId, ?array $actor = null, string $minAccess = 'view'): ?array
    {
        if ($publicId === '') {
            return null;
        }
        return $this->space($publicId, $actor, $minAccess);
    }

    private function resolvePage(string $publicId, ?array $actor = null, string $minAccess = 'view'): ?array
    {
        return $publicId !== '' ? $this->page($publicId, $actor, $minAccess) : null;
    }

    private function countPages(int $spaceId, ?array $actor = null): int
    {
        [$aclSql, $aclParams] = $this->pageAccessSql('p', 's', $actor, 'view');
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id WHERE p.space_id = :space_id AND p.deleted_at IS NULL AND {$aclSql}");
        $stmt->execute(['space_id' => $spaceId] + $aclParams);
        return (int)$stmt->fetchColumn();
    }

    private function totals(?array $actor = null): array
    {
        [$spaceAclSql, $spaceAclParams] = $this->spaceAccessSql('s', $actor, 'view');
        [$pageAclSql, $pageAclParams] = $this->pageAccessSql('p', 's', $actor, 'view');
        $spaces = $this->pdo->prepare("SELECT COUNT(*) FROM knowledge_spaces s WHERE s.is_archived = 0 AND {$spaceAclSql}");
        $spaces->execute($spaceAclParams);
        $pageCount = function (string $extraWhere = '') use ($pageAclSql, $pageAclParams): int {
            $sql = "SELECT COUNT(*) FROM knowledge_pages p JOIN knowledge_spaces s ON s.id = p.space_id WHERE p.deleted_at IS NULL AND {$pageAclSql}";
            if ($extraWhere !== '') {
                $sql .= ' AND ' . $extraWhere;
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($pageAclParams);
            return (int)$stmt->fetchColumn();
        };
        return [
            'spaces' => (int)$spaces->fetchColumn(),
            'pages' => $pageCount(),
            'published' => $pageCount("p.status = 'published'"),
            'drafts' => $pageCount("p.status = 'draft'"),
        ];
    }

    // ── Batch import methods (Confluence migration support) ──

    public function createSpaceWithSource(array $payload, ?int $actorId, ?array $actor = null): array
    {
        $organizationId = (int)($actor['organization_id'] ?? 0);
        if ($organizationId < 1 || !$this->columnExists('knowledge_spaces', 'organization_id')) {
            throw new \RuntimeException('KNOWLEDGE_WORKSPACE_REQUIRED');
        }
        $now = gmdate('Y-m-d H:i:s');
        $publicId = $this->publicId('kbs');
        $title = trim((string)($payload['title'] ?? ''));
        $slug = $this->uniqueSlug('knowledge_spaces', $this->slug((string)($payload['slug'] ?? $title), 'space'), null);
        $parentId = null;
        if (!empty($payload['parent_public_id'])) {
            $parent = $this->resolveSpace((string)$payload['parent_public_id'], $actor, 'view');
            if (!$parent || (int)($parent['organization_id'] ?? 0) !== $organizationId) {
                throw new \RuntimeException('KNOWLEDGE_PARENT_SPACE_INVALID');
            }
            $parentId = (int)$parent['id'];
        } elseif (!empty($payload['parent_id'])) {
            $parentLookup = $this->pdo->prepare('SELECT public_id FROM knowledge_spaces WHERE id = :id AND organization_id = :organization LIMIT 1');
            $parentLookup->execute(['id' => (int)$payload['parent_id'], 'organization' => $organizationId]);
            $parentPublicId = $parentLookup->fetchColumn();
            $parent = $parentPublicId !== false ? $this->resolveSpace((string)$parentPublicId, $actor, 'view') : null;
            if (!$parent || (int)($parent['organization_id'] ?? 0) !== $organizationId) {
                throw new \RuntimeException('KNOWLEDGE_PARENT_SPACE_INVALID');
            }
            $parentId = (int)$parent['id'];
        }
        $hasParentCol = $this->columnExists('knowledge_spaces', 'parent_id');
        if ($hasParentCol) {
            $stmt = $this->pdo->prepare('INSERT INTO knowledge_spaces (public_id, organization_id, title, slug, description, icon, color, owner_user_id, visibility, default_access_level, parent_id, sort_order, source_type, source_id, source_url, source_payload_json, created_at, updated_at) VALUES (:public_id, :organization_id, :title, :slug, :description, :icon, :color, :owner_user_id, :visibility, :default_access_level, :parent_id, :sort_order, :source_type, :source_id, :source_url, :source_payload_json, :created_at, :updated_at)');
        } else {
            throw new \RuntimeException('KNOWLEDGE_WORKSPACE_SCHEMA_REQUIRED');
        }
        $params = [
            'public_id' => $publicId,
            'organization_id' => $organizationId,
            'title' => $title,
            'slug' => $slug,
            'description' => $this->nullableText($payload['description'] ?? null),
            'icon' => $this->nullableShort($payload['icon'] ?? 'book-open', 64),
            'color' => $this->nullableShort($payload['color'] ?? '#0f8f72', 32),
            'owner_user_id' => $actorId,
            'visibility' => $this->choice((string)($payload['visibility'] ?? 'private'), ['public', 'restricted', 'private'], 'private'),
            'default_access_level' => $this->choice((string)($payload['default_access_level'] ?? 'view'), ['view', 'comment', 'edit'], 'view'),
            'sort_order' => (int)($payload['sort_order'] ?? 100),
            'source_type' => $this->nullableShort($payload['source_type'] ?? null, 64),
            'source_id' => $this->nullableShort($payload['source_id'] ?? null, 255),
            'source_url' => $this->nullableShort($payload['source_url'] ?? null, 2048),
            'source_payload_json' => isset($payload['source_payload_json']) ? json_encode($payload['source_payload_json'], JSON_UNESCAPED_UNICODE) : null,
            'created_at' => (string)($payload['created_at'] ?? $now),
            'updated_at' => (string)($payload['updated_at'] ?? $now),
        ];
        if ($hasParentCol) {
            $params['parent_id'] = $parentId;
        }        $stmt->execute($params);
        return $this->spaceRaw($publicId) ?? [];
    }


    public function updateSpaceSource(string $publicId, array $source): ?array
    {
        // Internal bookkeeping for the migration services, which run without an
        // actor; an ACL-filtered lookup reported a private space as missing.
        $current = $this->spaceRaw($publicId);
        if (!$current) {
            return null;
        }
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('UPDATE knowledge_spaces SET source_type = :source_type, source_id = :source_id, source_url = :source_url, source_payload_json = :source_payload_json, row_version = row_version + 1, updated_at = :updated_at WHERE public_id = :public_id');
        $stmt->execute([
            'source_type' => $this->nullableShort($source['source_type'] ?? null, 64),
            'source_id' => $this->nullableShort($source['source_id'] ?? null, 255),
            'source_url' => $this->nullableShort($source['source_url'] ?? null, 2048),
            'source_payload_json' => isset($source['source_payload_json']) ? json_encode($source['source_payload_json'], JSON_UNESCAPED_UNICODE) : null,
            'updated_at' => $now,
            'public_id' => $publicId,
        ]);
        return $this->spaceRaw($publicId);
    }

    public function createPageShell(array $payload, ?int $actorId, ?array $actor = null): array
    {
        $organizationId = (int)($actor['organization_id'] ?? 0);
        if ($organizationId < 1 || !$this->columnExists('knowledge_pages', 'organization_id')) {
            throw new \RuntimeException('KNOWLEDGE_WORKSPACE_REQUIRED');
        }
        $space = !empty($payload['space_public_id'])
            ? $this->resolveSpace((string)$payload['space_public_id'], $actor, 'edit')
            : null;
        if (!$space) {
            throw new \RuntimeException('Knowledge space with edit access is required');
        }
        $parent = !empty($payload['parent_public_id'])
            ? $this->resolvePage((string)$payload['parent_public_id'], $actor, 'edit')
            : null;
        if (!empty($payload['parent_public_id']) && (
            !$parent
            || (int)($parent['organization_id'] ?? 0) !== $organizationId
            || (int)($parent['space_id'] ?? 0) !== (int)$space['id']
        )) {
            throw new \RuntimeException('KNOWLEDGE_PARENT_PAGE_INVALID');
        }
        $title = trim((string)($payload['title'] ?? ''));
        $now = gmdate('Y-m-d H:i:s');
        $publicId = $this->publicId('kbp');

        $stmt = $this->pdo->prepare('INSERT INTO knowledge_pages (public_id, organization_id, space_id, parent_id, title, slug, page_type, status, sort_order, path, depth, owner_user_id, last_editor_user_id, source_type, source_id, source_url, source_payload_json, created_at, updated_at) VALUES (:public_id, :organization_id, :space_id, :parent_id, :title, :slug, :page_type, :status, :sort_order, :path, :depth, :owner_user_id, :last_editor_user_id, :source_type, :source_id, :source_url, :source_payload_json, :created_at, :updated_at)');
        $stmt->execute([
            'public_id' => $publicId,
            'organization_id' => $organizationId,
            'space_id' => (int)$space['id'],
            'parent_id' => $parent ? (int)$parent['id'] : null,
            'title' => $title,
            'slug' => $this->uniquePageSlug((int)$space['id'], $this->slug((string)($payload['slug'] ?? $title), 'page'), null),
            'page_type' => $this->choice((string)($payload['page_type'] ?? 'article'), self::PAGE_TYPES, 'article'),
            'status' => $this->choice((string)($payload['status'] ?? 'draft'), ['draft', 'review', 'published', 'archived', 'needs_update'], 'draft'),
            'sort_order' => (int)($payload['sort_order'] ?? 0),
            'path' => '',
            'depth' => $parent ? ((int)($parent['depth'] ?? 0) + 1) : 0,
            'owner_user_id' => $actorId,
            'last_editor_user_id' => $actorId,
            'source_type' => $this->nullableShort($payload['source_type'] ?? null, 64),
            'source_id' => $this->nullableShort($payload['source_id'] ?? null, 255),
            'source_url' => $this->nullableShort($payload['source_url'] ?? null, 2048),
            'source_payload_json' => isset($payload['source_payload_json']) ? json_encode($payload['source_payload_json'], JSON_UNESCAPED_UNICODE) : null,
            'created_at' => (string)($payload['created_at'] ?? $now),
            'updated_at' => (string)($payload['updated_at'] ?? $now),
        ]);
        $page = $this->pageRaw($publicId) ?? [];
        $this->refreshPagePath((int)$page['id']);
        $this->refreshChildrenCount($parent ? (int)$parent['id'] : null);
        $authorizedPage = $this->page($publicId, $actor, 'edit');
        if (!$authorizedPage || (int)($authorizedPage['organization_id'] ?? 0) !== $organizationId) {
            throw new \RuntimeException('KNOWLEDGE_WORKSPACE_ACCESS_LOST');
        }
        return $authorizedPage;
    }

    public function updatePageParent(string $publicId, ?string $parentPublicId, ?array $actor = null): ?array
    {
        $current = $this->page($publicId, $actor, 'edit');
        if (!$current) {
            return null;
        }
        $parent = $parentPublicId !== null ? $this->resolvePage($parentPublicId, $actor, 'edit') : null;
        $now = gmdate('Y-m-d H:i:s');
        $this->pdo->prepare('UPDATE knowledge_pages SET parent_id = :parent_id, depth = :depth, row_version = row_version + 1, updated_at = :updated_at WHERE public_id = :public_id')->execute([
            'parent_id' => $parent ? (int)$parent['id'] : null,
            'depth' => $parent ? ((int)($parent['depth'] ?? 0) + 1) : 0,
            'updated_at' => $now,
            'public_id' => $publicId,
        ]);
        $this->refreshPagePath((int)$current['id']);
        $this->refreshChildrenCount(isset($current['parent_id']) ? (int)$current['parent_id'] : null);
        $this->refreshChildrenCount($parent ? (int)$parent['id'] : null);
        return $this->page($publicId);
    }

    public function batchPublish(string $publicId, ?int $actorId, bool $silent = false, ?array $actor = null): ?array
    {
        $organizationId = (int)($actor['organization_id'] ?? 0);
        if ($organizationId < 1) return null;
        $page = $this->page($publicId, $actor, 'edit');
        if (!$page) {
            return null;
        }
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("UPDATE knowledge_pages SET status = 'published', review_status = 'approved', published_by_user_id = :actor, published_at = :published_at, reviewed_at = :reviewed_at, row_version = row_version + 1, updated_at = :updated_at WHERE public_id = :public_id AND organization_id = :organization");
        $stmt->execute([
            'actor' => $actorId,
            'published_at' => !$silent ? $now : ((string)($page['published_at'] ?? $now)),
            'reviewed_at' => $now,
            'updated_at' => $now,
            'public_id' => $publicId,
            'organization' => $organizationId,
        ]);
        if (!$silent) {
            $this->legacyAddVersion($publicId, $actorId, 'Imported and published');
        }
        return $this->page($publicId, $actor);
    }

    public function findPageBySource(string $sourceType, string $sourceId, ?array $actor = null): ?array
    {
        $organizationId = (int)($actor['organization_id'] ?? 0);
        if ($organizationId < 1 || !$this->columnExists('knowledge_pages', 'organization_id')) return null;
        $stmt = $this->pdo->prepare('SELECT public_id FROM knowledge_pages WHERE organization_id = :organization AND source_type = :source_type AND source_id = :source_id AND deleted_at IS NULL LIMIT 1');
        $stmt->execute(['organization' => $organizationId, 'source_type' => $sourceType, 'source_id' => $sourceId]);
        $publicId = $stmt->fetchColumn();
        if ($publicId === false) {
            return null;
        }
        return $this->page((string)$publicId, $actor);
    }

    public function findSpaceBySource(string $sourceType, string $sourceId, ?array $actor = null): ?array
    {
        $organizationId = (int)($actor['organization_id'] ?? 0);
        if ($organizationId < 1 || !$this->columnExists('knowledge_spaces', 'organization_id')) return null;
        $stmt = $this->pdo->prepare('SELECT public_id FROM knowledge_spaces WHERE organization_id = :organization AND source_type = :source_type AND source_id = :source_id LIMIT 1');
        $stmt->execute(['organization' => $organizationId, 'source_type' => $sourceType, 'source_id' => $sourceId]);
        $publicId = $stmt->fetchColumn();
        if ($publicId === false) {
            return null;
        }
        // Source sync is internal (migration services): read the row without the
        // actor ACL, otherwise a private space is reported as not yet imported and
        // a re-run creates a duplicate.
        $space = $this->spaceRaw((string)$publicId);
        return is_array($space) && (int)($space['organization_id'] ?? 0) === $organizationId ? $space : null;
    }

    // ── Page Properties ──

    public function pageProperties(string $pagePublicId): array
    {
        $page = $this->pageIdentity($pagePublicId);
        if (!$page) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT id, page_id, property_key, property_value, property_type, source_type, source_id, sort_order, created_at, updated_at FROM knowledge_page_properties WHERE page_id = :page_id ORDER BY sort_order ASC, property_key ASC');
        $stmt->execute(['page_id' => (int)$page['id']]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function setPageProperty(string $pagePublicId, string $key, mixed $value, string $type = 'string', ?string $sourceType = null, ?string $sourceId = null): ?array
    {
        $page = $this->pageIdentity($pagePublicId);
        if (!$page) {
            return null;
        }
        $now = gmdate('Y-m-d H:i:s');
        $jsonValue = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);
        $stmt = $this->pdo->prepare('INSERT INTO knowledge_page_properties (page_id, property_key, property_value, property_type, source_type, source_id, sort_order, created_at, updated_at) VALUES (:page_id, :pkey, :pvalue, :ptype, :stype, :sid, 0, :created_at, :updated_at) ON DUPLICATE KEY UPDATE property_value = :pvalue2, property_type = :ptype2, source_type = :stype2, source_id = :sid2, updated_at = :updated_at2');
        $stmt->execute([
            'page_id' => (int)$page['id'],
            'pkey' => $key,
            'pvalue' => $jsonValue,
            'ptype' => $type,
            'stype' => $sourceType,
            'sid' => $sourceId,
            'created_at' => $now,
            'updated_at' => $now,
            'pvalue2' => $jsonValue,
            'ptype2' => $type,
            'stype2' => $sourceType,
            'sid2' => $sourceId,
            'updated_at2' => $now,
        ]);
        $stmt = $this->pdo->prepare('SELECT id, page_id, property_key, property_value, property_type, source_type, source_id, sort_order, created_at, updated_at FROM knowledge_page_properties WHERE page_id = :page_id AND property_key = :pkey LIMIT 1');
        $stmt->execute(['page_id' => (int)$page['id'], 'pkey' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function deletePageProperty(string $pagePublicId, string $key): bool
    {
        $page = $this->pageIdentity($pagePublicId);
        if (!$page) {
            return false;
        }
        $stmt = $this->pdo->prepare('DELETE FROM knowledge_page_properties WHERE page_id = :page_id AND property_key = :pkey');
        $stmt->execute(['page_id' => (int)$page['id'], 'pkey' => $key]);
        return $stmt->rowCount() > 0;
    }

    // ── Comments with source metadata ──

    public function addCommentWithSource(string $pagePublicId, string $body, int $userId, array $source = [], ?string $parentPublicId = null, ?array $actor = null): ?array
    {
        $organizationId = (int)($actor['organization_id'] ?? 0);
        if ($organizationId < 1 || !$this->columnExists('knowledge_comments', 'organization_id')) {
            return null;
        }
        foreach (['source_type', 'source_id', 'source_author_name', 'source_created_at', 'anchor_text', 'anchor_path', 'is_inline'] as $column) {
            if (!$this->columnExists('knowledge_comments', $column)) {
                throw new \RuntimeException('KNOWLEDGE_COMMENT_SOURCE_SCHEMA_REQUIRED');
            }
        }
        $sourceType = $this->nullableShort($source['source_type'] ?? null, 64);
        $sourceId = $this->nullableShort($source['source_id'] ?? null, 255);
        $idempotent = $sourceType !== null && $sourceType !== '' && $sourceId !== null && $sourceId !== '';
        $savepoint = 'knowledge_comment_source_write';
        $ownsTransaction = !$this->pdo->inTransaction();
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $page = null;
        if ($ownsTransaction) {
            $this->pdo->beginTransaction();
        } elseif ($driver === 'sqlsrv') {
            $this->pdo->exec('SAVE TRANSACTION ' . $savepoint);
        } else {
            $this->pdo->exec('SAVEPOINT ' . $savepoint);
        }

        try {
            // Recheck and hold workspace membership after opening the
            // transaction/savepoint. The row lock serializes a concurrent
            // membership revoke with this write; SQLite's no-op UPDATE obtains
            // its database write lock before the authorization read.
            if (!$this->lockWorkspaceMembership($actor, $organizationId)) {
                if ($ownsTransaction && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                } elseif (!$ownsTransaction && $driver !== 'sqlsrv') {
                    $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                    $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
                } elseif (!$ownsTransaction) {
                    $this->pdo->exec('ROLLBACK TRANSACTION ' . $savepoint);
                }
                return null;
            }
            $page = $this->page($pagePublicId, $actor, 'edit');
            if (!$page || (int)($page['organization_id'] ?? 0) !== $organizationId) {
                if ($ownsTransaction && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                } elseif (!$ownsTransaction && $driver !== 'sqlsrv') {
                    $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                    $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
                } elseif (!$ownsTransaction) {
                    $this->pdo->exec('ROLLBACK TRANSACTION ' . $savepoint);
                }
                return null;
            }
            if ($idempotent) {
                $existing = $this->pdo->prepare('SELECT comment_id FROM knowledge_comment_sources WHERE organization_id = :organization AND page_id = :page_id AND source_type = :source_type AND source_id = :source_id LIMIT 1');
                $existing->execute(['organization' => $organizationId, 'page_id' => (int)$page['id'], 'source_type' => $sourceType, 'source_id' => $sourceId]);
                $existingId = $existing->fetchColumn();
                if ($existingId !== false) {
                    $existingComment = $this->pdo->prepare('SELECT public_id FROM knowledge_comments WHERE id = :id AND organization_id = :organization AND page_id = :page_id LIMIT 1');
                    $existingComment->execute(['id' => (int)$existingId, 'organization' => $organizationId, 'page_id' => (int)$page['id']]);
                    $existingPublicId = $existingComment->fetchColumn();
                    if ($existingPublicId !== false) {
                        if ($ownsTransaction) {
                            $this->pdo->commit();
                        } elseif ($driver !== 'sqlsrv') {
                            $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
                        }
                        $row = $this->comment((string)$existingPublicId);
                        if (is_array($row)) {
                            $row['user_public_id'] = null;
                            $row['user_name'] = null;
                        }
                        return $row;
                    }
                    // Deletion of an imported comment must not leave a stale
                    // derived identity that blocks restoring it on a later sync.
                    $this->pdo->prepare('DELETE FROM knowledge_comment_sources WHERE organization_id = :organization AND page_id = :page_id AND source_type = :source_type AND source_id = :source_id')->execute(['organization' => $organizationId, 'page_id' => (int)$page['id'], 'source_type' => $sourceType, 'source_id' => $sourceId]);
                }
            }
            $parentId = null;
            if ($parentPublicId !== null) {
                $pStmt = $this->pdo->prepare('SELECT id FROM knowledge_comments WHERE public_id = :public_id AND page_id = :page_id AND organization_id = :organization LIMIT 1');
                $pStmt->execute(['public_id' => $parentPublicId, 'page_id' => (int)$page['id'], 'organization' => $organizationId]);
                $parentId = $pStmt->fetchColumn() ?: null;
            }
            $publicId = $this->publicId('kbc');
            $now = gmdate('Y-m-d H:i:s');
            $bodyClean = $this->sanitizeHtml($body);
            $stmt = $this->pdo->prepare('INSERT INTO knowledge_comments (organization_id, public_id, page_id, parent_id, user_id, body, source_type, source_id, source_author_name, source_created_at, anchor_text, anchor_path, is_inline, created_at, updated_at) VALUES (:organization, :public_id, :page_id, :parent_id, :user_id, :body, :source_type, :source_id, :source_author_name, :source_created_at, :anchor_text, :anchor_path, :is_inline, :created_at, :updated_at)');
            $stmt->execute([
                'organization' => $organizationId,
                'public_id' => $publicId,
                'page_id' => (int)$page['id'],
                'parent_id' => $parentId,
                'user_id' => $userId,
                'body' => $bodyClean,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'source_author_name' => $this->nullableShort($source['source_author_name'] ?? null, 255),
                'source_created_at' => $source['source_created_at'] ?? null,
                'anchor_text' => $this->nullableShort($source['anchor_text'] ?? null, 500),
                'anchor_path' => $this->nullableShort($source['anchor_path'] ?? null, 500),
                'is_inline' => !empty($source['is_inline']) ? 1 : 0,
                'created_at' => (string)($source['source_created_at'] ?? $now),
                'updated_at' => $now,
            ]);
            $commentId = (int)$this->pdo->lastInsertId();
            if ($idempotent) {
                $this->pdo->prepare('INSERT INTO knowledge_comment_sources (organization_id, page_id, source_type, source_id, comment_id, created_at) VALUES (:organization, :page_id, :source_type, :source_id, :comment_id, :created_at)')->execute([
                    'organization' => $organizationId,
                    'page_id' => (int)$page['id'],
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'comment_id' => $commentId,
                    'created_at' => $now,
                ]);
            }
            $this->pdo->prepare('UPDATE knowledge_pages SET comments_count = comments_count + 1 WHERE id = :id AND organization_id = :organization')->execute(['id' => (int)$page['id'], 'organization' => $organizationId]);
            if ($ownsTransaction) {
                $this->pdo->commit();
            } elseif ($driver !== 'sqlsrv') {
                $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            $row = $this->comment($publicId);
            if (is_array($row)) {
                $row['user_public_id'] = null;
                $row['user_name'] = null;
            }
            return $row;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            } elseif (!$ownsTransaction && $driver === 'sqlsrv') {
                $this->pdo->exec('ROLLBACK TRANSACTION ' . $savepoint);
            } elseif (!$ownsTransaction) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            // Another worker may have committed the same source identity first.
            if ($idempotent && is_array($page)) {
                $existing = $this->pdo->prepare('SELECT c.public_id FROM knowledge_comment_sources s JOIN knowledge_comments c ON c.id = s.comment_id AND c.organization_id = s.organization_id AND c.page_id = s.page_id WHERE s.organization_id = :organization AND s.page_id = :page_id AND s.source_type = :source_type AND s.source_id = :source_id LIMIT 1');
                $existing->execute(['organization' => $organizationId, 'page_id' => (int)$page['id'], 'source_type' => $sourceType, 'source_id' => $sourceId]);
                $existingPublicId = $existing->fetchColumn();
                if ($existingPublicId !== false) {
                    $row = $this->comment((string)$existingPublicId);
                    if (is_array($row)) {
                        $row['user_public_id'] = null;
                        $row['user_name'] = null;
                        return $row;
                    }
                }
            }
            throw $e;
        }
    }

    public function reindexPage(int $pageId, ?int $organizationId = null): void
    {
        if ($pageId < 1 || ($organizationId !== null && $organizationId < 1)) return;
        $scope = $organizationId !== null ? ' AND p.organization_id = :organization' : '';
        $stmt = $this->pdo->prepare('SELECT p.id, p.organization_id, p.space_id, p.title, p.content_text, p.status, p.page_type, p.updated_at FROM knowledge_pages p WHERE p.id = :id' . $scope . ' LIMIT 1');
        $params = ['id' => $pageId];
        if ($organizationId !== null) $params['organization'] = $organizationId;
        $stmt->execute($params);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($page)) {
            return;
        }
        // Gather tags
        $tagStmt = $this->pdo->prepare("SELECT t.title FROM entity_tags et JOIN tags t ON t.id = et.tag_id WHERE et.entity_type = 'knowledge_page' AND et.entity_public_id = (SELECT p.public_id FROM knowledge_pages p WHERE p.id = :id" . $scope . ")");
        $tagStmt->execute($params);
        $tags = $tagStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $tagsText = implode(' ', $tags);
        if ((int)($page['organization_id'] ?? 0) < 1 || ($organizationId !== null && (int)$page['organization_id'] !== $organizationId)) return;
        $hasOrganizationColumn = $this->columnExists('knowledge_search_index', 'organization_id');
        if (!$hasOrganizationColumn && $organizationId !== null) return;
        $columns = $hasOrganizationColumn
            ? 'page_id, organization_id, space_id, title, content_text, tags_text, entity_text, status, page_type, updated_at'
            : 'page_id, space_id, title, content_text, tags_text, entity_text, status, page_type, updated_at';
        $values = $hasOrganizationColumn
            ? ':page_id, :organization_id, :space_id, :title, :content_text, :tags_text, :entity_text, :status, :page_type, :updated_at'
            : ':page_id, :space_id, :title, :content_text, :tags_text, :entity_text, :status, :page_type, :updated_at';
        $stmt = $this->pdo->prepare('REPLACE INTO knowledge_search_index (' . $columns . ') VALUES (' . $values . ')');
        $params = [
            'page_id' => (int)$page['id'],
            'space_id' => (int)$page['space_id'],
            'title' => (string)$page['title'],
            'content_text' => (string)$page['content_text'],
            'tags_text' => $tagsText,
            'entity_text' => '',
            'status' => (string)$page['status'],
            'page_type' => (string)$page['page_type'],
            'updated_at' => (string)$page['updated_at'],
        ];
        if ($hasOrganizationColumn) $params['organization_id'] = (int)$page['organization_id'];
        $stmt->execute($params);
    }

    public function removePageFromSearchIndex(int $pageId): void
    {
        $this->pdo->prepare('DELETE FROM knowledge_search_index WHERE page_id = :page_id')->execute(['page_id' => $pageId]);
    }

    public function hasColumn(string $table, string $column): bool
    {
        return $this->columnExists($table, $column);
    }

    // ── End batch import methods ──

    private function refreshPagePath(int $pageId): void
    {
        $stmt = $this->pdo->prepare('SELECT id, parent_id, slug FROM knowledge_pages WHERE id = :id');
        $stmt->execute(['id' => $pageId]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($page)) {
            return;
        }
        $slugs = [(string)$page['slug']];
        $parentId = $page['parent_id'] !== null ? (int)$page['parent_id'] : null;
        while ($parentId) {
            $p = $this->pdo->prepare('SELECT id, parent_id, slug FROM knowledge_pages WHERE id = :id');
            $p->execute(['id' => $parentId]);
            $parent = $p->fetch(PDO::FETCH_ASSOC);
            if (!is_array($parent)) {
                break;
            }
            array_unshift($slugs, (string)$parent['slug']);
            $parentId = $parent['parent_id'] !== null ? (int)$parent['parent_id'] : null;
        }
        $this->pdo->prepare('UPDATE knowledge_pages SET path = :path WHERE id = :id')->execute(['path' => '/' . implode('/', $slugs), 'id' => $pageId]);
    }

    private function refreshChildrenCount(?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }
        $stmt = $this->pdo->prepare('UPDATE knowledge_pages SET children_count = (SELECT COUNT(*) FROM knowledge_pages c WHERE c.parent_id = :parent_id_count AND c.deleted_at IS NULL) WHERE id = :parent_id_where');
        $stmt->execute([
            'parent_id_count' => $parentId,
            'parent_id_where' => $parentId,
        ]);
    }

    private function nextPageSort(int $spaceId, ?int $parentId): int
    {
        if ($parentId === null) {
            $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM knowledge_pages WHERE space_id = :space_id AND parent_id IS NULL');
            $stmt->execute(['space_id' => $spaceId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM knowledge_pages WHERE space_id = :space_id AND parent_id = :parent_id');
            $stmt->execute(['space_id' => $spaceId, 'parent_id' => $parentId]);
        }
        return (int)$stmt->fetchColumn();
    }

    private function uniqueSlug(string $table, string $base, ?int $ignoreId): string
    {
        $slug = $base;
        $i = 2;
        while (true) {
            $sql = "SELECT id FROM {$table} WHERE slug = :slug" . ($ignoreId ? ' AND id <> :id' : '') . ' LIMIT 1';
            $stmt = $this->pdo->prepare($sql);
            $params = ['slug' => $slug];
            if ($ignoreId) {
                $params['id'] = $ignoreId;
            }
            $stmt->execute($params);
            if ($stmt->fetchColumn() === false) {
                return $slug;
            }
            $slug = $base . '-' . $i++;
        }
    }

    private function uniquePageSlug(int $spaceId, string $base, ?int $ignoreId): string
    {
        $slug = $base;
        $i = 2;
        while (true) {
            $sql = 'SELECT id FROM knowledge_pages WHERE space_id = :space_id AND slug = :slug' . ($ignoreId ? ' AND id <> :id' : '') . ' LIMIT 1';
            $stmt = $this->pdo->prepare($sql);
            $params = ['space_id' => $spaceId, 'slug' => $slug];
            if ($ignoreId) {
                $params['id'] = $ignoreId;
            }
            $stmt->execute($params);
            if ($stmt->fetchColumn() === false) {
                return $slug;
            }
            $slug = $base . '-' . $i++;
        }
    }

    private function slug(string $value, string $fallback): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^\p{L}\p{N}]+/u', '-', $value) ?? '';
        $value = trim($value, '-');
        return $value !== '' ? mb_substr($value, 0, 120) : $fallback . '-' . strtolower(bin2hex(random_bytes(3)));
    }

    private function publicId(string $prefix): string
    {
        return $prefix . '_' . bin2hex(random_bytes(10));
    }

    public function reindexSearch(): void
    {
        $this->pdo->exec("UPDATE knowledge_pages SET content_text = TRIM(REGEXP_REPLACE(REGEXP_REPLACE(content_html, '<[^>]+>', ' '), '[[:space:]]+', ' ')) WHERE content_text IS NULL OR content_text = ''");
        $res = $this->pdo->query("SHOW INDEX FROM knowledge_pages WHERE Key_name = 'ft_search'");
        if (!$res || $res->rowCount() === 0) {
            $this->pdo->exec('ALTER TABLE knowledge_pages ADD FULLTEXT INDEX ft_search (title, content_text)');
        }
    }

    private function sanitizeHtml(string $html): string
    {
        $preservedDrawio = [];
        $html = preg_replace_callback(
            '#<iframe\b([^>]*)>(?:.*?</iframe>)?#is',
            static function (array $m) use (&$preservedDrawio): string {
                $attrs = (string)($m[1] ?? '');
                if (!preg_match('/\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attrs, $srcMatch)) {
                    return '';
                }
                $rawSrc = html_entity_decode((string)($srcMatch[1] !== '' ? $srcMatch[1] : ($srcMatch[2] !== '' ? $srcMatch[2] : ($srcMatch[3] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $rawSrc = trim($rawSrc);
                if ($rawSrc === '' || preg_match('/^\s*(javascript|data|vbscript):/i', $rawSrc)) {
                    return '';
                }
                $queryStr = (string)(parse_url($rawSrc, PHP_URL_QUERY) ?? '');
                parse_str($queryStr, $queryParams);
                $route = trim((string)($queryParams['route'] ?? ''));
                $view = trim((string)($queryParams['view'] ?? ''));
                if ($route !== 'module-drawio' || !preg_match('/^[A-Za-z0-9_-]{3,64}$/', $view)) {
                    return '';
                }
                $title = '';
                if (preg_match('/\btitle\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $attrs, $titleMatch)) {
                    $title = trim(html_entity_decode((string)($titleMatch[1] !== '' ? $titleMatch[1] : ($titleMatch[2] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
                $token = '__CRM_DRAWIO_IFRAME_' . count($preservedDrawio) . '__';
                $safeSrc = 'index.php?route=module-drawio&view=' . rawurlencode($view);
                $safeTitle = htmlspecialchars($title !== '' ? $title : 'draw.io diagram', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $preservedDrawio[$token] = '<iframe src="' . $safeSrc . '" width="100%" height="600" style="border:0" loading="lazy" title="' . $safeTitle . '"></iframe>';
                return $token;
            },
            $html
        ) ?? $html;

        $html = preg_replace('#<(script|style|iframe|object|embed|form|input|button|svg|math)[^>]*>.*?</\1>#is', '', $html) ?? '';
        $html = preg_replace('#</?(script|style|iframe|object|embed|form|input|button|svg|math)[^>]*>#i', '', $html) ?? '';
        $html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? '';
        $html = preg_replace('/(href|src|action|formaction)\s*=\s*("|\')\s*(javascript|data|vbscript):[^"\']*("|\')/i', '$1="#"', $html) ?? '';
        $html = preg_replace('/<meta[^>]*>/i', '', $html) ?? '';
        $html = preg_replace('/<link[^>]*>/i', '', $html) ?? '';

        if ($preservedDrawio !== []) {
            $html = strtr($html, $preservedDrawio);
        }

        return trim($html);
    }

    private function contentText(string $html): string
    {
        $withSpaces = preg_replace('#</(p|div|section|article|h[1-6]|li|ul|ol|br)>#i', ' ', $html) ?? $html;
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($withSpaces), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    private function excerpt(string $html): string
    {
        return mb_substr($this->contentText($html), 0, 260);
    }

    private function nullableText(mixed $value): ?string
    {
        $text = trim((string)($value ?? ''));
        return $text !== '' ? $text : null;
    }

    private function nullableShort(mixed $value, int $limit): ?string
    {
        $text = $this->nullableText($value);
        return $text !== null ? mb_substr($text, 0, $limit) : null;
    }

    private function choice(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }
}

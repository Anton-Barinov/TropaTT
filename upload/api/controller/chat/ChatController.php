<?php
declare(strict_types=1);

namespace Api\Controller\Chat;

use Api\System\Library\Support\AppLog;
use Api\Controller\Common\BaseController;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Security\ActorPermission;
use Api\System\Library\Service\ChatService;
use PDO;

if (!class_exists(ActorPermission::class)) {
    require_once dirname(__DIR__, 2) . '/system/library/security/ActorPermission.php';
}

final class ChatController extends BaseController
{
    public function list(): JsonResponse
    {
        $pdo = $this->container->get('db.pdo');
        $auth = $this->user();
        $user = $auth['user'] ?? [];
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $user = $this->organizationScopedActor($user);
        $organizationId = (int)($user['organization_id'] ?? 0);
        $isExternal = !empty((int)($user['is_external'] ?? 0));
        $archived = (string)($this->request()->input('archived', '')) === '1';

        // External users: defence-in-depth — skip repair, only return project_client chats
        if ($isExternal) $archived = false;

        try {
            /** @var ChatService $service */
            $service = $this->container->get('service.chat');
            if (!$isExternal) $service->repairSystemChats();

            $isAiAvailable = false;
            if (!$isExternal) {
                $isAiAvailable = $this->isAiAvailableForActor($user);
                if ($isAiAvailable && !$archived) {
                    $service->ensureAiAgentChat($userId, $organizationId > 0 ? $organizationId : null);
                }
            }

            $hasArchivedColumn = $this->tableHasColumn($pdo, 'chats', 'archived_at');

            if ($archived) {
                if (!$hasArchivedColumn) {
                    return $this->success('CHATS_ARCHIVED', $this->t('common/messages.ok'), ['items' => []]);
                }
                $chatOrgFilter = $organizationId > 0 ? ' AND c.organization_id = :organization_id' : '';
                $stmt = $pdo->prepare("
                    SELECT c.*, 0 as is_favorite, null as muted_until, 0 as last_read_id, 0 as unread,
                        (SELECT text FROM chat_messages WHERE chat_id = c.id AND deleted_at IS NULL ORDER BY id DESC LIMIT 1) as last_message,
                        (SELECT message_type FROM chat_messages WHERE chat_id = c.id AND deleted_at IS NULL ORDER BY id DESC LIMIT 1) as last_message_type,
                        (SELECT u.full_name FROM chat_messages cm2 JOIN users u ON u.id = cm2.sender_user_id WHERE cm2.chat_id = c.id AND cm2.deleted_at IS NULL ORDER BY cm2.id DESC LIMIT 1) as last_sender,
                        c.archived_participant_ids as participant_names_raw
                    FROM chats c
                    WHERE c.archived_at IS NOT NULL AND c.archived_by_user_id = :archived_by
                      {$chatOrgFilter}
                    ORDER BY c.archived_at DESC
                ");
                $archivedParams = ['archived_by' => $userId];
                if ($organizationId > 0) $archivedParams['organization_id'] = $organizationId;
                $stmt->execute($archivedParams);
                $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($items as &$item) {
                    $ids = json_decode($item['participant_names_raw'] ?? '[]', true) ?: [];
                    unset($item['participant_names_raw']);
                    $names = [];
                    if ($ids !== []) {
                        $in = implode(',', array_fill(0, count($ids), '?'));
                        $ns = $pdo->prepare("SELECT COALESCE(NULLIF(full_name, ''), login) as name FROM users WHERE id IN ({$in})");
                        $ns->execute(array_map('intval', $ids));
                        $names = $ns->fetchAll(PDO::FETCH_COLUMN) ?: [];
                    }
                    $item['participant_names'] = implode(', ', $names);
                    $item['is_archived'] = true;
                }
                unset($item);
                if ($items !== []) {
                    foreach ($items as &$item) {
                        $item['participants'] = $this->participantsForChatArchived($item);
                    }
                    unset($item);
                }
                return $this->success('CHATS_ARCHIVED', $this->t('common/messages.ok'), ['items' => $items]);
            }

            $archivedFilter = $hasArchivedColumn ? 'WHERE c.archived_at IS NULL' : '';
            if ($organizationId > 0) {
                $archivedFilter .= ($archivedFilter ? ' AND' : 'WHERE') . ' c.organization_id = :organization_id';
            }
            // Defence-in-depth: external users only see project_client chats
            if ($isExternal) {
                $archivedFilter = ($archivedFilter ? $archivedFilter . ' AND' : 'WHERE') . " c.type = 'project_client'";
            }
            // project_public_id is needed by the client to match a project_client
            // chat to its project (project detail page), for staff too; the
            // project client_public_id lets a project chat prefill the task
            // create dialog with the linked client.
            $projectJoin = 'LEFT JOIN projects p ON p.id = c.project_id';
            $projectSelect = ' p.public_id AS project_public_id, p.client_public_id AS project_client_public_id';
            $stmt = $pdo->prepare("
                SELECT c.*,{$projectSelect},
                    cp.is_favorite,
                    cp.muted_until,
                    COALESCE(rm.last_read_message_id, 0) as last_read_id,
                    (SELECT COUNT(*) FROM chat_messages cm WHERE cm.chat_id = c.id AND cm.id > COALESCE(rm.last_read_message_id, 0) AND cm.deleted_at IS NULL) as unread,
                    (SELECT text FROM chat_messages WHERE chat_id = c.id AND deleted_at IS NULL ORDER BY id DESC LIMIT 1) as last_message,
                    (SELECT message_type FROM chat_messages WHERE chat_id = c.id AND deleted_at IS NULL ORDER BY id DESC LIMIT 1) as last_message_type,
                    (SELECT u.full_name FROM chat_messages cm2 JOIN users u ON u.id = cm2.sender_user_id WHERE cm2.chat_id = c.id AND cm2.deleted_at IS NULL ORDER BY cm2.id DESC LIMIT 1) as last_sender,
                    (SELECT GROUP_CONCAT(COALESCE(NULLIF(u.full_name, ''), u.login)) FROM chat_participants cp2 JOIN users u ON u.id = cp2.user_id WHERE cp2.chat_id = c.id AND cp2.user_id <> :uid3) as participant_names
                FROM chats c
                JOIN chat_participants cp ON cp.chat_id = c.id AND cp.user_id = :uid
                LEFT JOIN chat_read_markers rm ON rm.chat_id = c.id AND rm.user_id = :uid2
                {$projectJoin}
                {$archivedFilter}
                ORDER BY cp.is_favorite DESC, COALESCE(c.last_message_at, c.created_at) DESC
            ");
            $params = ['uid' => $userId, 'uid2' => $userId, 'uid3' => $userId];
            if ($organizationId > 0) $params['organization_id'] = $organizationId;
            $stmt->execute($params);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            // Staff (non-external) must also see the project_client chat of any
            // project they can access, even when they are not an explicit
            // participant (e.g. an admin or project manager reading the client
            // portal conversation). External actors keep the strict
            // participant-only view enforced by the main query above.
            if (!$isExternal) {
                $items = $this->mergeStaffProjectClientChats($items, $user);
            }

            // Provider outages must not hide an authorized user's existing history.
            foreach ($items as &$item) {
                if (($item['type'] ?? '') === 'ai_agent') {
                    if (empty($item['title']) || stripos((string)$item['title'], 'copilot') !== false) {
                        $item['title'] = 'AI Ассистент';
                    }
                    $item['is_ai_agent'] = true;
                    $item['ai_available'] = $isAiAvailable;
                }
            }
            unset($item);
        } catch (\Throwable $e) {
            AppLog::error('[ChatController::list] ' . $e->getMessage());
            $items = [];
        }

        return $this->success('CHATS_LIST', $this->t('common/messages.ok'), ['items' => $items, 'ai_assistant' => $this->assistantForActor($user)]);
    }

    private function tableHasColumn(PDO $pdo, string $table, string $column): bool
    {
        try {
            $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$column} IS NULL LIMIT 0");
            $stmt->execute();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function ensureChatArchiveColumns(PDO $pdo): void
    {
        $columns = [
            'archived_at' => 'DATETIME',
            'archived_by_user_id' => 'INTEGER',
            'archived_participant_ids' => 'TEXT',
        ];
        $allowedColumns = ['archived_at', 'archived_by_user_id', 'archived_participant_ids'];
        $allowedTypes = ['DATETIME', 'INTEGER', 'TEXT', 'VARCHAR(255)', 'BOOLEAN', 'INT', 'BIGINT', 'FLOAT'];
        foreach ($columns as $col => $type) {
            if (!in_array($col, $allowedColumns, true) || !in_array($type, $allowedTypes, true)) {
                continue;
            }
            try {
                $pdo->exec("ALTER TABLE chats ADD COLUMN {$col} {$type} NULL");
            } catch (\Throwable $e) {
                AppLog::error('[ChatController::ensureChatArchiveColumns] ALTER TABLE ADD COLUMN failed for ' . $col . ': ' . $e->getMessage());
            }
        }
    }

    public function get(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        // External users: defence-in-depth type check
        $actor = $this->user()['user'] ?? [];
        if (!empty((int)($actor['is_external'] ?? 0))) {
            $publicId = trim((string)($params['public_id'] ?? ''));
            if ($publicId === '') return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            $stmt = $this->container->get('db.pdo')->prepare('SELECT id FROM chats WHERE public_id = :pid LIMIT 1');
            $stmt->execute(['pid' => $publicId]);
            $chatId = (int)$stmt->fetchColumn();
            if ($chatId <= 0) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            /** @var ChatService $service */
            $service = $this->container->get('service.chat');
            $chat = $service->getChatForExternal($chatId, (int)$actor['id']);
            if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            $chat['participants'] = $this->participantsForChat((int)$chat['id']);
            return $this->success('CHAT_DETAIL', $this->t('common/messages.ok'), ['chat' => $chat]);
        }

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!$chat) {
            $chat = $this->archivedChatForCurrentUser((string)($params['public_id'] ?? ''));
        }
        if (!$chat) {
            // Staff fallback: project manager/admin can read the client portal
            // chat of a project they can access even without explicit membership.
            $chat = $this->clientChatForStaff((string)($params['public_id'] ?? ''), $actor);
            if ($chat) {
                $chat['is_favorite'] = 0;
                $chat['muted_until'] = null;
            }
        }
        if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        if (($chat['type'] ?? '') === 'ai_agent') {
            if (empty($chat['title']) || stripos((string)$chat['title'], 'copilot') !== false) {
                $chat['title'] = 'AI Ассистент';
            }
        }
        $chat['participants'] = !empty($chat['archived_at'])
            ? $this->participantsForChatArchived($chat)
            : $this->participantsForChat((int)$chat['id']);
        foreach ($chat['participants'] as &$p) {
            if (($p['login'] ?? '') === 'ai_agent' || stripos((string)($p['full_name'] ?? ''), 'copilot') !== false) {
                $p['full_name'] = 'AI Ассистент';
            }
        }
        unset($p);
        $chat['ai_assistant'] = $this->assistantForActor($actor);

        return $this->success('CHAT_DETAIL', $this->t('common/messages.ok'), ['chat' => $chat]);
    }

    public function participants(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        return $this->success('CHAT_PARTICIPANTS', $this->t('common/messages.ok'), ['items' => $this->participantsForChat((int)$chat['id'])]);
    }

    public function settings(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        if (!$service->assertParticipant((int)$chat['id'], $this->currentUserId())) {
            return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
        }

        $input = $this->request()->allInput();
        $favorite = array_key_exists('is_favorite', $input) ? (bool)$input['is_favorite'] : null;
        $mutedUntil = '__keep__';
        if (array_key_exists('muted_until', $input)) {
            $raw = trim((string)$input['muted_until']);
            $mutedUntil = $raw !== '' ? $raw : null;
        } elseif (array_key_exists('is_muted', $input)) {
            $mutedUntil = (bool)$input['is_muted'] ? '9999-12-31 23:59:59' : null;
        }

        $state = $service->updateParticipantSettings((int)$chat['id'], $this->currentUserId(), $favorite, $mutedUntil);

        return $this->success('CHAT_SETTINGS_UPDATED', $this->t('chat/messages.settings_updated'), ['settings' => $state]);
    }

    public function create(): JsonResponse
    {
        $input = $this->request()->allInput();
        $type = (string)($input['type'] ?? 'direct');
        $withUserId = (int)($input['user_id'] ?? 0);
        $projectId = (int)($input['project_id'] ?? 0);
        $teamId = (int)($input['team_id'] ?? 0);
        $title = trim((string)($input['title'] ?? ''));
        $participantPublicIds = $input['participant_public_ids'] ?? [];

        $user = $this->user()['user'] ?? [];
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $user = $this->organizationScopedActor($user);
        $organizationId = (int)($user['organization_id'] ?? 0);

        $pdo = $this->container->get('db.pdo');
        /** @var ChatService $service */
        $service = $this->container->get('service.chat');

        if (!in_array($type, ['direct', 'project', 'team', 'group'], true)) {
            return $this->error('INVALID_TYPE', $this->t('chat/messages.unsupported_chat_type'), 422);
        }

        if ($type === 'direct') {
            if ($withUserId <= 0 || $withUserId === $userId) {
                return $this->error('INVALID_USER', $this->t('chat/messages.select_active_user'), 422);
            }

            if ($organizationId <= 0 && !ActorPermission::isPrivileged($user)) {
                return $this->error('ORGANIZATION_CONTEXT_REQUIRED', $this->t('organization/messages.context_not_found', 'Organization context required'), 404);
            }

            if ($organizationId > 0) {
                $userStmt = $pdo->prepare("
                    SELECT u.id FROM users u
                    JOIN organization_memberships om ON om.user_id = u.id AND om.organization_id = :org_id
                    WHERE u.id = :id AND u.is_active = 1 AND u.deleted_at IS NULL
                ");
                $userStmt->execute(['id' => $withUserId, 'org_id' => $organizationId]);
            } else {
                $userStmt = $pdo->prepare("SELECT id FROM users WHERE id = :id AND is_active = 1 AND deleted_at IS NULL");
                $userStmt->execute(['id' => $withUserId]);
            }
            if (!$userStmt->fetchColumn()) {
                return $this->error('USER_NOT_FOUND', $this->t('chat/messages.user_not_found'), 404);
            }

            $chat = $service->ensureDirectChat($userId, $withUserId, $organizationId > 0 ? $organizationId : null);
            return $this->success('CHAT_CREATED', $this->t('chat/messages.chat_ready'), ['public_id' => $chat['public_id'] ?? ''], status: 201);
        }

        if ($type === 'project' && $projectId > 0) {
            $stmt = $pdo->prepare("
                SELECT p.*, t.manager_user_id AS team_manager_user_id, t.member_user_ids AS team_member_user_ids
                FROM projects p
                LEFT JOIN teams t ON t.public_id = p.team_public_id
                WHERE p.id = :id AND p.archived_at IS NULL
            ");
            $stmt->execute(['id' => $projectId]);
            $project = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($project) || !ActorPermission::sameOrganization($user, $project)) return $this->error('PROJECT_NOT_FOUND', $this->t('chat/messages.project_not_found'), 404);
            $chat = $service->ensureProjectChat($project, $user);
            if (!$service->assertParticipant((int)($chat['id'] ?? 0), $userId)) return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
            return $this->success('CHAT_CREATED', $this->t('chat/messages.chat_ready'), ['public_id' => $chat['public_id'] ?? ''], status: 201);
        }

        if ($type === 'team' && $teamId > 0) {
            $stmt = $pdo->prepare("SELECT id, public_id, organization_id, title, manager_user_id, created_by_user_id, member_user_ids, created_at, updated_at FROM teams WHERE id = :id");
            $stmt->execute(['id' => $teamId]);
            $team = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($team) || !ActorPermission::sameOrganization($user, $team)) return $this->error('TEAM_NOT_FOUND', $this->t('chat/messages.team_not_found'), 404);
            $chat = $service->ensureTeamChat($team, $user);
            if (!$service->assertParticipant((int)($chat['id'] ?? 0), $userId)) return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
            return $this->success('CHAT_CREATED', $this->t('chat/messages.chat_ready'), ['public_id' => $chat['public_id'] ?? ''], status: 201);
        }

        if ($type === 'group') {
            if (!is_array($participantPublicIds)) {
                $participantPublicIds = [];
            }
            $participantPublicIds = array_values(array_unique(array_filter(array_map(
                static fn(mixed $id): string => trim((string)$id),
                $participantPublicIds
            ), static fn(string $id): bool => $id !== '')));
            if ($title === '' || count($participantPublicIds) === 0) {
                return $this->error('INVALID_PARAM', $this->t('chat/messages.title_participants_required'), 422);
            }
            if (mb_strlen($title) > 160) {
                return $this->error('TITLE_TOO_LONG', $this->t('chat/messages.title_too_long'), 422);
            }
            if (count($participantPublicIds) > 100) {
                return $this->error('TOO_MANY_PARTICIPANTS', $this->t('chat/messages.too_many_participants'), 422);
            }
            $chat = $service->ensureGroupChat($title, $participantPublicIds, $user);
            if ($chat === []) return $this->error('PARTICIPANTS_NOT_FOUND', $this->t('chat/messages.select_at_least_one'), 422);
            return $this->success('CHAT_CREATED', $this->t('chat/messages.chat_ready'), ['public_id' => $chat['public_id'] ?? ''], status: 201);
        }

        return $this->error('INVALID_PARAM', $this->t('chat/messages.entity_id_required'), 422);
    }

    public function messages(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        // External users: defence-in-depth type check
        $actor = $this->organizationScopedActor($this->user()['user'] ?? []);
        if (!empty((int)($actor['is_external'] ?? 0))) {
            $publicId = trim((string)($params['public_id'] ?? ''));
            if ($publicId === '') return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            $stmt = $this->container->get('db.pdo')->prepare('SELECT id FROM chats WHERE public_id = :pid LIMIT 1');
            $stmt->execute(['pid' => $publicId]);
            $chatId = (int)$stmt->fetchColumn();
            if ($chatId <= 0) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            /** @var ChatService $service */
            $service = $this->container->get('service.chat');
            // Fail closed: an external actor who is not a participant of this
            // project_client chat must not even learn that it exists.
            if (!$service->getChatForExternal($chatId, (int)$actor['id'])) {
                return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            }
            $limit = min(100, max(1, (int)($this->request()->allInput()['limit'] ?? 50)));
            $offset = max(0, (int)($this->request()->allInput()['offset'] ?? 0));
            $result = $service->getClientChatMessages($chatId, (int)$actor['id'], $limit, $offset);
            return $this->success('CHAT_MESSAGES', $this->t('chat/messages.loaded'), $result);
        }

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!$chat) {
            // Staff fallback: project manager/admin can read the client portal
            // chat of a project they can access even without explicit membership.
            $chat = $this->clientChatForStaff((string)($params['public_id'] ?? ''), $actor);
            if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        }

        $limit = min(100, max(1, (int)($this->request()->allInput()['limit'] ?? 50)));
        $beforeId = (int)($this->request()->allInput()['before_id'] ?? 0);
        $afterId = (int)($this->request()->allInput()['after_id'] ?? 0);
        $pdo = $this->container->get('db.pdo');
        $where = "cm.chat_id = :cid";
        if ($afterId > 0) {
            $where .= " AND cm.id > :aid";
            $order = 'ASC';
        } else {
            if ($beforeId > 0) $where .= " AND cm.id < :bid";
            $order = 'DESC';
        }

        $msgStmt = $pdo->prepare("
            SELECT cm.*, cm.id AS message_seq, u.full_name as sender_name, u.login as sender_login,
                   CASE WHEN cm.sender_user_id = :uid THEN 1 ELSE 0 END as is_own,
                   CASE WHEN cm.sender_user_id = :uid2 AND cm.deleted_at IS NULL AND cm.created_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE) THEN 1 ELSE 0 END as can_edit,
                   CASE WHEN cm.sender_user_id = :uid3 AND cm.deleted_at IS NULL AND cm.created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE) THEN 1 ELSE 0 END as can_delete,
                   rm.public_id AS reply_public_id, rm.text AS reply_text,
                   ru.full_name AS reply_sender_name, ru.login AS reply_sender_login
            FROM chat_messages cm
            JOIN users u ON u.id = cm.sender_user_id
            LEFT JOIN chat_messages rm ON rm.id = cm.reply_to_message_id
            LEFT JOIN users ru ON ru.id = rm.sender_user_id
            WHERE {$where}
            ORDER BY cm.id {$order}
            LIMIT :lim
        ");
        $msgStmt->bindValue('cid', (int)$chat['id'], PDO::PARAM_INT);
        $msgStmt->bindValue('uid', $this->currentUserId(), PDO::PARAM_INT);
        $msgStmt->bindValue('uid2', $this->currentUserId(), PDO::PARAM_INT);
        $msgStmt->bindValue('uid3', $this->currentUserId(), PDO::PARAM_INT);
        if ($afterId > 0) {
            $msgStmt->bindValue('aid', $afterId, PDO::PARAM_INT);
        } elseif ($beforeId > 0) {
            $msgStmt->bindValue('bid', $beforeId, PDO::PARAM_INT);
        }
        $msgStmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $msgStmt->execute();
        $messages = $msgStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($afterId <= 0) $messages = array_reverse($messages);
        $this->attachFiles($messages, (string)$chat['public_id']);

        return $this->success('MESSAGES_LIST', $this->t('common/messages.ok'), ['items' => $messages]);
    }

    public function sendMessage(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        // External users: defence-in-depth type check
        $actor = $this->organizationScopedActor($this->user()['user'] ?? []);
        if (!empty((int)($actor['is_external'] ?? 0))) {
            $publicId = trim((string)($params['public_id'] ?? ''));
            if ($publicId === '') return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            $stmt = $this->container->get('db.pdo')->prepare('SELECT id FROM chats WHERE public_id = :pid LIMIT 1');
            $stmt->execute(['pid' => $publicId]);
            $chatId = (int)$stmt->fetchColumn();
            if ($chatId <= 0) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            $input = $this->request()->allInput();
            $text = trim((string)($input['text'] ?? ''));
            $replyTo = !empty($input['reply_to_message_public_id']) ? trim((string)$input['reply_to_message_public_id']) : null;
            /** @var ChatService $service */
            $service = $this->container->get('service.chat');
            // Fail closed: an external actor who is not a participant of this
            // project_client chat must not even learn that it exists.
            if (!$service->getChatForExternal($chatId, (int)$actor['id'])) {
                return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            }
            $result = $service->sendClientChatMessage($chatId, (int)$actor['id'], $text, $replyTo);
            if (!$result['ok']) {
                return $this->error('SEND_FAILED', $this->t('chat/messages.send_failed'), 422);
            }
            return $this->success('CHAT_MESSAGE_SENT', $this->t('chat/messages.message_sent'), ['message' => $result['message'] ?? []]);
        }

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        $staffFallback = false;
        if (!$chat) {
            // Staff fallback: project manager/admin can reply in the client
            // portal chat of a project they can access without membership.
            $chat = $this->clientChatForStaff((string)($params['public_id'] ?? ''), $actor);
            $staffFallback = $chat !== null;
            if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        }
        $input = $this->request()->allInput();
        $text = trim((string)($input['text'] ?? ''));
        if ($text === '') return $this->error('INVALID_PARAM', $this->t('chat/messages.text_required'), 400);

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        if (!$staffFallback && !$service->assertParticipant((int)$chat['id'], $this->currentUserId())) {
            return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
        }

        if (mb_strlen($text) > 4000) return $this->error('TEXT_TOO_LONG', $this->t('chat/messages.message_too_long'), 422);
        $messageType = (string)($input['message_type'] ?? 'text');
        if (!in_array($messageType, ['text'], true)) $messageType = 'text';

        $pdo = $this->container->get('db.pdo');
        $msgPublicId = 'msg_' . bin2hex(random_bytes(8));
        $reply = $this->resolveReplyMessage((int)$chat['id'], (string)($input['reply_to_message_public_id'] ?? ''));
        $assistant = $this->assistantForActor($actor);
        $botId = (int)($assistant['id'] ?? 0);
        $members = $pdo->prepare('SELECT user_id FROM chat_participants WHERE chat_id = :cid');
        $members->execute(['cid' => $chat['id']]);
        $memberIds = array_map('intval', $members->fetchAll(PDO::FETCH_COLUMN));
        $hasOtherHumans = array_diff($memberIds, [$this->currentUserId(), $botId]) !== [];
        $addressed = \Api\System\Library\Service\AiChatAgentService::isAddressed($chat, $text, $reply,
            $this->currentUserId(), $botId, (string)($assistant['login'] ?? 'ai_agent'), $hasOtherHumans,
            $botId > 0 && in_array($botId, $memberIds, true), !empty($input['reply_to_message_public_id']));
        $invokeAi = !empty($assistant['available']) && $addressed;
        $clientRequestId = $input['client_request_id'] ?? '';
        if (!is_string($clientRequestId)) {
            return $this->error('INVALID_PARAM', $this->t('common/messages.invalid_parameter'), 400);
        }
        if ($clientRequestId !== '') {
            if (!preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $clientRequestId)) {
                return $this->error('INVALID_PARAM', $this->t('common/messages.invalid_parameter'), 400);
            }
            $msgPublicId = 'msg_' . substr(hash('sha256', $chat['id'] . ':' . $this->currentUserId() . ':' . $clientRequestId), 0, 24);
            $replay = $this->replayAiMessage($chat, $actor, $msgPublicId, $text, $reply);
            if ($replay) return $replay;
        }
        $chatOrgId = (int)($chat['organization_id'] ?? ($actor['organization_id'] ?? 0));
        $hasMsgOrg = $this->tableHasColumn($pdo, 'chat_messages', 'organization_id');
        $pdo->beginTransaction();
        try {
            if ($hasMsgOrg && $chatOrgId > 0) {
                $pdo->prepare("
                    INSERT INTO chat_messages (public_id, organization_id, chat_id, sender_user_id, reply_to_message_id, message_type, text, created_at)
                    VALUES (:pid, :org_id, :cid, :uid, :reply_id, :type, :text, NOW())
                ")->execute([
                    'pid' => $msgPublicId,
                    'org_id' => $chatOrgId,
                    'cid' => (int)$chat['id'],
                    'uid' => $this->currentUserId(),
                    'reply_id' => $reply ? (int)$reply['id'] : null,
                    'type' => $messageType,
                    'text' => $text,
                ]);
            } else {
                $pdo->prepare("
                    INSERT INTO chat_messages (public_id, chat_id, sender_user_id, reply_to_message_id, message_type, text, created_at)
                    VALUES (:pid, :cid, :uid, :reply_id, :type, :text, NOW())
                ")->execute([
                    'pid' => $msgPublicId,
                    'cid' => (int)$chat['id'],
                    'uid' => $this->currentUserId(),
                    'reply_id' => $reply ? (int)$reply['id'] : null,
                    'type' => $messageType,
                    'text' => $text,
                ]);
            }

            $msgId = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE chats SET last_message_at = NOW() WHERE id = :cid")->execute(['cid' => (int)$chat['id']]);

            $resData = ['public_id' => $msgPublicId, 'message_seq' => $msgId];
            if ($addressed && !$invokeAi) $resData['ai_unavailable'] = true;
            if ($invokeAi) {
                /** @var \Api\System\Library\Service\AiChatAgentService $aiChatService */
                $aiChatService = $this->container->get('service.ai_chat_agent');
                $resData['ai_run'] = $aiChatService->enqueue($chat,
                    ['id' => $msgId, 'public_id' => $msgPublicId, 'text' => $text], $actor);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            if ($clientRequestId !== '') {
                $replay = $this->replayAiMessage($chat, $actor, $msgPublicId, $text, $reply);
                if ($replay) return $replay;
            }
            throw $e;
        }

        $service->markRead((int)$chat['id'], $this->currentUserId());
        $priorityIds = $service->mentionedParticipantIds((int)$chat['id'], $text);
        if ($reply && (int)$reply['sender_user_id'] !== $this->currentUserId()) $priorityIds[] = (int)$reply['sender_user_id'];
        $service->notifyMessage($chat, ['public_id' => $msgPublicId, 'id' => $msgId, 'text' => $text], $this->user()['user'] ?? [], [
            'priority_user_ids' => $priorityIds,
            'reply_to_message_public_id' => $reply['public_id'] ?? null,
            'action_code' => $reply ? 'chat_message_replied' : 'chat_message_created',
            'title' => $reply ? $this->t('chat/messages.reply_to_message') : $this->t('chat/messages.new_chat_message'),
        ]);

        $this->dispatchModuleHook(ModuleEvents::CHAT_MESSAGE_CREATED, [
            'public_id' => $msgPublicId,
            'chat_public_id' => (string)($chat['public_id'] ?? ''),
            'chat_type' => (string)($chat['type'] ?? ''),
            'sender_user_public_id' => (string)($actor['public_id'] ?? ''),
            'sender_name' => (string)($actor['full_name'] ?? ($actor['login'] ?? '')),
            'text' => $text,
            'message_type' => $messageType,
            'reply_to_message_public_id' => $reply['public_id'] ?? null,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);

        return $this->success('MESSAGE_SENT', $this->t('chat/messages.message_sent'), $resData, status: 201);
    }

    /** Retry acknowledgements remain scoped to the original chat and sender. */
    private function replayAiMessage(array $chat, array $actor, string $messageId, string $text, ?array $reply): ?JsonResponse
    {
        $pdo = $this->container->get('db.pdo');
        $stmt = $pdo->prepare('SELECT id, text, reply_to_message_id, deleted_at FROM chat_messages
            WHERE public_id = :mid AND chat_id = :cid AND sender_user_id = :uid LIMIT 1');
        $stmt->execute(['mid' => $messageId, 'cid' => $chat['id'], 'uid' => $this->currentUserId()]);
        $message = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$message) return null;
        if ($message['deleted_at'] !== null || $message['text'] !== $text
            || (int)$message['reply_to_message_id'] !== (int)($reply['id'] ?? 0)) {
            return $this->error('MESSAGE_REPLAY_CONFLICT', $this->t('common/messages.invalid_parameter'), 409);
        }
        $data = ['public_id' => $messageId, 'message_seq' => (int)$message['id']];
        $stmt = $pdo->prepare('SELECT public_id FROM ai_chat_runs WHERE message_public_id = :mid AND chat_id = :cid AND actor_user_id = :uid');
        $stmt->execute(['mid' => $messageId, 'cid' => $chat['id'], 'uid' => $this->currentUserId()]);
        $runId = $stmt->fetchColumn();
        if ($runId) $data['ai_run'] = $this->container->get('service.ai_chat_agent')->runStatus($chat, $actor, (string)$runId);
        return $this->success('MESSAGE_SENT', $this->t('chat/messages.message_sent'), $data, status: 201);
    }

    public function aiRunStatus(array $params = []): JsonResponse
    {
        return $this->aiRunResponse($params, false);
    }

    public function aiRunStep(array $params = []): JsonResponse
    {
        return $this->aiRunResponse($params, true);
    }

    private function aiRunResponse(array $params, bool $advance): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        $actor = $this->organizationScopedActor($this->user()['user'] ?? []);
        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        $staffFallback = false;
        if (!$chat && empty($actor['is_external'])) {
            $chat = $this->clientChatForStaff((string)($params['public_id'] ?? ''), $actor);
            $staffFallback = $chat !== null;
        }
        if (!$chat || !empty($actor['is_external'])) {
            return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        }
        /** @var ChatService $chats */
        $chats = $this->container->get('service.chat');
        if (!$staffFallback && !$chats->assertParticipant((int)$chat['id'], $this->currentUserId())) {
            return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
        }
        $input = $advance ? $this->request()->allInput() : [];
        $runId = trim((string)($input['run_public_id'] ?? ''));
        $action = (string)($input['action'] ?? 'step');
        if ($advance && ($runId === '' || !in_array($action, ['step', 'resume', 'cancel', 'confirm'], true))) {
            return $this->error('INVALID_PARAM', $this->t('common/messages.invalid_parameter'), 400);
        }
        /** @var \Api\System\Library\Service\AiChatAgentService $ai */
        $ai = $this->container->get('service.ai_chat_agent');
        $run = $advance ? $ai->advanceRun($chat, $actor, $runId, $action, is_string($input['confirmation_token'] ?? null) ? $input['confirmation_token'] : '') : $ai->runStatus($chat, $actor);
        if ($advance && !$run) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        return $this->success('AI_CHAT_RUN', $this->t('common/messages.ok'), ['run' => $run]);
    }

    public function editMessage(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        // External users (client portal): defence-in-depth type check
        $actor = $this->organizationScopedActor($this->user()['user'] ?? []);
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return $this->externalEditMessage($params, $actor);
        }

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        $input = $this->request()->allInput();
        $text = trim((string)($input['text'] ?? ''));
        if (!$chat || $text === '') return $this->error('INVALID_PARAM', $this->t('chat/messages.text_required'), 400);
        $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'chat_message');
        if ($precondition !== null) return $precondition;
        $expectedRowVersion = isset($input['row_version']) ? (int)$input['row_version'] : null;

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        if (!$service->assertParticipant((int)$chat['id'], $this->currentUserId())) {
            return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
        }

        if (mb_strlen($text) > 4000) return $this->error('TEXT_TOO_LONG', $this->t('chat/messages.message_too_long'), 422);

        // Authors may edit their own message within 1 hour (60 minutes) of writing it.
        $message = $this->editableMessage((int)$chat['id'], (string)($params['message_public_id'] ?? ''), 60);
        if (!$message) return $this->error('EDIT_FORBIDDEN', $this->t('chat/messages.cannot_edit'), 403);

        $pdo = $this->container->get('db.pdo');
        if ($expectedRowVersion !== null && $expectedRowVersion !== (int)($message['row_version'] ?? 1)) {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'), ['row_version' => (int)($message['row_version'] ?? 1)]);
        }
        $sql = "UPDATE chat_messages SET text = :text, edited_at = NOW(), row_version = row_version + 1 WHERE id = :id AND deleted_at IS NULL";
        $params = ['text' => $text, 'id' => (int)$message['id']];
        if ($expectedRowVersion !== null) {
            $sql .= " AND row_version = :expected_row_version";
            $params['expected_row_version'] = $expectedRowVersion;
        }
        $upd = $pdo->prepare($sql);
        $upd->execute($params);
        if ($upd->rowCount() === 0) {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'));
        }
        $this->auditMessage((int)$message['id'], (int)$chat['id'], 'edit', (string)$message['text'], $text);

        $this->dispatchModuleHook(ModuleEvents::CHAT_MESSAGE_UPDATED, [
            'public_id' => (string)($message['public_id'] ?? ($params['message_public_id'] ?? '')),
            'chat_public_id' => (string)($chat['public_id'] ?? ''),
            'sender_user_public_id' => (string)($actor['public_id'] ?? ''),
            'text' => $text,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);

        return $this->success('MESSAGE_EDITED', $this->t('chat/messages.message_edited'));
    }

    public function deleteMessage(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        // External users (client portal): defence-in-depth type check
        $actor = $this->organizationScopedActor($this->user()['user'] ?? []);
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return $this->externalDeleteMessage($params, $actor);
        }

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        if (!$service->assertParticipant((int)$chat['id'], $this->currentUserId())) {
            return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
        }

        $input = $this->request()->allInput();
        $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'chat_message');
        if ($precondition !== null) return $precondition;
        $expectedRowVersion = isset($input['row_version']) ? (int)$input['row_version'] : null;

        // Authors may delete their own message within the first 10 minutes of writing it.
        $message = $this->editableMessage((int)$chat['id'], (string)($params['message_public_id'] ?? ''), 10);
        if (!$message) return $this->error('DELETE_FORBIDDEN', $this->t('chat/messages.cannot_delete'), 403);
        if ($expectedRowVersion !== null && $expectedRowVersion !== (int)($message['row_version'] ?? 1)) {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'), ['row_version' => (int)($message['row_version'] ?? 1)]);
        }

        $pdo = $this->container->get('db.pdo');
        $sql = "UPDATE chat_messages SET deleted_at = NOW(), deleted_by_user_id = :uid, row_version = row_version + 1 WHERE id = :id AND deleted_at IS NULL";
        $params = ['uid' => $this->currentUserId(), 'id' => (int)$message['id']];
        if ($expectedRowVersion !== null) {
            $sql .= " AND row_version = :expected_row_version";
            $params['expected_row_version'] = $expectedRowVersion;
        }
        $upd = $pdo->prepare($sql);
        $upd->execute($params);
        if ($upd->rowCount() === 0) {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'));
        }
        $this->auditMessage((int)$message['id'], (int)$chat['id'], 'delete', (string)$message['text'], null);

        $this->dispatchModuleHook(ModuleEvents::CHAT_MESSAGE_DELETED, [
            'public_id' => (string)($message['public_id'] ?? ($params['message_public_id'] ?? '')),
            'chat_public_id' => (string)($chat['public_id'] ?? ''),
            'deleted_by_user_public_id' => (string)($actor['public_id'] ?? ''),
            'deleted_at' => gmdate('Y-m-d H:i:s'),
        ]);

        return $this->success('MESSAGE_DELETED', $this->t('chat/messages.message_deleted'));
    }

    /**
     * External user (client portal): edit own message within 60 minutes.
     * Defence-in-depth: project_client type + participant membership + own
     * non-deleted message within the window — all enforced server-side.
     */
    private function externalEditMessage(array $params, array $actor): JsonResponse
    {
        $publicId = trim((string)($params['public_id'] ?? ''));
        if ($publicId === '') return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        $chat = $this->resolveExternalChat($publicId, (int)$actor['id']);
        if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        $input = $this->request()->allInput();
        $text = trim((string)($input['text'] ?? ''));
        if ($text === '') return $this->error('INVALID_PARAM', $this->t('chat/messages.text_required'), 400);
        if (mb_strlen($text) > 4000) return $this->error('TEXT_TOO_LONG', $this->t('chat/messages.message_too_long'), 422);
        $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'chat_message');
        if ($precondition !== null) return $precondition;
        $expectedRowVersion = isset($input['row_version']) ? (int)$input['row_version'] : null;

        // Same window as the staff chat: 60 minutes for edits.
        $message = $this->editableMessage((int)$chat['id'], (string)($params['message_public_id'] ?? ''), 60);
        if (!$message) return $this->error('EDIT_FORBIDDEN', $this->t('chat/messages.cannot_edit'), 403);
        if ($expectedRowVersion !== null && $expectedRowVersion !== (int)($message['row_version'] ?? 1)) {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'), ['row_version' => (int)($message['row_version'] ?? 1)]);
        }

        $pdo = $this->container->get('db.pdo');
        $sql = "UPDATE chat_messages SET text = :text, edited_at = NOW(), row_version = row_version + 1 WHERE id = :id AND deleted_at IS NULL";
        $params = ['text' => $text, 'id' => (int)$message['id']];
        if ($expectedRowVersion !== null) {
            $sql .= " AND row_version = :expected_row_version";
            $params['expected_row_version'] = $expectedRowVersion;
        }
        $upd = $pdo->prepare($sql);
        $upd->execute($params);
        if ($upd->rowCount() === 0) {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'));
        }
        $this->auditMessage((int)$message['id'], (int)$chat['id'], 'edit', (string)$message['text'], $text);

        return $this->success('MESSAGE_EDITED', $this->t('chat/messages.message_edited'));
    }

    /**
     * External user (client portal): delete own message within 10 minutes.
     * Defence-in-depth: project_client type + participant membership + own
     * non-deleted message within the window — all enforced server-side.
     */
    private function externalDeleteMessage(array $params, array $actor): JsonResponse
    {
        $publicId = trim((string)($params['public_id'] ?? ''));
        if ($publicId === '') return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        $chat = $this->resolveExternalChat($publicId, (int)$actor['id']);
        if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        $input = $this->request()->allInput();
        $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'chat_message');
        if ($precondition !== null) return $precondition;
        $expectedRowVersion = isset($input['row_version']) ? (int)$input['row_version'] : null;

        // Same window as the staff chat: 10 minutes for deletes.
        $message = $this->editableMessage((int)$chat['id'], (string)($params['message_public_id'] ?? ''), 10);
        if (!$message) return $this->error('DELETE_FORBIDDEN', $this->t('chat/messages.cannot_delete'), 403);
        if ($expectedRowVersion !== null && $expectedRowVersion !== (int)($message['row_version'] ?? 1)) {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'), ['row_version' => (int)($message['row_version'] ?? 1)]);
        }

        $pdo = $this->container->get('db.pdo');
        $sql = "UPDATE chat_messages SET deleted_at = NOW(), deleted_by_user_id = :uid, row_version = row_version + 1 WHERE id = :id AND deleted_at IS NULL";
        $params = ['uid' => (int)$actor['id'], 'id' => (int)$message['id']];
        if ($expectedRowVersion !== null) {
            $sql .= " AND row_version = :expected_row_version";
            $params['expected_row_version'] = $expectedRowVersion;
        }
        $upd = $pdo->prepare($sql);
        $upd->execute($params);
        if ($upd->rowCount() === 0) {
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'));
        }
        $this->auditMessage((int)$message['id'], (int)$chat['id'], 'delete', (string)$message['text'], null);

        return $this->success('MESSAGE_DELETED', $this->t('chat/messages.message_deleted'));
    }

    public function messageHistory(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        if (!$service->assertParticipant((int)$chat['id'], $this->currentUserId())) {
            return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
        }

        $pdo = $this->container->get('db.pdo');
        $msgStmt = $pdo->prepare(
            "SELECT id FROM chat_messages WHERE chat_id = :cid AND public_id = :pid LIMIT 1"
        );
        $msgStmt->execute([
            'cid' => (int)$chat['id'],
            'pid' => (string)($params['message_public_id'] ?? ''),
        ]);
        $messageId = (int)$msgStmt->fetchColumn();
        if ($messageId <= 0) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        $auditStmt = $pdo->prepare("
            SELECT al.id, al.public_id, al.action, al.before_text, al.after_text, al.created_at,
                   u.full_name as actor_name, u.login as actor_login
            FROM chat_message_audit_logs al
            JOIN users u ON u.id = al.actor_user_id
            WHERE al.message_id = :mid AND al.chat_id = :cid AND al.action = 'edit'
            ORDER BY al.id DESC
        ");
        $auditStmt->execute(['mid' => $messageId, 'cid' => (int)$chat['id']]);
        $history = $auditStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return $this->success('MESSAGE_HISTORY', $this->t('common/messages.ok'), ['items' => $history]);
    }

    public function uploadAttachment(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        if (!$service->assertParticipant((int)$chat['id'], $this->currentUserId())) {
            return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
        }

        $file = $this->request()->files['file'] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return $this->error('FILE_REQUIRED', $this->t('chat/messages.file_required'), 400);
        $maxChatSize = (int)$this->container->get('config')->get('security.uploads.max_size_bytes', 104857600);
        if ((int)($file['size'] ?? 0) > $maxChatSize) return $this->error('FILE_TOO_LARGE', $this->t('chat/messages.file_too_large'), 422);
        $fileValidation = $this->validateChatUpload($file);
        if ($fileValidation !== null) return $this->error($fileValidation['code'], $fileValidation['message'], 422);

        $pdo = $this->container->get('db.pdo');
        $msgPublicId = 'msg_' . bin2hex(random_bytes(8));
        $text = trim((string)($this->request()->allInput()['text'] ?? ''));
        if (mb_strlen($text) > 4000) return $this->error('TEXT_TOO_LONG', $this->t('chat/messages.message_too_long'), 422);
        $chatOrgId = (int)($chat['organization_id'] ?? $this->organizationId());
        $hasMsgOrg = $this->tableHasColumn($pdo, 'chat_messages', 'organization_id');
        if ($hasMsgOrg && $chatOrgId > 0) {
            $pdo->prepare("
                INSERT INTO chat_messages (public_id, organization_id, chat_id, sender_user_id, message_type, text, created_at)
                VALUES (:pid, :org_id, :cid, :uid, 'attachment', :text, NOW())
            ")->execute(['pid' => $msgPublicId, 'org_id' => $chatOrgId, 'cid' => (int)$chat['id'], 'uid' => $this->currentUserId(), 'text' => $text]);
        } else {
            $pdo->prepare("
                INSERT INTO chat_messages (public_id, chat_id, sender_user_id, message_type, text, created_at)
                VALUES (:pid, :cid, :uid, 'attachment', :text, NOW())
            ")->execute(['pid' => $msgPublicId, 'cid' => (int)$chat['id'], 'uid' => $this->currentUserId(), 'text' => $text]);
        }
        $msgId = (int)$pdo->lastInsertId();

        try {
            $fileRow = $this->storeAttachment($msgPublicId, $file);
        } catch (\Throwable $storeFailure) {
            // No half-written attachment: a failed move/record leaves neither a
            // dangling message row nor a file the chat history cannot reference.
            $pdo->prepare('DELETE FROM chat_messages WHERE id = :id')->execute(['id' => $msgId]);
            AppLog::error('chat_attachment_store_failed', [
                'exception' => get_class($storeFailure),
                'chat_public_id' => (string)($chat['public_id'] ?? ''),
                'message_public_id' => $msgPublicId,
            ]);
            return $this->error('UPLOAD_FAILED', $this->t('chat/messages.upload_failed', 'Failed to store the attachment'), 500);
        }
        $pdo->prepare("UPDATE chats SET last_message_at = NOW() WHERE id = :cid")->execute(['cid' => (int)$chat['id']]);

        $service->markRead((int)$chat['id'], $this->currentUserId());
        $service->notifyMessage($chat, ['public_id' => $msgPublicId, 'id' => $msgId, 'text' => $text !== '' ? $text : $this->t('chat/messages.attached_file') . ': ' . $fileRow['original_name']], $this->user()['user'] ?? []);

        // Chat attachments are files too: fire the same event the generic file
        // endpoint does so module hooks and webhook subscriptions see them.
        $this->dispatchModuleHook(ModuleEvents::FILE_UPLOADED, [
            'file_public_id' => (string)($fileRow['public_id'] ?? ''),
            'entity_type' => 'chat_message',
            'entity_public_id' => (string)$msgPublicId,
            'uploader_public_id' => (string)($fileRow['uploader']['public_id'] ?? ''),
            'size_bytes' => (int)($fileRow['size_bytes'] ?? 0),
            'actor_id' => $this->currentUserId(),
        ]);

        return $this->success('ATTACHMENT_UPLOADED', $this->t('chat/messages.attachment_uploaded'), ['message_public_id' => $msgPublicId, 'file' => $fileRow], status: 201);
    }

    public function downloadAttachment(array $params = []): array
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return ['error' => 'FILE_NOT_FOUND'];

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!$chat) return ['error' => 'FILE_NOT_FOUND'];
        $pdo = $this->container->get('db.pdo');
        $stmt = $pdo->prepare("
            SELECT f.*
            FROM files f
            JOIN chat_messages cm ON cm.public_id = f.entity_public_id
            WHERE f.public_id = :fid
              AND f.entity_type = 'chat_message'
              AND cm.chat_id = :cid
              AND cm.deleted_at IS NULL
              AND f.is_deleted = 0
            LIMIT 1
        ");
        $stmt->execute(['fid' => (string)($params['file_public_id'] ?? ''), 'cid' => (int)$chat['id']]);
        $file = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($file) || !is_file((string)($file['storage_path'] ?? ''))) return ['error' => 'FILE_NOT_FOUND'];

        // H-8 fix: prevent path traversal — resolved path must stay within allowed directories.
        $realPath = realpath((string)$file['storage_path']);
        $allowedBase = realpath(dirname(__DIR__, 3) . '/storage_api/uploads');
        $realNorm = $realPath !== false ? str_replace('\\', '/', $realPath) : '';
        $baseNorm = $allowedBase !== false ? rtrim(str_replace('\\', '/', $allowedBase), '/') : '';
        if ($realNorm === '' || $baseNorm === '' || !str_starts_with($realNorm, $baseNorm . '/')) {
            return ['error' => 'FILE_NOT_FOUND'];
        }

        $ext = strtolower(pathinfo((string)$file['original_name'], PATHINFO_EXTENSION));
        $isSafeRasterImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)
            && in_array((string)$file['mime_type'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);

        return [
            'path' => $realPath,
            'name' => (string)$file['original_name'],
            'mime' => (string)$file['mime_type'],
            'size' => (int)$file['size_bytes'],
            'inline' => $isSafeRasterImage,
        ];
    }

    public function markRead(array $params = []): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        // External users: defence-in-depth type check
        $actor = $this->user()['user'] ?? [];
        if (!empty((int)($actor['is_external'] ?? 0))) {
            $publicId = trim((string)($params['public_id'] ?? ''));
            if ($publicId === '') return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            $stmt = $this->container->get('db.pdo')->prepare('SELECT id FROM chats WHERE public_id = :pid LIMIT 1');
            $stmt->execute(['pid' => $publicId]);
            $chatId = (int)$stmt->fetchColumn();
            if ($chatId <= 0) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            /** @var ChatService $service */
            $service = $this->container->get('service.chat');
            $chat = $service->getChatForExternal($chatId, (int)$actor['id']);
            if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
            $service->markRead($chatId, (int)$actor['id']);
            return $this->success('CHAT_READ', $this->t('chat/messages.marked_read'));
        }

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!$chat) return $this->error('NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        if (!$service->assertParticipant((int)$chat['id'], $this->currentUserId())) {
            return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
        }
        $service->markRead((int)$chat['id'], $this->currentUserId());

        return $this->success('CHAT_READ', $this->t('chat/messages.marked_read'));
    }

    public function unreadCount(): JsonResponse
    {
        $auth = $this->user();
        $user = $auth['user'] ?? [];
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $user = $this->organizationScopedActor($user);
        $organizationId = (int)($user['organization_id'] ?? 0);
        $isExternal = !empty((int)($user['is_external'] ?? 0));

        try {
            $pdo = $this->container->get('db.pdo');
            $hasArchived = $this->tableHasColumn($pdo, 'chats', 'archived_at');
            $archivedFilter = $hasArchived ? 'AND c.archived_at IS NULL' : '';
            $orgFilter = $organizationId > 0 ? 'AND c.organization_id = :organization_id' : '';
            $externalFilter = $isExternal ? "AND c.type = 'project_client'" : '';
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM chats c
                JOIN chat_participants cp ON cp.chat_id = c.id AND cp.user_id = :uid
                WHERE (SELECT COUNT(*) FROM chat_messages cm WHERE cm.chat_id = c.id AND cm.id > COALESCE((SELECT last_read_message_id FROM chat_read_markers WHERE chat_id = c.id AND user_id = :uid2), 0) AND cm.deleted_at IS NULL) > 0
                {$archivedFilter} {$orgFilter} {$externalFilter}
            ");
            $params = ['uid' => $userId, 'uid2' => $userId];
            if ($organizationId > 0) $params['organization_id'] = $organizationId;
            $stmt->execute($params);
            $count = (int)$stmt->fetchColumn();
            return $this->success('UNREAD_COUNT', $this->t('common/messages.ok'), ['count' => $count]);
        } catch (\Throwable $e) {
            $reqId = bin2hex(random_bytes(6));
            AppLog::error("[ChatController::unreadCount][{$reqId}] " . $e->getMessage());
            return $this->error('ERROR', $this->t('common/messages.internal_error'), 500);
        }
    }

    public function archive(array $params): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        $user = $this->organizationScopedActor($this->user()['user'] ?? []);
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);

        $chat = $this->chatForCurrentUser((string)($params['public_id'] ?? ''));
        if (!is_array($chat)) return $this->error('CHAT_NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        if (!$service->assertParticipant((int)$chat['id'], $this->currentUserId())) {
            return $this->error('FORBIDDEN', $this->t('chat/messages.not_participant'), 403);
        }

        if (($chat['type'] ?? '') === 'ai_agent') {
            return $this->error('NOT_ALLOWED', $this->t('chat/messages.ai_chat_cannot_archive'), 422);
        }

        if ((int)($chat['created_by_user_id'] ?? 0) !== $userId) return $this->error('NOT_ALLOWED', $this->t('chat/messages.only_creator_archive'), 422);

        $pdo = $this->container->get('db.pdo');
        if (!$this->tableHasColumn($pdo, 'chats', 'archived_at')) $this->ensureChatArchiveColumns($pdo);

        if (!$this->tableHasColumn($pdo, 'chats', 'archived_at')) return $this->error('NOT_AVAILABLE', $this->t('chat/messages.archive_unavailable'), 503);

        try {
            $stmt = $pdo->prepare("SELECT id FROM chats WHERE public_id = :pid");
            $stmt->execute(['pid' => $chat['public_id']]);
            $chatId = (int)$stmt->fetchColumn();
            if ($chatId <= 0) return $this->error('CHAT_NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);

            $result = $service->archiveChat($chatId, $userId);
            if ($result === []) return $this->error('ARCHIVE_FAILED', $this->t('chat/messages.archive_failed'), 500);
            return $this->success('CHAT_ARCHIVED', $this->t('common/messages.ok'), ['chat' => $result]);
        } catch (\Throwable $e) {
            $reqId = bin2hex(random_bytes(6));
            AppLog::error("[ChatController::archive][{$reqId}] " . $e->getMessage());
            return $this->error('ERROR', $this->t('common/messages.internal_error'), 500);
        }
    }

    public function restore(array $params): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        $user = $this->organizationScopedActor($this->user()['user'] ?? []);
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);

        $publicId = (string)($params['public_id'] ?? '');

        $chat = $this->archivedChatForCurrentUser($publicId);
        if (!is_array($chat)) return $this->error('CHAT_NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        if ((int)($chat['archived_by_user_id'] ?? 0) !== $userId || empty($chat['archived_at'])) {
            return $this->error('CHAT_NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        }
        /** @var ChatService $service */
        $service = $this->container->get('service.chat');

        try {
            $chatId = (int)$chat['id'];

            $result = $service->restoreChat($chatId, $userId);
            if ($result === []) return $this->error('RESTORE_FAILED', $this->t('chat/messages.restore_failed'), 500);
            return $this->success('CHAT_RESTORED', $this->t('common/messages.ok'), ['chat' => $result]);
        } catch (\Throwable $e) {
            $reqId = bin2hex(random_bytes(6));
            AppLog::error("[ChatController::restore][{$reqId}] " . $e->getMessage());
            return $this->error('ERROR', $this->t('common/messages.internal_error'), 500);
        }
    }

    private function participantsForChatArchived(array $chat): array
    {
        $archivedParticipants = $this->decodeArchivedParticipants($chat['archived_participant_ids'] ?? '[]');
        $rolesById = [];
        foreach ($archivedParticipants as $participant) {
            $rolesById[(int)$participant['user_id']] = (string)$participant['role'];
        }
        $ids = array_keys($rolesById);
        if ($ids === []) return [];
        $pdo = $this->container->get('db.pdo');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT u.id, u.public_id, u.login, u.full_name FROM users u WHERE u.id IN ({$in})");
        $stmt->execute($ids);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($items as &$item) {
            $item['role'] = $rolesById[(int)($item['id'] ?? 0)] ?? 'member';
        }
        unset($item);
        return $items;
    }

    /**
     * Merge project_client chats of projects the staff actor can access into
     * the chat list, even when the actor is not an explicit participant.
     *
     * @param list<array> $items Current participant-scoped chat rows
     * @param array $actor Authenticated user row
     * @return list<array>
     */
    private function mergeStaffProjectClientChats(array $items, array $actor): array
    {
        $seen = [];
        foreach ($items as $item) {
            $seen[(string)($item['public_id'] ?? '')] = true;
        }

        try {
            /** @var ChatService $service */
            $service = $this->container->get('service.chat');
            /** @var \Api\System\Library\Service\ProjectService $projectService */
            $projectService = $this->container->get('service.project');
            foreach ($service->listProjectClientChats() as $chat) {
                $chatPublicId = (string)($chat['public_id'] ?? '');
                if ($chatPublicId === '' || isset($seen[$chatPublicId])) {
                    continue;
                }
                $projectPublicId = (string)($chat['project_public_id'] ?? '');
                $project = $projectService->get($projectPublicId, $actor);
                if ($projectPublicId === '' || !$project) {
                    continue;
                }
                $seen[$chatPublicId] = true;
                $items[] = [
                    'id' => $chat['id'],
                    'public_id' => $chatPublicId,
                    'title' => $chat['title'] ?? '',
                    'type' => 'project_client',
                    'project_id' => $chat['project_id'] ?? null,
                    'project_public_id' => $projectPublicId,
                    'project_client_public_id' => (string)($project['client_public_id'] ?? ''),
                    'is_favorite' => 0,
                    'muted_until' => null,
                    'last_read_id' => 0,
                    'unread' => 0,
                    'last_message' => null,
                    'last_message_type' => null,
                    'last_sender' => null,
                    'participant_names' => null,
                    'last_message_at' => $chat['last_message_at'] ?? null,
                    'created_at' => $chat['created_at'] ?? null,
                ];
            }
        } catch (\Throwable $e) {
            AppLog::error('[ChatController::mergeStaffProjectClientChats] ' . $e->getMessage());
        }

        return $items;
    }

    /**
     * Staff fallback: allow reading/writing a project_client chat when the
     * actor can access the linked project, even without explicit membership.
     * Returns the chat row (with project_public_id) or null.
     */
    private function clientChatForStaff(string $publicId, array $actor): ?array
    {
        if (empty((int)($actor['is_external'] ?? 0))) {
            /** @var ChatService $service */
            $service = $this->container->get('service.chat');
            $chat = $service->findProjectClientChatByPublicId($publicId);
            if ($chat && !empty($chat['project_public_id'])) {
                $scopedActor = $this->organizationScopedActor($actor);
                if (!ActorPermission::sameOrganization($scopedActor, $chat)) {
                    return null;
                }
                /** @var \Api\System\Library\Service\ProjectService $projectService */
                $projectService = $this->container->get('service.project');
                if ($projectService->get((string)$chat['project_public_id'], $scopedActor)) {
                    return $chat;
                }
            }
        }
        return null;
    }

    private function chatForCurrentUser(string $publicId): ?array
    {
        $publicId = trim($publicId);
        $userId = $this->currentUserId();
        if ($publicId === '' || $userId <= 0) return null;
        $actor = $this->organizationScopedActor((array)(($this->user()['user'] ?? [])));
        $organizationId = (int)($actor['organization_id'] ?? 0);
        $organizationFilter = $organizationId > 0 ? ' AND c.organization_id = :organization_id' : '';

        // project_public_id / project_client_public_id are needed by the chat
        // page to prefill the task-create dialog with the linked project and
        // its client (and to deep-link project chats from the project page).
        $stmt = $this->container->get('db.pdo')->prepare("
            SELECT c.*, p.public_id AS project_public_id, p.client_public_id AS project_client_public_id,
                cp.is_favorite, cp.muted_until, COALESCE(rm.last_read_message_id, 0) as last_read_seq
            FROM chats c
            JOIN chat_participants cp ON cp.chat_id = c.id AND cp.user_id = :uid
            LEFT JOIN chat_read_markers rm ON rm.chat_id = c.id AND rm.user_id = :uid2
            LEFT JOIN projects p ON p.id = c.project_id
            WHERE c.public_id = :pid
              {$organizationFilter}
            LIMIT 1
        ");
        $params = ['pid' => $publicId, 'uid' => $userId, 'uid2' => $userId];
        if ($organizationId > 0) $params['organization_id'] = $organizationId;
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        if (!ActorPermission::sameOrganization($actor, $row)) {
            return null;
        }

        return $row;
    }

    private function isAiAvailableForActor(array $actor): bool
    {
        try {
            if (!$this->container->has('service.ai_availability')) {
                return false;
            }
            /** @var \Api\System\Library\Service\AiAvailabilityService $aiAvailability */
            $aiAvailability = $this->container->get('service.ai_availability');
            $avail = $aiAvailability->getAvailability($actor);
            return \Api\System\Library\Service\AiAvailabilityService::chatAvailable($avail);
        } catch (\Throwable) {
            return false;
        }
    }

    private function assistantForActor(array $actor): array
    {
        $available = empty($actor['is_external']) && $this->isAiAvailableForActor($actor);
        if (!empty($actor['is_external'])) return ['available' => false];
        $stmt = $this->container->get('db.pdo')->query("SELECT id, public_id, login, full_name FROM users
            WHERE login IN ('ai_agent','agent') ORDER BY id ASC LIMIT 1");
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['login' => 'ai_agent', 'full_name' => 'AI Ассистент'];
        if (stripos((string)($user['full_name'] ?? ''), 'copilot') !== false) {
            $user['full_name'] = 'AI Ассистент';
        }
        return array_merge($user, ['available' => $available]);
    }

    private function archivedChatForCurrentUser(string $publicId): ?array
    {
        $publicId = trim($publicId);
        $userId = $this->currentUserId();
        if ($publicId === '' || $userId <= 0) return null;
        $actor = $this->organizationScopedActor((array)(($this->user()['user'] ?? [])));
        $organizationId = (int)($actor['organization_id'] ?? 0);
        $organizationFilter = $organizationId > 0 ? ' AND c.organization_id = :organization_id' : '';

        $stmt = $this->container->get('db.pdo')->prepare("
            SELECT c.*, p.public_id AS project_public_id, p.client_public_id AS project_client_public_id,
                0 AS is_favorite, NULL AS muted_until
            FROM chats c
            LEFT JOIN projects p ON p.id = c.project_id
            WHERE c.public_id = :pid
              AND c.archived_by_user_id = :uid
              AND c.archived_at IS NOT NULL
              {$organizationFilter}
            LIMIT 1
        ");
        $params = ['pid' => $publicId, 'uid' => $userId];
        if ($organizationId > 0) $params['organization_id'] = $organizationId;
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        if (!ActorPermission::sameOrganization($actor, $row)) {
            return null;
        }

        return $row;
    }

    /**
     * @return list<array{user_id:int,role:string}>
     */
    private function decodeArchivedParticipants(mixed $raw): array
    {
        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) return [];
        $items = [];
        foreach ($decoded as $entry) {
            if (is_array($entry)) {
                $userId = (int)($entry['user_id'] ?? $entry['id'] ?? 0);
                $role = (string)($entry['role'] ?? 'member') === 'admin' ? 'admin' : 'member';
            } else {
                $userId = (int)$entry;
                $role = 'member';
            }
            if ($userId > 0) $items[$userId] = ['user_id' => $userId, 'role' => $role];
        }
        return array_values($items);
    }

    private function currentUserId(): int
    {
        return (int)(($this->user()['user'] ?? [])['id'] ?? 0);
    }

    private function organizationId(): int
    {
        $auth = $this->user();
        if (!$auth) {
            return 0;
        }
        $actor = $this->organizationScopedActor((array)($auth['user'] ?? []));
        return (int)($actor['organization_id'] ?? 0);
    }

    private function participantsForChat(int $chatId): array
    {
        // L-4: email is excluded — client-chat participants include external
        // users who must not see internal staff emails through chat metadata.
        $stmt = $this->container->get('db.pdo')->prepare("
            SELECT u.id, u.public_id, u.full_name, u.login, cp.role, cp.joined_at
            FROM chat_participants cp
            JOIN users u ON u.id = cp.user_id
            WHERE cp.chat_id = :cid
            ORDER BY CASE cp.role WHEN 'admin' THEN 0 ELSE 1 END, COALESCE(NULLIF(u.full_name, ''), u.login)
        ");
        $stmt->execute(['cid' => $chatId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function resolveReplyMessage(int $chatId, string $publicId): ?array
    {
        if ($chatId <= 0 || trim($publicId) === '') return null;
        $stmt = $this->container->get('db.pdo')->prepare("SELECT id, public_id, chat_id, sender_user_id, reply_to_message_id, message_type, text, created_at, deleted_at FROM chat_messages WHERE chat_id = :cid AND public_id = :pid AND deleted_at IS NULL LIMIT 1");
        $stmt->execute(['cid' => $chatId, 'pid' => trim($publicId)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function editableMessage(int $chatId, string $messagePublicId, int $windowMinutes = 60): ?array
    {
        $windowMinutes = max(1, min(1440, $windowMinutes));
        $stmt = $this->container->get('db.pdo')->prepare("
            SELECT *
            FROM chat_messages
            WHERE chat_id = :cid
              AND public_id = :pid
              AND sender_user_id = :uid
              AND deleted_at IS NULL
              AND created_at >= DATE_SUB(NOW(), INTERVAL :window MINUTE)
            LIMIT 1
        ");
        $stmt->execute([
            'cid' => $chatId,
            'pid' => $messagePublicId,
            'uid' => $this->currentUserId(),
            'window' => $windowMinutes,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function auditMessage(int $messageId, int $chatId, string $action, ?string $before, ?string $after): void
    {
        $this->container->get('db.pdo')->prepare("
            INSERT INTO chat_message_audit_logs (public_id, message_id, chat_id, actor_user_id, action, before_text, after_text, created_at)
            VALUES (:pid, :mid, :cid, :uid, :action, :before_text, :after_text, NOW())
        ")->execute([
            'pid' => 'cma_' . bin2hex(random_bytes(8)),
            'mid' => $messageId,
            'cid' => $chatId,
            'uid' => $this->currentUserId(),
            'action' => $action,
            'before_text' => $before,
            'after_text' => $after,
        ]);
    }

    private function attachFiles(array &$messages, string $chatPublicId): void
    {
        $ids = array_values(array_filter(array_map(static fn(array $message): string => (string)($message['public_id'] ?? ''), $messages)));
        if ($ids === []) return;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->container->get('db.pdo')->prepare("SELECT public_id, entity_public_id, original_name, mime_type, size_bytes, created_at FROM files WHERE entity_type = 'chat_message' AND is_deleted = 0 AND entity_public_id IN ({$placeholders}) ORDER BY id ASC");
        $stmt->execute($ids);
        $byMessage = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $file) {
            $file['download_url'] = '/api/index.php?route=api/v1/chats/' . rawurlencode($chatPublicId) . '/attachments/' . rawurlencode((string)$file['public_id']) . '/download';
            $byMessage[(string)$file['entity_public_id']][] = $file;
        }
        foreach ($messages as &$message) {
            $message['attachments'] = $byMessage[(string)($message['public_id'] ?? '')] ?? [];
        }
    }

    private function storeAttachment(string $messagePublicId, array $raw): array
    {
        $organizationId = $this->organizationId();
        $publicId = 'fil_' . bin2hex(random_bytes(8));
        $name = $this->sanitizeFileName((string)($raw['name'] ?? 'file.bin'));
        $tmp = (string)($raw['tmp_name'] ?? '');
        $mime = $this->normalizeUploadMime($this->detectMime($tmp) ?: (string)($raw['type'] ?? 'application/octet-stream'), $name);
        $size = (int)($raw['size'] ?? 0);
        $dir = dirname(__DIR__, 3) . '/storage_api/uploads/chat';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        // SEC-001: Store as .bin — no user-controlled extension on disk
        $path = $dir . '/' . $publicId . '.bin';
        // Gate: put index.html to prevent directory listing
        if (!is_file($dir . '/index.html')) {
            @file_put_contents($dir . '/index.html', '');
        }
        if (!move_uploaded_file($tmp, $path)) throw new \RuntimeException('UPLOAD_MOVE_FAILED');
        @chmod($path, 0640);

        // M-14 fix: strip EXIF metadata (GPS coordinates, camera model, etc.)
        // from uploaded images to prevent leaking personal information.
        if (str_starts_with($mime, 'image/')) {
            $this->stripExifMetadata($path, $mime);
            // Re-encoding changes the byte size; keep the stored metadata in
            // sync with the file that will actually be streamed later.
            $actualSize = @filesize($path);
            if ($actualSize !== false) {
                $size = (int)$actualSize;
            }
        }

        try {
            $pdo = $this->container->get('db.pdo');
            $hasOrg = $this->tableHasColumn($pdo, 'files', 'organization_id');
            if ($hasOrg && $organizationId > 0) {
                $pdo->prepare("
                    INSERT INTO files (public_id, organization_id, entity_type, entity_public_id, uploader_user_id, original_name, storage_path, mime_type, size_bytes, is_deleted, created_at)
                    VALUES (:pid, :org_id, 'chat_message', :entity_pid, :uid, :name, :path, :mime, :size, 0, NOW())
                ")->execute([
                    'pid' => $publicId,
                    'org_id' => $organizationId,
                    'entity_pid' => $messagePublicId,
                    'uid' => $this->currentUserId(),
                    'name' => $name,
                    'path' => $path,
                    'mime' => $mime,
                    'size' => $size,
                ]);
            } else {
                $pdo->prepare("
                    INSERT INTO files (public_id, entity_type, entity_public_id, uploader_user_id, original_name, storage_path, mime_type, size_bytes, is_deleted, created_at)
                    VALUES (:pid, 'chat_message', :entity_pid, :uid, :name, :path, :mime, :size, 0, NOW())
                ")->execute([
                    'pid' => $publicId,
                    'entity_pid' => $messagePublicId,
                    'uid' => $this->currentUserId(),
                    'name' => $name,
                    'path' => $path,
                    'mime' => $mime,
                    'size' => $size,
                ]);
            }
        } catch (\Throwable $recordFailure) {
            // The bytes were already moved: never leave an unreferenced file on disk.
            if (is_file($path)) @unlink($path);
            throw $recordFailure;
        }

        return [
            'public_id' => $publicId,
            'original_name' => $name,
            'mime_type' => $mime,
            'size_bytes' => $size,
        ];
    }

    /**
     * @return array{code:string,message:string}|null
     */
    private function validateChatUpload(array $raw): ?array
    {
        $name = $this->sanitizeFileName((string)($raw['name'] ?? 'file.bin'));
        $tmp = (string)($raw['tmp_name'] ?? '');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = $this->normalizeUploadMime($this->detectMime($tmp) ?: (string)($raw['type'] ?? 'application/octet-stream'), $name);

        $blockedExt = [
            'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar', 'pht',
            'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'bat', 'cmd', 'com', 'exe', 'msi', 'dll',
            'so', 'jsp', 'jspx', 'asp', 'aspx', 'ashx', 'asmx', 'cfm', 'htaccess', 'user.ini',
            'svg', 'html', 'htm', 'xhtml', 'shtml', 'xml', 'swf', 'js', 'mjs', 'cjs', 'ps1',
            'jar', 'scr', 'hta', 'vbs',
        ];

        $cleanName = basename(str_replace('\\', '/', $name));
        $parts = explode('.', strtolower($cleanName));
        array_shift($parts);
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '' && in_array($part, $blockedExt, true)) {
                return ['code' => 'FILE_TYPE_NOT_ALLOWED', 'message' => $this->t('chat/messages.file_type_not_allowed')];
            }
        }

        if (count($parts) >= 2) {
            for ($i = 0; $i < count($parts) - 1; $i++) {
                $compound = trim($parts[$i] . '.' . $parts[$i + 1]);
                if (in_array($compound, $blockedExt, true)) {
                    return ['code' => 'FILE_TYPE_NOT_ALLOWED', 'message' => $this->t('chat/messages.file_type_not_allowed')];
                }
            }
        }

        if ($ext === '' || in_array($ext, $blockedExt, true)) {
            return ['code' => 'FILE_TYPE_NOT_ALLOWED', 'message' => $this->t('chat/messages.file_type_not_allowed')];
        }

        $allowed = [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'gif' => ['image/gif'],
            'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
            'txt' => ['text/plain'],
            'csv' => ['text/plain', 'text/csv', 'application/csv'],
            'doc' => ['application/msword', 'application/octet-stream'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'ppt' => ['application/vnd.ms-powerpoint', 'application/octet-stream'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
            'zip' => ['application/zip', 'application/x-zip-compressed'],
        ];

        if (!isset($allowed[$ext]) || !in_array($mime, $allowed[$ext], true)) {
            return ['code' => 'FILE_TYPE_NOT_ALLOWED', 'message' => $this->t('chat/messages.file_type_not_allowed')];
        }

        return null;
    }

    private function normalizeUploadMime(string $mime, string $fileName): string
    {
        $mime = strtolower(trim(explode(';', $mime)[0]));
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if ($mime === 'image/pjpeg') return 'image/jpeg';
        if ($mime === 'text/comma-separated-values') return 'text/csv';
        if ($mime === 'application/x-zip') return 'application/zip';
        if ($mime === 'application/octet-stream' && in_array($ext, ['doc', 'xls', 'ppt'], true)) return $mime;
        return $mime !== '' ? $mime : 'application/octet-stream';
    }

    private function sanitizeFileName(string $name): string
    {
        $name = trim(basename(str_replace('\\', '/', $name)));
        $name = preg_replace('/[\x00-\x1F\x7F]+/', '', $name) ?? '';
        return $name !== '' ? mb_substr($name, 0, 180) : 'file.bin';
    }

    private function detectMime(string $path): string
    {
        if ($path === '' || !is_file($path) || !function_exists('finfo_open')) return '';
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) return '';
        $mime = finfo_file($finfo, $path);
        return is_string($mime) ? $mime : '';
    }

    /**
     * M-14 fix: strip EXIF metadata (GPS coordinates, camera model, timestamps)
     * from uploaded images. Uses GD to re-encode the image, which naturally
     * strips all EXIF data. Falls back silently if GD is unavailable.
     */
    private function stripExifMetadata(string $path, string $mime): void
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return; // GD not available — cannot strip EXIF
        }

        $imageData = @file_get_contents($path);
        if ($imageData === false) {
            return;
        }

        $image = @imagecreatefromstring($imageData);
        if ($image === false) {
            return; // Not a valid image — leave as-is
        }

        // Re-encode as JPEG (strips all EXIF by design).
        // For PNG, also re-encode (strips tEXt/iTXt metadata).
        $tmpPath = $path . '.tmp';
        $ok = false;
        if ($mime === 'image/jpeg' || $mime === 'image/jpg') {
            $ok = imagejpeg($image, $tmpPath, 92);
        } elseif ($mime === 'image/png') {
            $ok = imagepng($image, $tmpPath, 6);
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            $ok = imagewebp($image, $tmpPath, 92);
        }

        imagedestroy($image);

        if ($ok && is_file($tmpPath)) {
            rename($tmpPath, $path);
        } elseif (is_file($tmpPath)) {
            @unlink($tmpPath);
        }
    }

    // ---------------------------------------------------------------------------
    // External user client chat methods
    // ---------------------------------------------------------------------------

    private function externalUser(): array
    {
        $user = $this->user()['user'] ?? [];
        if (empty((int)($user['is_external'] ?? 0))) {
            return [];
        }
        return $user;
    }

    /**
     * GET /api/v1/chats/{public_id}/messages — external actor read
     */
    public function externalMessages(array $params): JsonResponse
    {
        $actor = $this->externalUser();
        if ($actor === []) {
            return $this->error('EXTERNAL_ACCESS_DENIED', $this->t('common/messages.external_access_only'), 403);
        }

        $publicId = trim((string)($params['public_id'] ?? ''));
        if ($publicId === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422);
        }

        $chat = $this->resolveExternalChat($publicId, (int)$actor['id']);
        if (!$chat) {
            return $this->error('CHAT_NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        }

        $limit = max(1, min(100, (int)($this->request()->input('limit', '50'))));
        $offset = max(0, (int)($this->request()->input('offset', '0')));

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        $result = $service->getClientChatMessages((int)$chat['id'], (int)$actor['id'], $limit, $offset);

        return $this->success('CHAT_MESSAGES', $this->t('chat/messages.loaded'), $result);
    }

    /**
     * POST /api/v1/chats/{public_id}/messages — external actor send
     */
    public function externalSendMessage(array $params): JsonResponse
    {
        $actor = $this->externalUser();
        if ($actor === []) {
            return $this->error('EXTERNAL_ACCESS_DENIED', $this->t('common/messages.external_access_only'), 403);
        }

        $publicId = trim((string)($params['public_id'] ?? ''));
        if ($publicId === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422);
        }

        $chat = $this->resolveExternalChat($publicId, (int)$actor['id']);
        if (!$chat) {
            return $this->error('CHAT_NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        }

        $input = $this->request()->allInput();
        $text = trim((string)($input['text'] ?? ''));
        $replyTo = !empty($input['reply_to_message_public_id']) ? trim((string)$input['reply_to_message_public_id']) : null;

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        $result = $service->sendClientChatMessage((int)$chat['id'], (int)$actor['id'], $text, $replyTo);

        if (!$result['ok']) {
            return $this->error('SEND_FAILED', $this->t('chat/messages.send_failed'), 422);
        }

        return $this->success('CHAT_MESSAGE_SENT', $this->t('chat/messages.message_sent'), ['message' => $result['message'] ?? []]);
    }

    /**
     * POST /api/v1/chats/{public_id}/read — external actor mark read
     */
    public function externalMarkRead(array $params): JsonResponse
    {
        $actor = $this->externalUser();
        if ($actor === []) {
            return $this->error('EXTERNAL_ACCESS_DENIED', $this->t('common/messages.external_access_only'), 403);
        }

        $publicId = trim((string)($params['public_id'] ?? ''));
        if ($publicId === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422);
        }

        $chat = $this->resolveExternalChat($publicId, (int)$actor['id']);
        if (!$chat) {
            return $this->error('CHAT_NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        }

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        $service->markRead((int)$chat['id'], (int)$actor['id']);

        return $this->success('CHAT_READ', $this->t('common/messages.ok'));
    }

    /**
     * GET /api/v1/chats/{public_id} — external actor get chat details
     */
    public function externalGet(array $params): JsonResponse
    {
        $actor = $this->externalUser();
        if ($actor === []) {
            return $this->error('EXTERNAL_ACCESS_DENIED', $this->t('common/messages.external_access_only'), 403);
        }

        $publicId = trim((string)($params['public_id'] ?? ''));
        if ($publicId === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422);
        }

        $chat = $this->resolveExternalChat($publicId, (int)$actor['id']);
        if (!$chat) {
            return $this->error('CHAT_NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        }

        return $this->success('CHAT_DETAIL', $this->t('common/messages.ok'), ['chat' => $chat]);
    }

    /**
     * Staff-only: create or ensure a project_client chat for a project.
     */
    public function ensureClientChat(array $params): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        $user = $this->organizationScopedActor($this->user()['user'] ?? []);
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);

        $projectPublicId = trim((string)($params['project_public_id'] ?? ''));
        if ($projectPublicId === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422);
        }

        $projectService = $this->container->get('service.project');
        $project = $projectService->get($projectPublicId, $user);
        if (!$project) {
            return $this->error('NOT_FOUND', $this->t('common/messages.not_found'), 404);
        }

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        $chat = $service->ensureProjectClientChat($project, $userId);
        if ($chat === []) {
            return $this->error('CREATE_FAILED', $this->t('chat/messages.create_failed'), 500);
        }

        return $this->success('CLIENT_CHAT_CREATED', $this->t('common/messages.ok'), ['chat' => $chat]);
    }

    /**
     * Staff-only: add a participant to a project_client chat.
     */
    public function addClientChatParticipant(array $params): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        $user = $this->organizationScopedActor($this->user()['user'] ?? []);
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);

        $projectPublicId = trim((string)($params['project_public_id'] ?? ''));
        if ($projectPublicId === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422);
        }

        $input = $this->request()->allInput();
        $participantPublicId = trim((string)($input['user_public_id'] ?? ''));
        if ($participantPublicId === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422);
        }

        // Resolve the project
        $projectService = $this->container->get('service.project');
        $project = $projectService->get($projectPublicId, $user);
        if (!$project) {
            return $this->error('NOT_FOUND', $this->t('common/messages.not_found'), 404);
        }

        // Resolve the participant user
        $userRepo = $this->container->get('repository.user');
        $participant = $userRepo->findByPublicId($participantPublicId);
        if (!$participant || ($participant['deleted_at'] ?? null) !== null) {
            return $this->error('USER_NOT_FOUND', $this->t('common/messages.not_found'), 404);
        }

        // M-3: validate the participant is an external user who is either
        // an observer of the project's counterparty or an executor with a
        // project grant. Outright reject adding internal users or guests
        // from unrelated counterparties to a client chat.
        if (empty($participant['is_external'])) {
            return $this->error('VALIDATION', $this->t('chat/messages.external_only_participant'), 422);
        }
        if (empty($participant['is_active'])) {
            return $this->error('VALIDATION', $this->t('chat/messages.participant_inactive'), 422);
        }
        $externalUserService = $this->container->get('service.external_user');
        if ($externalUserService) {
            $participantCpid = $externalUserService->getCounterpartyPublicId((int)$participant['id']);
            $participantRole = $externalUserService->getExternalRole((int)$participant['id']);
            $projectCpid = $project['client_public_id'] ?? '';
            $okCp = ($participantCpid !== '' && $projectCpid !== '' && $participantCpid === $projectCpid);
            if (!$okCp) {
                return $this->error('VALIDATION', $this->t('chat/messages.participant_other_counterparty'), 422);
            }
        }

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        $chat = $service->ensureProjectClientChat($project, $userId);
        if ($chat === []) {
            return $this->error('CREATE_FAILED', $this->t('chat/messages.create_failed'), 500);
        }

        $ok = $service->addClientChatParticipant((int)$chat['id'], (int)$participant['id']);
        if (!$ok) {
            return $this->error('ADD_FAILED', $this->t('common/messages.internal_error'), 500);
        }

        return $this->success('PARTICIPANT_ADDED', $this->t('common/messages.ok'));
    }

    /**
     * Staff-only: remove a participant from a project_client chat.
     */
    public function removeClientChatParticipant(array $params): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;

        $user = $this->organizationScopedActor($this->user()['user'] ?? []);
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);

        $projectPublicId = trim((string)($params['project_public_id'] ?? ''));
        $participantPublicId = trim((string)($params['user_public_id'] ?? ''));
        if ($projectPublicId === '' || $participantPublicId === '') {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422);
        }

        // Resolve the project
        $projectService = $this->container->get('service.project');
        $project = $projectService->get($projectPublicId, $user);
        if (!$project) {
            return $this->error('NOT_FOUND', $this->t('common/messages.not_found'), 404);
        }

        // Resolve the participant user
        $userRepo = $this->container->get('repository.user');
        $participant = $userRepo->findByPublicId($participantPublicId);
        if (!$participant) {
            return $this->error('USER_NOT_FOUND', $this->t('common/messages.not_found'), 404);
        }

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');
        $chat = $service->findSystemChat('project_client', (int)$project['id']);
        if (!$chat) {
            return $this->error('CHAT_NOT_FOUND', $this->t('chat/messages.chat_not_found'), 404);
        }

        $ok = $service->removeClientChatParticipant((int)$chat['id'], (int)$participant['id']);
        if (!$ok) {
            return $this->error('REMOVE_FAILED', $this->t('common/messages.internal_error'), 500);
        }

        return $this->success('PARTICIPANT_REMOVED', $this->t('common/messages.ok'));
    }

    /**
     * Resolve a chat for an external actor with defence-in-depth type check.
     * Returns null if the chat is not 'project_client', not found, or the
     * actor is not a participant.
     */
    private function resolveExternalChat(string $publicId, int $userId): ?array
    {
        if ($publicId === '' || $userId <= 0) {
            return null;
        }

        /** @var ChatService $service */
        $service = $this->container->get('service.chat');

        // First, find the chat by public_id
        $stmt = $this->container->get('db.pdo')->prepare(
            "SELECT id FROM chats WHERE public_id = :pid LIMIT 1"
        );
        $stmt->execute(['pid' => $publicId]);
        $chatId = (int)$stmt->fetchColumn();
        if ($chatId <= 0) {
            return null;
        }

        // Defence-in-depth: verify type + membership
        return $service->getChatForExternal($chatId, $userId);
    }
}

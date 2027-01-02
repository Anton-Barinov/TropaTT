<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Lightweight "what changed while I slept" digest for agents resuming work.
 */
final class AgentWhatsChangedService
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param list<string>|null $taskPublicIds
     * @param list<string>|null $accessibleProjectPublicIds null = unrestricted (root/manager); [] = none (fail-closed)
     * @return array<string,mixed>
     */
    public function digest(
        int $organizationId,
        string $sinceIso,
        ?string $projectPublicId = null,
        ?array $taskPublicIds = null,
        int $maxItems = 30,
        ?string $cursor = null,
        ?array $accessibleProjectPublicIds = null,
        bool $isExternal = false
    ): array {
        if ($isExternal || $organizationId < 1) {
            return ['error' => 'WHATS_CHANGED_ACCESS_DENIED'];
        }
        $maxItems = max(1, min(100, $maxItems));
        $effectiveSince = $sinceIso;
        $cursorCommentId = 0;
        if ($cursor !== null && trim($cursor) !== '') {
            $padded = strtr(trim($cursor), '-_', '+/');
            $decodedRaw = base64_decode($padded . str_repeat('=', (4 - strlen($padded) % 4) % 4), true);
            if (is_string($decodedRaw)) {
                $decoded = json_decode($decodedRaw, true);
                if (is_array($decoded) && is_string($decoded['ts'] ?? null) && trim($decoded['ts']) !== '') {
                    $effectiveSince = trim($decoded['ts']);
                    $cursorCommentId = max(0, (int)($decoded['id'] ?? 0));
                }
            }
        }
        $sinceTs = strtotime($effectiveSince);
        $since = gmdate('Y-m-d H:i:s', $sinceTs !== false ? $sinceTs : (time() - 3600));
        $summary = [
            'task_updates' => 0,
            'human_comments' => 0,
            'decisions_resolved' => 0,
            'spec_changes' => 0,
        ];
        if ($accessibleProjectPublicIds !== null) {
            $allowedProjects = array_values(array_unique(array_filter(
                array_map(static fn($v): string => trim((string)$v), $accessibleProjectPublicIds),
                static fn(string $v): bool => $v !== ''
            )));
            if ($allowedProjects === []) {
                return [
                    'server_now' => gmdate('c'),
                    'since' => gmdate('c', strtotime($since . ' UTC') ?: time()),
                    'next_cursor' => null,
                    'has_more' => false,
                    'summary' => $summary,
                    'items' => [],
                ];
            }
            if ($projectPublicId !== null && trim($projectPublicId) !== '' && !in_array(trim($projectPublicId), $allowedProjects, true)) {
                return [
                    'server_now' => gmdate('c'),
                    'since' => gmdate('c', strtotime($since . ' UTC') ?: time()),
                    'next_cursor' => null,
                    'has_more' => false,
                    'summary' => $summary,
                    'items' => [],
                ];
            }
        } else {
            $allowedProjects = null;
        }
        $items = [];

        // Task updates
        try {
            $params = ['org' => $organizationId, 'since' => $since];
            $filterSql = '';
            if ($allowedProjects !== null) {
                $ap = [];
                foreach ($allowedProjects as $i => $pid) {
                    $ap[] = ':ap_' . $i;
                    $params['ap_' . $i] = $pid;
                }
                $filterSql .= ' AND p.public_id IN (' . implode(',', $ap) . ')';
            }
            if ($projectPublicId !== null && trim($projectPublicId) !== '') {
                $filterSql .= ' AND p.public_id = :proj';
                $params['proj'] = trim($projectPublicId);
            }
            if ($taskPublicIds !== null && $taskPublicIds !== []) {
                $clean = array_values(array_slice(array_filter($taskPublicIds, 'is_string'), 0, 50));
                if ($clean !== []) {
                    $ph = [];
                    foreach ($clean as $i => $id) {
                        $ph[] = ':tid_' . $i;
                        $params['tid_' . $i] = $id;
                    }
                    $filterSql .= ' AND t.public_id IN (' . implode(',', $ph) . ')';
                }
            }
            $stmt = $this->pdo->prepare(
                "SELECT t.public_id, t.title, t.updated_at, t.status_code AS status
                 FROM tasks t
                 LEFT JOIN projects p ON p.id = t.project_id AND p.organization_id = t.organization_id
                 WHERE t.organization_id = :org AND t.deleted_at IS NULL AND t.updated_at > :since{$filterSql}
                 ORDER BY t.updated_at DESC
                 LIMIT {$maxItems}"
            );
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $summary['task_updates']++;
                $items[] = [
                    'ts' => (string)$row['updated_at'],
                    'kind' => 'task_update',
                    'entity_public_id' => (string)$row['public_id'],
                    'excerpt' => SecretOutputRedactor::redactString((string)$row['title'] . ' (' . (string)($row['status'] ?? '') . ')'),
                ];
            }
        } catch (Throwable) {
        }

        // Resolved swarm decisions
        try {
            $dParams = ['org' => $organizationId, 'since' => $since];
            $dFilter = '';
            if ($allowedProjects !== null) {
                $dap = [];
                foreach ($allowedProjects as $i => $pid) {
                    $dap[] = ':dap_' . $i;
                    $dParams['dap_' . $i] = $pid;
                }
                $dFilter .= ' AND project_public_id IN (' . implode(',', $dap) . ')';
            }
            if ($projectPublicId !== null && trim($projectPublicId) !== '') {
                $dFilter .= ' AND project_public_id = :proj';
                $dParams['proj'] = trim($projectPublicId);
            }
            $dStmt = $this->pdo->prepare(
                "SELECT public_id, title, chosen_option_key, resolved_at
                 FROM swarm_decisions
                 WHERE organization_id = :org AND status = 'resolved' AND resolved_at > :since{$dFilter}
                 ORDER BY resolved_at DESC
                 LIMIT {$maxItems}"
            );
            $dStmt->execute($dParams);
            foreach ($dStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $summary['decisions_resolved']++;
                $items[] = [
                    'ts' => (string)$row['resolved_at'],
                    'kind' => 'decision_resolved',
                    'entity_public_id' => (string)$row['public_id'],
                    'excerpt' => SecretOutputRedactor::redactString((string)$row['title'] . ' -> ' . (string)($row['chosen_option_key'] ?? '')),
                ];
            }
        } catch (Throwable) {
        }

        // Comments (non-empty), deterministic (created_at, id) keyset pagination (A11)
        $hasMore = false;
        $lastCommentTs = null;
        $lastCommentId = 0;
        try {
            $cParams = ['corg' => $organizationId, 'torg' => $organizationId, 'since' => $since, 'since_eq' => $since, 'cid' => $cursorCommentId];
            $cFilter = '';
            if ($allowedProjects !== null) {
                $cap = [];
                foreach ($allowedProjects as $i => $pid) {
                    $cap[] = ':cap_' . $i;
                    $cParams['cap_' . $i] = $pid;
                }
                $cFilter .= ' AND p.public_id IN (' . implode(',', $cap) . ')';
            }
            if ($projectPublicId !== null && trim($projectPublicId) !== '') {
                $cFilter .= ' AND p.public_id = :proj';
                $cParams['proj'] = trim($projectPublicId);
            }
            if ($taskPublicIds !== null && $taskPublicIds !== []) {
                $clean = array_values(array_slice(array_filter($taskPublicIds, 'is_string'), 0, 50));
                if ($clean !== []) {
                    $ph = [];
                    foreach ($clean as $i => $id) {
                        $ph[] = ':ctid_' . $i;
                        $cParams['ctid_' . $i] = $id;
                    }
                    $cFilter .= ' AND t.public_id IN (' . implode(',', $ph) . ')';
                }
            }
            $cLimit = $maxItems + 1;
            $cStmt = $this->pdo->prepare(
                "SELECT c.id, t.public_id, c.body, c.created_at
                 FROM comments c
                 JOIN tasks t ON t.id = c.task_id
                 LEFT JOIN projects p ON p.id = t.project_id AND p.organization_id = t.organization_id
                 WHERE c.organization_id = :corg AND t.organization_id = :torg
                   AND c.deleted_at IS NULL AND t.deleted_at IS NULL
                   AND (c.created_at > :since OR (c.created_at = :since_eq AND c.id > :cid)){$cFilter}
                 ORDER BY c.created_at ASC, c.id ASC
                 LIMIT {$cLimit}"
            );
            $cStmt->execute($cParams);
            $cRows = $cStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (count($cRows) > $maxItems) {
                $hasMore = true;
                $cRows = array_slice($cRows, 0, $maxItems);
            }
            foreach ($cRows as $row) {
                $summary['human_comments']++;
                $lastCommentTs = (string)$row['created_at'];
                $lastCommentId = (int)$row['id'];
                $items[] = [
                    'ts' => $lastCommentTs,
                    'kind' => 'human_comment',
                    'entity_public_id' => (string)$row['public_id'],
                    'excerpt' => SecretOutputRedactor::redactString(mb_substr((string)$row['body'], 0, 160)),
                ];
            }
        } catch (Throwable) {
        }

        usort($items, static fn(array $a, array $b): int => strcmp($b['ts'], $a['ts']));
        $items = array_slice($items, 0, $maxItems);
        $nextCursor = null;
        if ($lastCommentTs !== null && $lastCommentId > 0) {
            $nextCursor = rtrim(strtr(base64_encode((string)json_encode(['ts' => $lastCommentTs, 'id' => $lastCommentId], JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        } elseif ($items !== []) {
            $latestTs = (string)$items[0]['ts'];
            $nextCursor = rtrim(strtr(base64_encode((string)json_encode(['ts' => $latestTs, 'id' => 0], JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        }

        return [
            'server_now' => gmdate('c'),
            'since' => gmdate('c', strtotime($since . ' UTC') ?: time()),
            'next_cursor' => $nextCursor,
            'has_more' => $hasMore,
            'summary' => $summary,
            'items' => $items,
        ];
    }
}

<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Portable, sanitized JSON export/import bundle for project knowledge
 * (project_lessons, project-scoped agent_memory, and swarm_decisions).
 * Enforces organization isolation, SecretOutputRedactor, and bounded sizes.
 */
final class ProjectKnowledgeBundleService
{
    public const MAX_ITEMS_PER_SECTION = 100;
    public const MAX_IMPORT_BYTES = 524288; // 512 KiB
    public const BUNDLE_VERSION = 1;

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return array<string,mixed>
     */
    public function exportBundle(int $organizationId, string $projectPublicId): array
    {
        if ($organizationId < 1 || !preg_match('/\Aprj_[A-Za-z0-9]{1,60}\z/D', $projectPublicId)) {
            return ['ok' => false, 'error' => 'INVALID_PROJECT_ID'];
        }

        $lessons = [];
        try {
            $stmt = $this->pdo->prepare(
                'SELECT title, situation, lesson, tags_json, transfer_key, status
                 FROM project_lessons
                 WHERE organization_id = :org AND project_public_id = :proj AND status != \'rejected\'
                 ORDER BY id ASC
                 LIMIT ' . self::MAX_ITEMS_PER_SECTION
            );
            $stmt->execute(['org' => $organizationId, 'proj' => $projectPublicId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $tags = is_string($row['tags_json'] ?? null) ? json_decode($row['tags_json'], true) : [];
                $lessons[] = [
                    'title' => (string)($row['title'] ?? ''),
                    'situation' => $row['situation'] !== null ? (string)$row['situation'] : null,
                    'lesson' => (string)($row['lesson'] ?? ''),
                    'tags' => is_array($tags) ? array_values(array_filter($tags, 'is_string')) : [],
                    'transfer_key' => (string)($row['transfer_key'] ?? ''),
                    'status' => (string)($row['status'] ?? 'pending'),
                ];
            }
        } catch (Throwable) {
            // Optional table on minimal installs
        }

        $memory = [];
        try {
            $stmt = $this->pdo->prepare(
                'SELECT scope, key_name, value_text, value_type
                 FROM agent_memory
                 WHERE organization_id = :org AND project_public_id = :proj AND visibility = \'project\'
                 ORDER BY id ASC
                 LIMIT ' . self::MAX_ITEMS_PER_SECTION
            );
            $stmt->execute(['org' => $organizationId, 'proj' => $projectPublicId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $memory[] = [
                    'scope' => (string)($row['scope'] ?? 'global'),
                    'key_name' => (string)($row['key_name'] ?? ''),
                    'value_text' => (string)($row['value_text'] ?? ''),
                    'value_type' => (string)($row['value_type'] ?? 'string'),
                ];
            }
        } catch (Throwable) {
        }

        $decisions = [];
        try {
            $stmt = $this->pdo->prepare(
                'SELECT title, context, options_json, recommended_option_key, status, chosen_option_key, resolution_note
                 FROM swarm_decisions
                 WHERE organization_id = :org AND project_public_id = :proj
                 ORDER BY id ASC
                 LIMIT ' . self::MAX_ITEMS_PER_SECTION
            );
            $stmt->execute(['org' => $organizationId, 'proj' => $projectPublicId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $opts = is_string($row['options_json'] ?? null) ? json_decode($row['options_json'], true) : [];
                $decisions[] = [
                    'title' => (string)($row['title'] ?? ''),
                    'context' => (string)($row['context'] ?? ''),
                    'options' => is_array($opts) ? $opts : [],
                    'recommended_option_key' => $row['recommended_option_key'] !== null ? (string)$row['recommended_option_key'] : null,
                    'status' => (string)($row['status'] ?? 'open'),
                    'chosen_option_key' => $row['chosen_option_key'] !== null ? (string)$row['chosen_option_key'] : null,
                    'resolution_note' => $row['resolution_note'] !== null ? (string)$row['resolution_note'] : null,
                ];
            }
        } catch (Throwable) {
        }

        $bundle = [
            'bundle_version' => self::BUNDLE_VERSION,
            'project_public_id' => $projectPublicId,
            'exported_at' => gmdate('c'),
            'lessons' => $lessons,
            'memory' => $memory,
            'decisions' => $decisions,
        ];

        return ['ok' => true, 'bundle' => SecretOutputRedactor::redactValue($bundle)];
    }

    /**
     * @param array<string,mixed> $bundle
     * @return array<string,mixed>
     */
    public function importBundle(int $organizationId, int $actorUserId, string $projectPublicId, array $bundle): array
    {
        if ($organizationId < 1 || $actorUserId < 1 || !preg_match('/\Aprj_[A-Za-z0-9]{1,60}\z/D', $projectPublicId)) {
            return ['ok' => false, 'error' => 'INVALID_PROJECT_ID'];
        }
        $encoded = json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded) || strlen($encoded) > self::MAX_IMPORT_BYTES) {
            return ['ok' => false, 'error' => 'BUNDLE_TOO_LARGE'];
        }
        if ((int)($bundle['bundle_version'] ?? 0) !== self::BUNDLE_VERSION) {
            return ['ok' => false, 'error' => 'UNSUPPORTED_BUNDLE_VERSION'];
        }

        $lessons = is_array($bundle['lessons'] ?? null) ? $bundle['lessons'] : [];
        $memory = is_array($bundle['memory'] ?? null) ? $bundle['memory'] : [];
        $decisions = is_array($bundle['decisions'] ?? null) ? $bundle['decisions'] : [];
        if (count($lessons) > self::MAX_ITEMS_PER_SECTION
            || count($memory) > self::MAX_ITEMS_PER_SECTION
            || count($decisions) > self::MAX_ITEMS_PER_SECTION) {
            return ['ok' => false, 'error' => 'BUNDLE_ITEM_LIMIT_EXCEEDED'];
        }

        $now = gmdate('Y-m-d H:i:s');
        $imported = ['lessons' => 0, 'memory' => 0, 'decisions' => 0];
        $skipped = ['lessons' => 0, 'memory' => 0, 'decisions' => 0];

        // 1. Lessons (dedup by project + title)
        foreach ($lessons as $item) {
            if (!is_array($item)) {
                $skipped['lessons']++;
                continue;
            }
            $title = mb_substr(trim((string)($item['title'] ?? '')), 0, 200);
            $lesson = SecretOutputRedactor::redactString(trim((string)($item['lesson'] ?? '')));
            if ($title === '' || $lesson === '') {
                $skipped['lessons']++;
                continue;
            }
            $exists = $this->pdo->prepare('SELECT 1 FROM project_lessons WHERE organization_id = :org AND project_public_id = :proj AND title = :title LIMIT 1');
            $exists->execute(['org' => $organizationId, 'proj' => $projectPublicId, 'title' => $title]);
            if ($exists->fetchColumn() !== false) {
                $skipped['lessons']++;
                continue;
            }
            $situation = isset($item['situation']) && is_string($item['situation'])
                ? SecretOutputRedactor::redactString($item['situation'])
                : null;
            $tags = is_array($item['tags'] ?? null) ? array_values(array_slice(array_filter($item['tags'], 'is_string'), 0, 20)) : [];
            $transferKey = mb_substr(trim((string)($item['transfer_key'] ?? '')), 0, 160);
            $this->pdo->prepare(
                'INSERT INTO project_lessons (public_id, organization_id, project_public_id, title, situation, lesson, tags_json, transfer_key, status, proposed_by_user_id, created_at, updated_at)
                 VALUES (:pid, :org, :proj, :title, :sit, :lesson, :tags, :tkey, \'pending\', :actor, :now, :now2)'
            )->execute([
                'pid' => 'les_' . bin2hex(random_bytes(12)),
                'org' => $organizationId,
                'proj' => $projectPublicId,
                'title' => $title,
                'sit' => $situation,
                'lesson' => $lesson,
                'tags' => json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'tkey' => $transferKey,
                'actor' => $actorUserId,
                'now' => $now,
                'now2' => $now,
            ]);
            $imported['lessons']++;
        }

        // 2. Project-scoped memory (dedup by project + scope + key_name)
        foreach ($memory as $item) {
            if (!is_array($item)) {
                $skipped['memory']++;
                continue;
            }
            $scope = mb_substr(trim((string)($item['scope'] ?? 'global')), 0, 64);
            $keyName = mb_substr(trim((string)($item['key_name'] ?? '')), 0, 190);
            $valText = SecretOutputRedactor::redactString((string)($item['value_text'] ?? ''));
            if ($keyName === '' || $valText === '') {
                $skipped['memory']++;
                continue;
            }
            $exists = $this->pdo->prepare('SELECT 1 FROM agent_memory WHERE organization_id = :org AND project_public_id = :proj AND visibility = \'project\' AND scope = :scope AND key_name = :k LIMIT 1');
            $exists->execute(['org' => $organizationId, 'proj' => $projectPublicId, 'scope' => $scope, 'k' => $keyName]);
            if ($exists->fetchColumn() !== false) {
                $skipped['memory']++;
                continue;
            }
            $valType = mb_substr(trim((string)($item['value_type'] ?? 'string')), 0, 32);
            $this->pdo->prepare(
                'INSERT INTO agent_memory (public_id, organization_id, owner_user_id, scope, visibility, project_public_id, key_name, value_text, value_type, created_at, updated_at)
                 VALUES (:pid, :org, :actor, :scope, \'project\', :proj, :k, :val, :vtype, :now, :now2)'
            )->execute([
                'pid' => 'mem_' . bin2hex(random_bytes(12)),
                'org' => $organizationId,
                'actor' => $actorUserId,
                'scope' => $scope,
                'proj' => $projectPublicId,
                'k' => $keyName,
                'val' => $valText,
                'vtype' => $valType,
                'now' => $now,
                'now2' => $now,
            ]);
            $imported['memory']++;
        }

        // 3. Decisions (dedup by project + title; always imported as open unless resolved explicitly)
        foreach ($decisions as $item) {
            if (!is_array($item)) {
                $skipped['decisions']++;
                continue;
            }
            $title = mb_substr(trim((string)($item['title'] ?? '')), 0, 200);
            $context = SecretOutputRedactor::redactString(trim((string)($item['context'] ?? '')));
            if ($title === '' || $context === '') {
                $skipped['decisions']++;
                continue;
            }
            $exists = $this->pdo->prepare('SELECT 1 FROM swarm_decisions WHERE organization_id = :org AND project_public_id = :proj AND title = :title LIMIT 1');
            $exists->execute(['org' => $organizationId, 'proj' => $projectPublicId, 'title' => $title]);
            if ($exists->fetchColumn() !== false) {
                $skipped['decisions']++;
                continue;
            }
            $opts = is_array($item['options'] ?? null) ? array_slice($item['options'], 0, 10) : [];
            $recKey = isset($item['recommended_option_key']) && is_string($item['recommended_option_key'])
                ? mb_substr(trim($item['recommended_option_key']), 0, 32)
                : null;
            $this->pdo->prepare(
                'INSERT INTO swarm_decisions (public_id, organization_id, project_public_id, created_by_user_id, title, context, options_json, recommended_option_key, status, created_at, updated_at)
                 VALUES (:pid, :org, :proj, :actor, :title, :ctx, :opts, :rec, \'open\', :now, :now2)'
            )->execute([
                'pid' => 'dec_' . bin2hex(random_bytes(12)),
                'org' => $organizationId,
                'proj' => $projectPublicId,
                'actor' => $actorUserId,
                'title' => $title,
                'ctx' => $context,
                'opts' => json_encode(SecretOutputRedactor::redactValue($opts), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'rec' => $recKey,
                'now' => $now,
                'now2' => $now,
            ]);
            $imported['decisions']++;
        }

        return ['ok' => true, 'imported' => $imported, 'skipped' => $skipped];
    }
}

<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Api\System\Library\Language\LanguageManager;
use Api\System\Library\Language\TranslatableTrait;

final class IdeaService
{
    use TranslatableTrait;

    /**
     * @param PDO|\Closure():PDO $pdo A live handle, or a resolver called on every
     *        use. The resolver matters on the AI path: the service is built before
     *        a long provider call, and MySQL may close that handle while the model
     *        is answering. `db.pdo` is rebound on reconnect, so resolving per query
     *        keeps the service usable instead of failing with "MySQL server has
     *        gone away" afterwards.
     */
    public function __construct(private readonly PDO|\Closure $pdo, ?LanguageManager $lang = null) {
        $this->lang = $lang ?? new LanguageManager(__DIR__ . '/../../language');
    }

    private function pdo(): PDO
    {
        return $this->pdo instanceof \Closure ? ($this->pdo)() : $this->pdo;
    }

    /** @return array<string,mixed>|null */
    public function getByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        $scope = $organizationId !== null ? ' AND i.organization_id = :organization_id' : '';
        $stmt = $this->pdo()->prepare(
            "SELECT i.*, u.full_name AS author_name, u.login AS author_login, u.public_id AS author_public_id,
                (SELECT COUNT(*) FROM comments c WHERE c.entity_type = 'idea' AND c.entity_public_id = i.public_id) AS comment_count
             FROM ideas i
             LEFT JOIN users u ON u.id = i.author_user_id
             WHERE i.public_id = :pid{$scope}"
        );
        $params = ['pid' => $publicId];
        if ($organizationId !== null) $params['organization_id'] = $organizationId;
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return array<string,mixed>|null */
    public function get(string $publicId, ?int $organizationId = null): ?array
    {
        return $this->getByPublicId($publicId, $organizationId);
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->pdo()->prepare("SELECT id, public_id, title, description, author_user_id, category, region, visibility, target_date, created_at, status, vote_count, coverage_json, known_facts_json, ai_analysis_at, product, row_version FROM ideas WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return array{items: array<int,array<string,mixed>>, meta: array{pagination: array{total:int,limit:int,offset:int}}} */
    public function list(array $filters): array
    {
        $status = (string)($filters['status'] ?? '');
        $limit = min(50, max(1, (int)($filters['limit'] ?? 20)));
        $offset = max(0, (int)($filters['offset'] ?? 0));

        $where = [];
        $params = [];
        if (isset($filters['organization_id']) && (int)$filters['organization_id'] > 0) {
            $where[] = 'i.organization_id = :organization_id';
            $params['organization_id'] = (int)$filters['organization_id'];
        }
        if (isset($filters['user_id'])) {
            $userId = (int)$filters['user_id'];
            if ($userId > 0) {
                $where[] = "(i.visibility = 'public' OR i.author_user_id = :user_id)";
                $params['user_id'] = $userId;
            } else {
                $where[] = "i.visibility = 'public'";
            }
        }
        if ($status !== '') { $where[] = 'i.status = :status'; $params['status'] = $status; }
        if (isset($filters['category']) && (string)$filters['category'] !== '') {
            $where[] = 'i.category = :category';
            $params['category'] = (string)$filters['category'];
        }
        $period = (string)($filters['period'] ?? '');
        if ($period === 'today') {
            $where[] = 'DATE(i.created_at) = CURDATE()';
        } elseif ($period === 'week') {
            $where[] = 'i.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
        } elseif ($period === 'month') {
            $where[] = 'i.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $orderBy = match ((string)($filters['sort'] ?? 'votes')) {
            'newest' => 'i.created_at DESC',
            'oldest' => 'i.created_at ASC',
            'comments' => 'comment_count DESC, i.created_at DESC',
            default => 'i.vote_count DESC, i.created_at DESC',
        };
        $stmt = $this->pdo()->prepare("SELECT i.*, u.full_name as author_name, u.login as author_login, u.public_id as author_public_id, (SELECT COUNT(*) FROM comments c WHERE c.entity_type = 'idea' AND c.entity_public_id = i.public_id) as comment_count FROM ideas i LEFT JOIN users u ON u.id = i.author_user_id {$whereSql} ORDER BY {$orderBy} LIMIT :limit OFFSET :offset");
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $countStmt = $this->pdo()->prepare("SELECT COUNT(*) FROM ideas i {$whereSql}");
        foreach ($params as $k => $v) $countStmt->bindValue($k, $v);
        $countStmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'meta' => ['pagination' => ['total' => (int)$countStmt->fetchColumn(), 'limit' => $limit, 'offset' => $offset]],
        ];
    }

    public function create(array $input, int $userId): array
    {
        $publicId = 'idea_' . bin2hex(random_bytes(12));
        $this->pdo()->prepare("INSERT INTO ideas (public_id, title, description, author_user_id, status, category, created_at) VALUES (:pid, :title, :desc, :uid, 'draft', :cat, NOW())")
            ->execute(['pid' => $publicId, 'title' => $input['title'], 'desc' => $input['description'] ?? '', 'uid' => $userId, 'cat' => $input['category'] ?? '']);
        return $this->getByPublicId($publicId);
    }

    public function update(string $publicId, array $input): ?array
    {
        $idea = $this->getByPublicId($publicId);
        if (!$idea) return null;
        $this->pdo()->prepare("UPDATE ideas SET title = :t, description = :d, row_version = row_version + 1 WHERE public_id = :pid")
            ->execute(['t' => $input['title'] ?? $idea['title'], 'd' => $input['description'] ?? $idea['description'], 'pid' => $publicId]);
        return $this->getByPublicId($publicId);
    }

    public function updateStatus(int $ideaId, string $status): void
    {
        $this->pdo()->prepare("UPDATE ideas SET status = :s, row_version = row_version + 1 WHERE id = :id")->execute(['s' => $status, 'id' => $ideaId]);
    }

    public function saveClassification(int $ideaId, array $classifyResult): void
    {
        $this->pdo()->prepare("UPDATE ideas SET type = :t, domain = :d, maturity = :m, known_facts_json = :kf, unknowns_json = :un, ai_analysis_at = NOW(), row_version = row_version + 1 WHERE id = :id")
            ->execute([
                't' => $classifyResult['idea_type'] ?? null,
                'd' => $classifyResult['domain'] ?? null,
                'm' => $classifyResult['maturity'] ?? null,
                'kf' => json_encode($classifyResult['known_facts'] ?? [], JSON_UNESCAPED_UNICODE),
                'un' => json_encode($classifyResult['unknowns'] ?? [], JSON_UNESCAPED_UNICODE),
                'id' => $ideaId,
            ]);
    }

    public function saveAnalysisMap(int $ideaId, array $mapResult): void
    {
        $coverage = $mapResult['coverage'] ?? [];
        if (is_array($coverage)) {
            foreach ($coverage as $key => $value) {
                if (is_numeric($value)) {
                    $floatVal = (float)$value;
                    if ($floatVal > 0 && $floatVal <= 1) {
                        $coverage[$key] = (int)round($floatVal * 100);
                    } elseif ($floatVal > 1 && $floatVal <= 100) {
                        $coverage[$key] = (int)round($floatVal);
                    }
                }
            }
        }
        $this->pdo()->prepare("UPDATE ideas SET coverage_json = :c, assumptions_json = :a, row_version = row_version + 1 WHERE id = :id")
            ->execute(['c' => json_encode($coverage, JSON_UNESCAPED_UNICODE), 'a' => json_encode($mapResult['critical_gaps'] ?? [], JSON_UNESCAPED_UNICODE), 'id' => $ideaId]);
    }

    public function saveQuestions(int $ideaId, int $cycleId, array $questions): void
    {
        $this->pdo()->prepare("DELETE FROM idea_questions WHERE idea_id = :iid AND cycle_id = :cycle")->execute(['iid' => $ideaId, 'cycle' => $cycleId]);
        foreach ($questions as $idx => $q) {
            $qId = 'iq_' . bin2hex(random_bytes(8));
            $options = $q['options'] ?? $q['suggested_answers'] ?? [];
            $questionType = $q['question_type'] ?? 'multiple_choice';
            $allowUnknown = (int)($q['allow_unknown'] ?? 1);

            $normalizedOptions = [];
            $seenOptions = [];
            $seenKeys = [];
            foreach ($options as $opt) {
                if (is_array($opt)) {
                    $key = trim((string)($opt['key'] ?? $opt['value'] ?? $opt['label'] ?? ''));
                    $label = trim((string)($opt['label'] ?? $opt['value'] ?? $key));
                    $fingerprint = $this->optionFingerprint($label !== '' ? $label : $key);
                    $keyFingerprint = mb_strtolower($key);
                    if (($keyFingerprint === 'unknown' && isset($seenKeys['not_sure'])) || ($keyFingerprint === 'not_sure' && isset($seenKeys['unknown']))) continue;
                    if ($key === '' || $label === '' || $fingerprint === '' || isset($seenOptions[$fingerprint]) || isset($seenKeys[$keyFingerprint])) continue;
                    $seenOptions[$fingerprint] = true;
                    $seenKeys[$keyFingerprint] = true;
                    $normalizedOptions[] = ['key' => (string)$key, 'label' => (string)$label, 'description' => $opt['description'] ?? null];
                } else {
                    $key = trim((string)$opt);
                    $label = trim((string)$opt);
                    $fingerprint = $this->optionFingerprint($label);
                    $keyFingerprint = mb_strtolower($key);
                    if (($keyFingerprint === 'unknown' && isset($seenKeys['not_sure'])) || ($keyFingerprint === 'not_sure' && isset($seenKeys['unknown']))) continue;
                    if ($key === '' || $label === '' || $fingerprint === '' || isset($seenOptions[$fingerprint]) || isset($seenKeys[$keyFingerprint])) continue;
                    $seenOptions[$fingerprint] = true;
                    $seenKeys[$keyFingerprint] = true;
                    $normalizedOptions[] = ['key' => $key, 'label' => $label, 'description' => null];
                }
            }

            $needsOptions = in_array($questionType, ['single_choice', 'multiple_choice'], true);
            if ($needsOptions && count($normalizedOptions) < 2) {
                $questionType = 'text';
            }

            if ($allowUnknown && !isset($seenKeys['unknown']) && !isset($seenKeys['not_sure']) && !isset($seenOptions[$this->optionFingerprint($this->t('idea/messages.dont_know_yet'))])) {
                $normalizedOptions[] = ['key' => 'unknown', 'label' => $this->t('idea/messages.dont_know_yet'), 'description' => null];
            }

            $allowCustom = (int)($q['allow_custom_answer'] ?? $q['allow_custom'] ?? 1);
            $required = (int)($q['required'] ?? 1);
            $this->pdo()->prepare("INSERT INTO idea_questions (public_id, idea_id, cycle_id, question_text, reason, question_type, options_json, allow_custom, allow_unknown, required, dimension, impact, sort_order, created_at) VALUES (:pid, :iid, :cycle, :qt, :reason, :type, :opts, :ac, :au, :req, :dim, :impact, :sort, NOW())")
                ->execute([
                    'pid' => $qId, 'iid' => $ideaId, 'cycle' => $cycleId,
                    'qt' => $q['question_text'] ?? $q['question'] ?? '',
                    'reason' => $q['reason'] ?? '',
                    'type' => $questionType,
                    'opts' => json_encode($normalizedOptions, JSON_UNESCAPED_UNICODE),
                    'ac' => $allowCustom,
                    'au' => $allowUnknown,
                    'req' => $required,
                    'dim' => $q['dimension'] ?? null,
                    'impact' => $q['impact'] ?? 'medium',
                    'sort' => $idx,
                ]);
        }
    }

    private function optionFingerprint(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = preg_replace('/[^\p{L}\p{N}\s]+/u', '', $value) ?? $value;
        return trim($value);
    }

    public function saveAnswers(int $ideaId, array $answers): void
    {
        foreach ($answers as $ans) {
            $this->pdo()->prepare("INSERT INTO idea_answers (idea_id, question_id, answer_text, selected_option_key, selected_option_label, selected_options_json, is_custom, is_unknown, created_at) VALUES (:iid, :qid, :txt, :key, :lbl, :opts, :custom, :unk, NOW())")
                ->execute([
                    'iid' => $ideaId,
                    'qid' => (int)($ans['question_id'] ?? 0),
                    'txt' => $ans['answer_text'] ?? null,
                    'key' => $ans['selected_option_key'] ?? null,
                    'lbl' => $ans['selected_option_label'] ?? null,
                    'opts' => json_encode($ans['selected_options'] ?? [], JSON_UNESCAPED_UNICODE),
                    'custom' => (int)($ans['is_custom'] ?? 0),
                    'unk' => (int)($ans['is_unknown'] ?? 0),
                ]);
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function getQuestions(int $ideaId, ?int $cycleId = null): array
    {
        $sql = "SELECT iq.* FROM idea_questions iq WHERE iq.idea_id = :iid";
        $params = ['iid' => $ideaId];
        if ($cycleId !== null) { $sql .= ' AND iq.cycle_id = :cycle'; $params['cycle'] = $cycleId; }
        $sql .= ' ORDER BY iq.sort_order ASC';
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Batch-load last answers for all questions (eliminates N+1 queries)
        $questionIds = array_filter(array_map('intval', array_column($items, 'id')));
        $answerMap = [];
        if ($questionIds !== []) {
            $placeholders = implode(',', array_fill(0, count($questionIds), '?'));
            $ansStmt = $this->pdo()->prepare(
                'SELECT a.id, a.question_id, a.selected_option_key, a.selected_options_json, a.answer_text, a.is_custom, a.is_unknown, a.selected_option_label, a.created_at'
                . ' FROM idea_answers a'
                . ' INNER JOIN ('
                . '   SELECT question_id, MAX(id) AS max_id FROM idea_answers'
                . "   WHERE question_id IN ({$placeholders})"
                . '   GROUP BY question_id'
                . ' ) latest ON latest.question_id = a.question_id AND latest.max_id = a.id'
            );
            $ansStmt->execute(array_values($questionIds));
            foreach ($ansStmt->fetchAll(PDO::FETCH_ASSOC) as $answer) {
                $answerMap[(int)$answer['question_id']] = $answer;
            }
        }

        foreach ($items as &$item) {
            $item['options_json'] = json_decode($item['options_json'] ?? '[]', true);
            if (!is_array($item['options_json'])) $item['options_json'] = [];
            $item['options'] = $item['options_json'];
            $item['last_answer'] = $answerMap[(int)$item['id']] ?? null;
        }
        return $items;
    }

    public function saveAnalysis(int $ideaId, string $type, mixed $result): void
    {
        $inputHash = hash('sha256', json_encode($result));
        $promptV = '1.0.0';
        $schemaV = '1.0.0';

        $existing = $this->pdo()->prepare("SELECT id FROM idea_analyses WHERE idea_id = :iid AND analysis_type = :type AND input_hash = :hash LIMIT 1");
        $existing->execute(['iid' => $ideaId, 'type' => $type, 'hash' => $inputHash]);
        if ($existing->fetchColumn()) {
            return; // Idempotent: skip duplicate
        }

        $pid = 'ia_' . bin2hex(random_bytes(8));
        $json = is_array($result) ? json_encode($result, JSON_UNESCAPED_UNICODE) : (string)$result;
        $this->pdo()->prepare("INSERT INTO idea_analyses (public_id, idea_id, analysis_type, status, result_json, input_hash, prompt_version, schema_version, completed_at, created_at) VALUES (:pid, :iid, :type, 'completed', :json, :hash, :pv, :sv, NOW(), NOW())")
            ->execute(['pid' => $pid, 'iid' => $ideaId, 'type' => $type, 'json' => $json, 'hash' => $inputHash, 'pv' => $promptV, 'sv' => $schemaV]);
    }

    /** @return array<int,array<string,mixed>> */
    public function getAnalyses(int $ideaId): array
    {
        $stmt = $this->pdo()->prepare("SELECT id, public_id, idea_id, analysis_type, status, result_json, input_hash, prompt_version, schema_version, completed_at, created_at FROM idea_analyses WHERE idea_id = :iid ORDER BY created_at DESC");
        $stmt->execute(['iid' => $ideaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function getTaskDrafts(int $ideaId): array
    {
        $stmt = $this->pdo()->prepare("SELECT id, public_id, idea_id, parent_id, title, description, type, stage, priority, acceptance_criteria_json, estimated_duration, sort_order, created_at FROM idea_task_drafts WHERE idea_id = :iid ORDER BY sort_order ASC");
        $stmt->execute(['iid' => $ideaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function saveTaskDrafts(int $ideaId, array $tasks): void
    {
        $this->pdo()->prepare("DELETE FROM idea_task_drafts WHERE idea_id = :iid")->execute(['iid' => $ideaId]);
        $idMap = [];
        foreach ($tasks as $idx => $task) {
            $pid = 'itd_' . bin2hex(random_bytes(8));
            $this->pdo()->prepare("INSERT INTO idea_task_drafts (public_id, idea_id, parent_id, title, description, type, stage, priority, acceptance_criteria_json, estimated_duration, sort_order, created_at) VALUES (:pid, :iid, NULL, :title, :desc, :type, :stage, :pri, :ac, :dur, :sort, NOW())")
                ->execute([
                    'pid' => $pid, 'iid' => $ideaId, 'title' => $task['title'] ?? '', 'desc' => $task['description'] ?? '',
                    'type' => $task['type'] ?? 'other', 'stage' => $task['stage'] ?? 'clarification', 'pri' => $task['priority'] ?? 'normal',
                    'ac' => json_encode($task['acceptance_criteria'] ?? [], JSON_UNESCAPED_UNICODE),
                    'dur' => $task['estimated_duration'] ?? null, 'sort' => $idx,
                ]);
            $idMap[$task['temp_id'] ?? (string)$idx] = (int)$this->pdo()->lastInsertId();
        }
        // Second pass: set parent_id
        foreach ($tasks as $task) {
            if (!empty($task['parent_temp_id']) && isset($idMap[$task['parent_temp_id']])) {
                $childId = $idMap[$task['temp_id'] ?? ''] ?? null;
                if ($childId) {
                    $this->pdo()->prepare("UPDATE idea_task_drafts SET parent_id = :p WHERE id = :id")->execute(['p' => $idMap[$task['parent_temp_id']], 'id' => $childId]);
                }
            }
        }
    }
}

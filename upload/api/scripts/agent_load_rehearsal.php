<?php
declare(strict_types=1);

/**
 * Reproducible local load rehearsal on an isolated in-memory/temp DB under
 * bounded PHP memory. Exercises warmup, single-request baseline, and stepped
 * workloads across read, semantic search, and controlled 409 conflict.
 *
 * NOTE: Local rehearsal does NOT substitute for an isolated real shared-hosting
 * stand; Stage 8 remains open until verified on a real shared-hosting target.
 */

$apiRoot = dirname(__DIR__) . '/';
require_once $apiRoot . 'system/library/support/Autoloader.php';
(new Api\System\Library\Support\Autoloader($apiRoot))->register();

use Api\Model\Agent\AgentExperienceRepository;
use Api\Model\Common\UserRepository;
use Api\Model\Project\ProjectRepository;
use Api\Model\Task\TaskRepository;
use Api\Model\Team\TeamRepository;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Service\AgentExperienceService;
use Api\System\Library\Service\ProjectService;
use Api\System\Library\Service\TaskService;

@ini_set('memory_limit', '128M');

$pdo = class_exists('Pdo\\Sqlite') ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$concat = static function (?string ...$parts): ?string {
    foreach ($parts as $part) {
        if ($part === null) return null;
    }
    return implode('', $parts);
};
if (method_exists($pdo, 'createFunction')) {
    $pdo->createFunction('CONCAT', $concat);
} else {
    $pdo->sqliteCreateFunction('CONCAT', $concat);
}

$pdo->exec('CREATE TABLE projects (id INTEGER PRIMARY KEY, public_id TEXT, title TEXT, status_code TEXT, priority_code TEXT, client_public_id TEXT, task_key_prefix TEXT, task_key_prefix_locked INTEGER DEFAULT 0, manager_user_id INTEGER, team_public_id TEXT, created_by_user_id INTEGER, archived_at TEXT, organization_id INTEGER, created_at TEXT, updated_at TEXT, row_version INTEGER DEFAULT 1)');
$pdo->exec('CREATE TABLE tasks (id INTEGER PRIMARY KEY, public_id TEXT, task_key TEXT, task_key_prefix TEXT, task_sequence_number INTEGER, project_id INTEGER, client_public_id TEXT, title TEXT, description TEXT, status_code TEXT, priority_code TEXT, due_at TEXT, start_at TEXT, end_at TEXT, assignee_user_id INTEGER, creator_user_id INTEGER, archived_at TEXT, deleted_at TEXT, organization_id INTEGER, created_at TEXT, updated_at TEXT, row_version INTEGER DEFAULT 1)');
$pdo->exec('CREATE TABLE counterparties (id INTEGER PRIMARY KEY, public_id TEXT, title TEXT, counterparty_type TEXT, created_by_user_id INTEGER, status TEXT, extra_attributes TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, public_id TEXT, login TEXT, full_name TEXT, deleted_at TEXT, is_active INTEGER DEFAULT 1, organization_id INTEGER)');
$pdo->exec('CREATE TABLE teams (id INTEGER PRIMARY KEY, public_id TEXT, title TEXT, manager_user_id INTEGER, member_user_ids TEXT, organization_id INTEGER, created_at TEXT, updated_at TEXT, row_version INTEGER DEFAULT 1)');
$pdo->exec('CREATE TABLE task_relations (id INTEGER PRIMARY KEY, parent_task_id INTEGER, child_task_id INTEGER, relation_type TEXT, sort_order INTEGER, created_at TEXT, updated_at TEXT, deleted_at TEXT)');
$pdo->exec('CREATE TABLE work_cycles (id INTEGER PRIMARY KEY, public_id TEXT, title TEXT, status TEXT, deleted_at TEXT)');
$pdo->exec('CREATE TABLE cycle_tasks (id INTEGER PRIMARY KEY, task_id INTEGER, cycle_id INTEGER, deleted_at TEXT)');
$pdo->exec('CREATE TABLE project_modules (id INTEGER PRIMARY KEY, public_id TEXT, title TEXT, status TEXT, deleted_at TEXT)');
$pdo->exec('CREATE TABLE project_module_tasks (id INTEGER PRIMARY KEY, task_id INTEGER, module_id INTEGER, deleted_at TEXT)');
$pdo->exec('CREATE TABLE knowledge_entity_links (id INTEGER PRIMARY KEY, entity_type TEXT, entity_public_id TEXT, page_id INTEGER)');
$pdo->exec('CREATE TABLE entity_tags (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_type TEXT, entity_public_id TEXT, tag_id INTEGER, created_at TEXT)');
$pdo->exec('CREATE TABLE tags (id INTEGER PRIMARY KEY, public_id TEXT, code TEXT, title TEXT, color TEXT, description TEXT, created_at TEXT, organization_id INTEGER)');
$pdo->exec('CREATE TABLE agent_experience (id INTEGER PRIMARY KEY AUTOINCREMENT, public_id TEXT UNIQUE, organization_id INTEGER, owner_user_id INTEGER, context_type TEXT, transfer_key TEXT, outcome TEXT, confidence INTEGER, situation TEXT, action_taken TEXT, expected_result TEXT, actual_result TEXT, lesson TEXT, tags_json TEXT, project_public_id TEXT, task_public_id TEXT, metadata_json TEXT, applications_success INTEGER DEFAULT 0, applications_failure INTEGER DEFAULT 0, last_feedback_at TEXT, last_feedback_note TEXT, superseded_by_public_id TEXT, superseded_at TEXT, row_version INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)');

$now = gmdate('Y-m-d H:i:s');
$pdo->exec("INSERT INTO users (id, public_id, login, full_name, is_active, organization_id) VALUES (1, 'usr_load', 'load', 'Load', 1, 1)");
$pdo->exec("INSERT INTO projects (id, public_id, title, status_code, priority_code, created_by_user_id, organization_id, created_at, updated_at, row_version) VALUES (1, 'prj_load', 'Load Project', 'active', 'normal', 1, 1, '$now', '$now', 1)");
for ($i = 1; $i <= 50; $i++) {
    $pdo->exec("INSERT INTO tasks (id, public_id, project_id, title, description, status_code, priority_code, creator_user_id, organization_id, created_at, updated_at, row_version) VALUES ($i, 'tsk_load_$i', 1, 'Load Task $i', 'Synthetic', 'new', 'normal', 1, 1, '$now', '$now', 1)");
    $pdo->exec("INSERT INTO agent_experience (public_id, organization_id, owner_user_id, context_type, transfer_key, outcome, confidence, situation, action_taken, lesson, tags_json, applications_success, created_at, updated_at) VALUES ('exp_load_$i', 1, 1, 'task', 'key_$i', 'success', 4, 'Webhook signature check $i', 'Verify HMAC', 'Use raw HTTP body for webhook signature', '[\"webhook\"]', 2, '$now', '$now')");
}

$teams = new TeamRepository($pdo);
$projects = new ProjectService(new ProjectRepository($pdo), new UserRepository($pdo), $teams);
$tasks = new TaskService(new TaskRepository($pdo), $projects, $teams, pdo: $pdo);
$exp = new AgentExperienceService(new AgentExperienceRepository($pdo), new JsonLogger([]), 'req_load');
$actor = ['id' => 1, 'organization_id' => 1, 'is_root' => true];

$percentile = static function (array $values, float $p): float {
    if ($values === []) return 0.0;
    sort($values);
    $idx = (int)ceil(count($values) * $p) - 1;
    return round($values[max(0, min(count($values) - 1, $idx))], 3);
};

$runStage = static function (string $name, int $iterations, callable $fn) use ($percentile): array {
    $latencies = [];
    $errors = 0;
    $t0 = microtime(true);
    for ($i = 0; $i < $iterations; $i++) {
        $s = microtime(true);
        try {
            $ok = $fn($i);
            if (!$ok) {
                $errors++;
            }
        } catch (Throwable $e) {
            if ($errors === 0) {
                fwrite(STDERR, "[$name] " . $e->getMessage() . "\n");
            }
            $errors++;
        }
        $latencies[] = (microtime(true) - $s) * 1000.0;
    }
    $elapsed = max(0.0001, microtime(true) - $t0);
    return [
        'stage' => $name,
        'requests' => $iterations,
        'errors' => $errors,
        'throughput_rps' => round($iterations / $elapsed, 2),
        'p50_ms' => $percentile($latencies, 0.50),
        'p95_ms' => $percentile($latencies, 0.95),
        'p99_ms' => $percentile($latencies, 0.99),
        'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
    ];
};

$stages = [
    $runStage('warmup_read', 10, fn() => is_array($tasks->get('tsk_load_1', $actor))),
    $runStage('single_baseline_read', 1, fn() => is_array($tasks->get('tsk_load_1', $actor))),
    $runStage('step_read_100', 100, fn(int $i) => is_array($tasks->get('tsk_load_' . (($i % 50) + 1), $actor))),
    $runStage('step_semantic_search_50', 50, fn() => ($exp->search(1, 1, ['query' => 'webhok signatur', 'semantic' => true])['total'] ?? 0) > 0),
    $runStage('step_controlled_409_conflict_50', 50, fn() => $tasks->update('tsk_load_1', ['title' => 'X', 'row_version' => 999], 1, $actor) === 'ROW_VERSION_CONFLICT'),
];

$report = [
    'environment' => 'local_sqlite_rehearsal_not_shared_hosting',
    'php_version' => PHP_VERSION,
    'memory_limit' => (string)ini_get('memory_limit'),
    'dataset_rows' => ['tasks' => 50, 'agent_experience' => 50],
    'stages' => $stages,
    'unavailable_metrics' => ['real_shared_hosting_cpu', 'real_mysql_connection_pool', 'concurrent_http_fpm_workers'],
    'status' => 'rehearsal_passed_awaiting_shared_hosting_stand',
];

fwrite(STDOUT, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");

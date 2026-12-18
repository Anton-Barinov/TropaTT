<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Read-only database query benchmark for shared-hosting sizing.
 *
 * Runs bounded, parameter-free SELECT queries against representative indexed
 * tables using the application database configuration. It never writes data
 * and reports only timings, table existence and row counts (never row content
 * or credentials).
 *
 * Usage:
 *   php upload/api/scripts/benchmark_db.php [--iterations=20] [--json] [--max-avg-ms=500]
 */

use Api\System\Library\Config;
use Api\System\Library\Database\ConnectionManager;
use Api\System\Library\Support\Autoloader;
use Api\System\Library\Support\EnvLoader;

require_once __DIR__ . '/../system/library/support/Autoloader.php';
$apiRoot = dirname(__DIR__);
(new Autoloader($apiRoot))->register();

EnvLoader::loadFiles([
    dirname($apiRoot) . '/.env',
    $apiRoot . '/.env',
    dirname($apiRoot) . '/.env.local',
    $apiRoot . '/.env.local',
]);

$options = getopt('', ['iterations::', 'json', 'max-avg-ms::']);
$iterations = max(1, min(200, (int)($options['iterations'] ?? 20)));
$wantJson = array_key_exists('json', $options);
$maxAvgMs = isset($options['max-avg-ms']) && is_numeric($options['max-avg-ms'])
    ? max(0.1, (float)$options['max-avg-ms'])
    : null;

$config = new Config();
$config->load($apiRoot . '/config/database.php', 'database');
$config->load($apiRoot . '/config/install.php', 'install');
$manager = new ConnectionManager($config);
try {
    $pdo = $manager->connect();
} catch (Throwable $e) {
    fwrite(STDERR, "[FAIL] Database connection failed: " . $e->getMessage() . "\n");
    exit(1);
}
$resolved = $manager->resolvedDatabaseConfig();
$driver = (string)($resolved['driver'] ?? $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
$database = (string)($resolved['database'] ?? '');
if ($driver === 'mysql' && $database !== '') {
    // Never print host/user/password; a database name is enough context.
}

$queries = [
    'ping' => ['sql' => 'SELECT 1', 'params' => []],
    'migrations_count' => ['sql' => 'SELECT COUNT(*) FROM migrations', 'params' => []],
    'projects_recent_50' => [
        'sql' => 'SELECT id, public_id, title, status_code, updated_at FROM projects WHERE archived_at IS NULL ORDER BY updated_at DESC, id DESC LIMIT 50',
        'params' => [],
    ],
    'tasks_recent_50' => [
        'sql' => 'SELECT id, public_id, title, status_code, updated_at FROM tasks WHERE deleted_at IS NULL ORDER BY updated_at DESC, id DESC LIMIT 50',
        'params' => [],
    ],
    'mcp_ledger_recent_100' => [
        'sql' => 'SELECT id, public_id, tool, action, status, result_code, duration_ms, created_at FROM mcp_action_ledger ORDER BY id DESC LIMIT 100',
        'params' => [],
    ],
    'ai_usage_recent_100' => [
        'sql' => 'SELECT id, public_id, provider_public_id, action_type, status, total_tokens, latency_ms, created_at FROM ai_usage_logs ORDER BY id DESC LIMIT 100',
        'params' => [],
    ],
    'mcp_tasks_recent_50' => [
        'sql' => 'SELECT id, task_id, tool, status, attempts, created_at, updated_at FROM mcp_tasks ORDER BY id DESC LIMIT 50',
        'params' => [],
    ],
    'knowledge_pages_recent_50' => [
        'sql' => 'SELECT id, public_id, title, updated_at FROM knowledge_pages WHERE deleted_at IS NULL ORDER BY updated_at DESC, id DESC LIMIT 50',
        'params' => [],
    ],
    'users_public_50' => [
        'sql' => 'SELECT id, public_id, login, full_name FROM users WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 50',
        'params' => [],
    ],
];

function tableExists(PDO $pdo, string $driver, string $table): bool
{
    try {
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
            $stmt->execute([':table' => $table]);
            return (bool)$stmt->fetchColumn();
        }
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1');
        $stmt->execute([':table' => $table]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

$results = [];
$failures = [];
foreach ($queries as $name => $definition) {
    $sql = (string)$definition['sql'];
    $table = null;
    if (preg_match('/\bFROM\s+([a-zA-Z0-9_]+)/', $sql, $m) === 1) {
        $table = $m[1];
    }
    if ($table !== null && !tableExists($pdo, $driver, $table)) {
        $results[] = ['case' => $name, 'table' => $table, 'status' => 'skipped_missing_table'];
        continue;
    }
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute((array)($definition['params'] ?? []));
        $rowCount = $name === 'ping' ? 1 : count($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        $durations = [];
        for ($i = 0; $i < $iterations; $i++) {
            $start = hrtime(true);
            $stmt = $pdo->prepare($sql);
            $stmt->execute((array)($definition['params'] ?? []));
            $stmt->fetchAll(PDO::FETCH_ASSOC);
            $durations[] = (hrtime(true) - $start) / 1_000_000;
        }
        sort($durations);
        $avg = array_sum($durations) / count($durations);
        $p95Index = (int)ceil(count($durations) * 0.95) - 1;
        $row = [
            'case' => $name,
            'table' => $table ?? '-',
            'status' => 'ok',
            'iterations' => $iterations,
            'rows' => $rowCount,
            'min_ms' => round($durations[0], 3),
            'avg_ms' => round($avg, 3),
            'p95_ms' => round($durations[max(0, min(count($durations) - 1, $p95Index))], 3),
            'max_ms' => round($durations[count($durations) - 1], 3),
        ];
        if ($maxAvgMs !== null && $avg > $maxAvgMs) {
            $failures[] = $name . ' avg ' . round($avg, 3) . 'ms exceeds ' . $maxAvgMs . 'ms';
        }
        $results[] = $row;
    } catch (Throwable $e) {
        $results[] = ['case' => $name, 'table' => $table ?? '-', 'status' => 'error', 'error' => 'query_failed'];
        $failures[] = $name . ' failed';
    }
}

$report = [
    'generated_at' => gmdate('c'),
    'php_version' => PHP_VERSION,
    'driver' => $driver,
    'iterations' => $iterations,
    'cases' => $results,
    'ok' => $failures === [],
    'failures' => $failures,
];

if ($wantJson) {
    echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    echo "Database benchmark ({$driver}):\n";
    foreach ($results as $row) {
        if (($row['status'] ?? '') !== 'ok') {
            printf("  %-26s %s%s\n", $row['case'], $row['status'], isset($row['table']) ? ' (' . $row['table'] . ')' : '');
            continue;
        }
        printf(
            "  %-26s rows=%-4s min=%7.3fms avg=%7.3fms p95=%7.3fms max=%7.3fms\n",
            $row['case'],
            (string)$row['rows'],
            $row['min_ms'],
            $row['avg_ms'],
            $row['p95_ms'],
            $row['max_ms']
        );
    }
    echo $failures === [] ? "[OK] Database benchmark completed\n" : '[FAIL] ' . implode('; ', $failures) . "\n";
}
exit($failures === [] ? 0 : 1);

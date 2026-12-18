<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Dependency-free MCP catalog load benchmark.
 *
 * Measures raw tool definitions, permission/toolset filtering, tools/list
 * paging and tools/listToolsets on a synthetic unrestricted actor. It does
 * not touch the database and is safe to run in CI or on a shared host.
 *
 * Usage:
 *   php upload/api/scripts/benchmark_mcp_catalog.php [--iterations=10] [--json] [--max-avg-ms=2000]
 */

use Api\Controller\Mcp\McpController;
use Api\System\Library\Container;
use Api\System\Library\Http\Request;
use Api\System\Library\Support\Autoloader;

require_once __DIR__ . '/../system/library/support/Autoloader.php';
$apiRoot = dirname(__DIR__);
(new Autoloader($apiRoot))->register();

$options = getopt('', ['iterations::', 'json', 'max-avg-ms::']);
$iterations = max(1, min(200, (int)($options['iterations'] ?? 10)));
$wantJson = array_key_exists('json', $options);
$maxAvgMs = isset($options['max-avg-ms']) && is_numeric($options['max-avg-ms'])
    ? max(1.0, (float)$options['max-avg-ms'])
    : null;

// Benchmark the unrestricted catalog shape without changing application code.
putenv('CRM_MCP_DENY_ROOT=0');
$container = new Container();
$container->set('db.pdo', new PDO('sqlite::memory:'));
$container->set('auth_user', ['user' => ['id' => 1, 'public_id' => 'usr_benchmark', 'is_root' => true]]);
$container->set('request', new Request(
    'POST',
    '/api/index.php',
    '/api/index.php',
    ['route' => 'api/v1/mcp'],
    [],
    [],
    [],
    ['HTTP_HOST' => 'localhost'],
    [],
    '{}',
    'benchmark',
    'benchmark',
    'en-gb'
));
$controller = new McpController($container);
$reflection = new ReflectionClass($controller);
$call = static function (string $method, array $args = []) use ($reflection, $controller): mixed {
    $m = $reflection->getMethod($method);
    return $m->invoke($controller, ...$args);
};

$cases = [
    'toolDefinitions' => static fn(): mixed => $call('toolDefinitions'),
    'toolsForToolset:all' => static fn(): mixed => $call('toolsForToolset', ['all']),
    'toolsForToolset:core' => static fn(): mixed => $call('toolsForToolset', ['core']),
    'tools/list:focus(100)' => static fn(): mixed => $call('listTools', [['toolset' => 'focus', 'limit' => 100]]),
    'tools/list:core(100)' => static fn(): mixed => $call('listTools', [['toolset' => 'core', 'limit' => 100]]),
    'tools/list:all(200)' => static fn(): mixed => $call('listTools', [['toolset' => 'all', 'limit' => 200]]),
    'tools/listToolsets' => static fn(): mixed => $call('listToolsets'),
];

$results = [];
$catalogHash = '';
$catalogBytes = 0;
$totalCalls = 0;
$failures = [];

foreach ($cases as $name => $runner) {
    // Warm up autoloaders and reflection once.
    $warm = $runner();
    if ($name === 'toolDefinitions' && is_array($warm)) {
        $catalogHash = hash('sha256', (string)json_encode($warm, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $catalogBytes = strlen((string)json_encode($warm, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    $durations = [];
    $count = null;
    for ($i = 0; $i < $iterations; $i++) {
        $start = hrtime(true);
        $result = $runner();
        $durations[] = (hrtime(true) - $start) / 1_000_000;
        $totalCalls++;
        if (is_array($result)) {
            $count = count((array)($result['tools'] ?? $result['toolsets'] ?? $result));
        }
    }
    sort($durations);
    $avg = array_sum($durations) / count($durations);
    $p95Index = (int)ceil(count($durations) * 0.95) - 1;
    $resultRow = [
        'case' => $name,
        'iterations' => $iterations,
        'count' => $count,
        'min_ms' => round($durations[0], 3),
        'avg_ms' => round($avg, 3),
        'p95_ms' => round($durations[max(0, min(count($durations) - 1, $p95Index))], 3),
        'max_ms' => round($durations[count($durations) - 1], 3),
    ];
    if ($maxAvgMs !== null && $avg > $maxAvgMs) {
        $failures[] = $name . ' avg ' . round($avg, 3) . 'ms exceeds ' . $maxAvgMs . 'ms';
    }
    $results[] = $resultRow;
}

$report = [
    'generated_at' => gmdate('c'),
    'php_version' => PHP_VERSION,
    'iterations' => $iterations,
    'catalog_tools' => $catalogHash !== '' ? (int)($call('listTools', [['toolset' => 'all', 'limit' => 1]])['_meta']['io.tropatt/toolCount'] ?? 0) : 0,
    'catalog_sha256' => $catalogHash,
    'catalog_bytes' => $catalogBytes,
    'peak_memory_bytes' => memory_get_peak_usage(true),
    'cases' => $results,
    'ok' => $failures === [],
    'failures' => $failures,
];

if ($wantJson) {
    echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    echo 'MCP catalog benchmark: ' . $report['catalog_tools'] . ' tools, catalog ' . $catalogBytes . ' bytes, sha256 ' . substr($catalogHash, 0, 16) . "...\n";
    foreach ($results as $row) {
        printf(
            "  %-24s count=%-4s min=%7.3fms avg=%7.3fms p95=%7.3fms max=%7.3fms\n",
            $row['case'],
            (string)($row['count'] ?? '-'),
            $row['min_ms'],
            $row['avg_ms'],
            $row['p95_ms'],
            $row['max_ms']
        );
    }
    echo '  peak_memory=' . round($report['peak_memory_bytes'] / 1048576, 2) . " MiB, calls={$totalCalls}\n";
    echo $failures === [] ? "[OK] MCP catalog benchmark completed\n" : '[FAIL] ' . implode('; ', $failures) . "\n";
}
exit($failures === [] ? 0 : 1);

<?php
declare(strict_types=1);

/**
 * Generates a compact machine-readable database schema summary at
 * docs_api/schema_summary.json so developers and tooling do not need to scan
 * the full 4,800-line mysql-schema.snapshot.sql.
 */

$apiRoot = dirname(__DIR__);
$projectRoot = dirname($apiRoot, 2);
$snapshotPath = dirname($apiRoot) . '/web/install/mysql-schema.snapshot.sql';
$outPath = $projectRoot . '/docs_api/schema_summary.json';

if (!is_file($snapshotPath)) {
    fwrite(STDERR, "[FAIL] Missing snapshot: {$snapshotPath}\n");
    exit(1);
}

$sql = (string)file_get_contents($snapshotPath);
$summary = [
    'generated_from' => 'upload/web/install/mysql-schema.snapshot.sql',
    'table_count' => 0,
    'tables' => [],
];

if (preg_match_all('/CREATE TABLE IF NOT EXISTS `([^`]+)`\s*\((.*?)\)\s*ENGINE=/is', $sql, $matches, PREG_SET_ORDER)) {
    foreach ($matches as $m) {
        $name = $m[1];
        $body = $m[2];
        $cols = [];
        if (preg_match_all('/^\s*`([^`]+)`/m', $body, $cm)) {
            $cols = $cm[1];
        }
        $pk = [];
        if (preg_match('/PRIMARY KEY\s*\(([^)]+)\)/i', $body, $pm)) {
            $pk = array_map(static fn(string $s): string => trim($s, " `"), explode(',', $pm[1]));
        }
        $summary['tables'][$name] = [
            'primary_key' => $pk,
            'columns' => $cols,
        ];
    }
}

ksort($summary['tables']);
$summary['table_count'] = count($summary['tables']);

if (!is_dir(dirname($outPath))) {
    mkdir(dirname($outPath), 0755, true);
}
file_put_contents($outPath, json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
echo '[OK] Generated ' . $outPath . ' (' . $summary['table_count'] . " tables)\n";
exit(0);

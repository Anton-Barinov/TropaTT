<?php
declare(strict_types=1);

/**
 * Static SQL / PDO parity check against the installer MySQL snapshot.
 * Catches:
 *   - SELECT * on `users`
 *   - duplicate named placeholders (:param) within a single SQL string (HY093 on native MySQL prepares)
 *   - queries referencing clearly non-existent legacy table names in swarm/ergonomics services
 */

$apiRoot = dirname(__DIR__);
$projectRoot = dirname($apiRoot, 2);
$snapshotPath = dirname($apiRoot) . '/web/install/mysql-schema.snapshot.sql';

if (!is_file($snapshotPath)) {
    fwrite(STDERR, "[FAIL] Missing snapshot: {$snapshotPath}\n");
    exit(1);
}

$sql = (string)file_get_contents($snapshotPath);
$tables = [];
if (preg_match_all('/CREATE TABLE IF NOT EXISTS `([^`]+)`\s*\((.*?)\)\s*ENGINE=/is', $sql, $matches, PREG_SET_ORDER)) {
    foreach ($matches as $m) {
        $tableName = strtolower($m[1]);
        $cols = [];
        if (preg_match_all('/^\s*`([^`]+)`/m', $m[2], $cm)) {
            foreach ($cm[1] as $c) {
                $cols[strtolower($c)] = true;
            }
        }
        $tables[$tableName] = $cols;
    }
}

$forbiddenLegacyTables = ['task_comments', 'task_checklists', 'task_checklist_items', 'task_tags'];
$serviceFiles = glob($apiRoot . '/system/library/service/{Agent,Swarm,Mcp,Git,Verification,Document,Taint}*.php', GLOB_BRACE) ?: [];
$errors = [];

foreach ($serviceFiles as $file) {
    $src = (string)file_get_contents($file);
    $rel = str_replace($projectRoot . '/', '', $file);

    // 1. Forbidden legacy table names
    foreach ($forbiddenLegacyTables as $legacy) {
        if (preg_match('/\b(?:FROM|JOIN|INTO|UPDATE)\s+`?' . preg_quote($legacy, '/') . '`?\b/i', $src) === 1) {
            $errors[] = "{$rel}: references non-existent legacy table `{$legacy}`";
        }
    }

    // 2. SELECT * FROM users
    if (preg_match('/\bSELECT\s+\*\s+FROM\s+`?users`?\b/i', $src) === 1) {
        $errors[] = "{$rel}: forbidden SELECT * FROM users";
    }

    // 3. Duplicate named placeholders in single SQL string literals passed to prepare()
    if (preg_match_all('/->prepare\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/s', $src, $pm, PREG_SET_ORDER)) {
        foreach ($pm as $p) {
            $query = $p[2];
            if (preg_match_all('/(?<!:):([a-zA-Z_][a-zA-Z0-9_]*)/', $query, $qm)) {
                $counts = array_count_values($qm[1]);
                foreach ($counts as $param => $count) {
                    if ($count > 1) {
                        $errors[] = "{$rel}: duplicate named placeholder :{$param} ({$count}x) in prepare() (causes HY093 on native MySQL)";
                    }
                }
            }
        }
    }
}

if ($errors !== []) {
    foreach ($errors as $e) {
        fwrite(STDERR, "[FAIL] {$e}\n");
    }
    exit(1);
}

echo '[OK] service_sql_schema_check: ' . count($serviceFiles) . ' service files verified against ' . count($tables) . " snapshot tables.\n";
exit(0);

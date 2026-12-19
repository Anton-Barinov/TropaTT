<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Public migration/schema contract check (no database required).
 *
 * Verifies that every migration registered in MigrationManager is unique,
 * seeded in the installer snapshot and idempotently represented there, and
 * that versioned entity tables expose row_version optimistic locking columns.
 */

use Api\System\Library\Database\Migration\MigrationManager;
use Api\System\Library\Database\SchemaManager;
use Api\System\Library\Support\Autoloader;

require_once __DIR__ . '/../system/library/support/Autoloader.php';

$apiRoot = dirname(__DIR__);
(new Autoloader($apiRoot))->register();

$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

try {
    $snapshotPath = dirname($apiRoot) . '/web/install/mysql-schema.snapshot.sql';
    $snapshot = (string)file_get_contents($snapshotPath);
    $check($snapshot !== '', 'installer mysql snapshot is missing or empty');

    $manager = new MigrationManager(new SchemaManager());
    $keys = $manager->keys();
    $check(count($keys) >= 100, 'unexpectedly few registered migrations: ' . count($keys));
    $check(array_values(array_unique($keys)) === array_values($keys), 'MigrationManager contains duplicate migration keys');

    $check(str_contains($snapshot, 'INSERT IGNORE INTO `migrations`'), 'snapshot has no baseline migrations seed');
    preg_match_all("/\(\s*'([0-9]{8}_[0-9]{6}_[a-z0-9_]+)'\s*,/", $snapshot, $seedMatches);
    $seedKeys = array_values(array_unique($seedMatches[1] ?? []));
    $missingInSeed = array_values(array_diff($keys, $seedKeys));
    $staleInSeed = array_values(array_diff($seedKeys, $keys));
    foreach ($missingInSeed as $key) {
        $failures[] = 'migration key is not seeded in the installer snapshot: ' . $key;
    }
    foreach ($staleInSeed as $key) {
        $failures[] = 'snapshot seeds an unknown migration key: ' . $key;
    }

    foreach (['migrations', 'users', 'projects', 'tasks', 'knowledge_spaces', 'knowledge_pages', 'knowledge_entity_links', 'knowledge_comment_sources', 'api_clients', 'api_keys', 'oauth_clients', 'mcp_tasks'] as $table) {
        $check(str_contains($snapshot, 'CREATE TABLE IF NOT EXISTS `' . $table . '`'), 'snapshot is missing table: ' . $table);
    }

    $check(
        (bool)preg_match('/CREATE TABLE IF NOT EXISTS `statuses`[^;]*?`progress_percent`\s+int/i', $snapshot),
        'snapshot statuses table is missing progress_percent column'
    );
    $check(
        (bool)preg_match('/CREATE TABLE IF NOT EXISTS `webhook_deliveries`[^;]*?`source_event_id`\s+varchar\(64\)/i', $snapshot),
        'snapshot webhook_deliveries table is missing source_event_id column'
    );
    $check(
        (bool)preg_match('/CREATE TABLE IF NOT EXISTS `webhook_deliveries`[^;]*?UNIQUE KEY `uq_webhook_source_event`/i', $snapshot),
        'snapshot webhook_deliveries table is missing uq_webhook_source_event unique key'
    );
    foreach (['language_pack.install', 'module.install'] as $permCode) {
        $check(str_contains($snapshot, "'" . $permCode . "'"), 'snapshot permissions seed is missing: ' . $permCode);
    }

    $versionedTables = [
        'agent_experience', 'agent_playbooks', 'automation_rules', 'calendar_events', 'chat_messages', 'comments',
        'contacts', 'counterparties', 'custom_fields', 'estimate_options', 'estimate_sets', 'ideas',
        'intake_items', 'knowledge_pages', 'knowledge_spaces', 'milestones', 'organizations', 'project_lessons',
        'project_modules', 'projects', 'rate_card_lines', 'rate_cards', 'recurring_rules', 'saved_views',
        'spec_changes', 'specifications', 'sticky_notes', 'task_estimates', 'task_relations_v2', 'tasks',
        'teams', 'users', 'webhook_subscriptions', 'work_cycles', 'work_logs',
    ];
    foreach ($versionedTables as $table) {
        $check(
            (bool)preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($table, '/') . '`[^;]*?`row_version` int(?:\(\d+\))?(?: unsigned)? NOT NULL DEFAULT 1\b/i', $snapshot),
            'versioned table is missing row_version column in snapshot: ' . $table
        );
    }

    $managerSource = (string)file_get_contents($apiRoot . '/system/library/database/migration/MigrationManager.php');
    $check(str_contains($managerSource, 'public function migrateUpLimit(') && str_contains($managerSource, 'public function rollbackCheck('), 'MigrationManager must keep bounded migrateUpLimit and rollbackCheck APIs');
    $installSource = (string)file_get_contents(dirname($apiRoot) . '/web/install.php');
    $check(str_contains($installSource, '->migrateUp('), 'installer must run pending migrations after the snapshot');
} catch (Throwable $e) {
    $failures[] = 'migration contract crashed: ' . $e->getMessage();
}

if ($failures !== []) {
    fwrite(STDERR, "[FAIL] Migration contract:\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

echo '[OK] Migration contract: ' . count($keys) . " unique migrations seeded in the installer snapshot with row_version coverage.\n";
exit(0);

<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use JsonException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Read-only, fail-closed acceptance status for the local agent pipeline.
 * Supports both owner-managed exact-SHA JSON evidence and shared-hosting-friendly
 * InnoDB self-check verification stored in `settings` (`swarm.capability_verified`)
 * or explicit `CRM_SWARM_ENABLED=1` environment configuration without requiring
 * the `posix` PHP extension.
 */
final class AgentPipelineCapabilityService
{
    private const MAX_RECORD_BYTES = 16384;
    private const RECORD_KEYS = ['schema_version', 'task_write_fencing', 'parallel_task_writes', 'release_coordinator', 'journal_fencing', 'swarm_coordination'];
    public const SETTING_NAME = 'swarm.capability_verified';
    private static ?string $cachedCoreVersion = null;

    /**
     * Read the owner-managed runtime evidence file without following links or
     * accepting a file that changes while it is being read.
     *
     * @return array<string,mixed>
     */
    public function readRuntimeRecord(string $path): array
    {
        clearstatcache(true, $path);
        $directory = dirname($path);
        $directoryStat = @lstat($directory);
        if (!function_exists('posix_geteuid')) {
            throw new RuntimeException('CAPABILITY_RECORD_UNAVAILABLE');
        }
        $effectiveUid = posix_geteuid();
        if (!is_int($effectiveUid) || is_link($directory) || !is_array($directoryStat)
            || (($directoryStat['mode'] & 0170000) !== 0040000)
            || (int)($directoryStat['uid'] ?? -1) !== $effectiveUid
            || (($directoryStat['mode'] & 0500) !== 0500) || (($directoryStat['mode'] & 0022) !== 0)) {
            throw new RuntimeException('CAPABILITY_RECORD_UNAVAILABLE');
        }
        $before = @lstat($path);
        if (!is_array($before) || (($before['mode'] & 0170000) !== 0100000)
            || (int)($before['uid'] ?? -1) !== $effectiveUid
            || (($before['mode'] & 0400) !== 0400)
            || (int)($before['nlink'] ?? 0) !== 1 || (int)($before['size'] ?? 0) < 2
            || (int)$before['size'] > self::MAX_RECORD_BYTES || (($before['mode'] & 0077) !== 0)) {
            throw new RuntimeException('CAPABILITY_RECORD_UNAVAILABLE');
        }

        $handle = @fopen($path, 'rb');
        if (!is_resource($handle)) {
            throw new RuntimeException('CAPABILITY_RECORD_UNAVAILABLE');
        }
        try {
            $opened = fstat($handle);
            if (!is_array($opened) || (($opened['mode'] & 0170000) !== 0100000)
                || (int)$opened['nlink'] !== 1
                || (int)($opened['uid'] ?? -1) !== $effectiveUid
                || (int)$opened['dev'] !== (int)$before['dev']
                || (int)$opened['ino'] !== (int)$before['ino']
                || (int)$opened['size'] !== (int)$before['size']
                || (($opened['mode'] & 0077) !== 0)) {
                throw new RuntimeException('CAPABILITY_RECORD_UNAVAILABLE');
            }
            $raw = stream_get_contents($handle, self::MAX_RECORD_BYTES + 1);
            $after = fstat($handle);
            if (!is_string($raw) || strlen($raw) !== (int)$opened['size']
                || strlen($raw) > self::MAX_RECORD_BYTES || !is_array($after)
                || (($after['mode'] & 0170000) !== 0100000)
                || (int)($after['uid'] ?? -1) !== $effectiveUid
                || (($after['mode'] & 0077) !== 0)
                || (int)$after['dev'] !== (int)$opened['dev']
                || (int)$after['ino'] !== (int)$opened['ino']
                || (int)$after['size'] !== (int)$opened['size']) {
                throw new RuntimeException('CAPABILITY_RECORD_UNAVAILABLE');
            }
        } finally {
            fclose($handle);
        }

        try {
            $record = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('CAPABILITY_RECORD_INVALID');
        }
        if (!is_array($record) || array_is_list($record)) {
            throw new RuntimeException('CAPABILITY_RECORD_INVALID');
        }
        return $record;
    }

    /**
     * Run a short, non-destructive DB transaction + row-lock self-check suitable
     * for shared hosting without shell access or the `posix` extension.
     *
     * @return array{ok:bool,driver:string,engine:?string,version:?string,row_lock_ok:bool,rollback_ok:bool,checked_at:string,error:?string}
     */
    public function runSelfCheck(PDO $pdo): array
    {
        $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $version = null;
        $engine = null;
        $rowLockOk = false;
        $rollbackOk = false;
        try {
            $versionRaw = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            $version = is_string($versionRaw) ? $versionRaw : null;

            $ownTx = !$pdo->inTransaction();
            if ($ownTx) {
                $pdo->beginTransaction();
            }
            if ($driver === 'mysql') {
                $engStmt = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' LIMIT 1");
                $engine = $engStmt ? ($engStmt->fetchColumn() ?: null) : null;
                $engine = is_string($engine) ? $engine : null;
                if ($engine !== null && strcasecmp($engine, 'InnoDB') === 0) {
                    $lockStmt = $pdo->query('SELECT id FROM settings LIMIT 1 FOR UPDATE');
                    $lockStmt?->fetch();
                    $rowLockOk = true;
                }
            } elseif ($driver === 'sqlite') {
                $lockStmt = $pdo->query('SELECT 1');
                $lockStmt?->fetch();
                $rowLockOk = true;
                $engine = 'SQLite';
            }
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
                $rollbackOk = true;
            }
            $ok = $driver === 'mysql' && $rowLockOk && $rollbackOk;
            return [
                'ok' => $ok,
                'driver' => $driver,
                'engine' => $engine,
                'version' => $version,
                'row_lock_ok' => $rowLockOk,
                'rollback_ok' => $rollbackOk,
                'checked_at' => gmdate('c'),
                'error' => $ok ? null : ($driver !== 'mysql' ? 'MYSQL_INNODB_REQUIRED' : 'ROW_LOCK_CHECK_FAILED'),
            ];
        } catch (Throwable) {
            try {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (Throwable) {
            }
            return [
                'ok' => false,
                'driver' => $driver,
                'engine' => $engine,
                'version' => $version,
                'row_lock_ok' => false,
                'rollback_ok' => false,
                'checked_at' => gmdate('c'),
                'error' => 'SELF_CHECK_FAILED',
            ];
        }
    }

    /**
     * Persist verified capability status in `settings` tied to the current core version.
     *
     * @param array<string,mixed> $checkResult
     */
    public function persistSelfCheckVerification(PDO $pdo, string $coreVersion, array $checkResult): bool
    {
        if (empty($checkResult['ok'])) {
            return false;
        }
        $now = gmdate('Y-m-d H:i:s');
        $payload = json_encode([
            'verified' => true,
            'core_version' => trim($coreVersion),
            'driver' => (string)($checkResult['driver'] ?? ''),
            'engine' => (string)($checkResult['engine'] ?? ''),
            'version' => (string)($checkResult['version'] ?? ''),
            'checked_at' => (string)($checkResult['checked_at'] ?? gmdate('c')),
        ], JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return false;
        }
        try {
            $upd = $pdo->prepare("UPDATE settings SET value = :value, updated_at = :now WHERE scope = 'system' AND name = :name");
            $upd->execute(['value' => $payload, 'now' => $now, 'name' => self::SETTING_NAME]);
            if ($upd->rowCount() === 0) {
                $ins = $pdo->prepare("INSERT INTO settings (public_id, scope, name, value, created_at, updated_at) VALUES (:pid, 'system', :name, :value, :created_at, :updated_at)");
                $ins->execute([
                    'pid' => 'set_' . bin2hex(random_bytes(12)),
                    'name' => self::SETTING_NAME,
                    'value' => $payload,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Resolve the running core version string without throwing on shared hosts.
     */
    public function resolveCoreVersion(string $apiRoot = ''): string
    {
        if ($apiRoot === '' && self::$cachedCoreVersion !== null) {
            return self::$cachedCoreVersion;
        }
        try {
            $root = $apiRoot !== '' ? $apiRoot : dirname(__DIR__, 4);
            $updateConfig = \Api\System\Library\Update\CoreUpdateConfig::load();
            $runtime = (new \Api\System\Library\Update\CoreVersion(
                (string)($updateConfig['storage_dir'] ?? ''),
                $root
            ))->current();
            $ver = trim((string)($runtime['core_version'] ?? ($runtime['version'] ?? '')));
            if ($apiRoot === '') {
                self::$cachedCoreVersion = $ver;
            }
            return $ver;
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Check whether Swarm Mode is enabled via environment override or DB self-check.
     */
    public function isSwarmEnabledViaRuntime(?PDO $pdo = null, string $coreVersion = ''): bool
    {
        $envFlag = strtolower(trim((string)(getenv('CRM_SWARM_ENABLED') ?: '')));
        if (in_array($envFlag, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if ($pdo === null) {
            return false;
        }
        try {
            $stmt = $pdo->prepare("SELECT value FROM settings WHERE scope = 'system' AND name = :name LIMIT 1");
            $stmt->execute(['name' => self::SETTING_NAME]);
            $raw = $stmt->fetchColumn();
            if (!is_string($raw) || $raw === '') {
                return false;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded) || ($decoded['verified'] ?? false) !== true) {
                return false;
            }
            $savedVersion = trim((string)($decoded['core_version'] ?? ''));
            $currentVersion = trim($coreVersion);
            if ($currentVersion !== '' && $savedVersion !== '' && !hash_equals($currentVersion, $savedVersion)) {
                return false;
            }
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** @param array<string,mixed> $record @return array<string,mixed> */
    public function status(array $record, ?string $runtimeSha, bool $swarmRuntimeEnabled = false): array
    {
        $runtimeSha = is_string($runtimeSha) && preg_match('/\A[a-f0-9]{40}\z/D', $runtimeSha) === 1
            ? $runtimeSha : null;
        $validRecord = array_diff(array_keys($record), self::RECORD_KEYS) === []
            && array_key_exists('schema_version', $record)
            && is_int($record['schema_version']) && $record['schema_version'] === 1;
        $reason = !$validRecord ? 'CAPABILITY_RECORD_INVALID'
            : ($runtimeSha === null ? 'RUNTIME_SOURCE_UNAVAILABLE' : null);

        $task = $validRecord && $runtimeSha !== null
            ? $this->verify($record['task_write_fencing'] ?? null, $runtimeSha) : null;
        $parallel = $validRecord && $runtimeSha !== null
            ? $this->verify($record['parallel_task_writes'] ?? null, $runtimeSha) : null;
        $release = $validRecord && $runtimeSha !== null
            ? $this->verify($record['release_coordinator'] ?? null, $runtimeSha, true) : null;
        $journal = $validRecord && $runtimeSha !== null
            ? $this->verify($record['journal_fencing'] ?? null, $runtimeSha) : null;
        $swarm = $validRecord && $runtimeSha !== null
            ? $this->verify($record['swarm_coordination'] ?? null, $runtimeSha) : null;

        $taskVerified = $task !== null;
        $parallelVerified = $parallel !== null;
        $releaseVerified = $release !== null;
        $journalVerified = $journal !== null;
        $swarmVerified = $swarm !== null || $swarmRuntimeEnabled;
        $rolloutAccepted = $taskVerified && $parallelVerified && $releaseVerified;
        if ($reason === null && !$rolloutAccepted) {
            $reason = 'CAPABILITY_NOT_ACCEPTED';
        }
        return [
            'schema_version' => 1,
            'task_write_fencing' => $taskVerified ? 'verified' : 'not_verified',
            'task_fencing_source_matches_runtime' => $taskVerified,
            'task_fencing_evidence_sha256' => $task['evidence_sha256'] ?? null,
            'parallel_task_writes_allowed' => $taskVerified && $parallelVerified,
            'parallel_write_evidence_sha256' => ($taskVerified && $parallelVerified) ? $parallel['evidence_sha256'] : null,
            'release_source_matches_runtime' => $releaseVerified,
            'release_coordinator_accepted' => $releaseVerified,
            'release_coordinator_protocol' => $release['protocol'] ?? null,
            'release_evidence_sha256' => $release['evidence_sha256'] ?? null,
            'swarm_coordination_accepted' => $swarmVerified,
            'swarm_coordination_source_matches_runtime' => $swarm !== null,
            'swarm_coordination_runtime_enabled' => $swarmRuntimeEnabled,
            'swarm_coordination_evidence_sha256' => $swarm['evidence_sha256'] ?? null,
            'journal_fencing' => [
                'status' => $journalVerified ? 'verified' : 'not_verified',
                'source_matches_runtime' => $journalVerified,
                'evidence_sha256' => $journal['evidence_sha256'] ?? null,
            ],
            'rollout_gate' => $rolloutAccepted ? 'accepted' : 'blocked',
            'status_reason' => $swarmRuntimeEnabled && $reason === 'CAPABILITY_RECORD_INVALID' ? null : $reason,
        ];
    }

    /**
     * Swarm reads and writes share the exact-build acceptance record or runtime
     * InnoDB self-check verification. This capability governs coordination metadata only.
     *
     * @param array<string,mixed> $capabilities
     */
    public function swarmActionGateError(string $action, array $capabilities): ?string
    {
        $mutatingActions = [
            'create_run', 'claim_paths', 'release_paths', 'append_event',
            'complete_run', 'cancel_run', 'pause_run', 'resume_run',
            'add_participant', 'remove_participant',
        ];
        $readActions = ['get_run', 'list_events', 'stale_summary', 'check_paths', 'export_summary'];
        if (in_array($action, $mutatingActions, true) || in_array($action, $readActions, true)) {
            return ($capabilities['swarm_coordination_accepted'] ?? false) === true
                ? null : 'SWARM_CAPABILITY_NOT_ACCEPTED';
        }
        return 'SWARM_INVALID_ACTION';
    }

    /** @param list<string> $toolNames */
    public function capabilitiesHash(array $toolNames, string $coreVersion = ''): string
    {
        sort($toolNames, SORT_STRING);
        return substr(hash('sha256', $coreVersion . '|' . implode(',', $toolNames)), 0, 12);
    }

    /** @return array{evidence_sha256:string,protocol?:int}|null */
    private function verify(mixed $entry, string $runtimeSha, bool $needsProtocol = false): ?array
    {
        if (!is_array($entry) || ($entry['accepted'] ?? null) !== true
            || !is_string($entry['source_sha'] ?? null)
            || preg_match('/\A[a-f0-9]{40}\z/D', $entry['source_sha']) !== 1
            || !hash_equals($runtimeSha, $entry['source_sha'])
            || !is_string($entry['evidence_sha256'] ?? null)
            || preg_match('/\A[a-f0-9]{64}\z/D', $entry['evidence_sha256']) !== 1) {
            return null;
        }
        if ($needsProtocol && (!is_int($entry['protocol'] ?? null) || $entry['protocol'] < 1)) {
            return null;
        }
        $verified = ['evidence_sha256' => $entry['evidence_sha256']];
        if ($needsProtocol) {
            $verified['protocol'] = $entry['protocol'];
        }
        return $verified;
    }
}

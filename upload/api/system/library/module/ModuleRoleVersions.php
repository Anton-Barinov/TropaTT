<?php
declare(strict_types=1);

namespace Api\System\Library\Module;

use PDO;
use Throwable;

/**
 * Monotonic role-assignment versions for module event recipients.
 *
 * A project event stores the recipient roles and their versions at the time
 * of the mutation. A later check compares those versions with the current
 * values, so a role that was revoked and re-granted before a queued message
 * is sent can never revive the stale delivery.
 */
final class ModuleRoleVersions
{
    private const TABLE = 'module_role_versions';

    public static function bump(PDO $pdo, int $organizationId, string $scope, string $scopeKey, string $role, int $userId = 0): int
    {
        $organizationId = (int)$organizationId;
        $scope = trim($scope);
        $scopeKey = trim($scopeKey);
        $role = trim($role);
        $userId = max(0, $userId);
        if ($organizationId <= 0 || $scope === '' || $scopeKey === '' || $role === '') {
            return 0;
        }
        try {
            $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $now = gmdate('Y-m-d H:i:s');
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare('INSERT INTO ' . self::TABLE . '
                    (organization_id, scope, scope_key, role, user_id, version, updated_at)
                    VALUES (:org, :scope, :scope_key, :role, :user_id, 1, :updated_at)
                    ON DUPLICATE KEY UPDATE version = version + 1, updated_at = VALUES(updated_at)');
                $stmt->execute([
                    'org' => $organizationId, 'scope' => $scope, 'scope_key' => $scopeKey,
                    'role' => $role, 'user_id' => $userId, 'updated_at' => $now,
                ]);
                $select = $pdo->prepare('SELECT version FROM ' . self::TABLE . '
                    WHERE organization_id = :org AND scope = :scope AND scope_key = :scope_key
                      AND role = :role AND user_id = :user_id LIMIT 1');
                $select->execute([
                    'org' => $organizationId, 'scope' => $scope, 'scope_key' => $scopeKey,
                    'role' => $role, 'user_id' => $userId,
                ]);
                return (int)($select->fetchColumn() ?: 0);
            }
            $select = $pdo->prepare('SELECT id, version FROM ' . self::TABLE . '
                WHERE organization_id = :org AND scope = :scope AND scope_key = :scope_key
                  AND role = :role AND user_id = :user_id LIMIT 1');
            $select->execute([
                'org' => $organizationId, 'scope' => $scope, 'scope_key' => $scopeKey,
                'role' => $role, 'user_id' => $userId,
            ]);
            $row = $select->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $version = (int)$row['version'] + 1;
                $pdo->prepare('UPDATE ' . self::TABLE . ' SET version = :version, updated_at = :now WHERE id = :id')
                    ->execute(['version' => $version, 'now' => $now, 'id' => (int)$row['id']]);
                return $version;
            }
            $pdo->prepare('INSERT INTO ' . self::TABLE . '
                (organization_id, scope, scope_key, role, user_id, version, updated_at)
                VALUES (:org, :scope, :scope_key, :role, :user_id, 1, :now)')
                ->execute([
                    'org' => $organizationId, 'scope' => $scope, 'scope_key' => $scopeKey,
                    'role' => $role, 'user_id' => $userId, 'now' => $now,
                ]);
            return 1;
        } catch (Throwable $e) {
            return 0;
        }
    }

    public static function current(PDO $pdo, int $organizationId, string $scope, string $scopeKey, string $role, int $userId = 0): int
    {
        $map = self::versionMap($pdo, $organizationId, $scope, $scopeKey);
        return (int)($map[$role][max(0, $userId)] ?? 0);
    }

    /** @return array<string,array<int,int>> role => user_id => version */
    public static function versionMap(PDO $pdo, int $organizationId, string $scope, string $scopeKey): array
    {
        if ($organizationId <= 0 || $scopeKey === '') {
            return [];
        }
        try {
            $stmt = $pdo->prepare('SELECT role, user_id, version FROM ' . self::TABLE . '
                WHERE organization_id = :org AND scope = :scope AND scope_key = :scope_key');
            $stmt->execute(['org' => $organizationId, 'scope' => $scope, 'scope_key' => $scopeKey]);
            $map = [];
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $map[(string)$row['role']][(int)$row['user_id']] = (int)$row['version'];
            }
            return $map;
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array<string,mixed> */
    public static function snapshotProject(PDO $pdo, int $organizationId, string $projectPublicId): array
    {
        $projectPublicId = trim($projectPublicId);
        if ($organizationId <= 0 || $projectPublicId === '') {
            return [];
        }
        try {
            $stmt = $pdo->prepare('SELECT public_id, manager_user_id, created_by_user_id, team_public_id, status_code
                FROM projects WHERE organization_id = :org AND public_id = :public LIMIT 1');
            $stmt->execute(['org' => $organizationId, 'public' => $projectPublicId]);
            $project = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($project)) {
                return [];
            }
            $projectManager = (int)($project['manager_user_id'] ?? 0);
            $creator = (int)($project['created_by_user_id'] ?? 0);
            $teamPublicId = trim((string)($project['team_public_id'] ?? ''));
            $projectVersions = self::versionMap($pdo, $organizationId, 'project', $projectPublicId);
            $roles = [
                'manager' => [],
                'creator' => [],
                'team_manager' => [],
                'members' => [],
            ];
            if ($projectManager > 0) {
                $roles['manager'][] = [
                    'user_id' => $projectManager,
                    'version' => (int)($projectVersions['manager'][$projectManager] ?? 0),
                ];
            }
            if ($creator > 0) {
                $roles['creator'][] = ['user_id' => $creator, 'version' => 0];
            }
            $teamLinkVersion = (int)($projectVersions['team_link'][0] ?? 0);
            if ($teamPublicId !== '') {
                $teamStmt = $pdo->prepare('SELECT manager_user_id, member_user_ids FROM teams
                    WHERE organization_id = :org AND public_id = :public LIMIT 1');
                $teamStmt->execute(['org' => $organizationId, 'public' => $teamPublicId]);
                $team = $teamStmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($team)) {
                    $teamVersions = self::versionMap($pdo, $organizationId, 'team', $teamPublicId);
                    $teamManager = (int)($team['manager_user_id'] ?? 0);
                    if ($teamManager > 0) {
                        $roles['team_manager'][] = [
                            'user_id' => $teamManager,
                            'version' => (int)($teamVersions['manager'][$teamManager] ?? 0),
                        ];
                    }
                    $memberRaw = $team['member_user_ids'] ?? null;
                    $members = is_array($memberRaw) ? $memberRaw : (json_decode((string)$memberRaw, true) ?: []);
                    $seen = [];
                    foreach ($members as $memberId) {
                        $memberId = (int)$memberId;
                        if ($memberId <= 0 || isset($seen[$memberId])) {
                            continue;
                        }
                        $seen[$memberId] = true;
                        $roles['members'][] = [
                            'user_id' => $memberId,
                            'version' => (int)($teamVersions['member'][$memberId] ?? 0),
                        ];
                    }
                }
            }
            return [
                'project_public_id' => $projectPublicId,
                'team_public_id' => $teamPublicId !== '' ? $teamPublicId : null,
                'team_link_version' => $teamLinkVersion,
                'status_code' => (string)($project['status_code'] ?? ''),
                'roles' => $roles,
            ];
        } catch (Throwable $e) {
            return [];
        }
    }

    public static function bumpProjectCreate(PDO $pdo, int $organizationId, string $projectPublicId): void
    {
        try {
            $stmt = $pdo->prepare('SELECT manager_user_id, team_public_id FROM projects
                WHERE organization_id = :org AND public_id = :public LIMIT 1');
            $stmt->execute(['org' => $organizationId, 'public' => $projectPublicId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return;
            }
            $managerId = (int)($row['manager_user_id'] ?? 0);
            if ($managerId > 0) {
                self::bump($pdo, $organizationId, 'project', $projectPublicId, 'manager', $managerId);
            }
            if (trim((string)($row['team_public_id'] ?? '')) !== '') {
                self::bump($pdo, $organizationId, 'project', $projectPublicId, 'team_link', 0);
            }
        } catch (Throwable $e) {
        }
    }

    public static function bumpProjectAssignmentChanges(
        PDO $pdo,
        int $organizationId,
        string $projectPublicId,
        int $beforeManagerId,
        string $beforeTeamPublicId
    ): void {
        try {
            $stmt = $pdo->prepare('SELECT manager_user_id, team_public_id FROM projects
                WHERE organization_id = :org AND public_id = :public LIMIT 1');
            $stmt->execute(['org' => $organizationId, 'public' => $projectPublicId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return;
            }
            $afterManagerId = (int)($row['manager_user_id'] ?? 0);
            if ($afterManagerId !== $beforeManagerId) {
                if ($beforeManagerId > 0) {
                    self::bump($pdo, $organizationId, 'project', $projectPublicId, 'manager', $beforeManagerId);
                }
                if ($afterManagerId > 0) {
                    self::bump($pdo, $organizationId, 'project', $projectPublicId, 'manager', $afterManagerId);
                }
            }
            $afterTeamPublicId = trim((string)($row['team_public_id'] ?? ''));
            if ($afterTeamPublicId !== trim($beforeTeamPublicId)) {
                self::bump($pdo, $organizationId, 'project', $projectPublicId, 'team_link', 0);
            }
        } catch (Throwable $e) {
        }
    }
}

<?php
declare(strict_types=1);

namespace Api\System\Library\Security;

/**
 * Shared predicates for the "permission = capability" rule.
 *
 * Domain services used to authorize purely by ownership relations (creator,
 * assignee, project manager, team member), which made an administrator with
 * the relevant permission unable to touch anything they did not personally
 * create: a root admin could not rename someone else's task and a role admin
 * with `task.manage` could not even open it. The permission registry already
 * gates the routes for those endpoints, so the service layer now honours the
 * same permission instead of re-deriving access from ownership.
 *
 * Rules that must stay true:
 *  - client-portal (external) actors are governed by their own RLS branches
 *    and never reach these predicates — `can*()` fails closed for them;
 *  - an actor without `permission_codes` in the envelope (system callers,
 *    hand-built test actors) fails closed, exactly like before;
 *  - the organization (workspace) stays the boundary: `sameOrganization()`
 *    compares the actor's active workspace with the row's scope and is
 *    lenient only for legacy rows that predate organization scoping.
 */
final class ActorPermission
{
    /** True when the actor is root or has platform superadmin/admin roles. */
    public static function isPrivileged(array $actor): bool
    {
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return false;
        }

        if ((bool)($actor['is_root'] ?? false)) {
            return true;
        }

        $roles = (array)($actor['roles'] ?? []);
        if (isset($actor['role']) && is_string($actor['role'])) {
            $roles[] = $actor['role'];
        }
        if (isset($actor['role_code']) && is_string($actor['role_code'])) {
            $roles[] = $actor['role_code'];
        }
        $normalizedRoles = array_map('strtolower', array_map('strval', $roles));
        return array_intersect($normalizedRoles, ['admin', 'administrator', 'super_admin', 'superadmin', 'super_administrator', 'root']) !== [];
    }

    /**
     * True when the internal actor may see and edit every task in the
     * workspace. task.manage grants endpoint access; adding task.own_only
     * keeps that access but scopes the actor to their own tasks, teams and
     * projects instead of the whole company backlog.
     */
    public static function canManageTasks(array $actor): bool
    {
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return false;
        }
        if (!self::has($actor, 'task.manage')) {
            return false;
        }

        $codes = $actor['permission_codes'] ?? [];
        return !(is_array($codes) && in_array('task.own_only', $codes, true));
    }

    /** True when the internal actor may perform project-management operations. */
    public static function canManageProjects(array $actor): bool
    {
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return false;
        }

        return self::has($actor, 'project.manage');
    }

    /**
     * True when the internal actor may see and edit every project in the
     * workspace. project.own_only keeps project.manage API access but limits
     * lists, reads and edits to the actor's own, managed or task-related
     * projects.
     */
    public static function canManageAllProjects(array $actor): bool
    {
        if (!self::canManageProjects($actor)) {
            return false;
        }

        $codes = $actor['permission_codes'] ?? [];
        return !(is_array($codes) && in_array('project.own_only', $codes, true));
    }

    /**
     * True when the internal actor may read projects. Task flows need it as
     * much as the project screens do: picking a project for a new task, moving
     * a task between projects and filtering the task list by project all go
     * through ProjectService::get().
     */
    public static function canReadProjects(array $actor): bool
    {
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return false;
        }

        return self::has($actor, 'project.manage') || self::has($actor, 'task.manage');
    }

    /** True when the actor may read every project behind the task pickers. */
    public static function canReadAllProjects(array $actor): bool
    {
        if (!self::canReadProjects($actor)) {
            return false;
        }

        $codes = $actor['permission_codes'] ?? [];
        return !(is_array($codes) && in_array('project.own_only', $codes, true));
    }

    /**
     * True when the actor's knowledge scope is limited to knowledge they own
     * or were explicitly granted.
     *
     * knowledge.view normally opens every public space of the workspace. A
     * human role can add knowledge.own_only to keep the knowledge endpoints
     * available while hiding public spaces and pages the actor neither owns nor
     * was granted through a user, role, team or department permission. Root and
     * platform administrators keep their existing full-access bypass.
     */
    public static function hasKnowledgeOwnOnlyScope(array $actor): bool
    {
        if (!empty((int)($actor['is_external'] ?? 0))) {
            return false;
        }
        if (self::isPrivileged($actor)) {
            return false;
        }

        $codes = $actor['permission_codes'] ?? [];
        return is_array($codes) && in_array('knowledge.own_only', $codes, true);
    }

    /**
     * True when the row may be touched by an actor bound to an active
     * workspace. Root and platform superadmin/admin can access and edit anything.
     * Regular actors without a workspace context cannot access organization-scoped rows.
     * Rows that never received an organization id are treated as legacy data and stay reachable.
     */
    public static function sameOrganization(array $actor, array $row): bool
    {
        if (self::isPrivileged($actor)) {
            return true;
        }

        $rowOrganizationId = $row['organization_id'] ?? null;
        if ($rowOrganizationId === null || $rowOrganizationId === '') {
            return true;
        }

        $actorOrganizationId = (int)($actor['organization_id'] ?? 0);
        if ($actorOrganizationId <= 0) {
            return false;
        }

        return (int)$rowOrganizationId === $actorOrganizationId;
    }

    private static function has(array $actor, string $code): bool
    {
        if (self::isPrivileged($actor)) {
            return true;
        }

        $codes = $actor['permission_codes'] ?? null;
        if (!is_array($codes)) {
            return false;
        }

        return in_array('*', $codes, true) || in_array($code, $codes, true);
    }
}

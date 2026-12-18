<?php
declare(strict_types=1);

namespace Api\Controller\User;

use Api\System\Library\Support\AppLog;
use Api\Controller\Common\BaseController;
use Api\System\Library\Module\ModuleEvents;
use Api\System\Library\Service\UserService;
use Api\System\Library\Validation\Validator;

final class UserController extends BaseController
{
    public function list(): \Api\System\Library\Http\JsonResponse
    {
        $input = $this->request()->allInput();

        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->user()['user'] ?? [];
        $scopedActor = $this->organizationScopedActor((array)$actor);
        if (!empty($scopedActor['organization_id'])) {
            $input['organization_id'] = (int)$scopedActor['organization_id'];
        }

        // SEC-004: Non-root users should only see their own team members
        $auth = $this->user();
        if ($auth && !(bool)($auth['user']['is_root'] ?? false)) {
            $input['created_by_user_id'] = (int)($auth['user']['id'] ?? 0);
        }

        $cache = $this->cacheApi();
        if ($cache !== null) {
            ksort($input);
            $cacheKey = 'list:' . $this->cacheUserId() . ':' . $this->organizationContextCacheKey() . ':' . hash('sha256', json_encode($input));
            $result = $cache->remember('user', $cacheKey, 60, function () use ($input) {
                /** @var UserService $service */
                $service = $this->container->get('service.user');
                return $service->list($input);
            });
        } else {
            /** @var UserService $service */
            $service = $this->container->get('service.user');
            $result = $service->list($input);
        }

        $items = $result['items'];
        if (!$this->isCurrentUserRoot()) {
            $items = array_map(fn(array $u) => $this->stripFinancialRates($u), $items);
        }

        return $this->success('USER_LIST', $this->t('user/messages.list'), ['items' => $items], meta: $result['meta']);
    }

    public function get(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        // TROPATTCRM-608: user management is limited to the active organization.
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);

        /** @var UserService $service */
        $service = $this->container->get('service.user');
        $user = $service->get((string)$params['public_id'], $actor);
        if (!$user) {
            return $this->error('USER_NOT_FOUND', $this->t('user/messages.not_found'), 404, ['user' => [$this->t('user/messages.not_found')]]);
        }

        if (!$this->isCurrentUserRoot() && !$this->isViewingSelf((string)$params['public_id'])) {
            $user = $this->stripFinancialRates($user);
        }

        return $this->success('USER_DETAIL', $this->t('user/messages.detail'), ['user' => $user]);
    }

    public function create(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) return $contextError;
        $scopedActor = $this->organizationScopedActor((array)$auth['user']);

        // `is_active` belongs here as much as it belongs to update(): a caller who
        // asks for an inactive account must not silently receive an active one —
        // the create path used to drop the flag and hard-code `is_active = 1`,
        // while MCP keeps advertising `is_active` on `crm_people`.
        $input = $this->validatedInput(['login', 'password', 'email', 'full_name', 'locale', 'is_active', 'is_root', 'token', 'role_public_ids', 'team_public_id', 'team_public_ids']);

        // SEC-002: is_root is NEVER settable via API (seed/migration/DB only).
        // role_public_ids may be set by root actors; non-root actors cannot
        // assign roles — prevents privilege-escalation mass-assignment.
        unset($input['is_root']);
        if (!$this->isCurrentUserRoot()) {
            unset($input['role_public_ids']);
        }

        $v = new Validator();
        $v->require($input, 'login', $this->t('common/messages.field_required'))
            ->require($input, 'password', $this->t('common/messages.field_required'))
            ->maxLen($input, 'login', 120, $this->t('user/messages.max_120'));

        if (array_key_exists('team_public_ids', $input)) {
            if (!is_array($input['team_public_ids'])) {
                $v->addError('team_public_ids', $this->t('common/messages.validation_error'));
            } else {
                /** @var \Api\Model\Team\TeamRepository $teamRepo */
                $teamRepo = $this->container->get('repository.team');
                $teamOrgId = isset($scopedActor['organization_id']) ? (int)$scopedActor['organization_id'] : null;
                if ($teamOrgId !== null && $teamOrgId <= 0) {
                    $teamOrgId = null;
                }
                foreach ($input['team_public_ids'] as $teamPubId) {
                    $foundTeam = $teamRepo->findByPublicId(trim((string)$teamPubId), $teamOrgId)
                        ?? $teamRepo->findByPublicId(trim((string)$teamPubId), null);
                    if (!$foundTeam) {
                        $v->addError('team_public_ids', $this->t('common/messages.validation_error'));
                        break;
                    }
                }
            }
        } elseif (!empty($input['team_public_id'])) {
            /** @var \Api\Model\Team\TeamRepository $teamRepo */
            $teamRepo = $this->container->get('repository.team');
            $teamOrgId = isset($scopedActor['organization_id']) ? (int)$scopedActor['organization_id'] : null;
            if ($teamOrgId !== null && $teamOrgId <= 0) {
                $teamOrgId = null;
            }
            $foundTeam = $teamRepo->findByPublicId(trim((string)$input['team_public_id']), $teamOrgId)
                ?? $teamRepo->findByPublicId(trim((string)$input['team_public_id']), null);
            if (!$foundTeam) {
                $v->addError('team_public_id', $this->t('common/messages.validation_error'));
            }
        }

        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        /** @var UserService $service */
        $service = $this->container->get('service.user');
        $result = $service->create($input, $scopedActor);

        if (!$result['ok']) {
            return $this->error((string)$result['code'], $this->t('user/messages.create_failed'), 403, ['user' => [(string)$result['code']]]);
        }

        // A user created from an active workspace must immediately belong to
        // that workspace. Without this membership the account was created in
        // the global users table but remained invisible to the workspace.
        if (!empty($scopedActor['organization_public_id']) && !empty($result['user']['public_id'])) {
            $organizationService = $this->container->get('service.organization');
            $organizationService->addMember(
                (string)$scopedActor['organization_public_id'],
                (string)$result['user']['public_id'],
                'member',
                array_merge($scopedActor, ['request_id' => $this->request()->requestId])
            );
        }

        // SEC-002: Financial fields (cost_rate/bill_rate) are root-only data.
        // The create input never accepts them, but the returned user record
        // must still be stripped for non-root actors.
        if (!$this->isCurrentUserRoot()) {
            $result['user'] = $this->stripFinancialRates($result['user']);
        }

        $this->dispatchModuleHook(ModuleEvents::USER_CREATED, [
            'user_id' => (int)($result['user']['id'] ?? 0),
            'user_public_id' => (string)($result['user']['public_id'] ?? ''),
            'actor_id' => (int)($auth['user']['id'] ?? 0),
        ]);

        $this->invalidateCache('user');
        $this->invalidateCache('worklog');

        return $this->success('USER_CREATED', $this->t('user/messages.created'), ['user' => $result['user']], 201);
    }

    public function update(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        // TROPATTCRM-608: user management is limited to the active organization.
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);

        $input = $this->validatedInput(['email', 'full_name', 'locale', 'cost_rate', 'bill_rate', 'payout_rate', 'is_active', 'password', 'token', 'is_root', 'role_public_ids', 'team_public_id', 'team_public_ids', 'external_role', 'row_version', 'expected_row_version']);
        $precondition = $this->enforceRowVersionPrecondition($input, $actor, 'user');
        if ($precondition !== null) {
            return $precondition;
        }

        // External guest role (observer/executor) may only be set to the two
        // known portal roles; anything else is rejected instead of silently
        // stored (which would bypass the App::run() external gate).
        if (array_key_exists('external_role', $input)) {
            $extRole = strtolower(trim((string)$input['external_role']));
            if (!in_array($extRole, ['observer', 'executor'], true)) {
                return $this->error('VALIDATION_ERROR', $this->t('user/messages.update_failed'), 422, [
                    'external_role' => [$this->t('user/messages.invalid_external_role', 'Invalid external role')],
                ]);
            }
            $input['external_role'] = $extRole;
        }

        // SEC-002: is_root is NEVER settable via API. role_public_ids may only
        // be set by root actors (admin UI needs this); non-root actors cannot
        // assign roles — prevents privilege-escalation mass-assignment.
        unset($input['is_root']);
        if (!$this->isCurrentUserRoot()) {
            unset($input['role_public_ids']);
        }
        // Financial rates require root OR finance.rate.manage permission
        if (!$this->isCurrentUserRoot() && !$this->hasRateManagePerm()) {
            unset($input['cost_rate'], $input['bill_rate'], $input['payout_rate']);
        }

        if (array_key_exists('team_public_ids', $input)) {
            if (!is_array($input['team_public_ids'])) {
                return $this->error('VALIDATION_ERROR', $this->t('user/messages.update_failed'), 422, [
                    'team_public_ids' => [$this->t('common/messages.validation_error')],
                ]);
            }
            /** @var \Api\Model\Team\TeamRepository $teamRepo */
            $teamRepo = $this->container->get('repository.team');
            $teamOrgId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
            if ($teamOrgId !== null && $teamOrgId <= 0) {
                $teamOrgId = null;
            }
            foreach ($input['team_public_ids'] as $teamPubId) {
                $foundTeam = $teamRepo->findByPublicId(trim((string)$teamPubId), $teamOrgId)
                    ?? $teamRepo->findByPublicId(trim((string)$teamPubId), null);
                if (!$foundTeam) {
                    return $this->error('VALIDATION_ERROR', $this->t('user/messages.update_failed'), 422, [
                        'team_public_ids' => [$this->t('common/messages.validation_error')],
                    ]);
                }
            }
        } elseif (array_key_exists('team_public_id', $input) && !empty($input['team_public_id'])) {
            /** @var \Api\Model\Team\TeamRepository $teamRepo */
            $teamRepo = $this->container->get('repository.team');
            $teamOrgId = isset($actor['organization_id']) ? (int)$actor['organization_id'] : null;
            if ($teamOrgId !== null && $teamOrgId <= 0) {
                $teamOrgId = null;
            }
            $foundTeam = $teamRepo->findByPublicId(trim((string)$input['team_public_id']), $teamOrgId)
                ?? $teamRepo->findByPublicId(trim((string)$input['team_public_id']), null);
            if (!$foundTeam) {
                return $this->error('VALIDATION_ERROR', $this->t('user/messages.update_failed'), 422, [
                    'team_public_id' => [$this->t('common/messages.validation_error')],
                ]);
            }
        }

        /** @var UserService $service */
        $service = $this->container->get('service.user');
        $result = $service->update((string)$params['public_id'], $input, $actor);

        if (!$result['ok']) {
            if ((string)($result['code'] ?? '') === 'ROW_VERSION_CONFLICT') {
                $currentVersion = (int)($result['current_row_version'] ?? 0);
                return $this->rowVersionConflict(
                    $this->t('common/messages.row_version_conflict'),
                    $currentVersion > 0 ? ['row_version' => $currentVersion] : null
                );
            }
            $status = in_array((string)$result['code'], ['USER_NOT_FOUND'], true) ? 404 : 403;
            return $this->error((string)$result['code'], $this->t('user/messages.update_failed'), $status, ['user' => [(string)$result['code']]]);
        }

        // SEC-002: Never echo financial rates of the updated user back to an
        // actor without the rate permission, even when the update itself did
        // not touch them.
        if (!$this->isCurrentUserRoot() && !$this->hasRateManagePerm()) {
            $result['user'] = $this->stripFinancialRates($result['user']);
        }

        $this->dispatchModuleHook(ModuleEvents::USER_UPDATED, [
            'user_id' => (int)($result['user']['id'] ?? 0),
            'user_public_id' => (string)($result['user']['public_id'] ?? ''),
            'actor_id' => (int)($auth['user']['id'] ?? 0),
        ]);

        // When an external guest is promoted to the executor role via PATCH
        // /users, seed their project grants (same day-one visibility an
        // executor invited from a contact gets). Without this, worklog RLS
        // (hasExecutorProjectAccess) blocks the newly-promoted freelancer
        // from logging time until an admin manually grants each project.
        if (array_key_exists('external_role', $input)
            && !empty($result['user']['is_external'])
            && $this->container->has('service.external_user')
        ) {
            /** @var \Api\System\Library\Service\ExternalUserService $ext */
            $ext = $this->container->get('service.external_user');
            $actorId = (int)($actor['id'] ?? 0);
            $targetUserId = (int)($result['user']['id'] ?? 0);

            if ($input['external_role'] === 'executor') {
                // Promoted to executor: seed project grants.
                try {
                    $ext->bootstrapGrantsForExternalUser($targetUserId, $actorId);
                } catch (\Throwable $e) {
                    AppLog::error('[UserController::update] bootstrap executor grants failed: ' . $e->getMessage());
                }
            } elseif ($input['external_role'] !== 'executor') {
                // M-1: demoted from executor (e.g. to observer) — revoke
                // project grants so stale access cannot silently revive if
                // the user is later re-promoted under a different counterparty.
                try {
                    $pdo = $this->container->get('db.pdo');
                    $pdo->prepare('DELETE FROM external_user_project_access WHERE user_id = :uid')
                        ->execute([':uid' => $targetUserId]);

                    $this->container->get('logger')->audit([
                        'action' => 'external_user_role_demoted_grants_revoked',
                        'actor_public_id' => $auth['user']['public_id'] ?? null,
                        'entity_type' => 'user',
                        'entity_public_id' => (string)($result['user']['public_id'] ?? ''),
                        'detail' => 'new_role=' . (string)$input['external_role'] . ', grants_revoked',
                    ]);
                } catch (\Throwable $e) {
                    AppLog::error('[UserController::update] revoke grants on demotion failed: ' . $e->getMessage());
                }
            }
        }

        $this->invalidateCache('user');
        $this->invalidateCache('worklog');

        return $this->success('USER_UPDATED', $this->t('user/messages.updated'), ['user' => $result['user']]);
    }

    public function delete(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        // TROPATTCRM-608: user management is limited to the active organization.
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);

        /** @var UserService $service */
        $service = $this->container->get('service.user');
        $before = $service->get((string)$params['public_id']);
        $result = $service->delete((string)$params['public_id'], $actor);

        if (!$result['ok']) {
            $status = in_array((string)$result['code'], ['USER_NOT_FOUND'], true) ? 404 : 403;
            return $this->error((string)$result['code'], $this->t('user/messages.delete_failed'), $status, ['user' => [(string)$result['code']]]);
        }

        $this->dispatchModuleHook(ModuleEvents::USER_DELETED, [
            'user_id' => (int)($before['id'] ?? 0),
            'user_public_id' => (string)($params['public_id'] ?? ''),
            'actor_id' => (int)($auth['user']['id'] ?? 0),
        ]);

        $this->invalidateCache('user');
        $this->invalidateCache('worklog');

        return $this->success('USER_DELETED', $this->t('user/messages.deleted'));
    }

    public function tokens(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        // TROPATTCRM-608: user management is limited to the active organization.
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);

        /** @var UserService $service */
        $service = $this->container->get('service.user');
        $result = $service->tokenInfo((string)$params['public_id'], $actor);
        if (!(bool)($result['ok'] ?? false)) {
            $status = (string)($result['code'] ?? '') === 'USER_NOT_FOUND' ? 404 : 403;
            return $this->error((string)$result['code'], $this->t('user/messages.token_info_failed'), $status, [
                'user' => [(string)($result['code'] ?? 'ERROR')],
            ]);
        }

        return $this->success('USER_TOKEN_INFO', $this->t('user/messages.token_info'), [
            'token_factor' => $result['token'],
        ]);
    }

    public function rotateToken(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        // TROPATTCRM-608: user management is limited to the active organization.
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);

        /** @var UserService $service */
        $service = $this->container->get('service.user');
        $result = $service->rotateToken((string)$params['public_id'], $this->request()->allInput(), $actor);
        if (!(bool)($result['ok'] ?? false)) {
            $status = (string)($result['code'] ?? '') === 'USER_NOT_FOUND' ? 404 : 403;
            return $this->error((string)$result['code'], $this->t('user/messages.token_rotate_failed'), $status, [
                'user' => [(string)($result['code'] ?? 'ERROR')],
            ]);
        }

        return $this->success('USER_TOKEN_ROTATED', $this->t('user/messages.token_rotated'), [
            'plain_token' => (string)$result['plain_token'],
        ]);
    }

    public function revokeToken(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        // TROPATTCRM-608: user management is limited to the active organization.
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);

        /** @var UserService $service */
        $service = $this->container->get('service.user');
        $result = $service->revokeToken((string)$params['public_id'], $actor);
        if (!(bool)($result['ok'] ?? false)) {
            $status = (string)($result['code'] ?? '') === 'USER_NOT_FOUND' ? 404 : 403;
            return $this->error((string)$result['code'], $this->t('user/messages.token_revoke_failed'), $status, [
                'user' => [(string)($result['code'] ?? 'ERROR')],
            ]);
        }

        return $this->success('USER_TOKEN_REVOKED', $this->t('user/messages.token_revoked'));
    }

    private function isCurrentUserRoot(): bool
    {
        $auth = $this->user();
        return (bool)($auth['user']['is_root'] ?? false);
    }

    private function isViewingSelf(string $publicId): bool
    {
        $auth = $this->user();
        return (string)($auth['user']['public_id'] ?? '') === $publicId;
    }

    private function stripFinancialRates(array $user): array
    {
        unset($user['cost_rate'], $user['bill_rate'], $user['payout_rate']);
        return $user;
    }

    private function hasRateManagePerm(): bool
    {
        $auth = $this->user();
        $codes = (array)($auth['user']['permission_codes'] ?? []);
        return in_array('*', $codes, true) || in_array('finance.rate.manage', $codes, true);
    }

    public function activity(array $params): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }

        // TROPATTCRM-608: user management is limited to the active organization.
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $actor = $this->organizationScopedActor((array)$auth['user']);

        /** @var UserService $service */
        $service = $this->container->get('service.user');
        $result = $service->activity((string)$params['public_id'], $this->request()->allInput(), $actor);
        if (!(bool)($result['ok'] ?? false)) {
            $status = (string)($result['code'] ?? '') === 'USER_NOT_FOUND' ? 404 : 403;
            return $this->error((string)$result['code'], $this->t('user/messages.activity_failed'), $status, [
                'user' => [(string)($result['code'] ?? 'ERROR')],
            ]);
        }

        return $this->success('USER_ACTIVITY', $this->t('user/messages.activity'), [
            'request_logs' => $result['request']['items'],
            'security_logs' => $result['security']['items'],
            'audit_logs' => $result['audit']['items'],
        ], meta: [
            'request_pagination' => $result['request']['meta']['pagination'],
            'security_pagination' => $result['security']['meta']['pagination'],
            'audit_pagination' => $result['audit']['meta']['pagination'],
        ]);
    }
}

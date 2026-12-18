<?php
declare(strict_types=1);

namespace Api\Controller\Security;

use Api\System\Library\Security\PasswordPolicy;
use Api\Controller\Common\BaseController;
use Api\System\Library\Service\UserProfileService;
use Api\System\Library\Validation\Validator;

final class ProfileController extends BaseController
{
    public function me(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }

        /** @var UserProfileService $service */
        $service = $this->container->get('service.user_profile');
        $user = $service->me($auth['user']);
        if (!$user) {
            return $this->error('USER_NOT_FOUND', $this->t('security/messages.user_not_found'), 404, [
                'user' => [$this->t('security/messages.user_not_found')],
            ]);
        }

        return $this->success('PROFILE_ME', $this->t('security/messages.profile_me'), ['user' => $user]);
    }

    public function updateMe(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }

        $input = $this->request()->allInput();
        if ($error = $this->enforceRowVersionPrecondition($input, $auth['user'], 'user')) {
            return $error;
        }
        $v = new Validator();
        $v->maxLen($input, 'full_name', 255, $this->t('security/messages.max_255'))
            ->maxLen($input, 'email', 190, $this->t('security/messages.max_190'))
            ->maxLen($input, 'locale', 20, $this->t('security/messages.max_20'))
            ->maxLen($input, 'timezone', 64, $this->t('security/messages.max_64'));
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        /** @var UserProfileService $service */
        $service = $this->container->get('service.user_profile');
        $result = $service->updateMe($auth['user'], $input);
        if (!(bool)($result['ok'] ?? false)) {
            $code = (string)($result['code'] ?? 'PROFILE_UPDATE_FAILED');
            if ($code === 'ROW_VERSION_CONFLICT') {
                return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'), ['row_version' => $result['current_row_version']]);
            }
            $status = match ($code) {
                'USER_NOT_FOUND' => 404,
                'EMAIL_CHANGE_REQUIRES_VERIFICATION' => 409,
                default => 422,
            };

            return $this->error($code, $this->t('security/messages.profile_update_failed'), $status, [
                'user' => [$code],
            ]);
        }

        return $this->success('PROFILE_UPDATED', $this->t('security/messages.profile_updated'), ['user' => $result['user']]);
    }

    public function uploadAvatar(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }

        $file = $this->request()->files['file'] ?? null;

        /** @var UserProfileService $service */
        $service = $this->container->get('service.user_profile');
        $result = $service->setAvatar($auth['user'], is_array($file) ? $file : null);
        if (!(bool)($result['ok'] ?? false)) {
            $code = (string)($result['code'] ?? 'AVATAR_UPLOAD_FAILED');
            $status = match ($code) {
                'USER_NOT_FOUND' => 404,
                'AVATAR_TOO_LARGE', 'AVATAR_INVALID_TYPE' => 422,
                default => 400,
            };
            $messageKey = match ($code) {
                'AVATAR_TOO_LARGE' => 'security/messages.avatar_too_large',
                'AVATAR_INVALID_TYPE' => 'security/messages.avatar_invalid_type',
                'AVATAR_REQUIRED' => 'security/messages.avatar_required',
                default => 'security/messages.avatar_upload_failed',
            };

            return $this->error($code, $this->t($messageKey), $status, ['file' => [$code]]);
        }

        return $this->success('PROFILE_AVATAR_UPDATED', $this->t('security/messages.avatar_updated'), ['user' => $result['user']]);
    }

    public function deleteAvatar(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }

        /** @var UserProfileService $service */
        $service = $this->container->get('service.user_profile');
        $result = $service->clearAvatar($auth['user']);
        if (!(bool)($result['ok'] ?? false)) {
            return $this->error((string)($result['code'] ?? 'USER_NOT_FOUND'), $this->t('security/messages.user_not_found'), 404);
        }

        return $this->success('PROFILE_AVATAR_REMOVED', $this->t('security/messages.avatar_removed'), ['user' => $result['user']]);
    }

    public function getPreferences(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }

        /** @var UserProfileService $service */
        $service = $this->container->get('service.user_profile');
        $preferences = $service->preferences($auth['user']);

        $data = ['preferences' => $preferences];
        if (empty((int)($auth['user']['is_external'] ?? 0))) {
            $data['module_channels'] = $service->moduleChannelColumns(
                $this->organizationScopedActor((array)$auth['user'])
            );
        }

        return $this->success('PROFILE_PREFERENCES', $this->t('security/messages.profile_preferences'), $data);
    }

    public function setPreferences(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }

        $input = $this->request()->allInput();
        $moduleChannels = null;
        if (array_key_exists('module_channels', $input)) {
            $moduleChannels = $input['module_channels'];
            unset($input['module_channels']);
            if (!is_array($moduleChannels)) {
                return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                    'module_channels' => ['Expected array'],
                ]);
            }
        }
        if (array_key_exists('preferences', $input)) {
            $preferences = $input['preferences'];
        } else {
            $preferences = $input;
        }

        if (!is_array($preferences)) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'preferences' => [$this->t('security/messages.preferences_object_expected')],
            ]);
        }

        /** @var UserProfileService $service */
        $service = $this->container->get('service.user_profile');
        $actor = $this->organizationScopedActor((array)$auth['user']);
        if ($moduleChannels !== null) {
            $result = $service->setPreferencesWithChannels($actor, $preferences, $moduleChannels);
            if (empty($result['ok'])) {
                $code = (string)($result['code'] ?? 'PREFERENCES_SAVE_FAILED');
                $status = match ($code) {
                    'REVISION_CONFLICT' => 409,
                    'MODULE_CHANNEL_UNKNOWN', 'MODULE_CHANNEL_INVALID', 'MODULE_CHANNEL_ROWS_INVALID', 'MODULE_CHANNEL_CATEGORY_INVALID' => 422,
                    'MODULE_CHANNEL_NOT_AVAILABLE' => 403,
                    default => 422,
                };
                return $this->error($code, $this->t('common/messages.validation_error'), $status, [], [
                    'module_channels' => $service->moduleChannelColumns($actor),
                ]);
            }
            return $this->success('PROFILE_PREFERENCES_UPDATED', $this->t('security/messages.profile_preferences_updated'), [
                'preferences' => $result['preferences'] ?? [],
                'module_channels' => $result['module_channels'] ?? [],
            ]);
        }
        $updated = $service->setPreferences($actor, $preferences);

        return $this->success('PROFILE_PREFERENCES_UPDATED', $this->t('security/messages.profile_preferences_updated'), [
            'preferences' => $updated,
        ]);
    }

    public function changePassword(): \Api\System\Library\Http\JsonResponse
    {
        $auth = $this->user();
        if (!$auth) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        if (($contextError = $this->rejectInvalidOrganizationContext()) !== null) {
            return $contextError;
        }

        $input = $this->request()->allInput();
        $v = new Validator();
        $v->require($input, 'current_password', $this->t('common/messages.field_required'))
            ->require($input, 'new_password', $this->t('common/messages.field_required'))
            ->maxLen($input, 'new_password', 255, $this->t('security/messages.max_255'));
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        $current = (string)$input['current_password'];
        $new = (string)$input['new_password'];
        if (!PasswordPolicy::isStrong($new)) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                'new_password' => [$this->t('security/messages.min_password_12_complex')],
            ]);
        }

        /** @var UserProfileService $service */
        $service = $this->container->get('service.user_profile');
        $result = $service->changePassword($auth['user'], $current, $new, (string)($auth['session_public_id'] ?? ''));
        if (!(bool)($result['ok'] ?? false)) {
            $code = (string)($result['code'] ?? 'PROFILE_CHANGE_PASSWORD_FAILED');
            $status = $code === 'USER_NOT_FOUND' ? 404 : 422;

            return $this->error($code, $this->t('security/messages.profile_change_password_failed'), $status, [
                'password' => [$code],
            ]);
        }

        return $this->success('PROFILE_PASSWORD_CHANGED', $this->t('security/messages.profile_password_changed'));
    }
}

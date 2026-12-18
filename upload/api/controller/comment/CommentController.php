<?php
declare(strict_types=1);

namespace Api\Controller\Comment;

use Api\Controller\Common\BaseController;
use Api\System\Library\Security\HtmlSanitizer;
use Api\System\Library\Service\CommentService;
use Api\System\Library\Validation\Validator;

final class CommentController extends BaseController
{
    public function update(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        $input = $this->request()->allInput();
        $precondition = $this->enforceRowVersionPrecondition($input, $authUser['user'], 'comment');
        if ($precondition !== null) {
            return $precondition;
        }
        $v = new Validator();
        $v->maxLen($input, 'body', 8000, $this->t('comment/messages.max_8000'));
        $v->enum($input, 'visibility', ['internal', 'client'], $this->t('comment/messages.invalid_visibility'));
        if ($v->fails()) {
            return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, $v->errors());
        }

        if (array_key_exists('body', $input)) {
            $input['body'] = (new HtmlSanitizer())->sanitize((string)$input['body']);
            if (trim((string)$input['body']) === '') {
                return $this->error('VALIDATION_ERROR', $this->t('common/messages.validation_error'), 422, [
                    'body' => [$this->t('common/messages.field_required')],
                ]);
            }
        }

        /** @var CommentService $service */
        $service = $this->container->get('service.comment');
        $item = $service->update((string)$params['public_id'], $input, $authUser['user']);
        if ($item === 'ROW_VERSION_CONFLICT') {
            $current = $service->get((string)$params['public_id'], $authUser['user']);
            return $this->rowVersionConflict($this->t('common/messages.row_version_conflict'), is_array($current) ? $current : null);
        }
        if (!$item) {
            return $this->error('COMMENT_NOT_FOUND', $this->t('comment/messages.not_found'), 404, [
                'comment' => [$this->t('comment/messages.not_found')],
            ]);
        }

        return $this->success('COMMENT_UPDATED', $this->t('comment/messages.updated'), [
            'comment' => $item,
        ]);
    }

    public function delete(array $params): \Api\System\Library\Http\JsonResponse
    {
        $authUser = $this->user();
        if (!$authUser) {
            return $this->error('UNAUTHORIZED', $this->t('common/messages.unauthorized'), 401);
        }
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        $authUser['user'] = $this->organizationScopedActor((array)$authUser['user']);

        /** @var CommentService $service */
        $service = $this->container->get('service.comment');
        $ok = $service->delete((string)$params['public_id'], $authUser['user']);
        if (!$ok) {
            return $this->error('COMMENT_NOT_FOUND', $this->t('comment/messages.not_found'), 404, [
                'comment' => [$this->t('comment/messages.not_found')],
            ]);
        }

        return $this->success('COMMENT_DELETED', $this->t('comment/messages.deleted'));
    }
}

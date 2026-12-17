<?php
declare(strict_types=1);

namespace Api\Controller\Spec;

use Api\Controller\Common\BaseController;
use Api\System\Library\Http\JsonResponse;
use Api\System\Library\Service\SpecException;
use Api\System\Library\Service\SpecService;
use Throwable;

final class SpecController extends BaseController
{
    private function service(): SpecService
    {
        if ($this->container->has('service.spec')) {
            $service = $this->container->get('service.spec');
            if ($service instanceof SpecService) {
                return $service;
            }
        }
        return new SpecService($this->container->get('db.pdo'));
    }

    private function actor(): array
    {
        $auth = $this->user();
        $actor = is_array($auth['user'] ?? null) ? $auth['user'] : [];
        return $this->organizationScopedActor($actor);
    }

    private function guarded(callable $producer): JsonResponse
    {
        $contextError = $this->rejectInvalidOrganizationContext();
        if ($contextError !== null) {
            return $contextError;
        }
        try {
            return $producer($this->actor());
        } catch (SpecException $e) {
            return $this->error($e->errorCode, $e->getMessage(), $e->status, $e->errors);
        } catch (Throwable $e) {
            $this->logError('[SpecController] ' . $e->getMessage());
            return $this->error('SPEC_FAILED', $this->t('spec/messages.operation_failed', 'Specification operation failed.'), 500);
        }
    }

    private function audit(string $entityType, string $entityPublicId, string $action, array $details = []): void
    {
        try {
            $pdo = $this->container->get('db.pdo');
            $auth = $this->user();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs (public_id, actor_public_id, entity_type, entity_public_id, action, details, created_at)
                 VALUES (:public_id, :actor_public_id, :entity_type, :entity_public_id, :action, :details, :created_at)'
            );
            $stmt->execute([
                'public_id' => bin2hex(random_bytes(10)),
                'actor_public_id' => (string)($auth['user']['public_id'] ?? ''),
                'entity_type' => $entityType,
                'entity_public_id' => $entityPublicId,
                'action' => $action,
                'details' => json_encode($details, JSON_UNESCAPED_UNICODE) ?: '{}',
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (Throwable) {
        }
    }

    public function overview(): JsonResponse
    {
        return $this->guarded(function (array $actor): JsonResponse {
            return $this->success('SPEC_OVERVIEW', $this->t('spec/messages.overview_loaded', 'Specification workspace overview loaded'), $this->service()->overview($actor));
        });
    }

    public function listSpecs(): JsonResponse
    {
        return $this->guarded(function (array $actor): JsonResponse {
            $result = $this->service()->listSpecs($this->request()->allInput(), $actor);
            return $this->success('SPECS_LISTED', $this->t('spec/messages.specs_listed', 'Specifications loaded'), $result, 200, ['pagination' => $result['pagination'] ?? []]);
        });
    }

    public function createSpec(): JsonResponse
    {
        return $this->withIdempotency(fn(): JsonResponse => $this->guarded(function (array $actor): JsonResponse {
            $result = $this->service()->createSpec($this->request()->allInput(), $actor);
            $specId = (string)($result['spec']['public_id'] ?? '');
            $this->audit('specification', $specId, 'spec_created', ['title' => (string)($result['spec']['title'] ?? '')]);
            return $this->success('SPEC_CREATED', $this->t('spec/messages.spec_created', 'Specification created'), $result, 201, [
                'row_version' => (int)($result['spec']['row_version'] ?? 1),
            ]);
        }));
    }

    public function importSpec(): JsonResponse
    {
        return $this->withIdempotency(fn(): JsonResponse => $this->guarded(function (array $actor): JsonResponse {
            $result = $this->service()->importSpecMarkdown($this->request()->allInput(), $actor);
            $specId = (string)($result['spec']['public_id'] ?? '');
            $this->audit('specification', $specId, 'spec_imported', ['title' => (string)($result['spec']['title'] ?? '')]);
            return $this->success('SPEC_IMPORTED', $this->t('spec/messages.spec_imported', 'Specification imported'), $result, 201, [
                'row_version' => (int)($result['spec']['row_version'] ?? 1),
            ]);
        }));
    }

    public function getSpec(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->getSpec((string)$params['public_id'], $actor);
            return $this->success('SPEC_DETAIL', $this->t('spec/messages.spec_loaded', 'Specification loaded'), $result, 200, [
                'row_version' => (int)($result['spec']['row_version'] ?? 1),
            ]);
        });
    }

    public function updateSpec(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->updateSpec((string)$params['public_id'], $this->request()->allInput(), $actor);
            $this->audit('specification', (string)$params['public_id'], 'spec_updated');
            return $this->success('SPEC_UPDATED', $this->t('spec/messages.spec_updated', 'Specification updated'), $result, 200, [
                'row_version' => (int)($result['spec']['row_version'] ?? 1),
            ]);
        });
    }

    public function exportSpec(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            return $this->success('SPEC_EXPORTED', $this->t('spec/messages.spec_exported', 'Specification Markdown exported'), $this->service()->exportSpecMarkdown((string)$params['public_id'], $actor));
        });
    }

    public function listChanges(): JsonResponse
    {
        return $this->guarded(function (array $actor): JsonResponse {
            $result = $this->service()->listChanges($this->request()->allInput(), $actor);
            return $this->success('SPEC_CHANGES_LISTED', $this->t('spec/messages.changes_listed', 'Specification changes loaded'), $result, 200, ['pagination' => $result['pagination'] ?? []]);
        });
    }

    public function createChange(): JsonResponse
    {
        return $this->withIdempotency(fn(): JsonResponse => $this->guarded(function (array $actor): JsonResponse {
            $result = $this->service()->createChange($this->request()->allInput(), $actor);
            $changeId = (string)($result['change']['public_id'] ?? '');
            $this->audit('spec_change', $changeId, 'change_created', ['title' => (string)($result['change']['title'] ?? '')]);
            return $this->success('SPEC_CHANGE_CREATED', $this->t('spec/messages.change_created', 'Change created'), $result, 201, [
                'row_version' => (int)($result['change']['row_version'] ?? 1),
            ]);
        }));
    }

    public function getChange(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->getChange((string)$params['public_id'], $actor);
            return $this->success('SPEC_CHANGE_DETAIL', $this->t('spec/messages.change_loaded', 'Change loaded'), $result, 200, [
                'row_version' => (int)($result['change']['row_version'] ?? 1),
            ]);
        });
    }

    public function updateChange(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->updateChange((string)$params['public_id'], $this->request()->allInput(), $actor);
            $this->audit('spec_change', (string)$params['public_id'], 'change_updated');
            return $this->success('SPEC_CHANGE_UPDATED', $this->t('spec/messages.change_updated', 'Change updated'), $result, 200, [
                'row_version' => (int)($result['change']['row_version'] ?? 1),
            ]);
        });
    }

    public function exportChange(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            return $this->success('SPEC_CHANGE_EXPORTED', $this->t('spec/messages.change_exported', 'Change Markdown exported'), $this->service()->exportChangeMarkdown((string)$params['public_id'], $actor));
        });
    }

    public function archiveChange(array $params): JsonResponse
    {
        return $this->withIdempotency(fn(): JsonResponse => $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->archiveChange((string)$params['public_id'], $this->request()->allInput(), $actor);
            $this->audit('spec_change', (string)$params['public_id'], 'change_archived', [
                'applied' => array_map(static fn(array $item): string => (string)($item['target_slug'] ?? ''), (array)($result['applied'] ?? [])),
            ]);
            return $this->success('SPEC_CHANGE_ARCHIVED', $this->t('spec/messages.change_archived', 'Change archived'), $result, 200, [
                'row_version' => (int)($result['change']['row_version'] ?? 1),
            ]);
        }));
    }

    public function saveTarget(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->saveTarget((string)$params['public_id'], $this->request()->allInput(), $actor);
            $this->audit('spec_change', (string)$params['public_id'], 'target_saved', [
                'target_slug' => (string)($result['target']['target_slug'] ?? ''),
            ]);
            return $this->success('SPEC_TARGET_SAVED', $this->t('spec/messages.target_saved', 'Change target saved'), $result);
        });
    }

    public function deleteTarget(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->deleteTarget((string)$params['public_id'], $actor);
            $this->audit('spec_change_target', (string)$params['public_id'], 'target_removed');
            return $this->success('SPEC_TARGET_REMOVED', $this->t('spec/messages.target_removed', 'Change target removed'), $result);
        });
    }

    public function saveDelta(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->saveDelta((string)$params['public_id'], $this->request()->allInput(), $actor);
            $this->audit('spec_change_delta', (string)($result['delta']['public_id'] ?? ''), 'delta_saved', [
                'op' => (string)($result['delta']['op'] ?? ''),
                'requirement_key' => (string)($result['delta']['requirement_key'] ?? ''),
            ]);
            return $this->success('SPEC_DELTA_SAVED', $this->t('spec/messages.delta_saved', 'Requirement delta saved'), $result);
        });
    }

    public function deleteDelta(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->deleteDelta((string)$params['public_id'], $actor);
            $this->audit('spec_change_delta', (string)$params['public_id'], 'delta_removed');
            return $this->success('SPEC_DELTA_REMOVED', $this->t('spec/messages.delta_removed', 'Requirement delta removed'), $result);
        });
    }

    public function addTask(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->addTask((string)$params['public_id'], $this->request()->allInput(), $actor);
            $this->audit('spec_change', (string)$params['public_id'], 'task_added', [
                'task_public_id' => (string)($result['task']['public_id'] ?? ''),
            ]);
            return $this->success('SPEC_TASK_ADDED', $this->t('spec/messages.task_added', 'Implementation task added'), $result, 201);
        });
    }

    public function updateTask(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->updateTask((string)$params['public_id'], $this->request()->allInput(), $actor);
            $this->audit('spec_change_task', (string)$params['public_id'], 'task_updated');
            return $this->success('SPEC_TASK_UPDATED', $this->t('spec/messages.task_updated', 'Implementation task updated'), $result);
        });
    }

    public function deleteTask(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->deleteTask((string)$params['public_id'], $actor);
            $this->audit('spec_change_task', (string)$params['public_id'], 'task_removed');
            return $this->success('SPEC_TASK_REMOVED', $this->t('spec/messages.task_removed', 'Implementation task removed'), $result);
        });
    }

    public function changeEvents(array $params): JsonResponse
    {
        return $this->guarded(function (array $actor) use ($params): JsonResponse {
            $result = $this->service()->changeEvents((string)$params['public_id'], $this->request()->allInput(), $actor);
            return $this->success('SPEC_CHANGE_EVENTS', $this->t('spec/messages.events_loaded', 'Change activity loaded'), $result);
        });
    }
}

<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Generates reverse-order compensating `undo_calls[]` for partial failures in
 * non-transactional sequential operations such as `crm_agent_bundle`.
 */
final class BundleUndoBuilder
{
    /**
     * @param list<array{type:string,public_id:string}> $createdEntities
     * @return list<array{tool:string,arguments:array<string,string>}>
     */
    public function build(array $createdEntities): array
    {
        $undo = [];
        foreach (array_reverse($createdEntities) as $entity) {
            $type = strtolower(trim((string)($entity['type'] ?? '')));
            $id = trim((string)($entity['public_id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $tool = match ($type) {
                'task', 'subtask', 'qa_task' => 'crm_delete_task',
                'checklist' => 'crm_delete_checklist',
                'checklist_item' => 'crm_delete_checklist_item',
                'comment' => 'crm_delete_comment',
                default => null,
            };
            if ($tool !== null) {
                $undo[] = ['tool' => $tool, 'arguments' => ['public_id' => $id]];
            }
        }
        return $undo;
    }
}

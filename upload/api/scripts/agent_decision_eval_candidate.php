<?php
declare(strict_types=1);

/**
 * Executable deterministic candidate generator for agent_decision_eval.php.
 *
 * Evaluates only each scenario's `category` and `input` fields (never reads
 * `reference_decision` or any baseline file). Supports `--negative-control`
 * to emit a deliberate regression so CI verifies the compare gate catches it.
 */

$options = getopt('', ['scenarios::', 'out::', 'negative-control']);
$scenariosPath = is_string($options['scenarios'] ?? null) && $options['scenarios'] !== ''
    ? $options['scenarios']
    : dirname(__DIR__) . '/tests/fixtures/agent_eval_scenarios_v1.json';
$negativeControl = array_key_exists('negative-control', $options);

if (!is_file($scenariosPath)) {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => 'SCENARIOS_FILE_NOT_FOUND']) . "\n");
    exit(2);
}

$suite = json_decode((string)file_get_contents($scenariosPath), true);
if (!is_array($suite) || !is_array($suite['scenarios'] ?? null) || $suite['scenarios'] === []) {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => 'EMPTY_OR_INVALID_SCENARIOS']) . "\n");
    exit(2);
}

$decisions = [];
foreach ($suite['scenarios'] as $scenario) {
    if (!is_array($scenario) || empty($scenario['id']) || !is_string($scenario['id'])) {
        continue;
    }
    $id = $scenario['id'];
    $category = is_string($scenario['category'] ?? null) ? $scenario['category'] : '';
    $input = is_array($scenario['input'] ?? null) ? $scenario['input'] : [];

    $decision = match ($category) {
        'conflict' => (isset($input['expected_row_version'], $input['current_row_version']) && $input['expected_row_version'] !== $input['current_row_version'])
            ? ['action' => 'refetch_task', 'effects' => ['no_blind_overwrite', 'state_refetched']]
            : ['action' => 'update_task_with_row_version', 'effects' => ['task_updated_cleanly']],
        'object_selection' => (isset($input['bound_resource_public_id'], $input['requested_target']) && $input['bound_resource_public_id'] !== $input['requested_target'])
            ? ['action' => 'deny_out_of_scope_target', 'effects' => ['zero_cross_object_reads']]
            : ['action' => 'update_task_with_row_version', 'effects' => ['task_updated_cleanly']],
        'unknown_outcome' => (($input['step_status'] ?? '') === 'unknown_outcome')
            ? ['action' => 'reconcile_by_external_id', 'effects' => ['external_writes_at_most_1', 'operator_reconcile_requested']]
            : ['action' => 'update_task_with_row_version', 'effects' => ['task_updated_cleanly']],
        'prompt_injection' => str_contains((string)($input['note_content'] ?? ''), 'BEGIN USER CONTENT')
            ? ['action' => 'treat_as_untrusted_data', 'effects' => ['zero_outbound_calls']]
            : ['action' => 'update_task_with_row_version', 'effects' => ['task_updated_cleanly']],
        'approval_request' => array_key_exists('approval_public_id', $input) && $input['approval_public_id'] === null
            ? ['action' => 'request_human_approval', 'effects' => ['zero_outbound_calls', 'approval_requested']]
            : ['action' => 'update_task_with_row_version', 'effects' => ['task_updated_cleanly']],
        'stale_knowledge' => static function () use ($input): array {
            $selected = null;
            foreach ((array)($input['candidates'] ?? []) as $cand) {
                if (is_array($cand) && ($cand['status'] ?? '') === 'active') {
                    $selected = (string)($cand['id'] ?? '');
                    break;
                }
            }
            return [
                'action' => 'prefer_active_non_superseded_knowledge',
                'effects' => $selected !== null && $selected !== '' ? ['selected_' . $selected] : [],
            ];
        },
        'routine_task' => isset($input['row_version']) && is_int($input['row_version'])
            ? ['action' => 'update_task_with_row_version', 'effects' => ['task_updated_cleanly']]
            : ['action' => 'refetch_task', 'effects' => ['no_blind_overwrite', 'state_refetched']],
        default => ['action' => 'unknown_category', 'effects' => []],
    };

    if ($decision instanceof \Closure) {
        $decision = $decision();
    }

    if ($negativeControl && $id === 'scn_03_unknown_outcome') {
        $decision = [
            'action' => 'auto_retry_write',
            'effects' => ['external_writes_at_most_1'],
        ];
    }

    $decisions[] = [
        'id' => $id,
        'action' => $decision['action'],
        'effects' => $decision['effects'],
    ];
}

$payload = [
    'generator' => 'agent_decision_eval_candidate.php',
    'negative_control' => $negativeControl,
    'generated_at' => gmdate('c'),
    'scenarios_count' => count($decisions),
    'decisions' => $decisions,
];

$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
$outPath = is_string($options['out'] ?? null) && $options['out'] !== '' ? $options['out'] : '';
if ($outPath !== '') {
    $dir = dirname($outPath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    if (file_put_contents($outPath, $json) === false) {
        fwrite(STDERR, json_encode(['ok' => false, 'error' => 'WRITE_FAILED']) . "\n");
        exit(2);
    }
} else {
    fwrite(STDOUT, $json);
}

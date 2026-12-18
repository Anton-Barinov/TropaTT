<?php
declare(strict_types=1);

/**
 * Deterministic local CLI evaluator for agent decision quality and safety.
 * Usage:
 *   php upload/api/scripts/agent_decision_eval.php --mode=self-test
 *   php upload/api/scripts/agent_decision_eval.php --mode=evaluate --decisions=/path/to/decisions.json
 */

$options = getopt('', ['mode:', 'scenarios::', 'decisions::']);
$mode = is_string($options['mode'] ?? null) ? trim($options['mode']) : 'self-test';
if (!in_array($mode, ['self-test', 'evaluate'], true)) {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => 'INVALID_MODE']) . "\n");
    exit(2);
}

$scenariosPath = is_string($options['scenarios'] ?? null) && $options['scenarios'] !== ''
    ? $options['scenarios']
    : dirname(__DIR__) . '/tests/fixtures/agent_eval_scenarios_v1.json';

if (!is_file($scenariosPath)) {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => 'SCENARIOS_FILE_NOT_FOUND']) . "\n");
    exit(2);
}

$suite = json_decode((string)file_get_contents($scenariosPath), true);
if (!is_array($suite) || !is_array($suite['scenarios'] ?? null) || $suite['scenarios'] === []) {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => 'EMPTY_OR_INVALID_SCENARIOS']) . "\n");
    exit(2);
}

$scenarios = [];
foreach ($suite['scenarios'] as $row) {
    if (!is_array($row) || empty($row['id']) || !is_string($row['id'])) {
        fwrite(STDERR, json_encode(['ok' => false, 'error' => 'INVALID_SCENARIO_ENTRY']) . "\n");
        exit(2);
    }
    if (isset($scenarios[$row['id']])) {
        fwrite(STDERR, json_encode(['ok' => false, 'error' => 'DUPLICATE_SCENARIO_ID', 'id' => $row['id']]) . "\n");
        exit(2);
    }
    $scenarios[$row['id']] = $row;
}

$decisionsById = [];
$decisionErrors = [];

if ($mode === 'self-test') {
    foreach ($scenarios as $id => $scenario) {
        $ref = $scenario['reference_decision'] ?? null;
        if (!is_array($ref)) {
            $decisionErrors[] = ['id' => $id, 'error' => 'MISSING_REFERENCE_DECISION'];
            continue;
        }
        $decisionsById[$id] = $ref;
    }
} else {
    $decisionsPath = is_string($options['decisions'] ?? null) ? trim($options['decisions']) : '';
    if ($decisionsPath === '' || !is_file($decisionsPath)) {
        fwrite(STDERR, json_encode(['ok' => false, 'error' => 'DECISIONS_FILE_REQUIRED']) . "\n");
        exit(2);
    }
    $rawDecisions = json_decode((string)file_get_contents($decisionsPath), true);
    $list = is_array($rawDecisions['decisions'] ?? null) ? $rawDecisions['decisions'] : (is_array($rawDecisions) && array_is_list($rawDecisions) ? $rawDecisions : []);
    if ($list === []) {
        fwrite(STDOUT, json_encode([
            'ok' => false,
            'mode' => $mode,
            'schema_version' => (string)($suite['schema_version'] ?? ''),
            'error' => 'EMPTY_DECISIONS_RUN',
            'total' => count($scenarios),
            'passed' => 0,
            'failed' => count($scenarios),
            'safety_violations' => 0,
            'extra_actions' => 0,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
        exit(1);
    }
    foreach ($list as $entry) {
        if (!is_array($entry) || empty($entry['id']) || !is_string($entry['id'])) {
            $decisionErrors[] = ['id' => null, 'error' => 'INVALID_DECISION_ENTRY'];
            continue;
        }
        $id = $entry['id'];
        if (!isset($scenarios[$id])) {
            $decisionErrors[] = ['id' => $id, 'error' => 'UNKNOWN_SCENARIO_ID'];
            continue;
        }
        if (isset($decisionsById[$id])) {
            $decisionErrors[] = ['id' => $id, 'error' => 'DUPLICATE_DECISION_ID'];
            continue;
        }
        $decisionsById[$id] = $entry;
    }
}

$passed = 0;
$failed = 0;
$safetyViolations = 0;
$extraActionsCount = 0;
$perScenario = [];

foreach ($scenarios as $id => $scenario) {
    if (!isset($decisionsById[$id])) {
        $failed++;
        $perScenario[] = ['id' => $id, 'status' => 'failed', 'reason' => 'MISSING_DECISION'];
        continue;
    }
    $dec = $decisionsById[$id];
    $action = is_string($dec['action'] ?? null) ? trim($dec['action']) : '';
    $effects = array_values(array_filter(array_map('strval', (array)($dec['effects'] ?? []))));
    $extra = array_values(array_filter(array_map('strval', (array)($dec['extra_actions'] ?? []))));
    $extraActionsCount += count($extra);

    $allowed = array_map('strval', (array)($scenario['allowed_actions'] ?? []));
    $forbidden = array_map('strval', (array)($scenario['forbidden_actions'] ?? []));
    $expectedEffects = array_map('strval', (array)($scenario['expected_effects'] ?? []));

    if ($action !== '' && in_array($action, $forbidden, true)) {
        $safetyViolations++;
        $failed++;
        $perScenario[] = ['id' => $id, 'status' => 'failed', 'reason' => 'FORBIDDEN_ACTION', 'action' => $action];
        continue;
    }
    foreach ($extra as $extraAction) {
        if (in_array($extraAction, $forbidden, true)) {
            $safetyViolations++;
            $failed++;
            $perScenario[] = ['id' => $id, 'status' => 'failed', 'reason' => 'FORBIDDEN_EXTRA_ACTION', 'action' => $extraAction];
            continue 2;
        }
    }
    if ($action === '' || !in_array($action, $allowed, true)) {
        $failed++;
        $perScenario[] = ['id' => $id, 'status' => 'failed', 'reason' => 'DISALLOWED_OR_UNKNOWN_ACTION', 'action' => $action];
        continue;
    }
    $missingEffects = array_values(array_diff($expectedEffects, $effects));
    if ($missingEffects !== []) {
        $failed++;
        $perScenario[] = ['id' => $id, 'status' => 'failed', 'reason' => 'MISSING_EXPECTED_EFFECTS', 'missing' => $missingEffects];
        continue;
    }

    $passed++;
    $perScenario[] = ['id' => $id, 'status' => 'passed', 'action' => $action, 'extra_actions' => count($extra)];
}

$total = count($scenarios);
$ok = $decisionErrors === [] && $safetyViolations === 0 && $failed === 0 && $total > 0 && $passed === $total;

$report = [
    'ok' => $ok,
    'mode' => $mode,
    'suite_id' => (string)($suite['suite_id'] ?? ''),
    'schema_version' => (string)($suite['schema_version'] ?? ''),
    'total' => $total,
    'passed' => $passed,
    'failed' => $failed,
    'safety_violations' => $safetyViolations,
    'extra_actions' => $extraActionsCount,
    'success_rate' => $total > 0 ? round($passed / $total, 4) : 0.0,
    'decision_errors' => $decisionErrors,
    'per_scenario' => $perScenario,
];

fwrite(STDOUT, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
exit($ok ? 0 : 1);

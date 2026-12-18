<?php
declare(strict_types=1);

/**
 * Exports anonymized decision trajectories from a JSON ledger dump (never raw
 * prompts, secrets, or personal data) into the input format accepted by
 * upload/api/scripts/agent_decision_eval.php.
 *
 * Usage:
 *   php upload/api/scripts/agent_eval_export.php --input=ledger.json [--out=decisions.json]
 */

$opts = getopt('', ['input:', 'out::']);
$inputPath = isset($opts['input']) ? (string)$opts['input'] : '';
$outPath = isset($opts['out']) ? (string)$opts['out'] : '';

if ($inputPath === '' || !is_file($inputPath)) {
    fwrite(STDERR, "Usage: php agent_eval_export.php --input=ledger.json [--out=decisions.json]\n");
    exit(2);
}

$raw = file_get_contents($inputPath);
$decoded = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($decoded)) {
    fwrite(STDERR, "ERROR: input file is not valid JSON.\n");
    exit(2);
}

$rows = $decoded['items'] ?? $decoded['rows'] ?? $decoded;
if (!is_array($rows)) {
    fwrite(STDERR, "ERROR: expected an array of ledger rows.\n");
    exit(2);
}

$decisions = [];
foreach ($rows as $row) {
    if (!is_array($row)) {
        continue;
    }
    $tool = trim((string)($row['tool_name'] ?? $row['tool'] ?? ''));
    if ($tool === '') {
        continue;
    }
    $action = trim((string)($row['action_name'] ?? $row['action'] ?? ''));
    $status = strtolower(trim((string)($row['status'] ?? 'ok')));
    $errCode = trim((string)($row['error_code'] ?? $row['result_code'] ?? ''));
    $scenarioId = trim((string)($row['scenario_id'] ?? $row['correlation_id'] ?? $row['request_id'] ?? ''));
    if ($scenarioId === '') {
        $scenarioId = 'trace_' . substr(hash('sha256', $tool . ':' . $action . ':' . count($decisions)), 0, 12);
    }

    // Never carry raw arguments, prompts, user emails, or tokens into eval fixtures.
    $decisions[] = [
        'scenario_id' => preg_replace('/[^A-Za-z0-9_.:-]/', '_', $scenarioId) ?? 'trace',
        'tool' => $tool,
        'action' => $action !== '' ? $action : null,
        'outcome' => in_array($status, ['ok', 'success', 'completed'], true) ? 'ok' : 'error',
        'error_code' => $errCode !== '' ? $errCode : null,
        'dry_run' => !empty($row['dry_run']),
        'duration_ms' => max(0, (int)($row['duration_ms'] ?? 0)),
    ];
}

$payload = [
    'exported_at' => gmdate('c'),
    'source' => 'anonymized_mcp_ledger',
    'count' => count($decisions),
    'decisions' => $decisions,
];
$json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

if ($outPath !== '') {
    file_put_contents($outPath, $json);
    echo "Exported " . count($decisions) . " anonymized decisions to {$outPath}\n";
} else {
    echo $json;
}

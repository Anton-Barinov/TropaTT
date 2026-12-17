<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Renders specifications and change proposals as portable Markdown that stays
 * readable in a git repository and compatible with OpenSpec's delta format.
 */
final class SpecMarkdownService
{
    /** @param array<string,mixed> $spec @param list<array<string,mixed>> $requirements */
    public function renderSpec(array $spec, array $requirements): string
    {
        $lines = [];
        $lines[] = '# ' . $this->oneLine((string)($spec['title'] ?? 'Specification'));
        $lines[] = '';
        $lines[] = '## Purpose';
        $purpose = trim((string)($spec['purpose_markdown'] ?? ''));
        $lines[] = $purpose !== '' ? $purpose : 'Describe the behaviour and constraints of this specification.';
        $lines[] = '';
        $lines[] = '## Requirements';
        $lines[] = '';
        if ($requirements === []) {
            $lines[] = 'No requirements yet.';
            $lines[] = '';
        }
        foreach ($requirements as $requirement) {
            $lines[] = '### Requirement: ' . $this->oneLine((string)($requirement['title'] ?? ''));
            $lines[] = '<!-- requirement-key: ' . $this->oneLine((string)($requirement['requirement_key'] ?? '')) . ' -->';
            $lines[] = $this->strengthPrefix((string)($requirement['strength'] ?? 'must')) . ' ' . trim((string)($requirement['statement_markdown'] ?? ''));
            $lines[] = '';
            foreach ((array)($requirement['scenarios'] ?? []) as $scenario) {
                $lines[] = '#### Scenario: ' . $this->oneLine((string)($scenario['name'] ?? 'Scenario'));
                if (trim((string)($scenario['given'] ?? '')) !== '') {
                    $lines[] = '- **GIVEN** ' . trim((string)$scenario['given']);
                }
                if (trim((string)($scenario['when'] ?? '')) !== '') {
                    $lines[] = '- **WHEN** ' . trim((string)$scenario['when']);
                }
                if (trim((string)($scenario['then'] ?? '')) !== '') {
                    $lines[] = '- **THEN** ' . trim((string)$scenario['then']);
                }
                $lines[] = '';
            }
        }
        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @param array<string,mixed> $change
     * @param list<array<string,mixed>> $targets
     * @param list<array<string,mixed>> $tasks
     */
    public function renderChange(array $change, array $targets, array $tasks = []): string
    {
        $lines = [];
        $lines[] = '# Change: ' . $this->oneLine((string)($change['title'] ?? 'Change'));
        $lines[] = '';
        $lines[] = '- **Slug:** ' . $this->oneLine((string)($change['slug'] ?? ''));
        $lines[] = '- **Status:** ' . $this->oneLine((string)($change['status'] ?? 'draft'));
        if (!empty($change['labels'])) {
            $lines[] = '- **Labels:** ' . implode(', ', array_map('strval', (array)$change['labels']));
        }
        $lines[] = '- **Revision:** ' . (int)($change['revision'] ?? 1);
        $lines[] = '';

        $summary = trim((string)($change['summary'] ?? ''));
        $intent = trim((string)($change['intent'] ?? ''));
        if ($summary !== '' || $intent !== '') {
            $lines[] = '## Intent';
            if ($summary !== '') {
                $lines[] = $summary;
                $lines[] = '';
            }
            if ($intent !== '') {
                $lines[] = $intent;
                $lines[] = '';
            }
        }

        $scopeIn = trim((string)($change['scope_in'] ?? ''));
        $scopeOut = trim((string)($change['scope_out'] ?? ''));
        if ($scopeIn !== '' || $scopeOut !== '') {
            $lines[] = '## Scope';
            if ($scopeIn !== '') {
                $lines[] = '### In scope';
                $lines[] = $scopeIn;
                $lines[] = '';
            }
            if ($scopeOut !== '') {
                $lines[] = '### Out of scope';
                $lines[] = $scopeOut;
                $lines[] = '';
            }
        }

        $approach = trim((string)($change['approach'] ?? ''));
        if ($approach !== '') {
            $lines[] = '## Approach';
            $lines[] = $approach;
            $lines[] = '';
        }

        $design = trim((string)($change['design_markdown'] ?? ''));
        if ($design !== '') {
            $lines[] = '## Design';
            $lines[] = $design;
            $lines[] = '';
        }

        $lines[] = '## Spec deltas';
        $lines[] = '';
        if ($targets === []) {
            $lines[] = 'No target specifications yet.';
            $lines[] = '';
        }
        foreach ($targets as $target) {
            $lines[] = '### Target: ' . $this->oneLine((string)($target['target_slug'] ?? ''));
            if (!empty($target['spec_public_id'])) {
                $lines[] = '- **Existing specification:** ' . $this->oneLine((string)($target['title'] ?? $target['target_slug'] ?? ''));
            } else {
                $lines[] = '- **New specification:** ' . $this->oneLine((string)($target['title'] ?? $target['target_slug'] ?? ''));
            }
            $lines[] = '';
            $deltas = (array)($target['deltas'] ?? []);
            foreach ($deltas as $op) {
                $opUpper = strtoupper((string)($op['op'] ?? 'ADDED'));
                $lines[] = '## ' . $opUpper . ' Requirements';
                $lines[] = '';
                $lines[] = '### Requirement: ' . $this->oneLine((string)($op['title'] ?? ''));
                $lines[] = '<!-- requirement-key: ' . $this->oneLine((string)($op['requirement_key'] ?? '')) . ' -->';
                if ($opUpper !== 'REMOVED') {
                    $lines[] = $this->strengthPrefix((string)($op['strength'] ?? 'must')) . ' ' . trim((string)($op['statement_markdown'] ?? ''));
                    $lines[] = '';
                    foreach ((array)($op['scenarios'] ?? []) as $scenario) {
                        $lines[] = '#### Scenario: ' . $this->oneLine((string)($scenario['name'] ?? 'Scenario'));
                        if (trim((string)($scenario['given'] ?? '')) !== '') {
                            $lines[] = '- **GIVEN** ' . trim((string)$scenario['given']);
                        }
                        if (trim((string)($scenario['when'] ?? '')) !== '') {
                            $lines[] = '- **WHEN** ' . trim((string)$scenario['when']);
                        }
                        if (trim((string)($scenario['then'] ?? '')) !== '') {
                            $lines[] = '- **THEN** ' . trim((string)$scenario['then']);
                        }
                        $lines[] = '';
                    }
                } else {
                    $note = trim((string)($op['statement_markdown'] ?? ''));
                    if ($note !== '') {
                        $lines[] = $note;
                        $lines[] = '';
                    }
                }
            }
        }

        $lines[] = '## Tasks';
        $lines[] = '';
        if ($tasks === []) {
            $lines[] = 'No tasks yet.';
        } else {
            foreach ($tasks as $index => $task) {
                $mark = !empty($task['is_done']) ? 'x' : ' ';
                $line = '- [' . $mark . '] ' . ($index + 1) . '. ' . $this->oneLine((string)($task['title'] ?? ''));
                if (trim((string)($task['details'] ?? '')) !== '') {
                    $line .= ' — ' . $this->oneLine((string)$task['details']);
                }
                $lines[] = $line;
            }
        }
        $lines[] = '';
        return implode("\n", $lines);
    }

    /**
     * Parse a portable Markdown specification produced by renderSpec() (or a
     * hand-written document following the same structure).
     *
     * @return array{title:string,purpose_markdown:string,requirements:list<array{title:string,requirement_key:string,strength:string,statement_markdown:string,scenarios:list<array{name:string,given:string,when:string,then:string}>}>}
     */
    public function parseSpec(string $markdown): array
    {
        $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
        if (str_starts_with($markdown, "\xEF\xBB\xBF")) {
            $markdown = substr($markdown, 3);
        }
        $lines = explode("\n", $markdown);
        $title = '';
        $purposeLines = [];
        $section = '';
        $inFence = false;
        $requirements = [];
        $requirement = null;
        $scenario = null;
        $flushScenario = static function () use (&$requirement, &$scenario): void {
            if ($requirement !== null && $scenario !== null) {
                $requirement['scenarios'][] = $scenario;
            }
            $scenario = null;
        };
        $flushRequirement = static function () use (&$requirements, &$requirement, &$scenario, $flushScenario): void {
            $flushScenario();
            if ($requirement === null) {
                return;
            }
            $statement = trim(implode("\n", $requirement['statement_lines']));
            $requirements[] = [
                'title' => $requirement['title'],
                'requirement_key' => $requirement['requirement_key'],
                'statement_markdown' => $statement,
                'scenarios' => $requirement['scenarios'],
            ];
            $requirement = null;
        };

        foreach ($lines as $line) {
            if (preg_match('/^\s*```/', $line) === 1) {
                $inFence = !$inFence;
            }
            if (!$inFence) {
                if ($title === '' && preg_match('/^#\s+(.+)$/', $line, $m) === 1) {
                    $title = trim($m[1]);
                    continue;
                }
                if (preg_match('/^##\s+(.+)$/', $line, $m) === 1) {
                    $flushRequirement();
                    $heading = strtolower(trim($m[1]));
                    if (str_contains($heading, 'requirement')) {
                        $section = 'requirements';
                    } elseif ($heading === 'purpose') {
                        $section = 'purpose';
                    } else {
                        $section = 'other';
                    }
                    continue;
                }
                if (preg_match('/^###\s+Requirement:\s*(.*)$/i', $line, $m) === 1) {
                    if ($section !== 'requirements') {
                        continue;
                    }
                    $flushRequirement();
                    $requirement = [
                        'title' => trim($m[1]),
                        'requirement_key' => '',
                        'statement_lines' => [],
                        'scenarios' => [],
                    ];
                    continue;
                }
                if ($requirement !== null && preg_match('/^<!--\s*requirement-key:\s*([A-Za-z0-9._-]+)\s*-->/i', $line, $m) === 1) {
                    if ($requirement['requirement_key'] === '') {
                        $requirement['requirement_key'] = $m[1];
                    }
                    continue;
                }
                if ($requirement !== null && preg_match('/^####\s+Scenario:\s*(.*)$/i', $line, $m) === 1) {
                    $flushScenario();
                    $scenario = [
                        'name' => trim($m[1]),
                        'given' => '',
                        'when' => '',
                        'then' => '',
                    ];
                    continue;
                }
                if ($requirement !== null && $scenario !== null && preg_match('/^-\s*\*\*(GIVEN|WHEN|THEN)\*\*\s*(.*)$/i', $line, $m) === 1) {
                    $field = strtolower($m[1]);
                    $value = trim($m[2]);
                    if ($scenario[$field] !== '') {
                        $scenario[$field] .= ' ' . $value;
                    } else {
                        $scenario[$field] = $value;
                    }
                    continue;
                }
            }
            if ($section === 'purpose' && $requirement === null) {
                $purposeLines[] = $inFence ? $line : rtrim($line);
                continue;
            }
            if ($requirement !== null && $scenario !== null) {
                $trimmed = trim($line);
                if ($trimmed !== '' && !$inFence) {
                    $scenario['then'] = $scenario['then'] !== ''
                        ? $scenario['then'] . ' ' . $trimmed
                        : $trimmed;
                }
                continue;
            }
            if ($requirement !== null) {
                if (trim($line) === '' && $requirement['statement_lines'] === []) {
                    continue;
                }
                if (preg_match('/^<!--.*-->$/', trim($line)) === 1) {
                    continue;
                }
                $requirement['statement_lines'][] = $line;
            }
        }
        $flushRequirement();

        $requirementsOut = [];
        foreach ($requirements as $item) {
            $statement = trim((string)$item['statement_markdown']);
            $strength = 'must';
            if (preg_match('/^The system\s+(MUST|SHALL|SHOULD|MAY)\s+(.+)$/is', $statement, $m) === 1) {
                $keyword = strtoupper($m[1]);
                $strength = match ($keyword) {
                    'SHOULD' => 'should',
                    'MAY' => 'may',
                    default => 'must',
                };
                $statement = trim($m[2]);
            }
            $requirementsOut[] = [
                'title' => (string)$item['title'],
                'requirement_key' => (string)$item['requirement_key'],
                'strength' => $strength,
                'statement_markdown' => $statement,
                'scenarios' => (array)$item['scenarios'],
            ];
        }

        return [
            'title' => $title,
            'purpose_markdown' => trim(implode("\n", $purposeLines)),
            'requirements' => $requirementsOut,
        ];
    }

    private function strengthPrefix(string $strength): string
    {
        return match (strtolower($strength)) {
            'may' => 'The system MAY',
            'should' => 'The system SHOULD',
            default => 'The system MUST',
        };
    }

    private function oneLine(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }
}

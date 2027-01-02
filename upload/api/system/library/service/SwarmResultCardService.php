<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Portable versioned result card formatter for cross-model handoffs (N06).
 * Separates verified facts from hypotheses and redacts credentials.
 */
final class SwarmResultCardService
{
    public const SCHEMA_VERSION = '1.0';

    /**
     * @param array<string,mixed> $card
     * @return array<string,mixed>
     */
    public function format(array $card, string $format = 'json'): array
    {
        $schemaVersion = trim((string)($card['schema_version'] ?? self::SCHEMA_VERSION));
        if ($schemaVersion !== self::SCHEMA_VERSION) {
            return [
                'ok' => false,
                'error' => 'UNSUPPORTED_CARD_SCHEMA',
                'expected_schema_version' => self::SCHEMA_VERSION,
                'received_schema_version' => $schemaVersion,
            ];
        }

        $taskId = trim((string)($card['task_public_id'] ?? ''));
        $author = trim((string)($card['author'] ?? 'unknown'));
        $summary = trim((string)($card['summary'] ?? ''));
        if ($taskId === '' || $summary === '') {
            return ['ok' => false, 'error' => 'MISSING_REQUIRED_CARD_FIELDS'];
        }

        $list = static fn(string $key): array => array_values(array_slice(
            array_filter(
                array_map(static fn($v): string => is_string($v) ? trim($v) : '', is_array($card[$key] ?? null) ? $card[$key] : []),
                static fn(string $v): bool => $v !== ''
            ),
            0,
            50
        ));

        $normalized = [
            'schema_version' => self::SCHEMA_VERSION,
            'task_public_id' => $taskId,
            'author' => $author !== '' ? $author : 'unknown',
            'input_revision' => isset($card['input_revision']) ? (string)$card['input_revision'] : null,
            'summary' => $summary,
            'verified_facts' => $list('verified_facts'),
            'hypotheses' => $list('hypotheses'),
            'rejected_options' => $list('rejected_options'),
            'open_questions' => $list('open_questions'),
            'next_step' => trim((string)($card['next_step'] ?? '')),
            'unverifiable_parts' => $list('unverifiable_parts'),
        ];

        $redacted = SecretOutputRedactor::redactValue($normalized, ['task_public_id']);
        $fmt = strtolower(trim($format));
        if ($fmt === 'compact') {
            return [
                'ok' => true,
                'format' => 'compact',
                'card' => [
                    'v' => self::SCHEMA_VERSION,
                    'task' => $redacted['task_public_id'],
                    'summary' => mb_substr((string)$redacted['summary'], 0, 500),
                    'facts_count' => count($redacted['verified_facts']),
                    'open_questions_count' => count($redacted['open_questions']),
                    'next_step' => mb_substr((string)$redacted['next_step'], 0, 240),
                ],
            ];
        }
        if ($fmt === 'markdown') {
            $lines = [
                "## Result Card ({$redacted['task_public_id']})",
                "- Schema: `{$redacted['schema_version']}`",
                "- Author: `{$redacted['author']}`",
            ];
            if ($redacted['input_revision'] !== null && $redacted['input_revision'] !== '') {
                $lines[] = "- Input revision: `{$redacted['input_revision']}`";
            }
            $lines[] = '';
            $lines[] = (string)$redacted['summary'];
            foreach (['verified_facts' => 'Verified facts', 'hypotheses' => 'Hypotheses', 'rejected_options' => 'Rejected options', 'open_questions' => 'Open questions', 'unverifiable_parts' => 'Unverifiable parts'] as $key => $title) {
                if ($redacted[$key] !== []) {
                    $lines[] = '';
                    $lines[] = "### {$title}";
                    foreach ($redacted[$key] as $item) {
                        $lines[] = "- {$item}";
                    }
                }
            }
            if ($redacted['next_step'] !== '') {
                $lines[] = '';
                $lines[] = "### Next step";
                $lines[] = (string)$redacted['next_step'];
            }
            return [
                'ok' => true,
                'format' => 'markdown',
                'markdown' => implode("\n", $lines),
            ];
        }

        return [
            'ok' => true,
            'format' => 'json',
            'card' => $redacted,
        ];
    }
}

<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Deterministic overlapping-intent detector (N02).
 * Operates strictly on caller-provided RBAC-filtered accessible items.
 * Zero DB writes, returns at most 5 matches.
 */
final class SwarmDuplicateIntentService
{
    public const MAX_MATCHES = 5;

    /**
     * @param array<string,mixed> $candidate
     * @param list<array<string,mixed>> $existing
     * @return array<string,mixed>
     */
    public function detect(array $candidate, array $existing): array
    {
        $candClient = strtolower(trim((string)($candidate['client_key'] ?? '')));
        $candIntent = strtolower(trim((string)($candidate['intent_type'] ?? '')));
        $candStart = is_string($candidate['period_start'] ?? null) ? strtotime($candidate['period_start']) : false;
        $candEnd = is_string($candidate['period_end'] ?? null) ? strtotime($candidate['period_end']) : false;
        $candTokens = $this->tokens((string)($candidate['title'] ?? ''));

        $matches = [];
        foreach ($existing as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = trim((string)($item['public_id'] ?? $item['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $client = strtolower(trim((string)($item['client_key'] ?? '')));
            $intent = strtolower(trim((string)($item['intent_type'] ?? '')));
            $start = is_string($item['period_start'] ?? null) ? strtotime($item['period_start']) : false;
            $end = is_string($item['period_end'] ?? null) ? strtotime($item['period_end']) : false;

            $exactScope = ($candClient !== '' && $candClient === $client && $candIntent !== '' && $candIntent === $intent);
            $periodOverlaps = true;
            if ($candStart !== false && $candEnd !== false && $start !== false && $end !== false) {
                $periodOverlaps = ($candStart <= $end && $start <= $candEnd);
            }

            $tokens = $this->tokens((string)($item['title'] ?? ''));
            $similarity = $this->jaccard($candTokens, $tokens);

            $reasons = [];
            $score = 0.0;
            if ($exactScope && $periodOverlaps) {
                $reasons[] = 'EXACT_CLIENT_INTENT_OVERLAP';
                $score = 1.0;
            } elseif ($similarity >= 0.5 && $candClient === $client && $candClient !== '') {
                $reasons[] = 'SIMILAR_TITLE_SAME_CLIENT';
                $score = round($similarity, 4);
            } else {
                continue;
            }

            $matches[] = [
                'public_id' => $id,
                'score' => $score,
                'reasons' => $reasons,
                'suggested_actions' => ['join', 'subscribe', 'propose_merge', 'continue_independent'],
            ];
        }

        usort($matches, static fn(array $a, array $b): int => ($b['score'] <=> $a['score']) ?: strcmp($a['public_id'], $b['public_id']));
        $matches = array_slice($matches, 0, self::MAX_MATCHES);

        return [
            'ok' => true,
            'has_duplicates' => $matches !== [],
            'match_count' => count($matches),
            'matches' => $matches,
        ];
    }

    /** @return list<string> */
    private function tokens(string $text): array
    {
        $clean = mb_strtolower(trim($text));
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter($parts, static fn(string $t): bool => mb_strlen($t) >= 2)));
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     */
    private function jaccard(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }
        $inter = count(array_intersect($a, $b));
        $union = count(array_unique(array_merge($a, $b)));
        return $union > 0 ? $inter / $union : 0.0;
    }
}

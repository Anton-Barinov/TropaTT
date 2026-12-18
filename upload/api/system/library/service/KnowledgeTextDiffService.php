<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Dependency-free text similarity and line diff helpers for the knowledge
 * lifecycle (playbook version diffs and duplicate detection).
 */
final class KnowledgeTextDiffService
{
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = (string)preg_replace('/[^\p{L}\p{N}_]+/u', ' ', $text);
        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }

    /** @return array<string,true> */
    public static function tokenSet(string $text): array
    {
        $normalized = self::normalize($text);
        if ($normalized === '') {
            return [];
        }
        $tokens = [];
        foreach (explode(' ', $normalized) as $token) {
            if (mb_strlen($token, 'UTF-8') >= 2) {
                $tokens[$token] = true;
            }
        }
        return $tokens;
    }

    public static function similarity(string $a, string $b): float
    {
        return self::similarityFromSets(self::tokenSet($a), self::tokenSet($b));
    }

    /**
     * Jaccard similarity for already tokenized texts (precomputed in loops).
     *
     * @param array<string,true> $left
     * @param array<string,true> $right
     */
    public static function similarityFromSets(array $left, array $right): float
    {
        if ($left === [] || $right === []) {
            return 0.0;
        }
        $intersection = count(array_intersect_key($left, $right));
        $union = count($left + $right);
        return $union > 0 ? round($intersection / $union, 3) : 0.0;
    }

    /**
     * Line-level longest common subsequence diff.
     *
     * @return list<array{type:string,text:string,old_line:?int,new_line:?int}>
     */
    public static function lineDiff(string $old, string $new, int $maxLines = 400): array
    {
        $oldLines = $old === '' ? [] : (preg_split('/\R/u', $old) ?: []);
        $newLines = $new === '' ? [] : (preg_split('/\R/u', $new) ?: []);
        $truncated = count($oldLines) > $maxLines || count($newLines) > $maxLines;
        if ($truncated) {
            $oldLines = array_slice($oldLines, 0, $maxLines);
            $newLines = array_slice($newLines, 0, $maxLines);
        }
        $n = count($oldLines);
        $m = count($newLines);
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                if ($oldLines[$i] === $newLines[$j]) {
                    $lcs[$i][$j] = $lcs[$i + 1][$j + 1] + 1;
                } else {
                    $lcs[$i][$j] = max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
                }
            }
        }
        $ops = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($oldLines[$i] === $newLines[$j]) {
                $ops[] = ['type' => 'context', 'text' => (string)$oldLines[$i], 'old_line' => $i + 1, 'new_line' => $j + 1];
                $i++;
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $ops[] = ['type' => 'removed', 'text' => (string)$oldLines[$i], 'old_line' => $i + 1, 'new_line' => null];
                $i++;
            } else {
                $ops[] = ['type' => 'added', 'text' => (string)$newLines[$j], 'old_line' => null, 'new_line' => $j + 1];
                $j++;
            }
        }
        while ($i < $n) {
            $ops[] = ['type' => 'removed', 'text' => (string)$oldLines[$i], 'old_line' => $i + 1, 'new_line' => null];
            $i++;
        }
        while ($j < $m) {
            $ops[] = ['type' => 'added', 'text' => (string)$newLines[$j], 'old_line' => null, 'new_line' => $j + 1];
            $j++;
        }
        if ($truncated) {
            $ops[] = ['type' => 'context', 'text' => '... diff truncated ...', 'old_line' => null, 'new_line' => null];
        }
        return $ops;
    }
}

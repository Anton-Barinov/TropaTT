<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Deterministic blind-review round evaluator (N03).
 * Enforces distinct human/user identities, excludes author by default,
 * and hides peer answers until all expected reviewers submit or deadline passes.
 */
final class SwarmBlindReviewService
{
    /**
     * @param array<string,mixed> $round
     * @param list<array<string,mixed>> $submissions
     * @return array<string,mixed>
     */
    public function evaluate(array $round, array $submissions, ?int $nowTs = null): array
    {
        $nowTs ??= time();
        $authorUserId = isset($round['author_user_id']) ? (int)$round['author_user_id'] : 0;
        $requiredCount = max(1, (int)($round['required_reviewers'] ?? 2));
        $deadlineTs = isset($round['deadline_ts']) ? (int)$round['deadline_ts'] : null;
        $tolerance = max(0.0, (float)($round['numeric_tolerance'] ?? 0.0));
        $revision = isset($round['revision']) ? (string)$round['revision'] : null;

        /** @var array<int,array<string,mixed>> $byUser */
        $byUser = [];
        $rejected = [];

        foreach ($submissions as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            $userId = (int)($sub['reviewer_user_id'] ?? 0);
            if ($userId < 1) {
                $rejected[] = ['reason' => 'INVALID_REVIEWER_USER_ID'];
                continue;
            }
            if ($authorUserId > 0 && $userId === $authorUserId) {
                $rejected[] = ['reviewer_user_id' => $userId, 'reason' => 'AUTHOR_EXCLUDED'];
                continue;
            }
            $subRev = isset($sub['revision']) ? (string)$sub['revision'] : null;
            if ($revision !== null && $subRev !== $revision) {
                $rejected[] = ['reviewer_user_id' => $userId, 'reason' => 'REVISION_MISMATCH'];
                continue;
            }
            if (isset($byUser[$userId])) {
                $rejected[] = ['reviewer_user_id' => $userId, 'reason' => 'DUPLICATE_REVIEWER_IDENTITY'];
                continue;
            }
            $byUser[$userId] = [
                'reviewer_user_id' => $userId,
                'verdict' => isset($sub['verdict']) ? strtolower(trim((string)$sub['verdict'])) : 'unknown',
                'value' => $sub['value'] ?? null,
            ];
        }

        $submittedCount = count($byUser);
        $deadlinePassed = $deadlineTs !== null && $nowTs >= $deadlineTs;
        $revealed = $submittedCount >= $requiredCount || $deadlinePassed;

        if (!$revealed) {
            return [
                'ok' => true,
                'revealed' => false,
                'required_reviewers' => $requiredCount,
                'submitted_count' => $submittedCount,
                'missing_count' => max(0, $requiredCount - $submittedCount),
                'consensus' => null,
                'disagreements' => [],
                'rejected_submissions' => $rejected,
            ];
        }

        $disagreements = [];
        $rows = array_values($byUser);
        $hasNumericValues = $rows !== [];
        $numericValues = [];
        $verdicts = [];
        foreach ($rows as $row) {
            $verdicts[] = $row['verdict'];
            if (is_int($row['value']) || is_float($row['value'])) {
                $numericValues[] = (float)$row['value'];
            } else {
                $hasNumericValues = false;
            }
        }
        $uniqueVerdicts = array_values(array_unique($verdicts));
        if (count($uniqueVerdicts) > 1) {
            $disagreements[] = ['type' => 'verdict_mismatch', 'values' => $uniqueVerdicts];
        }
        if ($hasNumericValues && count($numericValues) >= 2) {
            $min = min($numericValues);
            $max = max($numericValues);
            if (($max - $min) > $tolerance) {
                $disagreements[] = ['type' => 'numeric_spread', 'min' => $min, 'max' => $max, 'tolerance' => $tolerance];
            }
        }

        $enoughReviewers = $submittedCount >= $requiredCount;
        $consensus = $enoughReviewers && $disagreements === [];

        return [
            'ok' => true,
            'revealed' => true,
            'required_reviewers' => $requiredCount,
            'submitted_count' => $submittedCount,
            'missing_count' => max(0, $requiredCount - $submittedCount),
            'consensus' => $consensus,
            'disagreements' => $disagreements,
            'answers' => $rows,
            'rejected_submissions' => $rejected,
        ];
    }
}

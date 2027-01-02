<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Groups identical/compatible open decision requests into a single human question (N08)
 * and computes which subscribers may safely resume once answered.
 */
final class SwarmDecisionGroupingService
{
    /**
     * @param list<array<string,mixed>> $requests
     * @return array<string,mixed>
     */
    public function group(array $requests): array
    {
        /** @var array<string,array<string,mixed>> $groups */
        $groups = [];
        foreach ($requests as $req) {
            if (!is_array($req)) {
                continue;
            }
            $taskId = trim((string)($req['task_public_id'] ?? ''));
            $scope = strtolower(trim((string)($req['project_public_id'] ?? 'org')));
            $client = strtolower(trim((string)($req['client_key'] ?? '')));
            $subject = strtolower(trim((string)($req['subject'] ?? '')));
            $termsVersion = (string)($req['terms_version'] ?? '');
            $visibility = strtolower(trim((string)($req['visibility'] ?? 'org')));
            $options = is_array($req['options'] ?? null) ? array_values(array_map('strval', $req['options'])) : [];
            sort($options, SORT_STRING);

            if ($subject === '' || $options === []) {
                continue;
            }
            $groupKey = hash('sha256', (string)json_encode([$scope, $client, $subject, $termsVersion, $visibility, $options], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'group_key' => substr($groupKey, 0, 16),
                    'subject' => $subject,
                    'client_key' => $client,
                    'terms_version' => $termsVersion,
                    'visibility' => $visibility,
                    'options' => $options,
                    'subscriber_count' => 0,
                    'subscriptions' => [],
                    'arguments' => [],
                ];
            }
            $groups[$groupKey]['subscriber_count']++;
            $groups[$groupKey]['subscriptions'][] = [
                'task_public_id' => $taskId,
                'terms_version' => $termsVersion,
            ];
            if (isset($req['argument']) && is_string($req['argument']) && trim($req['argument']) !== '') {
                $groups[$groupKey]['arguments'][] = trim($req['argument']);
            }
        }

        return [
            'ok' => true,
            'group_count' => count($groups),
            'groups' => array_values($groups),
        ];
    }

    /**
     * @param list<array<string,mixed>> $subscriptions
     * @return array<string,mixed>
     */
    public function applyResolution(string $answeredTermsVersion, array $subscriptions): array
    {
        $resumable = [];
        $needsClarification = [];
        foreach ($subscriptions as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            $taskId = trim((string)($sub['task_public_id'] ?? ''));
            if ($taskId === '') {
                continue;
            }
            $subVersion = (string)($sub['terms_version'] ?? '');
            if ($subVersion === $answeredTermsVersion) {
                $resumable[] = $taskId;
            } else {
                $needsClarification[] = ['task_public_id' => $taskId, 'reason' => 'TERMS_VERSION_MISMATCH'];
            }
        }
        return [
            'ok' => true,
            'resumable_tasks' => $resumable,
            'needs_clarification' => $needsClarification,
        ];
    }
}

<?php
declare(strict_types=1);

namespace Api\Model\Webhook;

use Api\System\Library\Database\Builder\Expression;
use Api\System\Library\Database\Builder\QueryBuilder;
use PDO;
use Api\System\Library\Support\LikeEscaper;

final class WebhookRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function listSubscriptions(array $filters): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $limit = min(100, max(1, (int)($filters['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $total = $this->buildSubscriptionsListQuery($filters)->count();
        $rows = $this->buildSubscriptionsListQuery($filters)
            ->select(['public_id', 'title', 'endpoint', 'events', 'is_active', 'created_at', 'updated_at', 'row_version'])
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get();
        foreach ($rows as &$row) {
            $row['events'] = $this->decodeList($row['events'] ?? null);
            $row['is_active'] = (int)($row['is_active'] ?? 0);
        }
        unset($row);

        return [$rows, $total, $page, $limit];
    }

    public function findSubscriptionByPublicId(string $publicId, ?int $organizationId = null): ?array
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('webhook_subscriptions')
            ->select(['*'])
            ->where('public_id', '=', $publicId);

        if ($organizationId !== null) {
            $query->where('organization_id', '=', $organizationId);
        }

        $row = $query->first();
        if (!$row) {
            return null;
        }

        $row['events'] = $this->decodeList($row['events'] ?? null);
        $row['is_active'] = (int)($row['is_active'] ?? 0);
        return $row;
    }

    public function createSubscription(array $payload, ?int $organizationId = null): void
    {
        if ($organizationId !== null && $organizationId > 0) {
            $payload['organization_id'] = $organizationId;
        }
        $payload['row_version'] = $payload['row_version'] ?? 1;

        (new QueryBuilder($this->pdo))
            ->from('webhook_subscriptions')
            ->insert($payload);
    }

    /**
     * Active subscriptions with the internal id and the encrypted secret, which
     * the automatic event dispatcher needs in order to create and sign a
     * delivery (the public list view deliberately omits both).
     *
     * $organizationId scopes the fan-out to the organization that produced the
     * event — without it every org's webhooks would receive every org's events.
     *
     * Unlike the find/update/delete guards below (where a null organizationId
     * intentionally means "no filter", for a genuine cross-org admin query), a
     * null $organizationId here means the caller could not resolve an acting
     * organization at all: it must match ONLY subscriptions that themselves
     * have no organization_id, never fall back to broadcasting the event to
     * every organization's subscriptions.
     *
     * @return list<array<string,mixed>>
     */
    public function listActiveSubscriptions(?int $organizationId = null): array
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('webhook_subscriptions')
            ->select(['id', 'public_id', 'organization_id', 'endpoint', 'secret_hash', 'events', 'is_active'])
            ->where('is_active', '=', 1);

        if ($organizationId !== null) {
            $query->where('organization_id', '=', $organizationId);
        } else {
            $query->whereNull('organization_id');
        }

        $rows = $query->get();
        foreach ($rows as &$row) {
            $row['events'] = $this->decodeList($row['events'] ?? null);
            $row['is_active'] = (int)($row['is_active'] ?? 0);
        }
        unset($row);

        return $rows;
    }

    public function updateSubscriptionByPublicId(string $publicId, array $set, ?int $organizationId = null, ?int $expectedRowVersion = null): bool
    {
        if ($set === []) {
            return false;
        }

        $set['row_version'] = new Expression('row_version + 1');
        $query = (new QueryBuilder($this->pdo))
            ->from('webhook_subscriptions')
            ->where('public_id', '=', $publicId);

        if ($organizationId !== null) {
            $query->where('organization_id', '=', $organizationId);
        }
        if ($expectedRowVersion !== null) {
            $query->where('row_version', '=', $expectedRowVersion);
        }

        return $query->update($set) > 0;
    }

    public function deleteSubscriptionByPublicId(string $publicId, ?int $organizationId = null): bool
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('webhook_subscriptions')
            ->where('public_id', '=', $publicId);

        if ($organizationId !== null) {
            $query->where('organization_id', '=', $organizationId);
        }

        return $query->delete() > 0;
    }

    public function createDelivery(array $payload): void
    {
        (new QueryBuilder($this->pdo))
            ->from('webhook_deliveries')
            ->insert($payload);
    }

    public function deliveryExistsForSourceEvent(int $webhookId, string $sourceEventId): bool
    {
        if ($webhookId < 1 || $sourceEventId === '') {
            return false;
        }

        return (new QueryBuilder($this->pdo))
            ->from('webhook_deliveries')
            ->where('webhook_id', '=', $webhookId)
            ->where('source_event_id', '=', $sourceEventId)
            ->first() !== null;
    }

    public function claimNextRunnableDelivery(string $now): ?array
    {
        $candidate = (new QueryBuilder($this->pdo))
            ->from('webhook_deliveries')
            ->select(['id'])
            ->where('status', '=', 'queued')
            ->where('dead_letter', '=', 0)
            ->whereRaw('(next_run_at IS NULL OR next_run_at <= ?)', [$now])
            ->whereRaw('(locked_at IS NULL OR locked_at <= ?)', [gmdate('Y-m-d H:i:s', time() - 900)])
            ->orderBy('created_at', 'ASC')
            ->orderBy('id', 'ASC')
            ->limit(1)
            ->first();

        if (!$candidate) {
            return null;
        }

        // Claim with a compare-and-set predicate. The old select-then-update
        // only rechecked status, so two shared-host cron workers could both
        // overwrite locked_at and send the same delivery concurrently.
        $claim = $this->pdo->prepare(
            "UPDATE webhook_deliveries
             SET locked_at = :locked_at, updated_at = :updated_at
             WHERE id = :id AND status = 'queued' AND dead_letter = 0
               AND (next_run_at IS NULL OR next_run_at <= :due_now)
               AND (locked_at IS NULL OR locked_at <= :expired_at)"
        );
        $claim->execute([
            'locked_at' => $now,
            'updated_at' => $now,
            'id' => (int)$candidate['id'],
            'due_now' => $now,
            'expired_at' => gmdate('Y-m-d H:i:s', time() - 900),
        ]);
        if ($claim->rowCount() !== 1) {
            return null;
        }

        return (new QueryBuilder($this->pdo))
            ->from('webhook_deliveries d')
            ->join('webhook_subscriptions w', 'w.id', '=', 'd.webhook_id')
            ->select([
                'd.*',
                'w.public_id AS webhook_public_id',
                'w.endpoint',
                'w.secret_hash',
                'w.is_active',
            ])
            ->where('d.id', '=', (int)$candidate['id'])
            ->first();
    }

    public function updateDeliveryByPublicId(string $publicId, array $set): bool
    {
        if ($set === []) {
            return false;
        }

        return (new QueryBuilder($this->pdo))
            ->from('webhook_deliveries')
            ->where('public_id', '=', $publicId)
            ->update($set) > 0;
    }

    public function listDeliveries(array $filters): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $limit = min(200, max(1, (int)($filters['limit'] ?? 50)));
        $offset = ($page - 1) * $limit;

        $total = $this->buildDeliveriesListQuery($filters)->count();
        $items = $this->buildDeliveriesListQuery($filters)
            ->select([
                'd.public_id',
                'd.event_code',
                'd.status',
                'd.response_code',
                'd.created_at',
                'w.public_id AS webhook_public_id',
                'w.title AS webhook_title',
                'w.endpoint',
            ])
            ->orderBy('d.created_at', 'DESC')
            ->limit($limit)
            ->offset($offset)
            ->get();

        return [$items, $total, $page, $limit];
    }

    private function buildSubscriptionsListQuery(array $filters): QueryBuilder
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('webhook_subscriptions');

        if (!empty($filters['search'])) {
            $needle = '%' . LikeEscaper::escape(trim((string)$filters['search'])) . '%';
            $query->whereRaw('(title LIKE ? OR endpoint LIKE ?)', [$needle, $needle]);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $query->where(
                'is_active',
                '=',
                (int)(((string)$filters['is_active'] === '1' || (string)$filters['is_active'] === 'true') ? 1 : 0)
            );
        }

        if (isset($filters['organization_id'])) {
            $query->where('organization_id', '=', (int)$filters['organization_id']);
        }

        return $query;
    }

    private function buildDeliveriesListQuery(array $filters): QueryBuilder
    {
        $query = (new QueryBuilder($this->pdo))
            ->from('webhook_deliveries d')
            ->join('webhook_subscriptions w', 'w.id', '=', 'd.webhook_id');

        if (!empty($filters['status'])) {
            $query->where('d.status', '=', trim((string)$filters['status']));
        }

        if (!empty($filters['event_code'])) {
            $query->where('d.event_code', '=', trim((string)$filters['event_code']));
        }

        if (!empty($filters['webhook_public_id'])) {
            $query->where('w.public_id', '=', trim((string)$filters['webhook_public_id']));
        }

        if (isset($filters['organization_id'])) {
            $query->where('d.organization_id', '=', (int)$filters['organization_id']);
        }

        return $query;
    }

    public function summary(): array
    {
        $total = (new QueryBuilder($this->pdo))
            ->from('webhook_subscriptions')
            ->count();
        $active = (new QueryBuilder($this->pdo))
            ->from('webhook_subscriptions')
            ->where('is_active', '=', 1)
            ->count();
        $deliveries = (new QueryBuilder($this->pdo))
            ->from('webhook_deliveries')
            ->count();
        $failed = (new QueryBuilder($this->pdo))
            ->from('webhook_deliveries')
            ->whereRaw('status IN (?, ?)', ['failed', 'error'])
            ->count();

        return [
            'subscriptions_total' => $total,
            'subscriptions_active' => $active,
            'deliveries_total' => $deliveries,
            'deliveries_failed' => $failed,
        ];
    }

    /** @return list<string> */
    public function recentDeliveryStatuses(int $webhookId, int $limit = 20): array
    {
        $limit = min(200, max(1, $limit));
        $rows = (new QueryBuilder($this->pdo))
            ->from('webhook_deliveries')
            ->select(['status'])
            ->where('webhook_id', '=', $webhookId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->get();

        return array_values(array_map(static fn(array $row): string => (string)($row['status'] ?? ''), $rows));
    }

    /** @return list<string> */
    private function decodeList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map(static fn($v): string => trim((string)$v), $value), static fn(string $v): bool => $v !== ''));
        }

        $raw = trim((string)$value);
        if ($raw === '') {
            return [];
        }

        $json = json_decode($raw, true);
        if (is_array($json)) {
            return array_values(array_filter(array_map(static fn($v): string => trim((string)$v), $json), static fn(string $v): bool => $v !== ''));
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn(string $v): bool => $v !== ''));
    }
}

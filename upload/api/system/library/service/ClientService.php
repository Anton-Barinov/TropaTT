<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Counterparty\CounterpartyRepository;
use Api\Model\User\UserManagementRepository;
use Api\System\Library\Policy\HierarchyPolicy;
use Api\System\Library\Support\Ulid;

/**
 * ClientService — прокси на CounterpartyService для обратной совместимости.
 * Работает с counterparties где counterparty_type IN ('individual','sole_proprietor','legal_entity').
 */
final class ClientService
{
    private const CLIENT_COUNTERPARTY_TYPES = ['individual', 'sole_proprietor', 'legal_entity'];

    private const CLIENT_FIELDS = [
        'title',
        'legal_name',
        'person_last_name',
        'person_first_name',
        'person_middle_name',
        'person_birth_date',
        'tax_inn',
        'tax_kpp',
        'tax_ogrn',
        'tax_ogrnip',
        'bank_account',
        'bank_name',
        'bank_bik',
        'bank_corr_account',
        'website',
        'messenger',
        'address_legal',
        'address_postal',
        'address_actual',
        'notes',
        'email',
        'phone',
        'status',
        'extra_attributes',
    ];

    public function __construct(
        private readonly CounterpartyRepository $counterparties,
        private readonly UserManagementRepository $users,
        private readonly HierarchyPolicy $hierarchy,
        private readonly ?AiSemanticIndexService $semanticIndex = null
    ) {
    }

    public function list(array $filters, array $actor): array
    {
        $scope = $this->accessScope($actor);
        if ($scope['limit_to_creator_ids'] !== null) {
            $filters['created_by_user_ids'] = $scope['limit_to_creator_ids'];
        }

        // Support legacy client_type filter from UI (maps to counterparty_type)
        $typeFilter = self::CLIENT_COUNTERPARTY_TYPES;
        $legacyClientType = $filters['client_type'] ?? null;
        if ($legacyClientType !== null && $legacyClientType !== '') {
            $mappedType = $this->clientTypeToCounterpartyType((string)$legacyClientType);
            if (in_array($mappedType, self::CLIENT_COUNTERPARTY_TYPES, true)) {
                $typeFilter = [$mappedType];
            }
        }

        $organizationId = (int)($actor['organization_id'] ?? 0);
        [$items, $total, $page, $limit] = $this->counterparties->list($filters, $typeFilter, $organizationId > 0 ? $organizationId : null);
        $items = array_map(fn(array $item): array => $this->hydrateClient($item), $items);

        return [
            'items' => $items,
            'meta' => [
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => (int)ceil($total / max(1, $limit)),
                ],
            ],
        ];
    }

    public function get(string $publicId, array $actor): ?array
    {
        $item = $this->counterparties->findByPublicId($publicId, $this->organizationId($actor));
        if (!$item || !$this->canAccess($item, $actor)) {
            return null;
        }

        if (!in_array($item['counterparty_type'] ?? '', self::CLIENT_COUNTERPARTY_TYPES, true)) {
            return null;
        }

        return $this->hydrateClient($item);
    }

    public function create(array $input, array $actor): array
    {
        $publicId = Ulid::generate('cli');
        $now = gmdate('Y-m-d H:i:s');

        $clientType = trim((string)($input['client_type'] ?? 'individual')) ?: 'individual';
        $counterpartyType = $this->clientTypeToCounterpartyType($clientType);

        $set = $this->extractClientSet($input, true);
        $set['counterparty_type'] = $counterpartyType;

        $this->counterparties->create([
            'public_id' => $publicId,
            ...$set,
            'created_by_user_id' => (int)($actor['id'] ?? 0) ?: null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $this->organizationId($actor));

        $created = $this->counterparties->findByPublicId($publicId, $this->organizationId($actor));

        return $created ? $this->hydrateClient($created) : ['public_id' => $publicId];
    }

    /** @return array<string,mixed>|string|null */
    public function update(string $publicId, array $input, array $actor): array|string|null
    {
        $item = $this->counterparties->findByPublicId($publicId, $this->organizationId($actor));
        if (!$item || !$this->canAccess($item, $actor)) {
            return null;
        }

        if (!in_array($item['counterparty_type'] ?? '', self::CLIENT_COUNTERPARTY_TYPES, true)) {
            return null;
        }

        $expectedRowVersion = null;
        if (array_key_exists('row_version', $input) && (int)$input['row_version'] > 0) {
            $expectedRowVersion = (int)$input['row_version'];
            if ($expectedRowVersion !== (int)($item['row_version'] ?? 0)) {
                return 'ROW_VERSION_CONFLICT';
            }
        }

        $set = $this->extractClientSet($input, false);

        if (array_key_exists('client_type', $input)) {
            $clientType = trim((string)$input['client_type']) ?: 'individual';
            $set['counterparty_type'] = $this->clientTypeToCounterpartyType($clientType);
        }

        $set['updated_at'] = gmdate('Y-m-d H:i:s');
        $updatedRow = $this->counterparties->updateByPublicId($publicId, $set, $this->organizationId($actor), $expectedRowVersion);
        if (!$updatedRow && $expectedRowVersion !== null) {
            return 'ROW_VERSION_CONFLICT';
        }
        $this->semanticIndex?->removeEntityDocument('client', $publicId);

        $updated = $this->counterparties->findByPublicId($publicId, $this->organizationId($actor));

        return $updated ? $this->hydrateClient($updated) : null;
    }

    public function delete(string $publicId, array $actor): bool
    {
        $item = $this->counterparties->findByPublicId($publicId, $this->organizationId($actor));
        if (!$item || !$this->canAccess($item, $actor)) {
            return false;
        }

        if (!in_array($item['counterparty_type'] ?? '', self::CLIENT_COUNTERPARTY_TYPES, true)) {
            return false;
        }

        $deleted = $this->counterparties->deleteByPublicId($publicId, $this->organizationId($actor));
        if ($deleted) {
            $this->semanticIndex?->removeEntityDocument('client', $publicId);
        }

        return $deleted;
    }

    private function clientTypeToCounterpartyType(string $clientType): string
    {
        return match ($clientType) {
            'individual' => 'individual',
            'sole_proprietor' => 'sole_proprietor',
            'legal_entity' => 'legal_entity',
            default => 'individual',
        };
    }

    /**
     * Object access follows list(): an internal actor reaching this service
     * already holds the endpoint permission, and the row was resolved through
     * organizationId() (workspace boundary).
     *
     * Client-portal accounts stay fail-closed — they never resolve an internal
     * CRM record, keeping the behaviour the route gate already enforces.
     */
    private function canAccess(array $item, array $actor): bool
    {
        if ((int)($actor['is_root'] ?? 0) === 1) {
            return true;
        }

        if ((bool)($actor['is_external'] ?? false) || (int)($actor['id'] ?? 0) <= 0) {
            return false;
        }

        return true;
    }

    /**
     * Visibility = permission: client.manage already gates the endpoint, the
     * menu and the MCP tool, and organizationId() confines rows to the
     * workspace. The legacy creator-subtree restriction (which left every
     * non-root holder of the permission with an empty list) is gone on purpose.
     *
     * Fail-closed leftovers: no usable id and client-portal accounts match
     * nothing (defence in depth behind the external_ok route gate).
     *
     * @return array{limit_to_creator_ids:int[]|null}
     */
    private function accessScope(array $actor): array
    {
        if ((int)($actor['is_root'] ?? 0) === 1) {
            return ['limit_to_creator_ids' => null];
        }

        if ((bool)($actor['is_external'] ?? false) || (int)($actor['id'] ?? 0) <= 0) {
            return ['limit_to_creator_ids' => [-1]];
        }

        return ['limit_to_creator_ids' => null];
    }

    private function organizationId(array $actor): ?int
    {
        $id = (int)($actor['organization_id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    private function extractClientSet(array $input, bool $forCreate): array
    {
        $set = [];

        foreach (self::CLIENT_FIELDS as $field) {
            // extra_attributes is a JSON object and is encoded separately below;
            // never coerce it through scalar normalization ("Array to string conversion").
            if ($field === 'extra_attributes') {
                continue;
            }
            if (!$forCreate && !array_key_exists($field, $input)) {
                continue;
            }

            $value = $input[$field] ?? null;
            if ($value === null || $value === '') {
                $set[$field] = null;
                continue;
            }

            $set[$field] = trim((string)$value);
        }

        if ($forCreate && ($set['status'] ?? null) === null) {
            // extractClientSet always stores the key (null when absent); the
            // NOT NULL column needs the default applied on an explicit NULL.
            $set['status'] = 'active';
        }

        if (($forCreate || array_key_exists('person_birth_date', $input)) && !empty($set['person_birth_date'])) {
            $timestamp = strtotime((string)$set['person_birth_date']);
            $set['person_birth_date'] = $timestamp !== false ? gmdate('Y-m-d', $timestamp) : $set['person_birth_date'];
        }

        if ($forCreate || array_key_exists('extra_attributes', $input)) {
            $set['extra_attributes'] = $this->encodeExtraAttributes($input['extra_attributes'] ?? null);
        }

        return $set;
    }

    private function encodeExtraAttributes(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_array($value)) {
            return null;
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            return null;
        }

        return $encoded;
    }

    private function hydrateClient(array $item): array
    {
        $raw = $item['extra_attributes'] ?? null;
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $item['extra_attributes'] = is_array($decoded) ? $decoded : null;
        } else {
            $item['extra_attributes'] = null;
        }

        $item['client_type'] = $item['counterparty_type'] ?? 'individual';

        return $item;
    }
}

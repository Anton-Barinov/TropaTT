<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Api\Model\Approval\ApprovalRepository;
use Api\Model\Common\UserRepository;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Support\Ulid;

final class ApprovalService
{
    /**
     * Per entity_type ownership/access checkers for the entity an approval
     * request is raised about, mirroring
     * CustomFieldService::$entityAccessors: each entry is
     * callable(string $entityPublicId, array $actor): ?array, identical in
     * shape to that entity's own ...Service::get() (returns null when the
     * actor's organization/access does not include that entity). An
     * unregistered/unknown entity_type is rejected too (fail-closed), not
     * silently allowed through.
     *
     * @var array<string, callable(string, array): ?array>
     */
    private readonly array $entityAccessors;

    /**
     * @param array<string, callable(string, array): ?array> $entityAccessors
     */
    public function __construct(
        private readonly ApprovalRepository $approvals,
        private readonly UserRepository $users,
        private readonly JsonLogger $logger,
        private readonly ?NotificationService $notifications = null,
        array $entityAccessors = []
    ) {
        $this->entityAccessors = $entityAccessors;
    }

    public function list(array $filters, array $actor): array
    {
        if (!((bool)($actor['is_root'] ?? false) && (int)($actor['organization_id'] ?? 0) <= 0)) {
            $filters['involved_user_public_id'] = (string)($actor['public_id'] ?? '');
        }
        $filters['organization_id'] = (int)($actor['organization_id'] ?? 0);

        [$items, $total, $page, $limit] = $this->approvals->listRequests($filters);

        return [
            'items' => array_map(fn(array $item): array => $this->normalizeListItem($item, $actor), $items),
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

    public function create(array $input, array $actor): array
    {
        $entityType = trim((string)($input['entity_type'] ?? ''));
        $entityPublicId = trim((string)($input['entity_public_id'] ?? ''));
        if (!$this->actorCanAccessEntity($entityType, $entityPublicId, $actor)) {
            // Fail-closed: the entity being approved must actually resolve
            // (and belong to the actor's organization) before a request can
            // be raised about it — otherwise org A could raise an approval
            // request against an org B entity it has no business knowing
            // about (TROPATTCRM-557).
            return ['ok' => false, 'code' => 'ENTITY_NOT_FOUND'];
        }

        $reviewerPublicIds = $this->normalizeReviewerPublicIds($input);
        if ($reviewerPublicIds === []) {
            return ['ok' => false, 'code' => 'APPROVAL_REVIEWERS_REQUIRED'];
        }

        $organizationId = $this->organizationId($actor);
        $reviewers = [];
        foreach ($reviewerPublicIds as $reviewerPublicId) {
            // Org-scoped lookup: a reviewer public_id that does not belong to
            // the actor's own organization must not resolve, otherwise a
            // user from org B could be silently wired into an org A approval
            // step (the underlying cross-org IDOR this test suite is named
            // for — TROPATTCRM-557). Reported as the existing
            // REVIEWER_NOT_FOUND code, matching how an unknown public_id was
            // already reported before this fix.
            $reviewer = $this->users->findByPublicIdInOrganization($reviewerPublicId, $organizationId);
            if (!$reviewer) {
                return ['ok' => false, 'code' => 'REVIEWER_NOT_FOUND'];
            }
            if ((int)($reviewer['is_active'] ?? 0) !== 1) {
                return ['ok' => false, 'code' => 'REVIEWER_INACTIVE'];
            }
            $reviewers[] = $reviewer;
        }

        $now = gmdate('Y-m-d H:i:s');
        $requestPublicId = Ulid::generate('apr');
        $requestComment = trim((string)($input['comment'] ?? ''));
        $requestTitle = trim((string)($input['title'] ?? ''));
        $requestId = $this->approvals->createRequest([
            'public_id' => $requestPublicId,
            'entity_type' => $entityType,
            'entity_public_id' => $entityPublicId,
            'title' => $requestTitle,
            'requester_user_id' => (int)$actor['id'],
            'status' => 'pending',
            'comment' => $requestComment,
            'created_at' => $now,
            'updated_at' => $now,
            'organization_id' => $organizationId,
        ]);

        $comment = $requestComment;
        foreach ($reviewers as $reviewer) {
            $this->approvals->createStep([
                'public_id' => Ulid::generate('aps'),
                'request_id' => $requestId,
                'reviewer_user_id' => (int)$reviewer['id'],
                'status' => 'pending',
                'comment' => $comment,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->logger->audit([
            'action' => 'approval_request_create',
            'actor_public_id' => $actor['public_id'] ?? null,
            'entity_type' => 'approval_request',
            'entity_public_id' => $requestPublicId,
            'target_entity_type' => $entityType,
            'target_entity_public_id' => $entityPublicId,
        ]);

        $createdApproval = $this->get($requestPublicId, $actor)['approval'] ?? ['public_id' => $requestPublicId];
        if ($this->notifications !== null) {
            $this->notifications->notifyApprovalRequested(
                is_array($createdApproval) ? $createdApproval : ['public_id' => $requestPublicId],
                array_values(array_unique(array_filter(array_map(static fn(array $row): int => (int)($row['id'] ?? 0), $reviewers), static fn(int $id): bool => $id > 0))),
                $actor
            );
        }

        return [
            'ok' => true,
            'approval' => $createdApproval,
        ];
    }

    public function get(string $publicId, array $actor): array
    {
        $request = $this->approvals->findRequestByPublicId($publicId, $this->organizationId($actor));
        if (!$request) {
            return ['ok' => false, 'code' => 'APPROVAL_NOT_FOUND'];
        }

        if (!$this->canAccess($request, $actor)) {
            return ['ok' => false, 'code' => 'FORBIDDEN'];
        }

        $steps = $this->approvals->stepsByRequestId((int)$request['id']);
        $stats = $this->approvals->stepStatsByRequestId((int)$request['id']);
        $approval = $this->normalizeRequest($request, $steps, $stats, $actor);
        if ((string)($request['entity_type'] ?? '') === 'mcp_action') {
            $actionRow = $this->approvals->findActionRequestByPublicId($publicId, $this->organizationId($actor));
            if ($actionRow !== null) {
                $approval = array_merge($approval, $this->actionApprovalFields($actionRow));
            }
        }

        return [
            'ok' => true,
            'approval' => $approval,
        ];
    }

    public function approve(string $publicId, array $input, array $actor): array
    {
        return $this->review($publicId, 'approved', $input, $actor);
    }

    public function reject(string $publicId, array $input, array $actor): array
    {
        return $this->review($publicId, 'rejected', $input, $actor);
    }

    private function review(string $publicId, string $decision, array $input, array $actor): array
    {
        $request = $this->approvals->findRequestByPublicId($publicId, $this->organizationId($actor));
        if (!$request) {
            return ['ok' => false, 'code' => 'APPROVAL_NOT_FOUND'];
        }

        if ((string)($request['status'] ?? '') !== 'pending') {
            return ['ok' => false, 'code' => 'APPROVAL_FINALIZED'];
        }

        $step = $this->approvals->findStepByRequestIdAndReviewerId((int)$request['id'], (int)$actor['id']);
        if (!$step) {
            return ['ok' => false, 'code' => 'APPROVAL_REVIEWER_FORBIDDEN'];
        }
        if ((string)($step['status'] ?? '') !== 'pending') {
            return ['ok' => false, 'code' => 'APPROVAL_STEP_ALREADY_PROCESSED'];
        }

        $comment = trim((string)($input['comment'] ?? ''));
        $now = gmdate('Y-m-d H:i:s');
        $this->approvals->updateStepById((int)$step['id'], [
            'status' => $decision,
            'comment' => $comment,
            'updated_at' => $now,
        ]);

        $stats = $this->approvals->stepStatsByRequestId((int)$request['id']);
        $requestStatus = 'pending';
        if ($decision === 'rejected' || $stats['rejected_steps'] > 0) {
            $requestStatus = 'rejected';
        } elseif ($stats['total'] > 0 && $stats['approved_steps'] >= $stats['total']) {
            $requestStatus = 'approved';
        }

        $this->approvals->updateRequestById((int)$request['id'], [
            'status' => $requestStatus,
            'updated_at' => $now,
        ]);

        $this->logger->audit([
            'action' => $decision === 'approved' ? 'approval_request_approve' : 'approval_request_reject',
            'actor_public_id' => $actor['public_id'] ?? null,
            'entity_type' => 'approval_request',
            'entity_public_id' => $publicId,
            'decision' => $decision,
        ]);

        $result = $this->get($publicId, $actor);
        if (($result['ok'] ?? false) === true && $this->notifications !== null) {
            $approval = is_array($result['approval'] ?? null) ? $result['approval'] : ['public_id' => $publicId];
            $targetUserIds = $this->approvalTargetUserIds((int)$request['requester_user_id'], (int)$request['id'], (int)($actor['id'] ?? 0));
            if ($targetUserIds !== []) {
                $this->notifications->notifyApprovalStepDecided($approval, $targetUserIds, $decision, $actor);
            }
            if ($requestStatus === 'approved' || $requestStatus === 'rejected') {
                $this->notifications->notifyApprovalFinalized($approval, $targetUserIds, $requestStatus, $actor);
            }
        }

        return $result;
    }

    /**
     * Raise a human approval request for a destructive MCP tool call. The
     * approval lives in the existing approval_requests/approval_steps tables
     * (entity_type = mcp_action) and is bound to actor, workspace, tool and
     * the canonical arguments hash, expiring after $ttlSeconds.
     *
     * @param array<string,mixed> $input reviewer_public_ids, title, comment
     * @param array<string,mixed> $actor
     * @return array{ok:bool,code?:string,approval?:array<string,mixed>}
     */
    public function requestActionApproval(
        string $tool,
        string $argumentsHash,
        array $input,
        int $ttlSeconds,
        array $actor,
        ?array $preview = null,
        ?string $credentialHash = null
    ): array {
        $tool = trim($tool);
        $argumentsHash = trim($argumentsHash);
        if ($tool === '' || $argumentsHash === '') {
            return ['ok' => false, 'code' => 'ACTION_APPROVAL_INVALID'];
        }

        $reviewerPublicIds = $this->normalizeReviewerPublicIds($input);
        if ($reviewerPublicIds === []) {
            return ['ok' => false, 'code' => 'APPROVAL_REVIEWERS_REQUIRED'];
        }

        $actorPublicId = trim((string)($actor['public_id'] ?? ''));
        $organizationId = $this->organizationId($actor);
        $reviewers = [];
        foreach ($reviewerPublicIds as $reviewerPublicId) {
            // The requester cannot approve their own destructive action.
            if ($actorPublicId !== '' && $reviewerPublicId === $actorPublicId) {
                return ['ok' => false, 'code' => 'APPROVAL_SELF_REVIEW_FORBIDDEN'];
            }
            $reviewer = $this->users->findByPublicIdInOrganization($reviewerPublicId, $organizationId);
            if (!$reviewer) {
                return ['ok' => false, 'code' => 'REVIEWER_NOT_FOUND'];
            }
            if ((int)($reviewer['is_active'] ?? 0) !== 1) {
                return ['ok' => false, 'code' => 'REVIEWER_INACTIVE'];
            }
            $reviewers[] = $reviewer;
        }

        $now = gmdate('Y-m-d H:i:s');
        $ttlSeconds = max(60, min(86400, $ttlSeconds));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttlSeconds);
        $requestPublicId = Ulid::generate('apr');
        $title = trim((string)($input['title'] ?? ''));
        if ($title === '') {
            $title = 'MCP action: ' . $tool;
        }
        $title = mb_substr($title, 0, 255);
        $comment = mb_substr(trim((string)($input['comment'] ?? '')), 0, 1000);
        $previewJson = null;
        if ($preview !== null && $preview !== []) {
            try {
                $previewJson = json_encode($preview, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return ['ok' => false, 'code' => 'ACTION_APPROVAL_PREVIEW_INVALID'];
            }
            if (strlen($previewJson) > 60000) {
                return ['ok' => false, 'code' => 'ACTION_APPROVAL_PREVIEW_TOO_LARGE'];
            }
        }
        $credentialHash = $credentialHash !== null ? trim($credentialHash) : '';
        if ($credentialHash !== '' && !preg_match('/\A[a-f0-9]{64}\z/', $credentialHash)) {
            $credentialHash = hash('sha256', $credentialHash);
        }

        $requestId = $this->approvals->createRequest([
            'public_id' => $requestPublicId,
            'entity_type' => 'mcp_action',
            'entity_public_id' => mb_substr($tool, 0, 64),
            'title' => $title,
            'requester_user_id' => (int)($actor['id'] ?? 0),
            'status' => 'pending',
            'comment' => $comment,
            'created_at' => $now,
            'updated_at' => $now,
            'organization_id' => $organizationId,
            'action_tool' => $tool,
            'action_hash' => $argumentsHash,
            'action_preview_json' => $previewJson,
            'action_credential_hash' => $credentialHash !== '' ? $credentialHash : null,
            'expires_at' => $expiresAt,
            'used_at' => null,
        ]);

        foreach ($reviewers as $reviewer) {
            $this->approvals->createStep([
                'public_id' => Ulid::generate('aps'),
                'request_id' => $requestId,
                'reviewer_user_id' => (int)$reviewer['id'],
                'status' => 'pending',
                'comment' => $comment,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->logger->audit([
            'action' => 'mcp_action_approval_request',
            'actor_public_id' => $actor['public_id'] ?? null,
            'entity_type' => 'approval_request',
            'entity_public_id' => $requestPublicId,
            'action_tool' => $tool,
            'arguments_sha256' => $argumentsHash,
            'expires_at' => $expiresAt,
        ]);

        $created = $this->getActionApproval($requestPublicId, $actor)['approval'] ?? ['public_id' => $requestPublicId];
        if ($this->notifications !== null) {
            $this->notifications->notifyApprovalRequested(
                is_array($created) ? $created : ['public_id' => $requestPublicId],
                array_values(array_unique(array_filter(array_map(static fn(array $row): int => (int)($row['id'] ?? 0), $reviewers), static fn(int $id): bool => $id > 0))),
                $actor
            );
        }

        return ['ok' => true, 'approval' => $created];
    }

    /**
     * Validate that an action approval matches the caller, workspace, tool,
     * canonical arguments hash and TTL. Does not consume it.
     *
     * @param array<string,mixed> $actor
     * @return array{ok:bool,code?:string,request_id?:int,public_id?:string,expires_at?:string,approval_status?:string}
     */
    public function validateActionApproval(
        string $publicId,
        string $tool,
        string $argumentsHash,
        array $actor,
        ?string $credentialHash = null
    ): array {
        $publicId = trim($publicId);
        if ($publicId === '') {
            return ['ok' => false, 'code' => 'APPROVAL_REQUIRED'];
        }
        $row = $this->approvals->findActionRequestByPublicId($publicId, $this->organizationId($actor));
        if (!$row) {
            return ['ok' => false, 'code' => 'APPROVAL_NOT_FOUND'];
        }
        if ((int)($row['requester_user_id'] ?? 0) !== (int)($actor['id'] ?? 0)) {
            return ['ok' => false, 'code' => 'APPROVAL_ACTOR_MISMATCH'];
        }
        if ((string)($row['action_tool'] ?? '') !== $tool) {
            return ['ok' => false, 'code' => 'APPROVAL_ACTION_MISMATCH'];
        }
        if (!hash_equals((string)($row['action_hash'] ?? ''), $argumentsHash)) {
            return ['ok' => false, 'code' => 'APPROVAL_ARGUMENTS_MISMATCH'];
        }
        $storedCredential = trim((string)($row['action_credential_hash'] ?? ''));
        if ($storedCredential !== '') {
            $provided = $credentialHash !== null ? trim($credentialHash) : '';
            if ($provided === '' || !hash_equals($storedCredential, $provided)) {
                return ['ok' => false, 'code' => 'APPROVAL_CREDENTIAL_MISMATCH'];
            }
        }
        $approvalStatus = (string)($row['status'] ?? '');
        if ($approvalStatus !== 'approved') {
            return [
                'ok' => false,
                'code' => 'APPROVAL_NOT_APPROVED',
                'approval_status' => $approvalStatus,
            ];
        }
        if (trim((string)($row['used_at'] ?? '')) !== '') {
            return ['ok' => false, 'code' => 'APPROVAL_ALREADY_USED'];
        }
        $expiresAt = trim((string)($row['expires_at'] ?? ''));
        $expiresTs = $expiresAt !== '' ? strtotime($expiresAt . ' UTC') : false;
        if ($expiresTs === false || $expiresTs < time()) {
            return ['ok' => false, 'code' => 'APPROVAL_EXPIRED'];
        }
        $stats = $this->approvals->stepStatsByRequestId((int)$row['id']);
        if ((int)($stats['total'] ?? 0) <= 0 || (int)($stats['approved_steps'] ?? 0) < (int)$stats['total']) {
            return ['ok' => false, 'code' => 'APPROVAL_NOT_APPROVED', 'approval_status' => $approvalStatus];
        }
        $actorPublicId = trim((string)($actor['public_id'] ?? ''));
        $steps = $this->approvals->stepsByRequestId((int)$row['id']);
        $otherApprover = false;
        foreach ($steps as $step) {
            $reviewerPublicId = trim((string)($step['reviewer_public_id'] ?? ''));
            if ($reviewerPublicId !== '' && $reviewerPublicId !== $actorPublicId && (string)($step['status'] ?? '') === 'approved') {
                $otherApprover = true;
                break;
            }
        }
        if (!$otherApprover) {
            return ['ok' => false, 'code' => 'APPROVAL_SELF_REVIEW_FORBIDDEN'];
        }

        return [
            'ok' => true,
            'request_id' => (int)$row['id'],
            'public_id' => $publicId,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Consume an approved action confirmation atomically (single use).
     *
     * @param array<string,mixed> $actor
     * @return array{ok:bool,code?:string,public_id?:string}
     */
    public function consumeActionApproval(
        string $publicId,
        string $tool,
        string $argumentsHash,
        array $actor,
        ?string $credentialHash = null
    ): array {
        $check = $this->validateActionApproval($publicId, $tool, $argumentsHash, $actor, $credentialHash);
        if (!(bool)($check['ok'] ?? false)) {
            return $check;
        }
        $now = gmdate('Y-m-d H:i:s');
        if (!$this->approvals->markActionApprovalUsed((int)$check['request_id'], $now)) {
            return ['ok' => false, 'code' => 'APPROVAL_ALREADY_USED'];
        }
        $this->logger->audit([
            'action' => 'mcp_action_approval_consumed',
            'actor_public_id' => $actor['public_id'] ?? null,
            'entity_type' => 'approval_request',
            'entity_public_id' => $publicId,
            'action_tool' => $tool,
            'arguments_sha256' => $argumentsHash,
        ]);
        return ['ok' => true, 'public_id' => $publicId];
    }

    /**
     * Status view for the requester or a reviewer of an action approval.
     *
     * @param array<string,mixed> $actor
     * @return array{ok:bool,code?:string,approval?:array<string,mixed>}
     */
    public function getActionApproval(string $publicId, array $actor): array
    {
        $row = $this->approvals->findActionRequestByPublicId($publicId, $this->organizationId($actor));
        if (!$row) {
            return ['ok' => false, 'code' => 'APPROVAL_NOT_FOUND'];
        }
        $isRequester = (int)($row['requester_user_id'] ?? 0) === (int)($actor['id'] ?? 0);
        $isReviewer = $this->approvals->findStepByRequestIdAndReviewerId((int)$row['id'], (int)($actor['id'] ?? 0)) !== null;
        if (!$isRequester && !$isReviewer) {
            return ['ok' => false, 'code' => 'FORBIDDEN'];
        }
        $expiresAt = (string)($row['expires_at'] ?? '');
        $expiresTs = $expiresAt !== '' ? strtotime($expiresAt . ' UTC') : false;
        return [
            'ok' => true,
            'approval' => [
                'public_id' => (string)($row['public_id'] ?? ''),
                'entity_type' => (string)($row['entity_type'] ?? 'mcp_action'),
                'entity_public_id' => (string)($row['entity_public_id'] ?? ''),
                'title' => (string)($row['title'] ?? ''),
                'comment' => (string)($row['comment'] ?? ''),
                'status' => (string)($row['status'] ?? ''),
                'requester' => [
                    'public_id' => (string)($row['requester_public_id'] ?? ''),
                    'login' => (string)($row['requester_login'] ?? ''),
                    'full_name' => (string)($row['requester_full_name'] ?? ''),
                ],
                'viewer_can_review' => $isReviewer
                    && (string)($row['status'] ?? '') === 'pending'
                    && ($expiresTs === false || $expiresTs >= time()),
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_at' => (string)($row['updated_at'] ?? ''),
            ] + $this->actionApprovalFields($row),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function actionApprovalFields(array $row): array
    {
        $preview = null;
        if (!empty($row['action_preview_json']) && is_string($row['action_preview_json'])) {
            $decoded = json_decode($row['action_preview_json'], true);
            if (is_array($decoded)) {
                $preview = $decoded;
            }
        }
        $expiresAt = trim((string)($row['expires_at'] ?? ''));
        $expiresTs = $expiresAt !== '' ? strtotime($expiresAt . ' UTC') : false;
        $usedAt = $row['used_at'] ?? null;
        return [
            'action_tool' => (string)($row['action_tool'] ?? ''),
            'action_preview' => $preview,
            'action_arguments_sha256' => (string)($row['action_hash'] ?? ''),
            'expires_at' => $expiresAt !== '' ? $expiresAt : null,
            'expires_in_seconds' => $expiresTs !== false ? max(0, $expiresTs - time()) : 0,
            'used_at' => $usedAt !== null && $usedAt !== '' ? (string)$usedAt : null,
        ];
    }

    /** @return int[] */
    private function approvalTargetUserIds(int $requesterUserId, int $requestId, int $actorUserId): array
    {
        $userIds = [];
        if ($requesterUserId > 0) {
            $userIds[] = $requesterUserId;
        }

        $steps = $this->approvals->stepsByRequestId($requestId);
        foreach ($steps as $step) {
            $reviewerPublicId = trim((string)($step['reviewer_public_id'] ?? ''));
            if ($reviewerPublicId === '') {
                continue;
            }
            $reviewer = $this->users->findByPublicId($reviewerPublicId);
            if ($reviewer) {
                $userIds[] = (int)($reviewer['id'] ?? 0);
            }
        }

        $normalized = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
        if ($actorUserId > 0) {
            $normalized = array_values(array_filter($normalized, static fn(int $id): bool => $id !== $actorUserId));
        }

        return $normalized;
    }

    /**
     * Mirrors CounterpartyService::organizationId()/WorkflowService::organizationId():
     * null means "no single-organization restriction" (root actor operating
     * globally), never "organization 0".
     */
    private function organizationId(array $actor): ?int
    {
        $id = (int)($actor['organization_id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    private function actorCanAccessEntity(string $entityType, string $entityPublicId, array $actor): bool
    {
        if ($entityType === '' || $entityPublicId === '') {
            return false;
        }

        $accessor = $this->entityAccessors[$entityType] ?? null;
        if ($accessor === null) {
            return false;
        }

        return $accessor($entityPublicId, $actor) !== null;
    }

    private function canAccess(array $request, array $actor): bool
    {
        if (((bool)($actor['is_root'] ?? false) && (int)($actor['organization_id'] ?? 0) <= 0)) {
            return true;
        }

        if ((string)($request['requester_public_id'] ?? '') === (string)($actor['public_id'] ?? '')) {
            return true;
        }

        $step = $this->approvals->findStepByRequestIdAndReviewerId((int)$request['id'], (int)($actor['id'] ?? 0));
        return $step !== null;
    }

    private function normalizeReviewerPublicIds(array $input): array
    {
        $value = $input['reviewer_public_ids'] ?? $input['reviewer_public_id'] ?? [];
        if (is_string($value) && trim($value) !== '') {
            $value = [trim($value)];
        }
        if (!is_array($value)) {
            return [];
        }

        $items = [];
        foreach ($value as $item) {
            $item = trim((string)$item);
            if ($item === '') {
                continue;
            }
            $items[] = $item;
        }

        return array_values(array_unique($items));
    }

    /** @param array<string,mixed> $request */
    private function viewerStep(array $request, array $actor): ?array
    {
        $requestId = (int)($request['id'] ?? 0);
        $actorId = (int)($actor['id'] ?? 0);
        if ($requestId <= 0 || $actorId <= 0) {
            return null;
        }

        return $this->approvals->findStepByRequestIdAndReviewerId($requestId, $actorId);
    }

    /** @param array<string,mixed> $request */
    private function viewerMeta(array $request, array $actor): array
    {
        $step = $this->viewerStep($request, $actor);
        $status = $step ? (string)($step['status'] ?? '') : '';
        $requestStatus = (string)($request['status'] ?? '');

        return [
            'viewer_is_requester' => (string)($request['requester_public_id'] ?? '') === (string)($actor['public_id'] ?? ''),
            'viewer_is_reviewer' => $step !== null,
            'viewer_review_status' => $status,
            'viewer_can_review' => $step !== null && $requestStatus === 'pending' && $status === 'pending',
        ];
    }

    /** @param array<string,mixed> $request */
    private function normalizeListItem(array $request, array $actor): array
    {
        return [
            'public_id' => (string)($request['public_id'] ?? ''),
            'title' => (string)($request['title'] ?? ''),
            'comment' => (string)($request['comment'] ?? ''),
            'entity_type' => (string)($request['entity_type'] ?? ''),
            'entity_public_id' => (string)($request['entity_public_id'] ?? ''),
            'status' => (string)($request['status'] ?? ''),
            'requester' => [
                'public_id' => (string)($request['requester_public_id'] ?? ''),
                'login' => (string)($request['requester_login'] ?? ''),
                'full_name' => (string)($request['requester_full_name'] ?? ''),
            ],
            'reviewers_total' => (int)($request['reviewers_total'] ?? 0),
            'pending_steps' => (int)($request['pending_steps'] ?? 0),
            'approved_steps' => (int)($request['approved_steps'] ?? 0),
            'rejected_steps' => (int)($request['rejected_steps'] ?? 0),
            'created_at' => (string)($request['created_at'] ?? ''),
            'updated_at' => (string)($request['updated_at'] ?? ''),
        ] + $this->viewerMeta($request, $actor);
    }

    /** @param array<string,mixed> $request */
    private function normalizeRequest(array $request, array $steps, array $stats, array $actor): array
    {
        return [
            'public_id' => (string)($request['public_id'] ?? ''),
            'title' => (string)($request['title'] ?? ''),
            'comment' => (string)($request['comment'] ?? ''),
            'entity_type' => (string)($request['entity_type'] ?? ''),
            'entity_public_id' => (string)($request['entity_public_id'] ?? ''),
            'status' => (string)($request['status'] ?? ''),
            'requester' => [
                'public_id' => (string)($request['requester_public_id'] ?? ''),
                'login' => (string)($request['requester_login'] ?? ''),
                'full_name' => (string)($request['requester_full_name'] ?? ''),
            ],
            'stats' => $stats,
            'steps' => array_map(static function (array $step): array {
                return [
                    'public_id' => (string)($step['public_id'] ?? ''),
                    'status' => (string)($step['status'] ?? ''),
                    'comment' => (string)($step['comment'] ?? ''),
                    'reviewer' => [
                        'public_id' => (string)($step['reviewer_public_id'] ?? ''),
                        'login' => (string)($step['reviewer_login'] ?? ''),
                        'full_name' => (string)($step['reviewer_full_name'] ?? ''),
                    ],
                    'created_at' => (string)($step['created_at'] ?? ''),
                    'updated_at' => (string)($step['updated_at'] ?? ''),
                ];
            }, $steps),
            'created_at' => (string)($request['created_at'] ?? ''),
            'updated_at' => (string)($request['updated_at'] ?? ''),
        ] + $this->viewerMeta($request, $actor);
    }
}

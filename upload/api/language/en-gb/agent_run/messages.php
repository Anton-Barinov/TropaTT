<?php
declare(strict_types=1);

return [
    'created' => 'Durable agent run queued',
    'list' => 'Agent runs loaded',
    'detail' => 'Agent run loaded',
    'cancelled' => 'Agent run cancelled',
    'retried' => 'Agent run queued for retry',
    'validation_error' => 'Validation error.',
    'version_required' => 'The current record version (row_version) is required.',
    'version_conflict' => 'The run was changed by another request. Reload and try again.',
    'not_found' => 'Agent run not found.',
    'access_denied' => 'Access denied.',
    'finalized' => 'The run is already finalized.',
    'not_retryable' => 'Only failed or cancelled runs can be retried.',
    'operation_failed' => 'Agent run operation failed.',
    'ticked' => 'Agent run tick processed.',
];

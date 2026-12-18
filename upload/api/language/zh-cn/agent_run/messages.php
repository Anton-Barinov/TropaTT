<?php
declare(strict_types=1);

return [
    'created' => '持久化代理运行已加入队列',
    'list' => '已加载代理运行',
    'detail' => '已加载代理运行',
    'cancelled' => '代理运行已取消',
    'retried' => '代理运行已重新排队',
    'validation_error' => '验证错误。',
    'version_required' => '需要当前记录版本 (row_version)。',
    'version_conflict' => '该运行已被其他请求修改，请重新加载后重试。',
    'not_found' => '未找到代理运行。',
    'access_denied' => '访问被拒绝。',
    'finalized' => '该运行已结束。',
    'not_retryable' => '只能重试失败或已取消的运行。',
    'operation_failed' => '代理运行操作失败。',
    'ticked' => '代理运行步进已处理。',
];

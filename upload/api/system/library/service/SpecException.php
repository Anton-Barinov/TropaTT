<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

final class SpecException extends \RuntimeException
{
    /** @param array<string,mixed> $errors */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $errors = [],
        public readonly ?int $currentRowVersion = null
    ) {
        parent::__construct($message);
    }
}

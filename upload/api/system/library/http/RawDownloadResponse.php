<?php
declare(strict_types=1);

namespace Api\System\Library\Http;

/**
 * Raw file/text download response (CSV, JSON, NDJSON) with explicit headers.
 * Used for observability telemetry exports that must stream a concrete
 * attachment instead of the JSON API envelope.
 */
final class RawDownloadResponse
{
    /** @param array<string,string> $headers */
    public function __construct(
        private readonly string $content,
        private readonly int $status = 200,
        private readonly array $headers = []
    ) {
    }

    public function status(): int
    {
        return $this->status;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            if (!isset($this->headers['Content-Type'])) {
                header('Content-Type: application/octet-stream');
            }
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
            header('X-Content-Type-Options: nosniff');
        }
        echo $this->content;
    }
}

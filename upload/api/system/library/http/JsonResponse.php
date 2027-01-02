<?php
declare(strict_types=1);

namespace Api\System\Library\Http;

use Api\System\Library\Support\Documentation;

final class JsonResponse
{
    /** @param array<string,mixed>|null $data */
    /** @param array<string,mixed>|array<int,mixed> $errors */
    /** @param array<string,mixed> $meta */
    /** @param array<string,string> $extraHeaders */
    public function __construct(
        private readonly int $status,
        private readonly bool $success,
        private readonly string $code,
        private readonly string $message,
        private readonly array|null $data,
        private readonly array $errors,
        private readonly array $meta,
        private readonly array $extraHeaders = [],
        private readonly bool $emptyBody = false
    ) {
    }

    /** @param array<string,string> $headers */
    public static function notModified(array $headers = []): self
    {
        return new self(
            status: 304,
            success: true,
            code: 'NOT_MODIFIED',
            message: '',
            data: null,
            errors: [],
            meta: [],
            extraHeaders: $headers,
            emptyBody: true
        );
    }

    public function withHeader(string $name, string $value): self
    {
        $cleanName = trim($name);
        $cleanValue = str_replace(["\r", "\n"], '', $value);
        if ($cleanName === '') {
            return $this;
        }
        $headers = $this->extraHeaders;
        $headers[$cleanName] = $cleanValue;
        return new self(
            status: $this->status,
            success: $this->success,
            code: $this->code,
            message: $this->message,
            data: $this->data,
            errors: $this->errors,
            meta: $this->meta,
            extraHeaders: $headers,
            emptyBody: $this->emptyBody
        );
    }

    public static function success(
        string $code,
        string $message,
        array $data = [],
        int $status = 200,
        string $requestId = '',
        string $correlationId = '',
        array $meta = []
    ): self {
        return new self(
            status: $status,
            success: true,
            code: $code,
            message: $message,
            data: $data,
            errors: [],
            meta: array_merge([
                'request_id' => $requestId,
                'timestamp' => gmdate('c'),
                'version' => 'v1',
                'correlation_id' => $correlationId ?: $requestId,
            ], $meta)
        );
    }

    public static function error(
        string $code,
        string $message,
        int $status = 400,
        array $errors = [],
        string $requestId = '',
        string $correlationId = '',
        array $meta = []
    ): self {
        return new self(
            status: $status,
            success: false,
            code: $code,
            message: $message,
            data: null,
            errors: self::sanitizeErrors($errors),
            meta: array_merge([
                'request_id' => $requestId,
                'timestamp' => gmdate('c'),
                'version' => 'v1',
                'correlation_id' => $correlationId ?: $requestId,
            ], $meta)
        );
    }

    /** @param array<string,mixed>|array<int,mixed> $errors */
    private static function sanitizeErrors(array $errors): array
    {
        if (array_is_list($errors)) {
            $items = [];
            foreach ($errors as $item) {
                if (is_array($item)) {
                    $items[] = self::sanitizeErrors($item);
                    continue;
                }

                $items[] = is_string($item) ? self::maskString($item) : $item;
            }

            return $items;
        }

        $result = [];
        foreach ($errors as $key => $value) {
            if (is_array($value)) {
                $result[$key] = self::sanitizeErrors($value);
                continue;
            }

            $result[$key] = is_string($value) ? self::maskString($value) : $value;
        }

        return $result;
    }

    private static function maskString(string $value): string
    {
        $masked = $value;
        $patterns = [
            '/(bearer\s+)[A-Za-z0-9\.\-_]+/i' => '$1***',
            '/((?:password|token|secret|api[_-]?key|authorization)\s*[=:]\s*)[^,\s;"]+/i' => '$1***',
            '/("(?:password|token|secret|api[_-]?key|authorization)"\s*:\s*")[^"]*(")/i' => '$1***$2',
        ];

        foreach ($patterns as $pattern => $replacement) {
            $next = preg_replace($pattern, $replacement, $masked);
            if (is_string($next)) {
                $masked = $next;
            }
        }

        return $masked;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function payload(): array
    {
        return [
            'success' => $this->success,
            'code' => $this->code,
            'message' => $this->message,
            'data' => $this->data,
            'errors' => $this->errors,
            'meta' => $this->meta,
        ];
    }

    public function send(): void
    {
        if (headers_sent($file, $line)) {
            error_log('JsonResponse::send skipped — headers already sent in ' . $file . ':' . $line);
            if (!$this->emptyBody) {
                echo json_encode($this->payload(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            return;
        }

        http_response_code($this->status);
        foreach ($this->extraHeaders as $headerName => $headerValue) {
            header($headerName . ': ' . $headerValue);
        }
        if ($this->emptyBody) {
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        // API responses may contain session-, user- or update-state data. Never
        // allow a browser, proxy or service worker to replay an old snapshot;
        // callers that need application-level caching use their explicit cache
        // layer rather than HTTP freshness headers.
        if (!isset($this->extraHeaders['Cache-Control'])) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        // RFC 8288 discovery: any HTTP client can find the authoritative REST
        // and MCP documentation from any response, without a prior out-of-band
        // URL. Pure, cheap lookup — never allowed to break a response.
        try {
            $links = [
                '<' . Documentation::rawUrl('api') . '>; rel="service-desc"; type="text/markdown"',
                '<' . Documentation::rawUrl('mcp') . '>; rel="describedby"; type="text/markdown"',
            ];
            header('Link: ' . implode(', ', $links));
        } catch (\Throwable) {
            // Advisory only: a missing Link header must not fail the request.
        }

        $encoded = (string)json_encode($this->payload(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $acceptEncoding = strtolower((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''));
        $zlibActive = in_array(strtolower((string)ini_get('zlib.output_compression')), ['1', 'on', 'true'], true);
        if (strlen($encoded) >= 4096
            && !$zlibActive
            && !isset($this->extraHeaders['Content-Encoding'])
            && $this->acceptsGzip($acceptEncoding)
            && function_exists('gzencode')) {
            $gz = @gzencode($encoded, 5);
            if (is_string($gz) && strlen($gz) < strlen($encoded)) {
                header('Content-Encoding: gzip');
                header('Vary: Accept-Encoding');
                header('Content-Length: ' . strlen($gz));
                echo $gz;
                return;
            }
        }
        echo $encoded;
    }

    /** RFC 9110 §12.5.3 Accept-Encoding negotiation honoring q=0 opt-outs. */
    private function acceptsGzip(string $header): bool
    {
        if (trim($header) === '') {
            return false;
        }
        $gzipQ = null;
        $wildcardQ = null;
        foreach (explode(',', $header) as $part) {
            $segments = array_map('trim', explode(';', strtolower(trim($part))));
            $token = $segments[0] ?? '';
            if ($token === '') {
                continue;
            }
            $q = 1.0;
            for ($i = 1, $n = count($segments); $i < $n; $i++) {
                if (str_starts_with($segments[$i], 'q=')) {
                    $qVal = substr($segments[$i], 2);
                    if (is_numeric($qVal)) {
                        $q = max(0.0, min(1.0, (float)$qVal));
                    }
                    break;
                }
            }
            if ($token === 'gzip') {
                $gzipQ = $q;
            } elseif ($token === '*') {
                $wildcardQ = $q;
            }
        }
        if ($gzipQ !== null) {
            return $gzipQ > 0.0;
        }
        return $wildcardQ !== null && $wildcardQ > 0.0;
    }
}

<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

/**
 * Scrubs accidental credential/secret literals from outbound tool payloads
 * (e.g. task comments, descriptions, logs) before they enter external LLM context.
 * Preserves regular CRM identifiers (tsk_, prj_, usr_, org_, dec_, etc.).
 */
final class SecretOutputRedactor
{
    /** @var array<string,string> */
    private const PATTERNS = [
        'private_key' => '/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----[\s\S]*?-----END [A-Z0-9 ]*PRIVATE KEY-----/',
        'bearer' => '/\b(Bearer\s+)[A-Za-z0-9\-._~+\/]{16,}=*/i',
        'api_key' => '/\bapk_[A-Za-z0-9_-]{16,}\b/',
        'github_token' => '/\b(?:gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{22,})\b/',
        'gitlab_token' => '/\bglpat-[A-Za-z0-9_-]{20,}\b/',
        'openai_key' => '/\bsk-(?:proj-)?[A-Za-z0-9_-]{20,}\b/',
        'google_key' => '/\bAIza[0-9A-Za-z\-_]{30,}\b/',
        'aws_key' => '/\bAKIA[0-9A-Z]{16}\b/',
        'slack_token' => '/\bxox[baprs]-[A-Za-z0-9-]{10,}\b/',
    ];

    public static function redactString(string $text): string
    {
        if ($text === '') {
            return $text;
        }
        $out = $text;
        foreach (self::PATTERNS as $kind => $pattern) {
            if ($kind === 'bearer') {
                $replaced = preg_replace($pattern, '$1[REDACTED:bearer]', $out);
            } else {
                $replaced = preg_replace($pattern, '[REDACTED:' . $kind . ']', $out);
            }
            if (is_string($replaced)) {
                $out = $replaced;
            }
        }
        return $out;
    }

    /**
     * @param list<string> $skipKeys
     */
    public static function redactValue(mixed $value, array $skipKeys = []): mixed
    {
        if (is_string($value)) {
            return self::redactString($value);
        }
        if (is_array($value)) {
            $clean = [];
            foreach ($value as $k => $v) {
                if (is_string($k) && $skipKeys !== [] && in_array($k, $skipKeys, true)) {
                    $clean[$k] = $v;
                    continue;
                }
                $clean[$k] = self::redactValue($v, $skipKeys);
            }
            return $clean;
        }
        return $value;
    }
}

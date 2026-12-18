<?php
declare(strict_types=1);

namespace Api\System\Library\Database;

use PDO;
use Throwable;

/**
 * Execute a multi-statement SQL file (for the installer MySQL snapshot) with
 * comment stripping that preserves quoted strings and MySQL executable
 * comments. Used by the installer/CI smoke tooling.
 */
final class SqlFileExecutor
{
    /** @return list<string> error messages (empty on success) */
    public static function execute(PDO $pdo, string $path): array
    {
        $sql = is_file($path) ? file_get_contents($path) : false;
        if (!is_string($sql) || trim($sql) === '') {
            return ['Schema snapshot is empty or unreadable: ' . $path];
        }
        $sql = str_replace('utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci', $sql);
        $errors = [];
        foreach (self::splitStatements($sql) as $index => $statement) {
            try {
                $pdo->exec($statement);
            } catch (Throwable $e) {
                $errors[] = 'Schema import failed at statement #' . ($index + 1) . ': ' . mb_substr($e->getMessage(), 0, 200);
                if (count($errors) >= 5) {
                    break;
                }
            }
        }
        return $errors;
    }

    /** @return list<string> */
    public static function splitStatements(string $sql): array
    {
        $sql = self::stripComments($sql);
        $statements = [];
        $buffer = '';
        $quote = null;
        $escaped = false;
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $buffer .= $char;
            if ($quote !== null) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                continue;
            }
            if ($char === ';') {
                $statement = trim($buffer);
                if ($statement !== '' && $statement !== ';') {
                    $statements[] = $statement;
                }
                $buffer = '';
            }
        }
        $tail = trim($buffer);
        if ($tail !== '') {
            $statements[] = $tail;
        }
        return $statements;
    }

    private static function stripComments(string $sql): string
    {
        $out = '';
        $length = strlen($sql);
        $quote = null;
        $escaped = false;
        $inLineComment = false;
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';
            if ($inLineComment) {
                if ($char === "\n") {
                    $inLineComment = false;
                    $out .= "\n";
                }
                continue;
            }
            if ($quote !== null) {
                $out .= $char;
                if ($escaped) {
                    $escaped = false;
                    continue;
                }
                if ($char === '\\') {
                    $escaped = true;
                    continue;
                }
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $out .= $char;
                continue;
            }
            if ($char === '#' || ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2])))) {
                $inLineComment = true;
                continue;
            }
            if ($char === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    break;
                }
                $inner = substr($sql, $i + 2, $end - ($i + 2));
                if ($inner !== '' && $inner[0] === '!') {
                    $out .= (string)preg_replace('/^!\d*/', '', $inner);
                } else {
                    $out .= ' ';
                }
                $i = $end + 1;
                continue;
            }
            $out .= $char;
        }
        return $out;
    }
}

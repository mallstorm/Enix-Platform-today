<?php
declare(strict_types=1);

namespace Enix\Database;

/**
 * Single-pass SQL placeholder binder.
 *
 * Replaces positional `?` and named `:name` placeholders in the ORIGINAL SQL
 * text only. Substituted values are never re-scanned, so a value that itself
 * contains `?` or `:name` cannot shift or hijack later parameters. Placeholders
 * inside quoted literals, quoted identifiers and comments are left untouched.
 */
final class SqlPlaceholderBinder
{
    /**
     * @param array<int|string,mixed> $params
     * @param callable(mixed):string  $quote  Turns a PHP value into a safe SQL literal.
     */
    public static function bind(string $sql, array $params, callable $quote): string
    {
        if ($params === []) {
            return $sql;
        }

        $positional = [];
        $named = [];
        foreach ($params as $key => $value) {
            if (is_int($key)) {
                $positional[] = $value;
            } else {
                $named[ltrim((string)$key, ':')] = $value;
            }
        }

        $out = '';
        $len = strlen($sql);
        $next = 0;
        $i = 0;
        while ($i < $len) {
            $c = $sql[$i];

            // Quoted literal / identifier: copy verbatim (backslash and doubled-quote aware).
            if ($c === "'" || $c === '"' || $c === '`') {
                $j = $i + 1;
                while ($j < $len) {
                    if ($sql[$j] === '\\' && $c !== '`') {
                        $j += 2;
                        continue;
                    }
                    if ($sql[$j] === $c) {
                        if ($j + 1 < $len && $sql[$j + 1] === $c) {
                            $j += 2;
                            continue;
                        }
                        break;
                    }
                    $j++;
                }
                $out .= substr($sql, $i, min($len, $j + 1) - $i);
                $i = $j + 1;
                continue;
            }

            // Line comments: "-- ..." and "# ..."
            if (($c === '-' && ($sql[$i + 1] ?? '') === '-') || $c === '#') {
                $j = strpos($sql, "\n", $i);
                $j = $j === false ? $len : $j + 1;
                $out .= substr($sql, $i, $j - $i);
                $i = $j;
                continue;
            }

            // Block comments.
            if ($c === '/' && ($sql[$i + 1] ?? '') === '*') {
                $j = strpos($sql, '*/', $i + 2);
                $j = $j === false ? $len : $j + 2;
                $out .= substr($sql, $i, $j - $i);
                $i = $j;
                continue;
            }

            if ($c === '?') {
                if ($next < count($positional)) {
                    $out .= $quote($positional[$next++]);
                } else {
                    $out .= '?';
                }
                $i++;
                continue;
            }

            if ($c === ':' && ($sql[$i + 1] ?? '') !== ':' && ($i === 0 || $sql[$i - 1] !== ':')) {
                if (preg_match('/\G:([A-Za-z_][A-Za-z0-9_]*)/', $sql, $m, 0, $i) === 1 && array_key_exists($m[1], $named)) {
                    $out .= $quote($named[$m[1]]);
                    $i += strlen($m[0]);
                    continue;
                }
            }

            $out .= $c;
            $i++;
        }

        return $out;
    }
}

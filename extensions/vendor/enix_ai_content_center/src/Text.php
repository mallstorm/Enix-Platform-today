<?php
namespace EnixExtension\AiContentCenter;

/**
 * UTF-8 helpers with a safe byte-oriented fallback for CLI workers where
 * mbstring may be disabled. The web installer still recommends mbstring.
 */
final class Text
{
    public static function sub(string $value, int $start, ?int $length = null): string
    {
        if (function_exists('mb_substr')) {
            return $length === null
                ? (string) mb_substr($value, $start, null, 'UTF-8')
                : (string) mb_substr($value, $start, $length, 'UTF-8');
        }
        return $length === null ? (string) substr($value, $start) : (string) substr($value, $start, $length);
    }

    public static function lower(string $value): string
    {
        return function_exists('mb_strtolower')
            ? (string) mb_strtolower($value, 'UTF-8')
            : strtolower($value);
    }

    public static function len(string $value): int
    {
        return function_exists('mb_strlen') ? (int) mb_strlen($value, 'UTF-8') : strlen($value);
    }
}

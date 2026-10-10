<?php
/**
 * Enix Platform editor placeholder sanitizer.
 *
 * Uploaded post images are referenced inside the editor by technical tokens.
 * Current releases generate tokens such as [imgA1B2C3]. Media Center inserts
 * tokens such as [media:id_55071]. Older installations may still contain
 * legacy [id_xxx] placeholders. Those values must never leak
 * into excerpts, SEO descriptions, search snippets, RSS or unresolved article
 * output. Known gallery placeholders are converted to images before this
 * sanitizer removes any unresolved leftovers.
 */

namespace Enix\Content;

final class EditorPlaceholderSanitizer
{
    /** Current image token and legacy image-id token without square brackets. */
    private const TOKEN_BODY_PATTERN = '(?:img[a-z0-9_-]{1,64}|id_[a-z0-9_-]{1,128}|media:id_[a-z0-9_-]{1,128})';

    /** Literal and HTML-encoded square brackets used by older editors/imports. */
    private const OPEN_BRACKET_PATTERN = '(?:\[|&#0*91;|&#x0*5b;|&lbrack;|&lsqb;)';
    private const CLOSE_BRACKET_PATTERN = '(?:\]|&#0*93;|&#x0*5d;|&rbrack;|&rsqb;)';

    public static function isSupportedToken(string $token): bool
    {
        return preg_match('/^' . self::TOKEN_BODY_PATTERN . '$/iu', trim($token)) === 1;
    }

    /** Remove technical editor placeholders while keeping surrounding content. */
    public static function strip(string $content): string
    {
        if ($content === '') {
            return '';
        }

        return preg_replace('/' . self::OPEN_BRACKET_PATTERN . self::TOKEN_BODY_PATTERN . self::CLOSE_BRACKET_PATTERN . '/iu', ' ', $content) ?? $content;
    }

    /** Convert content to safe plain text without internal editor placeholders. */
    public static function plainText(string $content): string
    {
        if ($content === '') {
            return '';
        }

        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $content = self::strip($content);
        $content = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/isu', ' ', $content) ?? $content;
        $content = strip_tags($content);
        $content = preg_replace('/\s+/u', ' ', $content) ?? $content;

        return trim($content);
    }

    /** Remove technical placeholders and collapse whitespace in a plain field. */
    public static function sanitizePlainField(string $content): string
    {
        return self::plainText($content);
    }

    /** Remove placeholders from keyword-like text without converting commas. */
    public static function sanitizeKeywordField(string $content): string
    {
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $content = self::strip($content);
        $content = preg_replace('/\s+/u', ' ', $content) ?? $content;
        $content = preg_replace('/\s*,\s*/u', ', ', $content) ?? $content;
        $content = preg_replace('/(?:,\s*){2,}/u', ', ', $content) ?? $content;
        return trim($content, " \t\n\r\0\x0B,");
    }
}

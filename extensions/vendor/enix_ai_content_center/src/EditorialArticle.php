<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;

/** Publication markup intentionally keeps formatting but no executable attributes. */
final class EditorialArticle
{
    public static function sanitize(string $html): string
    {
        $html = preg_replace('#<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? '';
        $html = strip_tags($html, '<h2><h3><h4><p><ul><ol><li><strong><em><blockquote><table><thead><tbody><tr><th><td><a><code><pre><br><hr>');
        return trim(preg_replace_callback('/<([a-z][a-z0-9]*)\b([^>]*)>/i', static function (array $m): string {
            $tag = strtolower($m[1]);
            if ($tag !== 'a') { return '<' . $tag . '>'; }
            if (!preg_match('/(?:^|\s)href\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/i', $m[2], $a)) { return '<a>'; }
            $url = html_entity_decode((string)(($a[1] ?? '') !== '' ? $a[1] : (($a[2] ?? '') ?: ($a[3] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/[\x00-\x20\x7f\\\\]/', $url)) { return '<a>'; }
            $safe = (str_starts_with($url, '/') && !str_starts_with($url, '//')) || str_starts_with($url, '#')
                || (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL));
            return $safe ? '<a href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" rel="noopener noreferrer">' : '<a>';
        }, $html) ?? '');
    }
}

<?php
/**
 * ENIX PLATFORM public mobile display bootstrap.
 *
 * One post-render integration point for every public layout. It restores the
 * three smartphone display modes without copying viewport, body-class and CSS
 * logic into each template vertical.
 */

namespace Enix\Core;

final class PublicMobileBootstrap
{
    private const MODE_ADAPTIVE = 'adaptive';
    private const MODE_DESKTOP_PARITY = 'desktop_parity';
    private const MODE_COMPACT_DESKTOP = 'compact_desktop';

    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function apply(string $html): string
    {
        if ($html === '' || stripos($html, '<head') === false || stripos($html, '<body') === false) {
            return $html;
        }

        if (stripos($html, 'data-enix-public-mobile-bootstrap="1"') !== false) {
            return $html;
        }

        $mode = $this->resolveLayoutMode();
        $displayMode = $this->resolveDisplayMode();
        $isMobile = $this->resolveMobileState($displayMode);
        $viewport = ($isMobile && $mode === self::MODE_DESKTOP_PARITY)
            ? 'width=1200'
            : 'width=device-width, initial-scale=1.0';

        $html = $this->replaceViewport($html, $viewport);
        $html = $this->decorateBody($html, $mode, $displayMode, $isMobile);
        $html = $this->injectHeadAssets($html);

        return $html;
    }

    private function resolveLayoutMode(): string
    {
        $mode = strtolower(trim((string)$this->app->getConfig('mobile_layout_mode', self::MODE_ADAPTIVE)));
        return in_array($mode, [self::MODE_ADAPTIVE, self::MODE_DESKTOP_PARITY, self::MODE_COMPACT_DESKTOP], true)
            ? $mode
            : self::MODE_ADAPTIVE;
    }

    private function resolveDisplayMode(): string
    {
        $mode = strtolower(trim((string)($_SESSION['display_mode'] ?? $_COOKIE['enix_display_mode'] ?? 'auto')));
        return in_array($mode, ['auto', 'mobile', 'desktop'], true) ? $mode : 'auto';
    }

    private function resolveMobileState(string $displayMode): bool
    {
        if ($displayMode === 'mobile') {
            return true;
        }
        if ($displayMode === 'desktop') {
            return false;
        }
        return function_exists('is_mobile') ? (bool)\is_mobile() : false;
    }

    private function replaceViewport(string $html, string $viewport): string
    {
        $viewportTag = '<meta name="viewport" content="' . htmlspecialchars($viewport, ENT_QUOTES, 'UTF-8') . '">';
        $pattern = '/<meta\b(?=[^>]*\bname\s*=\s*(["\'])viewport\1)[^>]*>/i';

        if (preg_match($pattern, $html) === 1) {
            return preg_replace($pattern, $viewportTag, $html, 1) ?: $html;
        }

        if (preg_match('/<meta\b[^>]*charset[^>]*>/i', $html) === 1) {
            return preg_replace('/(<meta\b[^>]*charset[^>]*>)/i', '$1' . "\n    " . $viewportTag, $html, 1) ?: $html;
        }

        return preg_replace('/(<head\b[^>]*>)/i', '$1' . "\n    " . $viewportTag, $html, 1) ?: $html;
    }

    private function decorateBody(string $html, string $mode, string $displayMode, bool $isMobile): string
    {
        return preg_replace_callback('/<body\b([^>]*)>/i', function (array $match) use ($mode, $displayMode, $isMobile): string {
            $attributes = (string)($match[1] ?? '');
            $classes = [];

            if (preg_match('/\bclass\s*=\s*(["\'])(.*?)\1/is', $attributes, $classMatch) === 1) {
                $classes = preg_split('/\s+/', trim((string)$classMatch[2])) ?: [];
                $attributes = preg_replace('/\s*\bclass\s*=\s*(["\'])(.*?)\1/is', '', $attributes, 1) ?? $attributes;
            }

            $classes = array_values(array_filter($classes, static function (string $class): bool {
                return $class !== ''
                    && !str_starts_with($class, 'mobile-layout-')
                    && !str_starts_with($class, 'display-mode-')
                    && !in_array($class, [
                        'is-mobile-device',
                        'is-desktop-device',
                        'mobile-respect-browser-desktop',
                        'mobile-ignore-browser-desktop',
                        'enix-public-mobile-bootstrap',
                    ], true);
            }));

            $classes[] = 'enix-public-mobile-bootstrap';
            $classes[] = 'mobile-layout-' . str_replace('_', '-', $mode);
            $classes[] = 'display-mode-' . $displayMode;
            $classes[] = $isMobile ? 'is-mobile-device' : 'is-desktop-device';
            $classes[] = 'mobile-respect-browser-desktop';
            $classes = array_values(array_unique($classes));

            $attributes = $this->setAttribute($attributes, 'data-enix-public-mobile-bootstrap', '1');
            $attributes = $this->setAttribute($attributes, 'data-mobile-layout-mode', $mode);
            $attributes = $this->setAttribute($attributes, 'data-display-mode', $displayMode);

            return '<body class="' . htmlspecialchars(implode(' ', $classes), ENT_QUOTES, 'UTF-8') . '"' . rtrim($attributes) . '>';
        }, $html, 1) ?: $html;
    }

    private function setAttribute(string $attributes, string $name, string $value): string
    {
        $pattern = '/\s*\b' . preg_quote($name, '/') . '\s*=\s*(["\']).*?\1/is';
        $attributes = preg_replace($pattern, '', $attributes, 1) ?? $attributes;
        return rtrim($attributes) . ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
    }

    private function injectHeadAssets(string $html): string
    {
        $siteBase = rtrim((string)$this->app->getSiteUrl(), '/');
        $relativeAsset = 'templates/_core/mobile-display-modes.css';
        $assetPath = (defined('TEMPLATES_DIR') ? TEMPLATES_DIR : dirname(__DIR__, 2) . '/templates') . '/_core/mobile-display-modes.css';
        $assetVersion = is_file($assetPath) ? (string)filemtime($assetPath) : '2.3.46n16-mobile-restore';
        $assetUrl = ($siteBase !== '' ? $siteBase : '') . '/' . $relativeAsset . '?v=' . rawurlencode($assetVersion);
        $assetUrl = htmlspecialchars($assetUrl, ENT_QUOTES, 'UTF-8');

        $detector = <<<'HTML'
    <script id="enix-browser-desktop-request-detector">
    (function (d, w, n) {
        try {
            var sw = Math.min((w.screen && w.screen.width) || 0, (w.screen && w.screen.height) || 0) || 0;
            var vw = w.innerWidth || d.documentElement.clientWidth || 0;
            var ua = String(n.userAgent || '');
            var mobileScreen = sw > 0 && sw <= 820;
            var desktopUAOnPhone = mobileScreen && !/Android.*Mobile|iPhone|iPod|Mobile Safari/i.test(ua);
            var desktopViewportOnPhone = mobileScreen && vw >= Math.max(760, sw * 1.25);
            if (desktopUAOnPhone || desktopViewportOnPhone) {
                d.documentElement.classList.add('enix-browser-desktop-request');
            }
        } catch (e) {}
    })(document, window, navigator);
    </script>
HTML;

        $parts = [
            '    <!-- ENIX_PUBLIC_MOBILE_BOOTSTRAP -->',
            $detector,
        ];

        if (stripos($html, $relativeAsset) === false) {
            $parts[] = '    <link id="enix-public-mobile-display-modes" rel="stylesheet" href="' . $assetUrl . '">';
        }

        $snippet = implode("\n", $parts) . "\n";
        return preg_replace('/<\/head>/i', $snippet . '</head>', $html, 1) ?: $html;
    }
}

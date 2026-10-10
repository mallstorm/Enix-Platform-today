<?php
/**
 * EnixCMS 2.3.29 — force active template palette on admin left sidebar only.
 * Fixes cases where previous 2.3.28 CSS was installed but did not affect the
 * sidebar because the template class/hook was not applied to the actual DOM.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/admin_sidebar_palette_force_2329_' . date('Ymd_His');

$backupFile = static function (string $path) use ($root, $backupDir): void {
    if (!is_file($path)) {
        return;
    }
    $relative = ltrim(str_replace($root, '', $path), '/\\');
    $target = $backupDir . '/' . $relative . '.bak';
    if (!is_dir(dirname($target))) {
        @mkdir(dirname($target), 0755, true);
    }
    @copy($path, $target);
};

$writeFile = static function (string $path, string $content) use ($backupFile): void {
    if (is_file($path)) {
        $backupFile($path);
    }
    if (!is_dir(dirname($path))) {
        @mkdir(dirname($path), 0755, true);
    }
    file_put_contents($path, $content, LOCK_EX);
};

$adminIndex = $root . '/admin/index.php';
$cssPath = $root . '/admin/assets/css/admin-sidebar-live-palette.css';

if (!is_file($cssPath)) {
    $writeFile($cssPath, "/* EnixCMS 2.3.29 admin sidebar palette CSS missing from package. */\n");
}

if (is_file($adminIndex)) {
    $code = (string)file_get_contents($adminIndex);
    $original = $code;

    // Remove previous 2.3.29 injected helper/function block before reinserting.
    $code = preg_replace('~\n// ENIX_ADMIN_SIDEBAR_PALETTE_2329_START[\s\S]*?// ENIX_ADMIN_SIDEBAR_PALETTE_2329_END\n~', "\n", $code) ?? $code;
    $code = preg_replace('~\n\s*// ENIX_ADMIN_SIDEBAR_PALETTE_2329_VARS_START[\s\S]*?// ENIX_ADMIN_SIDEBAR_PALETTE_2329_VARS_END\n~', "\n", $code) ?? $code;
    $code = preg_replace('~\n\s*<!-- ENIX_ADMIN_SIDEBAR_PALETTE_2329_STYLE_START -->[\s\S]*?<!-- ENIX_ADMIN_SIDEBAR_PALETTE_2329_STYLE_END -->\n~', "\n", $code) ?? $code;
    $code = preg_replace('~\n\s*<!-- ENIX_ADMIN_SIDEBAR_PALETTE_2329_SCRIPT_START -->[\s\S]*?<!-- ENIX_ADMIN_SIDEBAR_PALETTE_2329_SCRIPT_END -->\n~', "\n", $code) ?? $code;

    $helpers = <<<'PHP_HELPERS'
// ENIX_ADMIN_SIDEBAR_PALETTE_2329_START
function admin_sidebar_palette_slug_2329(string $slug): string
{
    $slug = strtolower(trim($slug));
    $slug = str_replace(['\\', '/', '-', ' '], ['_', '_', '_', '_'], $slug);
    $slug = preg_replace('/[^a-z0-9_]/', '_', $slug) ?: 'default';
    $slug = trim($slug, '_');
    if ($slug === '') {
        return 'default';
    }
    $aliases = [
        'classic' => 'default',
        'standard' => 'default',
        'blue' => 'default',
        'blog' => 'blog_story',
        'green' => 'blog_story',
        'green_block' => 'blog_story',
        'ocean' => 'ocean_depth',
        'sea' => 'ocean_depth',
        'silver' => 'silver_core',
        'gray' => 'silver_core',
        'grey' => 'silver_core',
        'trading' => 'bytrade',
        'clinic' => 'medical_clinic',
        '_clinic' => 'medical_clinic',
        'hotel' => 'hotel_residence',
        'restaurant' => 'restaurant_delivery',
        'crypto' => 'crypto_portfolio',
        'algo' => 'algo_portfolio',
        'm3u' => 'm3u_portal',
    ];
    return $aliases[$slug] ?? $slug;
}

function admin_sidebar_active_template_2329(array $data): string
{
    $config = (array)($data['config'] ?? []);
    $keys = ['template', 'theme', 'active_template', 'site_template', 'frontend_template', 'current_template'];
    foreach ($keys as $key) {
        if (!empty($config[$key]) && is_scalar($config[$key])) {
            return admin_sidebar_palette_slug_2329((string)$config[$key]);
        }
    }
    if (isset($config['site']) && is_array($config['site'])) {
        foreach ($keys as $key) {
            if (!empty($config['site'][$key]) && is_scalar($config['site'][$key])) {
                return admin_sidebar_palette_slug_2329((string)$config['site'][$key]);
            }
        }
    }
    try {
        if (defined('DATA_DIR') && class_exists('Enix\\Core\\ConfigVault')) {
            $fresh = \Enix\Core\ConfigVault::load(DATA_DIR);
            foreach ($keys as $key) {
                if (!empty($fresh[$key]) && is_scalar($fresh[$key])) {
                    return admin_sidebar_palette_slug_2329((string)$fresh[$key]);
                }
            }
        }
    } catch (Throwable $e) {
        // Fallback below.
    }
    return 'default';
}

function admin_sidebar_palette_vars_2329(string $template): array
{
    $template = admin_sidebar_palette_slug_2329($template);
    $darkText = static function (string $bg1, string $bg2, string $activeBorder): array {
        return [
            '--as-bg1' => $bg1,
            '--as-bg2' => $bg2,
            '--as-text' => '#24303a',
            '--as-muted' => 'rgba(36,48,58,.74)',
            '--as-line' => 'rgba(36,48,58,.16)',
            '--as-hover' => 'rgba(36,48,58,.09)',
            '--as-active-bg' => 'rgba(36,48,58,.14)',
            '--as-active-text' => '#17212b',
            '--as-active-border' => $activeBorder,
            '--as-shadow' => 'rgba(36,48,58,.10)',
        ];
    };
    $lightText = static function (string $bg1, string $bg2, string $activeBorder, string $activeBg = 'rgba(255,255,255,.18)'): array {
        return [
            '--as-bg1' => $bg1,
            '--as-bg2' => $bg2,
            '--as-text' => '#ffffff',
            '--as-muted' => 'rgba(255,255,255,.76)',
            '--as-line' => 'rgba(255,255,255,.15)',
            '--as-hover' => 'rgba(255,255,255,.12)',
            '--as-active-bg' => $activeBg,
            '--as-active-text' => '#ffffff',
            '--as-active-border' => $activeBorder,
            '--as-shadow' => 'rgba(20,30,40,.16)',
        ];
    };

    $map = [
        'default' => $lightText('#0b2447', '#174a8b', '#8fc6ff'),
        'bytrade' => $lightText('#102d57', '#071a33', '#5bc0f8', 'rgba(91,192,248,.16)'),
        'rukopis' => $lightText('#5b321f', '#2c1b13', '#d59a45', 'rgba(217,159,70,.28)'),
        'blog_story' => $lightText('#3b5548', '#24372f', '#6eb89d', 'rgba(31,122,93,.32)'),
        'ocean_depth' => $lightText('#23616b', '#173f47', '#76c6d0', 'rgba(18,124,138,.34)'),
        'silver_core' => $darkText('#dce1e6', '#c6cdd5', '#717981'),
        'atelier_frame' => $lightText('#29585a', '#193d3f', '#7fb9b5', 'rgba(18,108,111,.34)'),
        'market_hub' => $lightText('#40503f', '#263427', '#ff9b4a', 'rgba(229,111,29,.30)'),
        'minimal_line' => $lightText('#2b4d69', '#19324a', '#78add3', 'rgba(47,111,159,.30)'),
        'news_pulse' => $lightText('#3b3334', '#201f23', '#e0655d', 'rgba(199,54,47,.30)'),
        'magazine_grid' => $lightText('#4b3a68', '#312746', '#b985d4', 'rgba(142,68,173,.30)'),
        'ember_news' => $lightText('#5b332b', '#3f2520', '#df8a70', 'rgba(185,68,47,.32)'),
        'medical_clinic' => $darkText('#d9f3ef', '#bfe7e2', '#1e9e91'),
        'hotel_residence' => $darkText('#efe0ca', '#dcc5a5', '#c38a42'),
        'restaurant_delivery' => $darkText('#efb6ad', '#d98578', '#d95a52'),
        'auto_dealer' => $lightText('#345f9d', '#254f87', '#a8c9f6'),
        'job_board' => $lightText('#87945d', '#64743d', '#d9e9a0'),
        'company_directory' => $lightText('#47616a', '#30464f', '#9fc4cc'),
        'knowledge_base' => $lightText('#514f6b', '#393853', '#b8b5df'),
        'charity_foundation' => $darkText('#f0c9c4', '#e2a8a1', '#c75f5a'),
        'sports_league' => $lightText('#456b55', '#2f4d3d', '#9bd2ab'),
        'saas_status' => $lightText('#334f6f', '#21394f', '#8bb6dd'),
        'edu_academy' => $lightText('#485a8a', '#303f6d', '#aab8ee'),
        'aurea_architecture' => $darkText('#e0d2bf', '#c7b191', '#a27943'),
        'eco_artisan' => $lightText('#466345', '#314733', '#9bc789'),
        'ai_nova' => $lightText('#3b4b86', '#293762', '#9eb2ff'),
        'algo_portfolio' => $lightText('#26385f', '#182744', '#79a9ff'),
        'crypto_portfolio' => $lightText('#2c3551', '#1b2237', '#82d4ff'),
        'm3u_portal' => $lightText('#315a6d', '#234454', '#91cbe0'),
        'video_stream' => $lightText('#4c335f', '#32223f', '#bd8ee1'),
        'photo_motion' => $darkText('#e5d1be', '#cfae91', '#a96f42'),
        'creative_festival' => $lightText('#7a4b69', '#5b354e', '#e6a6cf'),
    ];

    return $map[$template] ?? $lightText('#34495e', '#253647', '#8fb3d1');
}

function admin_sidebar_palette_style_2329(string $template): string
{
    $vars = admin_sidebar_palette_vars_2329($template);
    $parts = [];
    foreach ($vars as $name => $value) {
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$name);
        $safeValue = str_replace([';', '<', '>'], '', (string)$value);
        if ($safeName !== '') {
            $parts[] = $safeName . ':' . $safeValue;
        }
    }
    return implode(';', $parts);
}
// ENIX_ADMIN_SIDEBAR_PALETTE_2329_END
PHP_HELPERS;

    if (strpos($code, 'function renderAdminPage') !== false && strpos($code, 'function admin_sidebar_palette_slug_2329') === false) {
        $code = str_replace('function renderAdminPage', $helpers . "\nfunction renderAdminPage", $code);
    }

    $needle = "$" . "menuItems = getMenuItems($" . "page, $" . "action);";
    if (strpos($code, '$adminSidebarTemplate2329') === false && strpos($code, $needle) !== false) {
        $vars = <<<'PHP_VARS'
    // ENIX_ADMIN_SIDEBAR_PALETTE_2329_VARS_START
    $adminSidebarTemplate2329 = admin_sidebar_active_template_2329($data);
    $adminSidebarClass2329 = 'admin-sidebar-live-palette admin-sidebar-template-' . admin_sidebar_palette_slug_2329($adminSidebarTemplate2329);
    $adminSidebarStyle2329 = admin_sidebar_palette_style_2329($adminSidebarTemplate2329);
    $adminSidebarPaletteVars2329 = admin_sidebar_palette_vars_2329($adminSidebarTemplate2329);
    // ENIX_ADMIN_SIDEBAR_PALETTE_2329_VARS_END
PHP_VARS;
        $code = str_replace($needle, $needle . "\n" . $vars, $code);
    }

    // Patch only renderAdminPage HTML, not the fallback/login HTML blocks above it.
    $renderStart = strpos($code, 'function renderAdminPage');
    $renderEnd = strpos($code, 'function getPageTitle');
    if ($renderStart !== false && $renderEnd !== false && $renderEnd > $renderStart) {
        $beforeRender = substr($code, 0, $renderStart);
        $renderSegment = substr($code, $renderStart, $renderEnd - $renderStart);
        $afterRender = substr($code, $renderEnd);

        if (strpos($renderSegment, 'ENIX_ADMIN_SIDEBAR_PALETTE_2329_STYLE_START') === false) {
            $style = <<<'PHP_STYLE'
    <!-- ENIX_ADMIN_SIDEBAR_PALETTE_2329_STYLE_START -->
    <?php if (is_file(__DIR__ . '/assets/css/admin-sidebar-live-palette.css')): ?>
    <style><?php include __DIR__ . '/assets/css/admin-sidebar-live-palette.css'; ?></style>
    <?php endif; ?>
    <!-- ENIX_ADMIN_SIDEBAR_PALETTE_2329_STYLE_END -->
PHP_STYLE;
            $renderSegment = str_replace('</head>', $style . "\n</head>", $renderSegment);
        }

        if (strpos($renderSegment, 'ENIX_ADMIN_SIDEBAR_PALETTE_2329_SCRIPT_START') === false) {
            $script = <<<'PHP_SCRIPT'
    <!-- ENIX_ADMIN_SIDEBAR_PALETTE_2329_SCRIPT_START -->
    <script>
    window.ENIX_ADMIN_SIDEBAR_TEMPLATE = <?= json_encode((string)($adminSidebarTemplate2329 ?? 'default'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.ENIX_ADMIN_SIDEBAR_PALETTE = <?= json_encode((array)($adminSidebarPaletteVars2329 ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    (function(){
      function applySidebarPalette(){
        var sidebar = document.querySelector('.sidebar');
        if (!sidebar || !window.ENIX_ADMIN_SIDEBAR_PALETTE) return;
        var template = String(window.ENIX_ADMIN_SIDEBAR_TEMPLATE || 'default').replace(/[^a-z0-9_\-]/gi, '_');
        sidebar.classList.add('admin-sidebar-live-palette');
        sidebar.classList.add('admin-sidebar-template-' + template);
        Object.keys(window.ENIX_ADMIN_SIDEBAR_PALETTE).forEach(function(key){
          sidebar.style.setProperty(key, String(window.ENIX_ADMIN_SIDEBAR_PALETTE[key]));
        });
      }
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', applySidebarPalette);
      } else {
        applySidebarPalette();
      }
    })();
    </script>
    <!-- ENIX_ADMIN_SIDEBAR_PALETTE_2329_SCRIPT_END -->
PHP_SCRIPT;
            $renderSegment = str_replace('</head>', $script . "\n</head>", $renderSegment);
        }

        // Strong no-JS fallback: attach the computed class and CSS variables directly to the sidebar tag.
        if (strpos($renderSegment, 'data-enix-sidebar-palette="2329"') === false) {
            $renderSegment = preg_replace(
                '~<aside\s+class="([^"]*\bsidebar\b[^"]*)"([^>]*)>~',
                '<aside class="$1 <?= htmlspecialchars((string)($adminSidebarClass2329 ?? \'\'), ENT_QUOTES, \'UTF-8\') ?>"$2 style="<?= htmlspecialchars((string)($adminSidebarStyle2329 ?? \'\'), ENT_QUOTES, \'UTF-8\') ?>" data-enix-sidebar-palette="2329">',
                $renderSegment,
                1
            ) ?? $renderSegment;
        }

        $code = $beforeRender . $renderSegment . $afterRender;
    }


    if ($code !== $original) {
        $writeFile($adminIndex, $code);
    }
}

return true;

<?php
/**
 * EnixCMS 2.3.27 — Admin sidebar-only template skin rework.
 * Reverts the full Admin Theme Engine UI/settings from 2.3.26 and keeps only
 * a safe active-template skin for the left sidebar menu.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/admin_sidebar_theme_only_2327_' . date('Ymd_His');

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

$moveOldFile = static function (string $path) use ($root, $backupDir): void {
    if (!is_file($path)) {
        return;
    }
    $relative = ltrim(str_replace($root, '', $path), '/\\');
    $target = $backupDir . '/removed_2326/' . $relative;
    if (!is_dir(dirname($target))) {
        @mkdir(dirname($target), 0755, true);
    }
    @copy($path, $target);
    @unlink($path);
};

$removeAdminThemeEngineFromAdminIndex = static function (string $file) use ($writeFile): void {
    if (!is_file($file)) {
        return;
    }
    $c = (string)file_get_contents($file);
    $original = $c;

    // Remove 2.3.26 marker.
    $c = str_replace("\n// ENIX_ADMIN_THEME_ENGINE_2326", '', $c);
    $c = str_replace('// ENIX_ADMIN_THEME_ENGINE_2326', '', $c);

    // Remove AdminThemeService resolve blocks from login/render contexts.
    $c = preg_replace(
        '~\n\s*\$adminTheme\s*=\s*class_exists\(\\\\Enix\\\\Admin\\\\AdminThemeService::class\)\s*\?\s*\\\\Enix\\\\Admin\\\\AdminThemeService::resolve\([^;]+?\)\s*:\s*\[[^;]+?\];~s',
        '',
        $c
    );

    // Remove stylesheet loop injected by 2.3.26.
    $c = preg_replace(
        '~\s*<\?php\s+foreach\s*\(\(array\)\(\$adminTheme\[\'stylesheets\'\]\s*\?\?\s*\[\]\)\s+as\s+\$adminThemeStylesheet\):\s*\?>\s*\n\s*<link\s+rel="stylesheet"\s+href="<\?=\s*htmlspecialchars\(\(string\)\$adminThemeStylesheet,[^\n]+\?>">\s*\n\s*<\?php\s+endforeach;\s*\?>~s',
        '',
        $c
    );

    // Return dynamic body tag from 2.3.26 to a normal body tag.
    $c = preg_replace(
        '~<body\s+class="<\?=\s*htmlspecialchars\(\(string\)\(\$adminTheme\[\'body_class\'\]\s*\?\?\s*\'admin-theme-classic\'\),\s*ENT_QUOTES,\s*\'UTF-8\'\)\s*\?>"\s+data-admin-theme-mode="<\?=\s*htmlspecialchars\(\(string\)\(\$adminTheme\[\'mode\'\]\s*\?\?\s*\'classic\'\),\s*ENT_QUOTES,\s*\'UTF-8\'\)\s*\?>">~s',
        '<body>',
        $c
    );

    // Remove previously added sidebar-only bits if re-running.
    $c = str_replace("\n    <link rel=\"stylesheet\" href=\"assets/css/admin-sidebar-template-skin.css\">", '', $c);
    $c = preg_replace('~\n\s*\$adminSidebarTemplate\s*=\s*preg_replace\([^;]+;\s*\n\s*if\s*\(\$adminSidebarTemplate\s*===\s*\'\'\)\s*\{\s*\n\s*\$adminSidebarTemplate\s*=\s*\'default\';\s*\n\s*\}\s*\n\s*\$adminSidebarClass\s*=\s*\'admin-sidebar-theme admin-sidebar-template-\'\s*\.\s*\$adminSidebarTemplate;~s', '', $c);
    $c = preg_replace('~<body\s+class="<\?=\s*htmlspecialchars\(\$adminSidebarClass,\s*ENT_QUOTES,\s*\'UTF-8\'\)\s*\?>">~', '<body>', $c);

    // Add sidebar-only template class/link to renderAdminPage only.
    $needle = "    \$pageTitle = getPageTitle(\$page);\n    \$menuItems = getMenuItems(\$page, \$action);";
    $insert = "    \$pageTitle = getPageTitle(\$page);\n    \$menuItems = getMenuItems(\$page, \$action);\n    \$adminSidebarTemplate = preg_replace('/[^a-z0-9_\\-]/i', '', (string)(\$data['config']['theme'] ?? \$data['config']['template'] ?? 'default'));\n    if (\$adminSidebarTemplate === '') {\n        \$adminSidebarTemplate = 'default';\n    }\n    \$adminSidebarClass = 'admin-sidebar-theme admin-sidebar-template-' . \$adminSidebarTemplate;";
    if (strpos($c, $needle) !== false && strpos($c, '$adminSidebarClass') === false) {
        $c = str_replace($needle, $insert, $c);
    }

    $renderStart = strpos($c, 'function renderAdminPage');
    $renderEnd = strpos($c, 'function getPageTitle');
    if ($renderStart !== false && $renderEnd !== false && $renderEnd > $renderStart) {
        $before = substr($c, 0, $renderStart);
        $seg = substr($c, $renderStart, $renderEnd - $renderStart);
        $after = substr($c, $renderEnd);

        if (strpos($seg, 'admin-sidebar-template-skin.css') === false) {
            $seg = preg_replace(
                '~(<link rel="stylesheet" href="assets/css/admin\.css">)~',
                "$1\n    <link rel=\"stylesheet\" href=\"assets/css/admin-sidebar-template-skin.css\">",
                $seg,
                1
            );
        }
        $seg = preg_replace('~<body>~', '<body class="<?= htmlspecialchars($adminSidebarClass, ENT_QUOTES, \'UTF-8\') ?>">', $seg, 1);
        $c = $before . $seg . $after;
    }

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$removeAdminThemeFromSettingsController = static function (string $file) use ($writeFile): void {
    if (!is_file($file)) {
        return;
    }
    $c = (string)file_get_contents($file);
    $original = $c;

    $c = str_replace("\n        \$newConfig['admin_theme_mode'] = \$groups['general']['admin_theme_mode'];", '', $c);
    $c = str_replace("\n        \$config['admin_theme_mode'] = \$groups['general']['admin_theme_mode'];", '', $c);
    $c = str_replace("\n            'admin_theme_mode' => \$this->enum(\$post, 'admin_theme_mode', ['classic', 'inherit'], 'classic'),", '', $c);
    $c = str_replace("\n                'admin_theme_mode' => (string)(\$this->config['admin_theme_mode'] ?? 'classic'),", '', $c);

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$removeAdminThemeFromSettingsView = static function (string $file) use ($writeFile): void {
    if (!is_file($file)) {
        return;
    }
    $c = (string)file_get_contents($file);
    $original = $c;

    // Remove status helper line injected by 2.3.26.
    $c = preg_replace('~\n\$adminThemeStatus\s*=\s*class_exists\(\\\\Enix\\\\Admin\\\\AdminThemeService::class\)[^;]+;~s', '', $c);

    // Remove Admin tab link.
    $c = preg_replace('~\n\s*<a href="#admin_theme" class="settings-strip-link" onclick="return showSettingsTab\(\'admin_theme\',this\);">Админка</a>~', '', $c);

    // Remove full Admin theme settings section.
    $c = preg_replace('~\n\s*<section id="tab-admin_theme" class="settings-tab-content">.*?\n\s*</section>\s*(?=\n\s*<section id="tab-security")~s', "\n", $c);

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$removeAdminThemeModeFromConfig = static function (string $file) use ($writeFile): void {
    if (!is_file($file) || !is_readable($file)) {
        return;
    }
    $c = (string)file_get_contents($file);
    $original = $c;

    if (preg_match('/\.json$/i', $file)) {
        $json = json_decode($c, true);
        if (is_array($json) && array_key_exists('admin_theme_mode', $json)) {
            unset($json['admin_theme_mode']);
            $c = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        }
    } else {
        $c = preg_replace("~\n\s*['\"]admin_theme_mode['\"]\s*=>\s*['\"](?:classic|inherit)['\"]\s*,?~", '', $c);
    }

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$removeAdminThemeEngineFromAdminIndex($root . '/admin/index.php');
$removeAdminThemeFromSettingsController($root . '/admin/controllers/SettingsController.php');
$removeAdminThemeFromSettingsView($root . '/admin/views/settings/index.php');

foreach ([
    $root . '/data/config.php',
    $root . '/config/config.php',
    $root . '/data/config.json',
] as $cfg) {
    $removeAdminThemeModeFromConfig($cfg);
}

// Remove 2.3.26 broad admin theme files from active runtime after backup.
foreach ([
    $root . '/core/Admin/AdminThemeService.php',
    $root . '/admin/assets/css/admin-theme-tokens.css',
    $root . '/admin/assets/css/admin-theme-inherit.css',
] as $oldFile) {
    $moveOldFile($oldFile);
}

$templateAdminFiles = glob($root . '/templates/*/admin/{theme.css,login.css}', GLOB_BRACE) ?: [];
foreach ($templateAdminFiles as $oldFile) {
    $content = is_file($oldFile) ? (string)file_get_contents($oldFile) : '';
    if (strpos($content, 'EnixCMS 2.3.26') !== false || strpos($content, 'admin-template-') !== false || strpos($content, 'admin login skin') !== false) {
        $moveOldFile($oldFile);
    }
}

// Remove empty admin dirs left from 2.3.26 when possible.
foreach ((glob($root . '/templates/*/admin') ?: []) as $dir) {
    if (is_dir($dir)) {
        $items = array_values(array_diff(scandir($dir) ?: [], ['.', '..']));
        if (!$items) {
            @rmdir($dir);
        }
    }
}

return true;

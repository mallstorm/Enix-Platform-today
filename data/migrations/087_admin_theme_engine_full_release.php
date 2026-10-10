<?php
/**
 * EnixCMS 2.3.26 — Admin Theme Engine full release.
 * Adds safe inherited admin theme mode and settings toggle.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/admin_theme_engine_2326_' . date('Ymd_His');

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
    $backupFile($path);
    file_put_contents($path, $content, LOCK_EX);
};

$patchAdminIndex = static function (string $file) use ($writeFile): void {
    if (!is_file($file)) {
        return;
    }
    $c = (string)file_get_contents($file);
    if (strpos($c, 'ENIX_ADMIN_THEME_ENGINE_2326') !== false) {
        return;
    }

    $c = str_replace("define('UPLOADS_DIR', ROOT_DIR . '/uploads');", "define('UPLOADS_DIR', ROOT_DIR . '/uploads');\n// ENIX_ADMIN_THEME_ENGINE_2326", $c);

    $needle = "function showLoginForm(string \$error = ''): void\n{\n    ?>";
    $insert = "function showLoginForm(string \$error = ''): void\n{\n    global \$config;\n    \$adminTheme = class_exists(\\Enix\\Admin\\AdminThemeService::class)\n        ? \\Enix\\Admin\\AdminThemeService::resolve((array)(\$config ?? []), ROOT_DIR, true)\n        : ['body_class' => 'admin-theme-classic', 'stylesheets' => [], 'mode' => 'classic'];\n    ?>";
    if (strpos($c, $needle) !== false) {
        $c = str_replace($needle, $insert, $c);
    }

    $loginStart = strpos($c, 'function showLoginForm');
    $loginEnd = strpos($c, 'function bootstrapAdminSessionFromFrontend');
    if ($loginStart !== false && $loginEnd !== false && $loginEnd > $loginStart) {
        $before = substr($c, 0, $loginStart);
        $seg = substr($c, $loginStart, $loginEnd - $loginStart);
        $after = substr($c, $loginEnd);
        $seg = preg_replace(
            '~</style>\s*</head>~',
            "</style>\n    <?php foreach ((array)(\$adminTheme['stylesheets'] ?? []) as \$adminThemeStylesheet): ?>\n    <link rel=\"stylesheet\" href=\"<?= htmlspecialchars((string)\$adminThemeStylesheet, ENT_QUOTES, 'UTF-8') ?>\">\n    <?php endforeach; ?>\n</head>",
            $seg,
            1
        );
        $seg = preg_replace(
            '~<body>~',
            '<body class="<?= htmlspecialchars((string)($adminTheme[\'body_class\'] ?? \'admin-theme-classic\'), ENT_QUOTES, \'UTF-8\') ?>" data-admin-theme-mode="<?= htmlspecialchars((string)($adminTheme[\'mode\'] ?? \'classic\'), ENT_QUOTES, \'UTF-8\') ?>">',
            $seg,
            1
        );
        $c = $before . $seg . $after;
    }

    $needle = "    \$pageTitle = getPageTitle(\$page);\n    \$menuItems = getMenuItems(\$page, \$action);";
    $insert = "    \$pageTitle = getPageTitle(\$page);\n    \$menuItems = getMenuItems(\$page, \$action);\n    \$adminTheme = class_exists(\\Enix\\Admin\\AdminThemeService::class)\n        ? \\Enix\\Admin\\AdminThemeService::resolve((array)(\$data['config'] ?? \$GLOBALS['config'] ?? []), ROOT_DIR, false)\n        : ['body_class' => 'admin-theme-classic', 'stylesheets' => [], 'mode' => 'classic'];";
    if (strpos($c, $needle) !== false) {
        $c = str_replace($needle, $insert, $c);
    }

    $renderStart = strpos($c, 'function renderAdminPage');
    $renderEnd = strpos($c, 'function getPageTitle');
    if ($renderStart !== false && $renderEnd !== false && $renderEnd > $renderStart) {
        $before = substr($c, 0, $renderStart);
        $seg = substr($c, $renderStart, $renderEnd - $renderStart);
        $after = substr($c, $renderEnd);
        $seg = preg_replace(
            '~</style>\s*</head>~',
            "</style>\n    <?php foreach ((array)(\$adminTheme['stylesheets'] ?? []) as \$adminThemeStylesheet): ?>\n    <link rel=\"stylesheet\" href=\"<?= htmlspecialchars((string)\$adminThemeStylesheet, ENT_QUOTES, 'UTF-8') ?>\">\n    <?php endforeach; ?>\n</head>",
            $seg,
            1
        );
        $seg = preg_replace(
            '~<body>~',
            '<body class="<?= htmlspecialchars((string)($adminTheme[\'body_class\'] ?? \'admin-theme-classic\'), ENT_QUOTES, \'UTF-8\') ?>" data-admin-theme-mode="<?= htmlspecialchars((string)($adminTheme[\'mode\'] ?? \'classic\'), ENT_QUOTES, \'UTF-8\') ?>">',
            $seg,
            1
        );
        $c = $before . $seg . $after;
    }

    $writeFile($file, $c);
};

$patchSettingsController = static function (string $file) use ($writeFile): void {
    if (!is_file($file)) {
        return;
    }
    $c = (string)file_get_contents($file);
    if (strpos($c, "'admin_theme_mode'") !== false) {
        return;
    }

    $c = str_replace(
        "        \$newConfig['template'] = \$groups['general']['theme'];",
        "        \$newConfig['template'] = \$groups['general']['theme'];\n        \$newConfig['admin_theme_mode'] = \$groups['general']['admin_theme_mode'];",
        $c
    );
    $c = str_replace(
        "        \$config['template'] = \$groups['general']['theme'];",
        "        \$config['template'] = \$groups['general']['theme'];\n        \$config['admin_theme_mode'] = \$groups['general']['admin_theme_mode'];",
        $c
    );
    $c = str_replace(
        "            'theme' => \$this->enum(\$post, 'theme', \$this->getThemes(), 'default'),",
        "            'theme' => \$this->enum(\$post, 'theme', \$this->getThemes(), 'default'),\n            'admin_theme_mode' => \$this->enum(\$post, 'admin_theme_mode', ['classic', 'inherit'], 'classic'),",
        $c
    );
    $c = str_replace(
        "                'theme' => (string)(\$this->config['theme'] ?? \$this->config['template'] ?? 'default'),",
        "                'theme' => (string)(\$this->config['theme'] ?? \$this->config['template'] ?? 'default'),\n                'admin_theme_mode' => (string)(\$this->config['admin_theme_mode'] ?? 'classic'),",
        $c
    );

    $writeFile($file, $c);
};

$patchSettingsView = static function (string $file) use ($writeFile): void {
    if (!is_file($file)) {
        return;
    }
    $c = (string)file_get_contents($file);
    if (strpos($c, 'tab-admin-theme') !== false || strpos($c, 'tab-admin_theme') !== false) {
        return;
    }

    $c = str_replace(
        "\$general = \$settings['general'] ?? [];",
        "\$general = \$settings['general'] ?? [];\n\$adminThemeStatus = class_exists(\\Enix\\Admin\\AdminThemeService::class) ? \\Enix\\Admin\\AdminThemeService::status((array)(\$config ?? []), defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 3)) : [];",
        $c
    );

    $c = str_replace(
        "        <a href=\"#general\" class=\"settings-strip-link active\" onclick=\"return showSettingsTab('general',this);\">Общие</a>",
        "        <a href=\"#general\" class=\"settings-strip-link active\" onclick=\"return showSettingsTab('general',this);\">Общие</a>\n        <a href=\"#admin_theme\" class=\"settings-strip-link\" onclick=\"return showSettingsTab('admin_theme',this);\">Админка</a>",
        $c
    );

    $section = <<<'HTML'

    <section id="tab-admin_theme" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Оформление панели управления</h3></div><div class="card-body">
            <?= $select('admin_theme_mode', 'Режим отображения админки', $general, ['classic' => 'Классическое оригинальное', 'inherit' => 'Как активный шаблон сайта']) ?>
            <div class="settings-row">
                <div class="settings-label">
                    <label>Как работает режим наследования</label>
                    <small>Админка не копирует frontend-разметку шаблона. CMS подключает безопасный слой CSS-токенов и skin-стилей, сохраняя рабочую структуру таблиц, форм, редактора, миграций и Центра обновлений.</small>
                </div>
                <div class="settings-control">
                    <div class="alert alert-info" style="margin:0;line-height:1.5">
                        Активный шаблон: <strong><?= $h($general['theme'] ?? ($adminThemeStatus['active_template'] ?? 'default')) ?></strong><br>
                        Текущий режим: <strong><?= (($general['admin_theme_mode'] ?? 'classic') === 'inherit') ? 'Как активный шаблон сайта' : 'Классическое оригинальное' ?></strong><br>
                        Аварийный fallback: <a href="index.php?admin_theme=classic">временно открыть классическую админку</a>.
                    </div>
                </div>
            </div>
            <div class="settings-row">
                <div class="settings-label">
                    <label>Состояние skin-файлов</label>
                    <small>Если skin-файл активного шаблона отсутствует, CMS использует общий безопасный стиль семейства шаблона. Если стиль мешает работе, включи классический режим.</small>
                </div>
                <div class="settings-control">
                    <div class="settings-grid-2">
                        <div class="alert <?= !empty($adminThemeStatus['template_admin_css']) ? 'alert-success' : 'alert-warning' ?>" style="margin:0">Admin CSS: <?= !empty($adminThemeStatus['template_admin_css']) ? 'найден' : 'общий fallback' ?></div>
                        <div class="alert <?= !empty($adminThemeStatus['template_login_css']) ? 'alert-success' : 'alert-warning' ?>" style="margin:0">Login CSS: <?= !empty($adminThemeStatus['template_login_css']) ? 'найден' : 'общий fallback' ?></div>
                    </div>
                </div>
            </div>
        </div></div>
    </section>
HTML;

    $c = str_replace("\n    <section id=\"tab-security\"", $section . "\n\n    <section id=\"tab-security\"", $c);

    $writeFile($file, $c);
};

$patchAdminIndex($root . '/admin/index.php');
$patchSettingsController($root . '/admin/controllers/SettingsController.php');
$patchSettingsView($root . '/admin/views/settings/index.php');

// Никаких изменений структуры базы: только безопасное оформление админки и настройки.
return true;

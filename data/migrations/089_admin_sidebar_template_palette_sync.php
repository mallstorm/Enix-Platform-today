<?php
/**
 * EnixCMS 2.3.28 — Admin sidebar template palette sync.
 * Keeps the admin panel classic and changes only the left sidebar palette based
 * on the active public template. Adds missing standard template palettes
 * (blog_story, ocean_depth, silver_core, etc.) and keeps readable contrast.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/admin_sidebar_palette_sync_2328_' . date('Ymd_His');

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

$ensureSidebarHook = static function (string $file) use ($writeFile): void {
    if (!is_file($file)) {
        return;
    }
    $c = (string)file_get_contents($file);
    $original = $c;

    // Remove duplicate stylesheet hook if the migration is applied repeatedly.
    $c = str_replace("\n    <link rel=\"stylesheet\" href=\"assets/css/admin-sidebar-template-skin.css\">", '', $c);

    // Ensure template class variables exist in renderAdminPage.
    if (strpos($c, '$adminSidebarClass') === false) {
        $needle = "    $" . "pageTitle = getPageTitle($" . "page);\n    $" . "menuItems = getMenuItems($" . "page, $" . "action);";
        $insert = "    $" . "pageTitle = getPageTitle($" . "page);\n    $" . "menuItems = getMenuItems($" . "page, $" . "action);\n    $" . "adminSidebarTemplate = preg_replace('/[^a-z0-9_\\-]/i', '', (string)($" . "data['config']['theme'] ?? $" . "data['config']['template'] ?? $" . "data['config']['active_template'] ?? 'default'));\n    if ($" . "adminSidebarTemplate === '') {\n        $" . "adminSidebarTemplate = 'default';\n    }\n    $" . "adminSidebarClass = 'admin-sidebar-theme admin-sidebar-template-' . $" . "adminSidebarTemplate;";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $insert, $c);
        }
    }

    // If class exists but does not know active_template, widen lookup carefully.
    $c = str_replace(
        "(string)($" . "data['config']['theme'] ?? $" . "data['config']['template'] ?? 'default')",
        "(string)($" . "data['config']['theme'] ?? $" . "data['config']['template'] ?? $" . "data['config']['active_template'] ?? 'default')",
        $c
    );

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
        if (strpos($seg, 'admin-sidebar-template-') !== false && strpos($seg, '<body class="<?= htmlspecialchars($adminSidebarClass') === false) {
            $seg = preg_replace('~<body>~', '<body class="<?= htmlspecialchars($adminSidebarClass, ENT_QUOTES, \'UTF-8\') ?>">', $seg, 1);
        }
        $c = $before . $seg . $after;
    }

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$cssSource = $root . '/admin/assets/css/admin-sidebar-template-skin.css';
if (!is_file($cssSource)) {
    // The update center normally copies this file before migration. If a custom
    // installer runs only the migration, create an empty marker instead of failing.
    $writeFile($cssSource, "/* EnixCMS admin sidebar template skin: CSS file must be installed from package. */\n");
}

$ensureSidebarHook($root . '/admin/index.php');

return true;

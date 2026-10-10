<?php
/**
 * EnixCMS 2.1.3 — Editor Post UX hard apply migration 061.
 *
 * Причина выпуска: предыдущий overlay мог не проявиться, если CSS/JS не были
 * реально подключены к layout/form partial или если URL формы страниц не
 * совпадал с мягкой JS-эвристикой.
 *
 * Миграция не меняет БД. Она идемпотентно подключает обновлённый CSS/JS
 * через расширенный список admin-layout/view файлов и заменяет старый marker.
 */

$root = dirname(__DIR__, 2);
$version = '2.1.3-editor-post-ux-hardfix-061';

$snippet = <<<'HTML'

<!-- ENIX_EDITOR_POST_UX_START -->
<?php
$__enixEditorUxAdminBase = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php')), '/');
if ($__enixEditorUxAdminBase === '' || $__enixEditorUxAdminBase === '.') {
    $__enixEditorUxAdminBase = '/admin';
}
?>
<link rel="stylesheet" href="<?= htmlspecialchars($__enixEditorUxAdminBase . '/assets/css/enix-editor-post-ux.css?v=2.1.3-editor-post-ux-hardfix-061', ENT_QUOTES, 'UTF-8') ?>">
<script defer src="<?= htmlspecialchars($__enixEditorUxAdminBase . '/assets/js/enix-editor-post-ux.js?v=2.1.3-editor-post-ux-hardfix-061', ENT_QUOTES, 'UTF-8') ?>"></script>
<!-- ENIX_EDITOR_POST_UX_END -->
HTML;

$explicitTargets = [
    'admin/views/posts/create.php',
    'admin/views/posts/edit.php',
    'admin/views/pages/create.php',
    'admin/views/pages/edit.php',
    'admin/views/layout.php',
    'admin/views/layouts/layout.php',
    'admin/views/layouts/admin.php',
    'admin/views/layouts/app.php',
    'admin/views/layouts/main.php',
    'admin/views/layouts/default.php',
    'admin/views/common/footer.php',
    'admin/views/common/layout.php',
    'admin/views/partials/footer.php',
    'admin/views/partials/layout.php',
    'admin/includes/footer.php',
    'admin/templates/layout.php',
    'admin/templates/admin.php',
];

function enix_editor_post_ux_rel(string $root, string $file): string
{
    $file = str_replace('\\', '/', $file);
    $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
    if (strpos($file, $root) === 0) {
        return substr($file, strlen($root));
    }
    return $file;
}

function enix_editor_post_ux_is_probable_layout(string $relative, string $content): bool
{
    $r = strtolower(str_replace('\\', '/', $relative));
    if (strpos($r, 'admin/') !== 0 || substr($r, -4) !== '.php') {
        return false;
    }
    if (preg_match('~(^|/)(cache|logs|backups|uploads|vendor|node_modules|tests?)/~', $r)) {
        return false;
    }
    if (strpos($content, '</body>') !== false || strpos($content, '</head>') !== false) {
        return true;
    }
    return (bool) preg_match('~(footer|layout|template|common|partial).*\.php$~', $r);
}

function enix_editor_post_ux_safe_snippet_for_append(string $content, string $snippet): string
{
    $trim = ltrim($content);
    $looksPurePhp = strpos($trim, '<?php') === 0 && strpos($content, '?>') === false;
    if ($looksPurePhp) {
        return "\n?>" . $snippet . "\n<?php\n";
    }
    return $snippet;
}

function enix_editor_post_ux_patch_file(string $file, string $snippet, bool $allowAppend): array
{
    if (!is_file($file) || !is_readable($file)) {
        return ['status' => 'missing'];
    }

    $content = (string) file_get_contents($file);
    if ($content === '') {
        return ['status' => 'empty'];
    }

    $patched = preg_replace('~\n?<!-- ENIX_EDITOR_POST_UX_START -->.*?<!-- ENIX_EDITOR_POST_UX_END -->~s', $snippet, $content, 1, $replaced);
    if ($patched === null) {
        $patched = $content;
        $replaced = 0;
    }

    if ($replaced < 1) {
        if (stripos($patched, '</head>') !== false) {
            $patched = preg_replace('~</head>~i', $snippet . "\n</head>", $patched, 1);
        } elseif (stripos($patched, '</body>') !== false) {
            $patched = preg_replace('~</body>~i', $snippet . "\n</body>", $patched, 1);
        } elseif ($allowAppend) {
            $patched = rtrim($patched) . enix_editor_post_ux_safe_snippet_for_append($patched, $snippet) . "\n";
        } else {
            return ['status' => 'not-html'];
        }
    }

    if ($patched === $content) {
        return ['status' => 'unchanged'];
    }

    $backupDir = dirname(__DIR__) . '/backups/editor_post_ux_hardfix_' . date('Ymd_His');
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    if (is_dir($backupDir)) {
        @file_put_contents($backupDir . '/' . str_replace(['/', '\\'], '__', enix_editor_post_ux_rel(dirname(__DIR__, 2), $file)) . '.bak', $content);
    }

    if (file_put_contents($file, $patched) === false) {
        return ['status' => 'write-failed'];
    }
    return ['status' => $replaced ? 'replaced' : 'inserted'];
}

$targets = [];
foreach ($explicitTargets as $relative) {
    $targets[$relative] = ['file' => $root . '/' . $relative, 'allowAppend' => true];
}

$scanDirs = [
    $root . '/admin/views',
    $root . '/admin/templates',
    $root . '/admin/includes',
];
foreach ($scanDirs as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $item) {
        if (!$item->isFile() || strtolower($item->getExtension()) !== 'php') {
            continue;
        }
        $file = $item->getPathname();
        $relative = enix_editor_post_ux_rel($root, $file);
        if (isset($targets[$relative])) {
            continue;
        }
        $probe = (string) @file_get_contents($file, false, null, 0, 65536);
        if (enix_editor_post_ux_is_probable_layout($relative, strtolower($probe))) {
            $targets[$relative] = ['file' => $file, 'allowAppend' => false];
        }
    }
}

$changed = [];
$skipped = [];
foreach ($targets as $relative => $meta) {
    $result = enix_editor_post_ux_patch_file($meta['file'], $snippet, (bool) $meta['allowAppend']);
    if (in_array($result['status'], ['inserted', 'replaced'], true)) {
        $changed[$relative] = $result['status'];
    } else {
        $skipped[$relative] = $result['status'];
    }
}

$assets = [
    'admin/assets/js/enix-editor-post-ux.js',
    'admin/assets/css/enix-editor-post-ux.css',
];
foreach ($assets as $relative) {
    if (!is_file($root . '/' . $relative)) {
        $skipped[$relative] = 'asset-missing-after-update';
    }
}

$logDir = $root . '/data/logs';
if (is_dir($logDir) || @mkdir($logDir, 0755, true)) {
    $record = [
        'migration' => '061_editor_post_ux_hard_apply',
        'version' => $version,
        'changed' => $changed,
        'skipped' => $skipped,
        'time' => date('c'),
    ];
    @file_put_contents($logDir . '/editor_post_ux_hardfix.log', json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL, FILE_APPEND);
}

return true;

<?php
/**
 * EnixCMS 2.3.43 — Modern Portal post restore + media cards.
 * Возвращает полной новости поведение единого контентного блока, убирает настройки полной новости
 * из админки и нормализует карточки медиа в быстрой правке.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/modern_portal_post_restore_media_cards_2343_' . date('Ymd_His');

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

$patchSettingsController = static function (string $file) use ($writeFile): void {
    if (!is_file($file)) {
        return;
    }

    $c = (string)file_get_contents($file);
    $original = $c;

    // Убрать передачу options для всех экспериментальных настроек полной новости.
    foreach ([
        'fullPostLayoutOptions',
        'fullPostBlockModeOptions',
        'fullPostRelatedBlockOptions',
        'fullPostRelatedColumnsOptions',
        'fullPostRelatedLimitOptions',
    ] as $key) {
        $c = preg_replace("/^\\s*'" . preg_quote($key, '/') . "'\\s*=>\\s*[^\n]+,\\s*\\R/m", '', $c) ?? $c;
    }

    // Убрать сохранение настроек полной новости.
    foreach ([
        'full_post_layout',
        'full_post_tags_block',
        'full_post_share_block',
        'full_post_navigation_block',
        'full_post_related_block',
        'full_post_related_columns',
        'full_post_related_limit',
    ] as $key) {
        $c = preg_replace('/^\\s*\'' . preg_quote($key, '/') . '\'\\s*=>\\s*\\$this->enum\([^\n]+\),\\s*\\R/m', '', $c) ?? $c;
        $c = preg_replace("/^\\s*'" . preg_quote($key, '/') . "'\\s*=>\\s*\\(string\\)\\([^\n]+\),\\s*\\R/m", '', $c) ?? $c;
    }

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$patchSettingsView = static function (string $file) use ($writeFile): void {
    if (!is_file($file)) {
        return;
    }

    $c = (string)file_get_contents($file);
    $original = $c;

    // Убрать переменные options.
    foreach ([
        'fullPostLayoutOptions',
        'fullPostBlockModeOptions',
        'fullPostRelatedBlockOptions',
        'fullPostRelatedColumnsOptions',
        'fullPostRelatedLimitOptions',
    ] as $var) {
        $c = preg_replace('/^\\$' . preg_quote($var, '/') . '\\s*=.*?;\\s*\\R/m', '', $c) ?? $c;
    }

    // Убрать select-строки полной новости.
    foreach ([
        'full_post_layout',
        'full_post_tags_block',
        'full_post_share_block',
        'full_post_navigation_block',
        'full_post_related_block',
        'full_post_related_columns',
        'full_post_related_limit',
    ] as $name) {
        $c = preg_replace('/^\\s*<\\?=\\s*\\$select\\(\'' . preg_quote($name, '/') . '\'.*?\\?>\\s*\\R/m', '', $c) ?? $c;
    }

    // Убрать подсказки/уведомления, добавленные экспериментальными релизами full post.
    $c = preg_replace('/\\s*<div class="settings-row"><div class="settings-label"><\/div><div class="settings-control"><div style="padding:10px 12px;border:1px solid #dbeafe;.*?(?:Полная новость|Сводка|Похожие новости).*?<\/div><\/div><\/div>\\s*/su', "\n", $c) ?? $c;

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$patchSettingsController($root . '/admin/controllers/SettingsController.php');
$patchSettingsView($root . '/admin/views/settings/index.php');

// Очистить кеш шаблонов/данных, чтобы обновленная полная новость и форма быстрой правки подхватились сразу.
foreach ([$root . '/cache/templates', $root . '/cache/data'] as $cacheDir) {
    if (!is_dir($cacheDir)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cacheDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) {
        if ($item->isFile()) {
            @unlink($item->getPathname());
        }
    }
}

return true;

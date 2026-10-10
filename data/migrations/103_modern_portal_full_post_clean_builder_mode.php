<?php
/**
 * EnixCMS 2.3.42 — Modern Portal full post clean builder mode.
 * Убирает настройку вариантов полной новости, оставляет полную новость под конструктором макета,
 * убирает «Сводку», делает доп. блоки компактными и безопасно настраиваемыми.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/modern_portal_full_post_clean_builder_2342_' . date('Ymd_His');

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

    // Убрать из передачи в view настройку «Вид полной новости» и старые настройки сетки похожих.
    $c = preg_replace("/^\s*'fullPostLayoutOptions'\s*=>\s*\$this->getFullPostLayoutOptions\(\),\s*\R/m", '', $c) ?? $c;
    $c = preg_replace("/^\s*'fullPostRelatedColumnsOptions'\s*=>\s*\$this->getFullPostRelatedColumnsOptions\(\),\s*\R/m", '', $c) ?? $c;
    $c = preg_replace("/^\s*'fullPostRelatedLimitOptions'\s*=>\s*\$this->getFullPostRelatedLimitOptions\(\),\s*\R/m", '', $c) ?? $c;

    if (strpos($c, "'fullPostRelatedBlockOptions'") === false) {
        $needle = "            'fullPostBlockModeOptions' => \$this->getFullPostBlockModeOptions(),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "            'fullPostRelatedBlockOptions' => \$this->getFullPostBlockModeOptions(),\n", $c);
        }
    }

    // Убрать сохранение скрытой настройки вида полной новости и старых настроек количества/колонок.
    $c = preg_replace("/^\s*'full_post_layout'\s*=>\s*\$this->enum\([^\n]+\),\s*\R/m", '', $c) ?? $c;
    $c = preg_replace("/^\s*'full_post_related_columns'\s*=>\s*\$this->enum\([^\n]+\),\s*\R/m", '', $c) ?? $c;
    $c = preg_replace("/^\s*'full_post_related_limit'\s*=>\s*\$this->enum\([^\n]+\),\s*\R/m", '', $c) ?? $c;

    if (strpos($c, "'full_post_related_block' =>") === false) {
        $needle = "            'full_post_navigation_block' => \$this->enum(\$post, 'full_post_navigation_block', array_keys(\$this->getFullPostBlockModeOptions()), 'show'),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, str_replace("'show')", "'hide')", $needle) . "            'full_post_related_block' => \$this->enum(\$post, 'full_post_related_block', array_keys(\$this->getFullPostBlockModeOptions()), 'show'),\n", $c);
        } else {
            $needle = "            'full_post_share_block' => \$this->enum(\$post, 'full_post_share_block', array_keys(\$this->getFullPostBlockModeOptions()), 'show'),\n";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $needle
                    . "            'full_post_navigation_block' => \$this->enum(\$post, 'full_post_navigation_block', array_keys(\$this->getFullPostBlockModeOptions()), 'hide'),\n"
                    . "            'full_post_related_block' => \$this->enum(\$post, 'full_post_related_block', array_keys(\$this->getFullPostBlockModeOptions()), 'show'),\n", $c);
            }
        }
    } else {
        // Навигация по полной новости спорная, поэтому новый дефолт — скрывать.
        $c = str_replace("'full_post_navigation_block', array_keys(\$this->getFullPostBlockModeOptions()), 'show')", "'full_post_navigation_block', array_keys(\$this->getFullPostBlockModeOptions()), 'hide')", $c);
    }

    // Убрать подстановку скрытых значений в форму.
    $c = preg_replace("/^\s*'full_post_layout'\s*=>\s*\(string\)\([^\n]+\),\s*\R/m", '', $c) ?? $c;
    $c = preg_replace("/^\s*'full_post_related_columns'\s*=>\s*\(string\)\([^\n]+\),\s*\R/m", '', $c) ?? $c;
    $c = preg_replace("/^\s*'full_post_related_limit'\s*=>\s*\(string\)\([^\n]+\),\s*\R/m", '', $c) ?? $c;

    if (strpos($c, "'full_post_related_block' => (string)(\$this->config['full_post_related_block']") === false) {
        $needle = "                'full_post_navigation_block' => (string)(\$this->config['full_post_navigation_block'] ?? 'show'),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, "                'full_post_navigation_block' => (string)(\$this->config['full_post_navigation_block'] ?? 'hide'),\n"
                . "                'full_post_related_block' => (string)(\$this->config['full_post_related_block'] ?? 'show'),\n", $c);
        } else {
            $needle = "                'full_post_share_block' => (string)(\$this->config['full_post_share_block'] ?? 'show'),\n";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $needle
                    . "                'full_post_navigation_block' => (string)(\$this->config['full_post_navigation_block'] ?? 'hide'),\n"
                    . "                'full_post_related_block' => (string)(\$this->config['full_post_related_block'] ?? 'show'),\n", $c);
            }
        }
    } else {
        $c = str_replace("\$this->config['full_post_navigation_block'] ?? 'show'", "\$this->config['full_post_navigation_block'] ?? 'hide'", $c);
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

    // Убрать переменные старых вариантов полной новости и сетки похожих.
    $c = preg_replace('/^\$fullPostLayoutOptions\s*=.*?;\s*\R/m', '', $c) ?? $c;
    $c = preg_replace('/^\$fullPostRelatedColumnsOptions\s*=.*?;\s*\R/m', '', $c) ?? $c;
    $c = preg_replace('/^\$fullPostRelatedLimitOptions\s*=.*?;\s*\R/m', '', $c) ?? $c;

    if (strpos($c, '$fullPostRelatedBlockOptions') === false) {
        $needle = "\$fullPostBlockModeOptions = \$fullPostBlockModeOptions ?? ['auto' => 'Авто', 'show' => 'Показывать', 'hide' => 'Скрывать'];\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "\$fullPostRelatedBlockOptions = \$fullPostRelatedBlockOptions ?? \$fullPostBlockModeOptions;\n", $c);
        }
    }

    // Убрать строки формы.
    $c = preg_replace('/^\s*<\?=\s*\$select\(\'full_post_layout\'.*?\?>\s*\R/m', '', $c) ?? $c;
    $c = preg_replace('/^\s*<\?=\s*\$select\(\'full_post_related_columns\'.*?\?>\s*\R/m', '', $c) ?? $c;
    $c = preg_replace('/^\s*<\?=\s*\$select\(\'full_post_related_limit\'.*?\?>\s*\R/m', '', $c) ?? $c;

    // Убрать старую подсказку про «Сводку», если она была добавлена 2.3.40.
    $c = preg_replace('/\s*<div class="settings-row"><div class="settings-label"><\/div><div class="settings-control"><div style="padding:10px 12px;border:1px solid #dbeafe;.*?Дополнительные блоки можно скрыть здесь\.<\/div><\/div><\/div>\s*/s', "\n", $c) ?? $c;

    if (strpos($c, "full_post_related_block") === false) {
        $insert = "            <?= \$select('full_post_related_block', 'Похожие новости в полной новости', \$news, \$fullPostRelatedBlockOptions) ?>\n"
            . "            <div class=\"settings-row\"><div class=\"settings-label\"></div><div class=\"settings-control\"><div style=\"padding:10px 12px;border:1px solid #dbeafe;border-radius:10px;background:#eff6ff;color:#1e3a8a;font-size:13px;line-height:1.5;\">Полная новость Modern Portal подчиняется конструктору макета. Блок «Сводка» удалён полностью. Похожие новости выводятся одной строкой из 4 компактных плиток; навигацию обычно лучше держать скрытой, так как похожие материалы полезнее.</div></div></div>\n";
        $needle = "            <?= \$select('full_post_navigation_block', 'Навигация предыдущая / следующая', \$news, \$fullPostBlockModeOptions) ?>\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . $insert, $c);
        } else {
            $needle = "            <?= \$select('full_post_share_block', 'Поделиться в полной новости', \$news, \$fullPostBlockModeOptions) ?>\n";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $needle
                    . "            <?= \$select('full_post_navigation_block', 'Навигация предыдущая / следующая', \$news, \$fullPostBlockModeOptions) ?>\n"
                    . $insert, $c);
            }
        }
    }

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$patchSettingsController($root . '/admin/controllers/SettingsController.php');
$patchSettingsView($root . '/admin/views/settings/index.php');

// Очистить кэш, чтобы новая разметка и настройки подхватились сразу.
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

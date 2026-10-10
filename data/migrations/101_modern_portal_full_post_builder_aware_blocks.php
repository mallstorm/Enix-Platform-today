<?php
/**
 * EnixCMS 2.3.40 — Modern Portal full post builder-aware blocks.
 * Убирает отдельный блок «Сводка», переносит рейтинг в meta-шапку новости
 * и добавляет настройки доп. блоков полной новости и похожих материалов.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/modern_portal_full_post_builder_aware_2340_' . date('Ymd_His');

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

    // Передать новые списки вариантов в view.
    if (strpos($c, "'fullPostBlockModeOptions'") === false) {
        $needle = "            'fullPostLayoutOptions' => \$this->getFullPostLayoutOptions(),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle
                . "            'fullPostBlockModeOptions' => \$this->getFullPostBlockModeOptions(),\n"
                . "            'fullPostRelatedColumnsOptions' => \$this->getFullPostRelatedColumnsOptions(),\n"
                . "            'fullPostRelatedLimitOptions' => \$this->getFullPostRelatedLimitOptions(),\n", $c);
        }
    }

    // Принять новые значения из POST.
    if (strpos($c, "'full_post_tags_block' =>") === false) {
        $needle = "            'full_post_layout' => \$this->enum(\$post, 'full_post_layout', array_keys(\$this->getFullPostLayoutOptions()), 'auto'),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle
                . "            'full_post_tags_block' => \$this->enum(\$post, 'full_post_tags_block', array_keys(\$this->getFullPostBlockModeOptions()), 'show'),\n"
                . "            'full_post_share_block' => \$this->enum(\$post, 'full_post_share_block', array_keys(\$this->getFullPostBlockModeOptions()), 'show'),\n"
                . "            'full_post_navigation_block' => \$this->enum(\$post, 'full_post_navigation_block', array_keys(\$this->getFullPostBlockModeOptions()), 'show'),\n"
                . "            'full_post_related_columns' => \$this->enum(\$post, 'full_post_related_columns', array_keys(\$this->getFullPostRelatedColumnsOptions()), 'auto'),\n"
                . "            'full_post_related_limit' => \$this->enum(\$post, 'full_post_related_limit', array_keys(\$this->getFullPostRelatedLimitOptions()), '6'),\n", $c);
        }
    }

    // Подставить текущие значения в форму настроек.
    if (strpos($c, "'full_post_tags_block' => (string)(\$this->config['full_post_tags_block']") === false) {
        $needle = "                'full_post_layout' => (string)(\$this->config['full_post_layout'] ?? 'auto'),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle
                . "                'full_post_tags_block' => (string)(\$this->config['full_post_tags_block'] ?? 'show'),\n"
                . "                'full_post_share_block' => (string)(\$this->config['full_post_share_block'] ?? 'show'),\n"
                . "                'full_post_navigation_block' => (string)(\$this->config['full_post_navigation_block'] ?? 'show'),\n"
                . "                'full_post_related_columns' => (string)(\$this->config['full_post_related_columns'] ?? 'auto'),\n"
                . "                'full_post_related_limit' => (string)(\$this->config['full_post_related_limit'] ?? '6'),\n", $c);
        }
    }

    // Методы со списками вариантов.
    if (strpos($c, 'function getFullPostBlockModeOptions') === false) {
        $method = <<<'PHP_METHOD'

    /**
     * @return array<string,string>
     */
    private function getFullPostBlockModeOptions(): array
    {
        return [
            'auto' => 'Авто',
            'show' => 'Показывать',
            'hide' => 'Скрывать',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getFullPostRelatedColumnsOptions(): array
    {
        return [
            'auto' => 'Авто по шаблону',
            '1' => '1 в строку',
            '2' => '2 в строку',
            '3' => '3 в строку',
            '4' => '4 в строку',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getFullPostRelatedLimitOptions(): array
    {
        return [
            '3' => '3 материала',
            '4' => '4 материала',
            '6' => '6 материалов',
            '8' => '8 материалов',
            '12' => '12 материалов',
        ];
    }
PHP_METHOD;
        $needle = "    private function getFullPostLayoutOptions(): array\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $method . "\n" . $needle, $c);
        } else {
            $needle = "    private function getHomeNewsLayoutOptions(): array\n";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $method . "\n" . $needle, $c);
            } else {
                $c .= $method . "\n";
            }
        }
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

    if (strpos($c, '$fullPostBlockModeOptions') === false) {
        $needle = "\$fullPostLayoutOptions = \$fullPostLayoutOptions ?? ['auto' => 'Авто по шаблону', 'portal_article' => 'Портальная статья', 'clean_article' => 'Чистая статья', 'magazine_article' => 'Журнальная статья', 'classic_article' => 'Классическая новость'];\n";
        $insert = "\$fullPostBlockModeOptions = \$fullPostBlockModeOptions ?? ['auto' => 'Авто', 'show' => 'Показывать', 'hide' => 'Скрывать'];\n"
            . "\$fullPostRelatedColumnsOptions = \$fullPostRelatedColumnsOptions ?? ['auto' => 'Авто по шаблону', '1' => '1 в строку', '2' => '2 в строку', '3' => '3 в строку', '4' => '4 в строку'];\n"
            . "\$fullPostRelatedLimitOptions = \$fullPostRelatedLimitOptions ?? ['3' => '3 материала', '4' => '4 материала', '6' => '6 материалов', '8' => '8 материалов', '12' => '12 материалов'];\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . $insert, $c);
        } else {
            $needle = "\$homeNewsLayoutOptions = \$homeNewsLayoutOptions ??";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $insert . $needle, $c);
            }
        }
    }

    if (strpos($c, "full_post_tags_block") === false) {
        $insert = "            <?= \$select('full_post_tags_block', 'Темы материала в полной новости', \$news, \$fullPostBlockModeOptions) ?>\n"
            . "            <?= \$select('full_post_share_block', 'Поделиться в полной новости', \$news, \$fullPostBlockModeOptions) ?>\n"
            . "            <?= \$select('full_post_navigation_block', 'Навигация предыдущая / следующая', \$news, \$fullPostBlockModeOptions) ?>\n"
            . "            <?= \$select('full_post_related_columns', 'Похожие новости в строку', \$news, \$fullPostRelatedColumnsOptions) ?>\n"
            . "            <?= \$select('full_post_related_limit', 'Количество похожих новостей', \$news, \$fullPostRelatedLimitOptions) ?>\n"
            . "            <div class=\"settings-row\"><div class=\"settings-label\"></div><div class=\"settings-control\"><div style=\"padding:10px 12px;border:1px solid #dbeafe;border-radius:10px;background:#eff6ff;color:#1e3a8a;font-size:13px;line-height:1.5;\">Блок «Сводка» в modern_portal больше не выводится: дата, категория, автор, рейтинг и просмотры находятся в шапке полной новости. Дополнительные блоки можно скрыть здесь.</div></div></div>\n";

        $needle = "            <?= \$select('full_post_layout', 'Вид полной новости', \$news, \$fullPostLayoutOptions) ?>\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . $insert, $c);
        }
    }

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$patchSettingsController($root . '/admin/controllers/SettingsController.php');
$patchSettingsView($root . '/admin/views/settings/index.php');

// Очистить кэш, чтобы новый post.php подхватился сразу.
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

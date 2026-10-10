<?php
/**
 * EnixCMS 2.3.31 — Home news layout variants.
 * Добавляет 8 вариантов отображения главной ленты новостей и настройку в Админке → Настройки → Новости.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/home_news_layout_variants_2331_' . date('Ymd_His');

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

    // Добавить список вариантов в данные view.
    if (strpos($c, "'homeNewsLayoutOptions'") === false) {
        $needle = "            'homeModes' => \$this->getHomeModes(),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "            'homeNewsLayoutOptions' => \$this->getHomeNewsLayoutOptions(),\n", $c);
        }
    }

    // Добавить значение в normalizePostedGroups/news.
    if (strpos($c, "'home_news_layout' => \$this->enum") === false) {
        $needle = "            'home_hero_enabled' => \$this->bool(\$post, 'home_hero_enabled'),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "            'home_news_layout' => \$this->enum(\$post, 'home_news_layout', array_keys(\$this->getHomeNewsLayoutOptions()), 'auto'),\n", $c);
        }
    }

    // Добавить значение в defaults/buildSettings.
    if (strpos($c, "'home_news_layout' => (string)(\$this->config['home_news_layout'] ?? 'auto')") === false) {
        $needle = "                'home_hero_enabled' => !empty(\$this->config['home_hero_enabled']),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "                'home_news_layout' => (string)(\$this->config['home_news_layout'] ?? 'auto'),\n", $c);
        }
    }

    // Добавить метод getHomeNewsLayoutOptions перед getNewsNavigationOptions.
    if (strpos($c, 'function getHomeNewsLayoutOptions') === false) {
        $method = <<<'PHP_METHOD'

    /**
     * @return array<string,string>
     */
    private function getHomeNewsLayoutOptions(): array
    {
        return [
            'auto' => 'Авто по шаблону',
            'one_column' => '1 новость в строке',
            'two_columns' => '2 новости в строку',
            'three_compact' => '3 компактные карточки',
            'classic_list' => 'Классическая лента',
            'magazine' => 'Журнальная витрина',
            'newspaper' => 'Газетная раскладка',
            'mosaic' => 'Мозаика',
            'minimal' => 'Минималистичная лента',
        ];
    }
PHP_METHOD;
        $needle = "    private function getNewsNavigationOptions(): array\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $method . "\n" . $needle, $c);
        } else {
            $c .= $method . "\n";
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

    if (strpos($c, '$homeNewsLayoutOptions') === false) {
        $needle = "\$homeModes = \$homeModes ?? ['posts' => 'Новости'];\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "\$homeNewsLayoutOptions = \$homeNewsLayoutOptions ?? ['auto' => 'Авто по шаблону', 'one_column' => '1 новость в строке', 'two_columns' => '2 новости в строку', 'three_compact' => '3 компактные карточки', 'classic_list' => 'Классическая лента', 'magazine' => 'Журнальная витрина', 'newspaper' => 'Газетная раскладка', 'mosaic' => 'Мозаика', 'minimal' => 'Минималистичная лента'];\n", $c);
        }
    }

    if (strpos($c, "'home_news_layout'") === false && strpos($c, 'home_news_layout') === false) {
        $needle = "            <?= \$toggleHint('home_hero_enabled', 'Показывать Hero-блок на главной', 'Если выключить — верхний промо-блок главной не выводится, а страница сразу начинается с ленты/контента.', \$news) ?>\n";
        $insert = $needle . "            <?= \$select('home_news_layout', 'Вид главной ленты', \$news, \$homeNewsLayoutOptions) ?>\n" .
            "            <div class=\"settings-row\"><div class=\"settings-label\"></div><div class=\"settings-control\"><div style=\"padding:10px 12px;border:1px solid #dbeafe;border-radius:10px;background:#eff6ff;color:#1e3a8a;font-size:13px;line-height:1.5;\">Настройка меняет только представление публикаций на главной странице стандартных шаблонов. Разметка карточек, пагинация, категории и сами публикации не меняются.</div></div></div>\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $insert, $c);
        }
    }

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$patchSettingsController($root . '/admin/controllers/SettingsController.php');
$patchSettingsView($root . '/admin/views/settings/index.php');


// Очистить кэш шаблонов, чтобы главная сразу подхватила новый home.php/standard.css.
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

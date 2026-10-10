<?php
/**
 * EnixCMS 2.3.39 — Modern Portal full post layouts.
 * Добавляет настройку «Вид полной новости» и включает новый refactor post.php для шаблона modern_portal.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/modern_portal_full_post_layouts_2339_' . date('Ymd_His');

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

    // Передать варианты в view.
    if (strpos($c, "'fullPostLayoutOptions'") === false) {
        $needle = "            'homeNewsLayoutOptions' => \$this->getHomeNewsLayoutOptions(),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "            'fullPostLayoutOptions' => \$this->getFullPostLayoutOptions(),\n", $c);
        } else {
            $needle = "            'homeModes' => \$this->getHomeModes(),\n";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $needle . "            'fullPostLayoutOptions' => \$this->getFullPostLayoutOptions(),\n", $c);
            }
        }
    }

    // Принять значение из POST.
    if (strpos($c, "'full_post_layout' => \$this->enum") === false) {
        $needle = "            'home_news_layout' => \$this->enum(\$post, 'home_news_layout', array_keys(\$this->getHomeNewsLayoutOptions()), 'auto'),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "            'full_post_layout' => \$this->enum(\$post, 'full_post_layout', array_keys(\$this->getFullPostLayoutOptions()), 'auto'),\n", $c);
        } else {
            $needle = "            'home_hero_enabled' => \$this->bool(\$post, 'home_hero_enabled'),\n";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $needle . "            'full_post_layout' => \$this->enum(\$post, 'full_post_layout', array_keys(\$this->getFullPostLayoutOptions()), 'auto'),\n", $c);
            }
        }
    }

    // Подставить текущее значение в форму настроек.
    if (strpos($c, "'full_post_layout' => (string)(\$this->config['full_post_layout'] ?? 'auto')") === false) {
        $needle = "                'home_news_layout' => (string)(\$this->config['home_news_layout'] ?? 'auto'),\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "                'full_post_layout' => (string)(\$this->config['full_post_layout'] ?? 'auto'),\n", $c);
        } else {
            $needle = "                'home_hero_enabled' => !empty(\$this->config['home_hero_enabled']),\n";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $needle . "                'full_post_layout' => (string)(\$this->config['full_post_layout'] ?? 'auto'),\n", $c);
            }
        }
    }

    // Метод со списком вариантов.
    if (strpos($c, 'function getFullPostLayoutOptions') === false) {
        $method = <<<'PHP_METHOD'

    /**
     * @return array<string,string>
     */
    private function getFullPostLayoutOptions(): array
    {
        return [
            'auto' => 'Авто по шаблону',
            'portal_article' => 'Портальная статья',
            'clean_article' => 'Чистая статья',
            'magazine_article' => 'Журнальная статья',
            'classic_article' => 'Классическая новость',
        ];
    }
PHP_METHOD;
        $needle = "    private function getNewsNavigationOptions(): array\n";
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

    if (strpos($c, '$fullPostLayoutOptions') === false) {
        $needle = "\$homeNewsLayoutOptions = \$homeNewsLayoutOptions ?? ['auto' => 'Авто по шаблону', 'one_column' => '1 новость в строке', 'two_columns' => '2 новости в строку', 'three_compact' => '3 компактные карточки', 'classic_list' => 'Классическая лента', 'magazine' => 'Журнальная витрина', 'newspaper' => 'Газетная раскладка', 'mosaic' => 'Мозаика', 'minimal' => 'Минималистичная лента'];\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . "\$fullPostLayoutOptions = \$fullPostLayoutOptions ?? ['auto' => 'Авто по шаблону', 'portal_article' => 'Портальная статья', 'clean_article' => 'Чистая статья', 'magazine_article' => 'Журнальная статья', 'classic_article' => 'Классическая новость'];\n", $c);
        } else {
            $needle = "\$homeModes = \$homeModes ?? ['posts' => 'Новости'];\n";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $needle . "\$fullPostLayoutOptions = \$fullPostLayoutOptions ?? ['auto' => 'Авто по шаблону', 'portal_article' => 'Портальная статья', 'clean_article' => 'Чистая статья', 'magazine_article' => 'Журнальная статья', 'classic_article' => 'Классическая новость'];\n", $c);
            }
        }
    }

    if (strpos($c, 'full_post_layout') === false) {
        $insert = "            <?= \$select('full_post_layout', 'Вид полной новости', \$news, \$fullPostLayoutOptions) ?>\n" .
            "            <div class=\"settings-row\"><div class=\"settings-label\"></div><div class=\"settings-control\"><div style=\"padding:10px 12px;border:1px solid #dbeafe;border-radius:10px;background:#eff6ff;color:#1e3a8a;font-size:13px;line-height:1.5;\">Настройка управляет представлением полной новости. Сейчас полноценно используется шаблоном modern_portal, остальные шаблоны остаются в своём классическом виде.</div></div></div>\n";

        $needle = "            <?= \$select('home_news_layout', 'Вид главной ленты', \$news, \$homeNewsLayoutOptions) ?>\n";
        if (strpos($c, $needle) !== false) {
            $c = str_replace($needle, $needle . $insert, $c);
        } else {
            $needle = "            <?= \$toggleHint('home_hero_enabled', 'Показывать Hero-блок на главной', 'Если выключить — верхний промо-блок главной не выводится, а страница сразу начинается с ленты/контента.', \$news) ?>\n";
            if (strpos($c, $needle) !== false) {
                $c = str_replace($needle, $needle . $insert, $c);
            }
        }
    }

    if ($c !== $original) {
        $writeFile($file, $c);
    }
};

$patchSettingsController($root . '/admin/controllers/SettingsController.php');
$patchSettingsView($root . '/admin/views/settings/index.php');

// Очистить кэш, чтобы post.php и theme.css подхватились сразу.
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

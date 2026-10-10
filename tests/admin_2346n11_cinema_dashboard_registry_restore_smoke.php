<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$registry = (string) file_get_contents($root . '/core/Modules/TemplateContentRegistry.php');

$needles = [
    "'cinema_catalog' => [",
    "self::quickAction('Добавить фильм'",
    "self::quickAction('Источник плеера'",
    "self::stat('Фильмы и сериалы'",
    "self::stat('Источники плеера'",
    "Последние фильмы и сериалы",
    "Облачное Резервирование",
];

foreach ($needles as $needle) {
    if (strpos($registry, $needle) === false) {
        fwrite(STDERR, "Cinema dashboard registry restore smoke failed: missing {$needle}\n");
        exit(1);
    }
}

if (strpos($registry, 'Облачные резервные копии') !== false) {
    fwrite(STDERR, "Cinema dashboard registry restore smoke failed: old cloud backup label returned\n");
    exit(1);
}

echo "admin 2.3.46n11 cinema dashboard registry restore smoke ok\n";

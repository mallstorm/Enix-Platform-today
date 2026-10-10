<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$registryFile = $root . '/core/Modules/TemplateContentRegistry.php';
$source = (string)file_get_contents($registryFile);

$needles = [
    'if (isset($profiles[$slug]))',
    "'cinema_catalog' => [",
    "self::item('Обзор витрины'",
    "self::item('Фильмы и сериалы'",
    "self::item('Плеер и источники'",
    "self::quickAction('Добавить фильм'",
    "self::stat('Фильмы и сериалы'",
    "Облачное Резервирование",
];

foreach ($needles as $needle) {
    if (strpos($source, $needle) === false) {
        fwrite(STDERR, "Template registry profile override smoke failed: missing {$needle}\n");
        exit(1);
    }
}

echo "admin 2.3.46n12 template registry profile override smoke ok\n";

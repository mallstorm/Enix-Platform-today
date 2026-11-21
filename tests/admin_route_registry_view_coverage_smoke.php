<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Security/AdminRouteRegistry.php';

use Enix\Security\AdminRouteRegistry;

$reflection = new ReflectionClass(AdminRouteRegistry::class);
$constants = $reflection->getConstants();
$known = [];

foreach (['READ_ONLY', 'FORM_ACTIONS', 'MUTATION_ONLY'] as $name) {
    foreach ((array)($constants[$name] ?? []) as $action) {
        $known[(string)$action] = true;
    }
}
foreach ((array)($constants['CONTROLLER_MUTATION_ONLY'] ?? []) as $actions) {
    foreach ((array)$actions as $action) {
        $known[(string)$action] = true;
    }
}

$adminRoot = dirname(__DIR__) . '/admin';
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($adminRoot, FilesystemIterator::SKIP_DOTS)
);
$references = [];

foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $source = file_get_contents($file->getPathname());
    if (!is_string($source) || $source === '') {
        continue;
    }
    preg_match_all(
        '/(?:[?&]action=|name=["\']action["\']\s+value=["\'])([A-Za-z_][A-Za-z0-9_]*)/',
        $source,
        $matches
    );
    foreach ($matches[1] ?? [] as $action) {
        $references[(string)$action][] = str_replace('\\', '/', substr($file->getPathname(), strlen(dirname(__DIR__)) + 1));
    }
}

$missing = [];
foreach ($references as $action => $files) {
    if (!isset($known[$action])) {
        $missing[$action] = array_values(array_unique($files));
    }
}

if ($missing !== []) {
    foreach ($missing as $action => $files) {
        fwrite(STDERR, $action . ': ' . implode(', ', $files) . PHP_EOL);
    }
    exit(1);
}

echo 'admin route registry view coverage: OK (' . count($references) . " actions)\n";

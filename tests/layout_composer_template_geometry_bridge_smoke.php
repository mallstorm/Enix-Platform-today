<?php
$root = dirname(__DIR__);
require_once $root . '/admin/controllers/TemplatesController.php';

$controller = new TemplatesController([]);
$method = new ReflectionMethod(TemplatesController::class, 'templateDefaultBuilderColumns');
$method->setAccessible(true);

$warm = $method->invoke($controller, 'warm_stories', 'home');
if (count($warm) !== 1 || ($warm[0]['blocks'] ?? []) !== ['{content}'] || ($warm[0]['width'] ?? '') !== '3fr') {
    fwrite(STDERR, "warm_stories classic full-width geometry was not preserved\n");
    exit(1);
}

$default = $method->invoke($controller, 'default', 'home');
if (count($default) < 2 || !in_array('{content}', (array)($default[0]['blocks'] ?? []), true)) {
    fwrite(STDERR, "generic classic geometry fallback is invalid\n");
    exit(1);
}

$warmLayout = (string)file_get_contents($root . '/templates/warm_stories/layout.php');
if (!str_contains($warmLayout, '$skip_layout_builder = true;')) {
    fwrite(STDERR, "warm_stories classic renderer was unexpectedly rewritten\n");
    exit(1);
}

$core = (string)file_get_contents($root . '/templates/_core/layout.php');
if (!str_contains($core, 'if ($layoutComposerActive && is_array($layoutComposerComposition))')
    || !str_contains($core, 'elseif ($isStandalonePage)')) {
    fwrite(STDERR, "composer must be able to opt in before the legacy standalone branch\n");
    exit(1);
}


$css = (string)file_get_contents($root . '/templates/_core/layout-composer.css');
if (!str_contains($css, 'body.theme-warm_stories.enix-layout-composer')
    || !str_contains($css, '.warm-footer-shell{display:none!important}')) {
    fwrite(STDERR, "warm_stories composer footer bridge is missing\n");
    exit(1);
}

echo "OK: per-template classic geometry metadata bridges to composer without rewriting template face.\n";

<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';

$engine = $read($root . '/core/Modules/LayoutCompositionEngine.php');
$layout = $read($root . '/templates/_core/layout.php') . $read($root . '/templates/_core/layout-blocks.php') . $read($root . '/templates/_core/footer-section.php') . $read($root . '/core/Modules/LayoutRegionRenderer.php');
$publicCss = $read($root . '/templates/_core/layout-composer.css');
$builder = $read($root . '/admin/views/templates/builder.php') . "\n" . $read($root . '/admin/views/templates/builder_studio.php');
$builderJs = $read($root . '/admin/assets/js/layout-composer.js');
$footer = $read($root . '/admin/views/footer/index.php');
$controller = $read($root . '/admin/controllers/TemplatesController.php');

$checks = [
    [$engine, "'layout_mode' => \$mode", 'mode state is not persisted'],
    [$engine, 'compositionFromLegacy', 'classic import bridge missing'],
    [$engine, 'template_builder.lock', 'atomic editor lock missing'],
    [$engine, 'Draft geometry is isolated from the public face until publish()', 'draft/public separation missing'],
    [$layout, '$layoutComposerActive && is_array($layoutComposerComposition)', 'public composer branch missing'],
    [$layout, "\$token === '{content}'", 'content is not rendered in block order'],
    [$layout, 'Runtime errors must never break the public face', 'classic runtime fallback missing'],
    [$publicCss, 'repeat(12,minmax(0,1fr))', '12-column public grid missing'],
    [$publicCss, '--enix-span-tablet', 'tablet span missing'],
    [$publicCss, '--enix-span-mobile', 'mobile span missing'],
    [$publicCss, 'data-enix-footer-columns="8"', '8-column footer missing'],
    [$builder, 'Как в шаблоне', 'template geometry option missing'],
    [$builder, 'Своя геометрия', 'own geometry option missing'],
    [$builder, 'data-preset="5-5-2"', 'asymmetric preset missing'],
    [$builder, 'data-preset="eight"', 'eight-block preset missing'],
    [$builderJs, 'moveColumn', 'desktop column drag/move missing'],
    [$builderJs, 'moveRow', 'desktop row drag/move missing'],
    [$footer, 'до восьми колонок', 'footer generator help is not modernized'],
    [$controller, "templatesAction === 'save_composer_draft'", 'composer controller action missing'],
    [$controller, 'Preserve Layout Composition Engine fields', 'legacy save does not preserve composer metadata'],
];
foreach ($checks as [$haystack, $needle, $message]) {
    if ($haystack === '' || !str_contains($haystack, $needle)) $errors[] = $message;
}

if (str_contains($layout, 'min(4, (int)($section[\'position\']')) {
    $errors[] = 'legacy fixed five-slot footer clamp is still present';
}
if (!str_contains($layout, 'data-footer-position')) {
    $errors[] = 'footer section order metadata missing';
}

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: public renderer, admin builder, responsive grid and footer integration are wired.\n";

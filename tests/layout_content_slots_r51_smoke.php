<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Modules/LayoutContentSlotRegistry.php';
require_once dirname(__DIR__) . '/core/Modules/LayoutCompositionEngine.php';

use Enix\Modules\LayoutCompositionEngine;
use Enix\Modules\LayoutContentSlotRegistry;

$root = dirname(__DIR__);
$errors = [];
$fail = static function (bool $condition, string $message) use (&$errors): void {
    if (!$condition) { $errors[] = $message; }
};
$tokensOf = static function (array $composition): array {
    $tokens = [];
    foreach ((array)($composition['sections'] ?? []) as $section) {
        foreach ((array)($section['rows'] ?? []) as $row) {
            foreach ((array)($row['columns'] ?? []) as $column) {
                $tokens = array_merge($tokens, (array)($column['blocks'] ?? []));
            }
        }
    }
    return $tokens;
};

$expected = [
    'home' => ['{home_hero}', '{home_pinned}', '{home_quick_topics}', '{home_news}', '{home_categories}'],
    'post' => ['{post_content}'],
    'page' => ['{page_content}'],
    'category' => ['{category_content}'],
    'gallery' => ['{gallery_content}'],
    'search' => ['{search_content}'],
];
foreach ($expected as $context => $tokens) {
    $fail(LayoutContentSlotRegistry::tokensForContext($context) === $tokens, "registry mismatch for {$context}");
    $fail(in_array(LayoutContentSlotRegistry::primaryToken($context), $tokens, true), "primary token missing for {$context}");
}
foreach (LayoutContentSlotRegistry::catalog() as $row) {
    $fail(!empty($row['advanced_only']), 'context slot is not advanced_only');
}

$tmp = sys_get_temp_dir() . '/enix_r51_slots_' . bin2hex(random_bytes(5));
@mkdir($tmp . '/data', 0750, true);
$engine = new LayoutCompositionEngine($tmp);

$legacyHome = $engine->normalizeComposition([
    'schema' => 2,
    'context' => 'home',
    'sections' => [[
        'id' => 'main', 'rows' => [['id' => 'row', 'columns' => [
            ['id' => 'a', 'blocks' => ['{content}', '{home_news}']],
            ['id' => 'b', 'blocks' => ['{content}', '{popular}']],
        ]]],
    ]],
], [], 'home');
$homeTokens = $tokensOf($legacyHome);
$fail(!in_array('{content}', $homeTokens, true), 'legacy homepage {content} leaked into schema 4');
foreach ($expected['home'] as $token) {
    $fail(count(array_filter($homeTokens, static fn(string $item): bool => $item === $token)) === 1, "homepage singleton failed for {$token}");
}

$legacyPost = $engine->normalizeComposition([
    'schema' => 2,
    'sections' => [['id' => 'post', 'rows' => [['id' => 'row', 'columns' => [['id' => 'main', 'blocks' => ['{content}']]]]]]],
], [], 'post');
$postTokens = $tokensOf($legacyPost);
$fail($postTokens === ['{post_content}'], 'post {content} was not mapped to {post_content}');

$wrongContext = $engine->normalizeComposition([
    'sections' => [['id' => 'page', 'rows' => [['id' => 'row', 'columns' => [['id' => 'main', 'blocks' => ['{post_content}', '{popular}']]]]]]],
], [], 'page');
$pageTokens = $tokensOf($wrongContext);
$fail(!in_array('{post_content}', $pageTokens, true), 'foreign post slot survived page normalization');
$fail(in_array('{page_content}', $pageTokens, true), 'page primary slot was not restored');

$controller = (string)file_get_contents($root . '/admin/controllers/TemplatesController.php');
// Schema 5: the classic editor was merged into the unified constructor.
$classicRemoved = !is_file($root . '/admin/views/templates/builder_classic.php');
$studioJs = (string)file_get_contents($root . '/admin/assets/js/layout-composer.js');
$layout = (string)file_get_contents($root . '/templates/_core/layout.php') . (string)file_get_contents($root . '/templates/_core/layout-blocks.php') . (string)file_get_contents($root . '/core/Modules/LayoutRegionRenderer.php');
$css = (string)file_get_contents($root . '/templates/_core/layout-composer.css');
$templateCore = (string)file_get_contents($root . '/core/Core/Template.php');

$fail(str_contains($controller, "'classic_only' => true"), 'classic {content} compatibility marker missing');
$fail($classicRemoved, 'removed classic editor came back');
$fail(str_contains($studioJs, "!item.classic_only"), 'Studio does not hide classic-only {content}');
$fail(str_contains($studioJs, 'legacyExpansion'), 'client-side legacy migration missing');
$fail(str_contains($layout, "'post' => '{post_content}'"), 'public post slot map missing');
$fail(str_contains($layout, 'data-content-slot='), 'public context slot wrapper missing');
$fail(str_contains($css, '@container (max-width:920px)'), 'compact feed container query missing');
$fail(str_contains($css, 'grid-template-columns:minmax(118px,28%)'), 'horizontal compact card layout missing');
$fail(str_contains($templateCore, 'LayoutContentSlotRegistry.php'), 'slot registry is absent from template cache fingerprint');

$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path)) {
        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') { continue; }
            $remove($path . '/' . $name);
        }
        @rmdir($path);
        return;
    }
    @unlink($path);
};
$remove($tmp);

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: R51 context slots, legacy migration, public runtime contract and compact feed are wired.\n";

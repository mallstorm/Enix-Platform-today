<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Modules/LayoutCompositionEngine.php';

use Enix\Modules\LayoutCompositionEngine;

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';
$expect = static function (bool $condition, string $message) use (&$errors): void {
    if (!$condition) { $errors[] = $message; }
};
$contains = static function (string $source, string $needle, string $message) use ($expect): void {
    $expect($source !== '' && str_contains($source, $needle), $message);
};

$engineSource = $read($root . '/core/Modules/LayoutCompositionEngine.php');
$studio = $read($root . '/admin/views/templates/builder_studio.php');
$js = $read($root . '/admin/assets/js/layout-composer.js');
$adminCss = $read($root . '/admin/assets/css/layout-composer.css');
// Schema 5: geometry markup lives in the shared region renderer.
$runtime = $read($root . '/templates/_core/layout.php') . $read($root . '/templates/_core/layout-blocks.php') . $read($root . '/templates/_core/footer-section.php') . $read($root . '/core/Modules/LayoutRegionRenderer.php');
$runtimeCss = $read($root . '/templates/_core/layout-composer.css');
$controller = $read($root . '/admin/controllers/TemplatesController.php');
$wrapper = $read($root . '/admin/views/templates/builder.php');

$contains($engineSource, 'public const SCHEMA_VERSION = 5;', 'schema 5 marker missing');
$contains($engineSource, 'normalizeDesktopTrackGeometry', 'server free-form geometry normalization missing');
$contains($engineSource, "'desktop_space'", 'server desktop free-space contract missing');
$contains($engineSource, "'basis' => ['desktop' => 1000]", 'server desktop basis contract missing');

foreach (['9-3', '8-4', '7-5', '6-6', '5-7', '4-8', '3-9', 'thirds', '2-8-2', '3-6-3', '2-5-5', '5-5-2', '6-3-3', '3-3-6', 'quarters', 'eight'] as $preset) {
    $contains($studio, "['{$preset}'", "Studio preset missing: {$preset}");
}
$contains($studio, 'id="composer-add-section"', 'empty custom section action missing');
$contains($studio, 'id="composer-reset-context"', 'context default reset action missing');
$contains($studio, 'id="studio-menu-row-form"', 'classic tile-row controls were not ported to Studio');
$contains($studio, 'Строка категорий / плиток', 'tile-row heading missing in Studio');
$contains($js, "rawToken === '{content}' || rawToken === '{news}'", 'Studio legacy {content} expansion missing');

foreach (['function addColumnSmart', 'function fillFreeSpace', 'function beginColumnResize', 'function resetToContextDefault', 'function makeContextDefaultSection', 'function renderStudioTileList'] as $marker) {
    $contains($js, $marker, "Studio JS feature missing: {$marker}");
}
$contains($js, "row.columns.push(makeColumn(1, []));\n        equalizeDesktop(row);", 'third column does not equalize a full row');
$contains($js, "row.desktop_space[side] = 0;", 'new column does not consume free space');
$contains($js, "mode === 'outer-left'", 'left-edge resizing missing');
$contains($js, "mode === 'outer-right'", 'right-edge resizing missing');
$contains($js, "mode === 'inner-right'", 'adjacent-column resizing missing');
$contains($js, "!item.classic_only", 'generic classic {content} is not filtered from Studio');

$contains($adminCss, '.composer-resize-handle', 'resize handle styling missing');
$contains($adminCss, '.composer-free-space', 'free-space add zone styling missing');
$contains($adminCss, '.studio-menu-row-form', 'Studio tile-row styling missing');
$contains($runtime, '--enix-row-template-desktop:', 'public desktop track template missing');
$contains($runtime, 'data-enix-basis-desktop=', 'public basis marker missing');
$contains($runtime, 'enix-composer-free-space--before', 'public left free-space track missing');
$contains($runtime, 'enix-composer-free-space--after', 'public right free-space track missing');
$contains($runtimeCss, 'grid-template-columns:var(--enix-row-template-desktop', 'public runtime does not use free-form desktop tracks');
$contains($runtimeCss, '.enix-composer-free-space{', 'public free-space track CSS missing');
$contains($controller, "templatesAction === 'save_composer_menu_row'", 'Studio tile-row save action missing');
$expect(str_contains($wrapper, 'layout-composer.css?v=R58F1') || str_contains($wrapper, 'layout-composer.css?v=R59F1') || str_contains($wrapper, 'layout-composer.css?v=U5'), 'current admin CSS cache version missing');

$tmp = sys_get_temp_dir() . '/enix_r52_freeform_' . bin2hex(random_bytes(5));
@mkdir($tmp . '/data', 0750, true);
$engine = new LayoutCompositionEngine($tmp);
$composition = $engine->normalizeComposition([
    'schema' => 4,
    'context' => 'page',
    'sections' => [[
        'id' => 'free', 'rows' => [[
            'id' => 'row',
            'desktop_space' => ['before' => 0, 'after' => 600],
            'columns' => [[
                'id' => 'first',
                'span' => ['desktop' => 5, 'tablet' => 12, 'mobile' => 12],
                'basis' => ['desktop' => 400],
                'blocks' => ['{page_content}'],
            ]],
        ]],
    ]],
], [], 'page');
$row = $composition['sections'][0]['rows'][0] ?? [];
$expect((int)($composition['schema'] ?? 0) === 5, 'normalized composition is not schema 5');
$expect((int)($row['columns'][0]['basis']['desktop'] ?? 0) === 400, '40% column basis was not preserved');
$expect((int)($row['desktop_space']['after'] ?? 0) === 600, '60% free space was not preserved');
$expect(array_sum([
    (int)($row['desktop_space']['before'] ?? 0),
    (int)($row['columns'][0]['basis']['desktop'] ?? 0),
    (int)($row['desktop_space']['after'] ?? 0),
]) === 1000, 'desktop track geometry does not total 100%');

$remove = static function (string $path) use (&$remove): void {
    if (!is_dir($path)) { @unlink($path); return; }
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') { continue; }
        $remove($path . '/' . $item);
    }
    @rmdir($path);
};
$remove($tmp);

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: R52 Studio ports classic modes, exact context defaults, tile rows and free-form 100% desktop tracks.\n";

<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Modules/LayoutCompositionEngine.php';

use Enix\Modules\LayoutCompositionEngine;

$fail = static function (string $message): void {
    fwrite(STDERR, "FAILED: {$message}\n");
    exit(1);
};

$root = sys_get_temp_dir() . '/enix_layout_composer_' . bin2hex(random_bytes(5));
@mkdir($root . '/data', 0750, true);
$builderFile = $root . '/data/template_builder.php';
file_put_contents($builderFile, "<?php\nreturn " . var_export([
    'templates' => [
        'atelier_frame' => [
            'columns' => [
                ['id' => 'left', 'title' => 'Левая', 'width' => '1fr', 'blocks' => ['{categories}']],
                ['id' => 'main', 'title' => 'Центр', 'width' => '2fr', 'blocks' => ['{content}']],
                ['id' => 'right', 'title' => 'Правая', 'width' => '1fr', 'blocks' => ['{popular}']],
            ],
            'contexts' => [],
        ],
    ],
], true) . ";\n");

$engine = new LayoutCompositionEngine($root);
$classic = $engine->runtime('atelier_frame', 'home');
// Schema 5: an unpublished page keeps its classic columns, rendered through the
// unified region renderer as a lossless "legacy" composition with raw {content}.
$legacyBlocks = $classic['composition']['sections'][0]['rows'][0]['columns'][1]['blocks'] ?? [];
if (($classic['layout_mode'] ?? '') !== 'classic' || ($classic['source'] ?? '') !== 'legacy' || !in_array('{content}', (array)$legacyBlocks, true)) {
    $fail('new engine did not preserve classic layout by default');
}
if (count((array)($classic['legacy_columns'] ?? [])) !== 3) {
    $fail('legacy three-column structure was not preserved');
}

$result = $engine->importClassic('atelier_frame', 'home', (array)$classic['legacy_columns']);
if (empty($result['success'])) {
    $fail('classic import failed: ' . (string)($result['error'] ?? ''));
}
$afterImport = $engine->state('atelier_frame', 'home');
$importedColumns = $afterImport['draft']['sections'][0]['rows'][0]['columns'] ?? [];
$spans = array_map(static fn(array $column): int => (int)($column['span']['desktop'] ?? 0), $importedColumns);
if ($spans !== [3, 6, 3]) {
    $fail('legacy 1fr/2fr/1fr was not converted to 3/6/3: ' . json_encode($spans));
}

$bases = array_map(static fn(array $column): int => (int)($column['basis']['desktop'] ?? 0), $importedColumns);
if ($bases !== [250, 500, 250] || array_sum($bases) !== 1000) {
    $fail('legacy 1fr/2fr/1fr was not converted to exact desktop basis points: ' . json_encode($bases));
}
$importedSpace = $afterImport['draft']['sections'][0]['rows'][0]['desktop_space'] ?? [];
if (($importedSpace['before'] ?? -1) !== 0 || ($importedSpace['after'] ?? -1) !== 0) {
    $fail('legacy import unexpectedly created free desktop space');
}

$freeTrack = $engine->normalizeComposition([
    'schema' => 4,
    'context' => 'page',
    'sections' => [[
        'id' => 'free', 'rows' => [[
            'id' => 'row', 'desktop_space' => ['before' => 0, 'after' => 600],
            'columns' => [[
                'id' => 'main', 'span' => ['desktop' => 5, 'tablet' => 12, 'mobile' => 12],
                'basis' => ['desktop' => 400], 'blocks' => ['{page_content}'],
            ]],
        ]],
    ]],
], [], 'page');
$freeRow = $freeTrack['sections'][0]['rows'][0] ?? [];
if ((int)($freeRow['columns'][0]['basis']['desktop'] ?? 0) !== 400 || (int)($freeRow['desktop_space']['after'] ?? 0) !== 600) {
    $fail('free-form 40/60 desktop track geometry was not preserved');
}

$free = [
    'schema' => 2,
    'context' => 'home',
    'sections' => [[
        'id' => 'hero_and_body',
        'title' => 'Главная секция',
        'width' => 'wide',
        'padding_y' => 20,
        'min_height' => 0,
        'css_class' => 'custom-layout',
        'rows' => [[
            'id' => 'asymmetric',
            'title' => '5 5 2',
            'gap' => 18,
            'align' => 'stretch',
            'columns' => [
                ['id' => 'a', 'title' => 'A', 'span' => ['desktop' => 5, 'tablet' => 6, 'mobile' => 12], 'blocks' => ['{categories}', '{content}']],
                ['id' => 'b', 'title' => 'B', 'span' => ['desktop' => 5, 'tablet' => 6, 'mobile' => 12], 'blocks' => ['{popular}']],
                ['id' => 'c', 'title' => 'C', 'span' => ['desktop' => 2, 'tablet' => 12, 'mobile' => 12], 'blocks' => ['{tags}', '{content}']],
            ],
        ]],
    ]],
];
$shell = $engine->defaultShell();
$shell['header']['mode'] = 'composer';
$shell['header']['height'] = 'high';
$shell['footer']['mode'] = 'composer';
$shell['footer']['height'] = 'compact';
$shell['footer']['columns'] = '8';

$result = $engine->saveDraft('atelier_frame', 'home', $free, $shell);
if (empty($result['success'])) {
    $fail('draft save failed: ' . (string)($result['error'] ?? ''));
}
$draftState = $engine->state('atelier_frame', 'home');
if (($draftState['shell']['header']['mode'] ?? '') !== 'classic') {
    $fail('saving a draft changed the legacy/global live shell');
}
if (($draftState['draft_shell']['header']['mode'] ?? '') !== 'composer'
    || ($draftState['draft_shell']['footer']['columns'] ?? '') !== '8') {
    $fail('draft shell geometry was not stored with the Studio draft');
}
if (($draftState['published_shell']['header']['mode'] ?? '') !== 'classic') {
    $fail('draft shell leaked into the published shell before publication');
}
$draftPreview = $engine->runtime('atelier_frame', 'home', true);
if (($draftPreview['source'] ?? '') !== 'draft'
    || ($draftPreview['shell']['header']['mode'] ?? '') !== 'composer'
    || ($draftPreview['shell']['footer']['columns'] ?? '') !== '8') {
    $fail('draft preview does not use draft shell geometry');
}
$liveBeforePublish = $engine->runtime('atelier_frame', 'home', false);
if (($liveBeforePublish['source'] ?? '') !== 'legacy'
    || ($liveBeforePublish['shell']['header']['mode'] ?? '') !== 'classic') {
    $fail('unpublished shell geometry changed the public classic runtime');
}
$draftTokens = [];
foreach ($draftState['draft']['sections'] as $section) {
    foreach ($section['rows'] as $row) {
        foreach ($row['columns'] as $column) {
            $draftTokens = array_merge($draftTokens, (array)$column['blocks']);
        }
    }
}
if (in_array('{content}', $draftTokens, true)) {
    $fail('legacy {content} leaked into schema 4 Studio composition');
}
foreach (['{home_hero}', '{home_pinned}', '{home_quick_topics}', '{home_news}', '{home_categories}'] as $token) {
    if (count(array_filter($draftTokens, static fn(string $item): bool => $item === $token)) !== 1) {
        $fail("home context slot singleton normalization failed: {$token}");
    }
}

$result = $engine->publish('atelier_frame', 'home', 'Асимметричная версия');
if (empty($result['success'])) {
    $fail('publish failed');
}
$result = $engine->switchMode('atelier_frame', 'home', 'composer');
if (empty($result['success'])) {
    $fail('composer mode switch failed');
}
$runtime = $engine->runtime('atelier_frame', 'home');
if (empty($runtime['use_composer']) || ($runtime['source'] ?? '') !== 'published') {
    $fail('published composer layout is not active');
}
if (($runtime['shell']['footer']['columns'] ?? '') !== '8') {
    $fail('8-column footer shell was not persisted');
}

$result = $engine->switchMode('atelier_frame', 'home', 'classic');
if (empty($result['success'])) {
    $fail('classic rollback switch failed');
}
$classicAgain = $engine->runtime('atelier_frame', 'home');
if (($classicAgain['source'] ?? '') !== 'legacy' || count((array)$classicAgain['legacy_columns']) !== 3) {
    $fail('switching back did not restore classic runtime');
}
if (($classicAgain['shell']['header']['mode'] ?? '') !== 'classic') {
    $fail('classic mode did not return to the global template shell');
}

$versions = (array)($engine->state('atelier_frame', 'home')['versions'] ?? []);
if (count($versions) !== 1 || empty($versions[0]['id'])) {
    $fail('published version was not retained');
}
$result = $engine->rollback('atelier_frame', 'home', (string)$versions[0]['id']);
if (empty($result['success'])) {
    $fail('version rollback failed');
}

$stored = require $builderFile;
if ((int)($stored['schema_version'] ?? 0) !== 5) {
    $fail('storage schema version was not upgraded');
}
if (!is_file($root . '/data/template_builder.lock')) {
    $fail('concurrency lock was not created');
}

$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path)) {
        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') continue;
            $remove($path . '/' . $name);
        }
        @rmdir($path);
    } else {
        @unlink($path);
    }
};
$remove($root);

echo "OK: schema 4 context slots, free-form desktop geometry, classic/composer switch, shell, versions and locking work.\n";

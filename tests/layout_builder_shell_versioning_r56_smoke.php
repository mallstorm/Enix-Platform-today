<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Modules/LayoutCompositionEngine.php';

use Enix\Modules\LayoutCompositionEngine;

$fail = static function (string $message): void {
    fwrite(STDERR, "FAILED: {$message}\n");
    exit(1);
};

$root = sys_get_temp_dir() . '/enix_layout_shell_r56_' . bin2hex(random_bytes(5));
@mkdir($root . '/data', 0750, true);
$engine = new LayoutCompositionEngine($root);

$composition = [
    'schema' => 4,
    'context' => 'home',
    'sections' => [[
        'id' => 'main', 'title' => 'Главная', 'width' => 'boxed', 'padding_y' => 0, 'min_height' => 0,
        'rows' => [[
            'id' => 'row', 'title' => 'Ряд', 'gap' => 20, 'align' => 'stretch',
            'columns' => [[
                'id' => 'news', 'title' => 'Новости',
                'span' => ['desktop' => 12, 'tablet' => 12, 'mobile' => 12],
                'basis' => ['desktop' => 1000], 'blocks' => ['{home_news}'],
            ]],
        ]],
    ]],
];
$shell = $engine->defaultShell();
$shell['main']['width'] = 'full';
$shell['main']['max_width'] = 1368;
$shell['main']['gap'] = 18;

$result = $engine->saveDraft('atelier_frame', 'home', $composition, $shell);
if (empty($result['success'])) $fail('saveDraft failed');

$state = $engine->state('atelier_frame', 'home');
if (($state['draft_shell']['main']['width'] ?? '') !== 'full'
    || (int)($state['draft_shell']['main']['max_width'] ?? 0) !== 1368) {
    $fail('draft shell was not persisted');
}
if (($state['published_shell']['main']['width'] ?? '') !== 'boxed') {
    $fail('draft shell leaked into published shell');
}

$preview = $engine->runtime('atelier_frame', 'home', true);
if (($preview['source'] ?? '') !== 'draft'
    || ($preview['shell']['main']['width'] ?? '') !== 'full'
    || (int)($preview['shell']['main']['max_width'] ?? 0) !== 1368) {
    $fail('draft preview did not receive draft shell');
}

$classic = $engine->runtime('atelier_frame', 'home', false);
if (($classic['source'] ?? '') !== 'legacy' || ($classic['shell']['main']['width'] ?? '') !== 'boxed') {
    $fail('public runtime changed before publish');
}

foreach ([
    $engine->publish('atelier_frame', 'home', 'Полная ширина'),
    $engine->switchMode('atelier_frame', 'home', 'composer'),
] as $operation) {
    if (empty($operation['success'])) $fail((string)($operation['error'] ?? 'publish/switch failed'));
}

$published = $engine->runtime('atelier_frame', 'home', false);
if (($published['source'] ?? '') !== 'published'
    || ($published['shell']['main']['width'] ?? '') !== 'full'
    || (int)($published['shell']['main']['max_width'] ?? 0) !== 1368) {
    $fail('published runtime did not receive published shell');
}

$versions = $engine->state('atelier_frame', 'home')['versions'] ?? [];
if (count($versions) !== 1 || ($versions[0]['shell']['main']['width'] ?? '') !== 'full') {
    $fail('version did not retain shell geometry');
}

$studio = (string)file_get_contents(dirname(__DIR__) . '/admin/views/templates/builder_studio.php');
$js = (string)file_get_contents(dirname(__DIR__) . '/admin/assets/js/layout-composer.js');
$css = (string)file_get_contents(dirname(__DIR__) . '/templates/_core/layout-composer.css');
$controller = (string)file_get_contents(dirname(__DIR__) . '/admin/controllers/TemplatesController.php');

foreach ([
    [(str_contains($studio, 'layout-composer.js?v=R58F1') || str_contains($studio, 'layout-composer.js?v=R59F1') || str_contains($studio, 'layout-composer.js?v=U5')), 'R56+ cache marker missing'],
    [str_contains($studio, 'data-main-max-width-label'), 'max-width UI state hook missing'],
    [str_contains($js, 'updateShellFieldAvailability'), 'width-mode UI logic missing'],
    [str_contains($js, "mode === 'full'"), 'full mode max-width disabling missing'],
    [str_contains($css, 'var(--enix-composer-max-width)'), 'wide mode ignores selected max width'],
    [str_contains($controller, "['draft_shell']"), 'Studio does not load draft shell'],
] as [$ok, $message]) {
    if (!$ok) $fail($message);
}

$remove = static function (string $path) use (&$remove): void {
    if (!is_dir($path)) { @unlink($path); return; }
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $remove($path . '/' . $item);
    }
    @rmdir($path);
};
$remove($root);

echo "OK: R56 versions draft and published shell geometry and applies full-width semantics.\n";

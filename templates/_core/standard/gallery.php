<?php
require_once __DIR__ . '/helpers.php';
$templateId = preg_replace('/[^a-z0-9_-]/i', '', (string)($enix_template_variant ?? $config['template'] ?? $config['theme'] ?? 'default')) ?: 'default';
$profile = enix_standard_template_profile($templateId, is_array($config ?? null) ? $config : []);
$items = is_array($items ?? null) ? $items : [];
?>
<section class="std-gallery-page std-gallery-page--<?= enix_standard_html($templateId) ?>">
    <header class="std-archive-hero std-gallery-hero">
        <span class="std-kicker"><?= enix_standard_html((string)$profile['label']) ?></span>
        <h1>Галерея</h1>
        <p>Изображения сайта, публикаций и визуальных подборок в стиле активного шаблона.</p>
        <div class="std-archive-meta"><span><?= count($items) ?> изображений</span></div>
    </header>
    <div class="std-gallery-surface">
        <?= function_exists('enix_render_gallery_block') ? enix_render_gallery_block($items, ['mode' => 'page']) : '<p>Галерея временно недоступна.</p>' ?>
    </div>
</section>

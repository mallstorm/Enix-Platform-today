<?php
/**
 * Enix Platform 2.1.0 - tag cloud page with four public modes.
 */
$tags = is_array($tags ?? null) ? $tags : [];
$tagNavigatorTags = $tags;
$tagNavigatorOptions = [
    'display_mode' => (string)($display_mode ?? 'classic'),
    'globe_submode' => (string)($globe_submode ?? 'globe'),
    'show_count' => !empty($show_count),
    'search_enabled' => !isset($search_enabled) || !empty($search_enabled),
    'mode_switch_enabled' => !isset($mode_switch_enabled) || !empty($mode_switch_enabled),
    'quick_tags_count' => max(0, min(20, (int)($quick_tags_count ?? 8))),
    'compact' => false,
    'hint_enabled' => true,
];
?>
<link rel="stylesheet" href="<?= htmlspecialchars(asset('tag-navigator.css?v=2.1.0'), ENT_QUOTES, 'UTF-8') ?>">
<section class="site-tag-cloud-page">
    <header class="page-header">
        <h1>Облако тегов</h1>
        <p class="page-subtitle">Выберите удобное оформление тегов. В режиме глобуса можно вручную вращать широкую сферу или переключиться на сетку.</p>
    </header>
    <?php if ($tagNavigatorTags === []): ?>
        <div class="site-tag-cloud-empty">Пока нет тегов с опубликованными материалами.</div>
    <?php else: ?>
        <?php require __DIR__ . '/tag-navigator.php'; ?>
    <?php endif; ?>
</section>
<script src="<?= htmlspecialchars(asset('tag-navigator.js?v=2.1.0'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
<style>
.site-tag-cloud-page { margin: 0 auto; max-width: 1180px; }
.site-tag-cloud-page .page-header { margin-bottom: 22px; }
.site-tag-cloud-page .page-header h1 { margin-bottom: 8px; font-size: 2.35rem; }
.site-tag-cloud-page .page-subtitle { color: #64748b; font-size: 1rem; }
.site-tag-cloud-empty { border: 1px dashed #cbd5e1; border-radius: 16px; color: #64748b; padding: 26px; text-align: center; }
</style>

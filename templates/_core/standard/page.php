<?php
require_once __DIR__ . '/helpers.php';
$templateId = preg_replace('/[^a-z0-9_-]/i', '', (string)($enix_template_variant ?? $config['template'] ?? $config['theme'] ?? 'default')) ?: 'default';
$profile = enix_standard_template_profile($templateId, is_array($config ?? null) ? $config : []);
$page = is_array($page ?? null) ? $page : [];
$title = (string)($page['title'] ?? 'Страница');
$contentHtml = (string)($page['content'] ?? '<p>Содержимое страницы отсутствует.</p>');
?>
<article class="std-static-page std-static-page--<?= enix_standard_html($templateId) ?>">
    <header class="std-archive-hero std-page-hero">
        <span class="std-kicker"><?= enix_standard_html((string)$profile['label']) ?></span>
        <h1><?= enix_standard_html($title) ?></h1>
        <?php if (!empty($page['updated_at'])): ?><p>Обновлено: <?= enix_standard_html(date('d.m.Y', strtotime((string)$page['updated_at']))) ?></p><?php endif; ?>
    </header>
    <div class="std-page-content">
        <?= $contentHtml ?>
    </div>
</article>

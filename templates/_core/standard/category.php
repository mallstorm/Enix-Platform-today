<?php
require_once __DIR__ . '/helpers.php';
$templateId = preg_replace('/[^a-z0-9_-]/i', '', (string)($enix_template_variant ?? $config['template'] ?? $config['theme'] ?? 'default')) ?: 'default';
$profile = enix_standard_template_profile($templateId, is_array($config ?? null) ? $config : []);
$category = is_array($category ?? null) ? $category : [];
$posts = is_array($posts ?? null) ? array_values($posts) : [];
$subcategories = is_array($subcategories ?? null) ? array_values($subcategories) : [];
$pagination = is_array($pagination ?? null) ? $pagination : [];
$currentSort = (string)($current_sort ?? 'date_desc');
$sortOptions = ['date_desc'=>'Сначала новые','date_asc'=>'Сначала старые','title'=>'По названию','views'=>'По просмотрам','rating'=>'По рейтингу'];
$buildUrl = static function(array $extra = []) use ($currentSort): string {
    $params = $extra;
    if (!isset($params['sort']) && $currentSort !== '') { $params['sort'] = $currentSort; }
    $query = http_build_query(array_filter($params, static fn($v) => $v !== null && $v !== ''));
    return $query !== '' ? ('?' . $query) : '?';
};
$title = (string)($category['name'] ?? 'Категория');
$description = enix_standard_plain((string)($category['description'] ?? ''));
?>
<section class="std-archive std-archive--<?= enix_standard_html($templateId) ?>">
    <header class="std-archive-hero">
        <span class="std-kicker"><?= enix_standard_html((string)$profile['label']) ?></span>
        <h1><?= enix_standard_html($title) ?></h1>
        <?php if ($description !== ''): ?><p><?= enix_standard_html($description) ?></p><?php endif; ?>
        <div class="std-archive-meta">
            <span><?= (int)($totalPosts ?? $pagination['total_items'] ?? count($posts)) ?> материалов</span>
            <span><?= count($subcategories) ?> подразделов</span>
        </div>
    </header>

    <?php if (!empty($subcategories)): ?>
        <div class="std-subcategories">
            <?php foreach ($subcategories as $sub): ?>
                <?php if (!is_array($sub)) { continue; } ?>
                <a href="<?= enix_standard_html(enix_standard_category_url($sub)) ?>">
                    <strong><?= enix_standard_html((string)($sub['name'] ?? 'Подраздел')) ?></strong>
                    <span><?= (int)($sub['posts_count'] ?? $sub['post_count'] ?? 0) ?> материалов</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="std-toolbar">
        <span>Сортировка</span>
        <div>
            <?php foreach ($sortOptions as $key => $label): ?>
                <a class="<?= $key === $currentSort ? 'is-active' : '' ?>" href="<?= enix_standard_html($buildUrl(['sort' => $key, 'page' => null])) ?>"><?= enix_standard_html($label) ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (empty($posts)): ?>
        <div class="std-empty-card"><div><?= enix_standard_html((string)$profile['empty_icon']) ?></div><h3>В категории пока нет публикаций</h3><p>Добавьте материалы в админке, и они появятся в этом разделе.</p></div>
    <?php else: ?>
        <div class="std-post-grid std-post-grid--archive">
            <?php foreach ($posts as $index => $post): ?>
                <?php if (!is_array($post)) { continue; } ?>
                <?= enix_standard_render_post_card($post, ['config'=>$config ?? [], 'variant'=>$templateId, 'mode'=>$index === 0 ? 'featured' : 'regular', 'excerpt_limit'=>$index === 0 ? 220 : 160]) ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?= enix_standard_render_pagination($pagination, static fn(int $page): string => $buildUrl(['page' => $page])) ?>
</section>

<?php
$settings = $settings ?? [
    'enabled' => false,
    'limit' => 40,
    'min_size' => 12,
    'max_size' => 24,
    'show_count' => false,
    'sort_mode' => 'popular',
    'display_mode' => 'globe',
    'search_enabled' => true,
    'mode_switch_enabled' => true,
    'quick_tags_count' => 8,
];
$tags = $tags ?? [];
$previewTags = $preview_tags ?? [];
$stats = $stats ?? ['total' => 0, 'non_empty' => 0, 'max_posts' => 0];
?>
<link rel="stylesheet" href="../assets/tag-navigator.css?v=2.1.0">
<script src="../assets/tag-navigator.js?v=2.1.0" defer></script>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Настройки навигатора тегов сохранены.</div><?php endif; ?>
<?php if (isset($_GET['rebuilt'])): ?><div class="alert alert-success">Частотность тегов пересчитана.</div><?php endif; ?>

<div class="stats-grid" style="margin-bottom:18px; grid-template-columns:repeat(3,minmax(0,1fr));">
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['total'] ?></h4><p>Всего тегов</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['non_empty'] ?></h4><p>С публикациями</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['max_posts'] ?></h4><p>Макс. частота</p></div></div>
</div>

<div class="card">
    <div class="card-header"><h3>Настройки навигатора тегов</h3></div>
    <div class="card-body">
        <p style="margin:0 0 14px; color:#64748b;">Доступны четыре оформления: оригинальное облако, пузырьки, стики и широкий ручной глобус. У глобуса два подрежима: сфера и сетка. Автоматической прокрутки и вертикальной ленты больше нет.</p>
        <form method="post" action="?page=tagcloud" style="display:grid; gap:16px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <div class="tagcloud-admin-grid">
                <label class="form-group"><span><input type="checkbox" name="tag_cloud_enabled" value="1" <?= !empty($settings['enabled']) ? 'checked' : '' ?>> Включить навигатор тегов</span></label>
                <label class="form-group"><span><input type="checkbox" name="tag_cloud_show_count" value="1" <?= !empty($settings['show_count']) ? 'checked' : '' ?>> Показывать счётчики</span></label>
                <label class="form-group"><span><input type="checkbox" name="tag_cloud_search_enabled" value="1" <?= !empty($settings['search_enabled']) ? 'checked' : '' ?>> Показывать поиск</span></label>
                <label class="form-group"><span><input type="checkbox" name="tag_cloud_mode_switch_enabled" value="1" <?= !empty($settings['mode_switch_enabled']) ? 'checked' : '' ?>> Разрешить переключение режимов</span></label>
                <div class="form-group">
                    <label>Режим по умолчанию</label>
                    <select name="tag_cloud_display_mode" class="form-control">
                        <option value="classic" <?= (($settings['display_mode'] ?? 'classic') === 'classic') ? 'selected' : '' ?>>Оригинал</option>
                        <option value="bubble" <?= (($settings['display_mode'] ?? '') === 'bubble') ? 'selected' : '' ?>>Пузырьки</option>
                        <option value="badges" <?= (($settings['display_mode'] ?? '') === 'badges') ? 'selected' : '' ?>>Стики</option>
                        <option value="globe" <?= (($settings['display_mode'] ?? '') === 'globe') ? 'selected' : '' ?>>Глобус</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Подрежим глобуса</label>
                    <select name="tag_cloud_globe_submode" class="form-control">
                        <option value="globe" <?= (($settings['globe_submode'] ?? 'globe') === 'globe') ? 'selected' : '' ?>>Сфера</option>
                        <option value="grid" <?= (($settings['globe_submode'] ?? '') === 'grid') ? 'selected' : '' ?>>Сетка</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Сортировка</label>
                    <select name="tag_cloud_sort_mode" class="form-control">
                        <option value="popular" <?= (($settings['sort_mode'] ?? 'popular') === 'popular') ? 'selected' : '' ?>>По популярности</option>
                        <option value="alphabetical" <?= (($settings['sort_mode'] ?? '') === 'alphabetical') ? 'selected' : '' ?>>По алфавиту</option>
                    </select>
                </div>
            </div>
            <div class="tagcloud-admin-grid tagcloud-admin-grid--numbers">
                <div class="form-group"><label>Лимит тегов</label><input type="number" class="form-control" name="tag_cloud_keywords_count" min="1" max="200" value="<?= (int)($settings['limit'] ?? 40) ?>"></div>
                <div class="form-group"><label>Мин. размер</label><input type="number" class="form-control" name="tag_cloud_min_size" min="10" max="48" value="<?= (int)($settings['min_size'] ?? 12) ?>"></div>
                <div class="form-group"><label>Макс. размер</label><input type="number" class="form-control" name="tag_cloud_max_size" min="12" max="64" value="<?= (int)($settings['max_size'] ?? 24) ?>"></div>
                <div class="form-group"><label>Быстрые популярные теги</label><input type="number" class="form-control" name="tag_cloud_quick_tags_count" min="0" max="20" value="<?= (int)($settings['quick_tags_count'] ?? 8) ?>"></div>
            </div>
            <div class="service-actions">
                <button class="btn btn-primary btn-service" name="action_type" value="save">Сохранить</button>
                <button class="btn btn-secondary btn-service" name="action_type" value="rebuild">Пересчитать частотность</button>
            </div>
        </form>
    </div>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-header"><h3>Интерактивный предпросмотр</h3></div>
    <div class="card-body">
        <?php if (empty($previewTags)): ?>
        <div style="color:#64748b;">Нет тегов для предпросмотра. Пересчитайте частотность или добавьте публикации с тегами.</div>
        <?php else:
            $tagNavigatorTags = $previewTags;
            $tagNavigatorOptions = [
                'display_mode' => (string)($settings['display_mode'] ?? 'classic'),
                'globe_submode' => (string)($settings['globe_submode'] ?? 'globe'),
                'show_count' => !empty($settings['show_count']),
                'search_enabled' => !empty($settings['search_enabled']),
                'mode_switch_enabled' => !empty($settings['mode_switch_enabled']),
                'quick_tags_count' => (int)($settings['quick_tags_count'] ?? 8),
                'compact' => false,
                'hint_enabled' => true,
                'href_builder' => static fn(array $tag): string => 'javascript:void(0)',
            ];
            require dirname(__DIR__, 3) . '/templates/default/tag-navigator.php';
        endif; ?>
    </div>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-header"><h3>Топ тегов</h3></div>
    <div class="table-wrapper">
        <table class="data-table">
            <thead><tr><th>ID</th><th>Тег</th><th>Slug</th><th>Публикаций</th></tr></thead>
            <tbody>
                <?php foreach ($tags as $tag): ?>
                <tr>
                    <td><?= (int)$tag['id'] ?></td>
                    <td><?= htmlspecialchars((string)($tag['name'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($tag['slug'] ?? '')) ?></td>
                    <td><?= (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<style>
.tagcloud-admin-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; }
.tagcloud-admin-grid--numbers { grid-template-columns:repeat(4,minmax(0,1fr)); }
@media(max-width:900px){.tagcloud-admin-grid,.tagcloud-admin-grid--numbers{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media(max-width:560px){.tagcloud-admin-grid,.tagcloud-admin-grid--numbers{grid-template-columns:1fr;}}
</style>

<?php
/**
 * Enix Platform 2.1.0 - reusable tag cloud / globe fragment.
 * Expected variables: $tagNavigatorTags, $tagNavigatorOptions.
 */
$tagNavigatorTags = is_array($tagNavigatorTags ?? null) ? $tagNavigatorTags : [];
$tagNavigatorOptions = is_array($tagNavigatorOptions ?? null) ? $tagNavigatorOptions : [];
$legacyDisplayMode = strtolower(trim((string)($tagNavigatorOptions['display_mode'] ?? $tagNavigatorOptions['default_view'] ?? 'classic')));
$displayMode = \Enix\Services\TagService::normalizeDisplayMode($legacyDisplayMode);
$globeSubmode = \Enix\Services\TagService::normalizeGlobeSubmode((string)($tagNavigatorOptions['globe_submode'] ?? ''), $legacyDisplayMode);
$compact = !empty($tagNavigatorOptions['compact']);
$showCount = !empty($tagNavigatorOptions['show_count']);
$searchEnabled = !array_key_exists('search_enabled', $tagNavigatorOptions) || !empty($tagNavigatorOptions['search_enabled']);
$modeSwitchEnabled = !array_key_exists('mode_switch_enabled', $tagNavigatorOptions) || !empty($tagNavigatorOptions['mode_switch_enabled']);
$quickTagsCount = max(0, min(20, (int)($tagNavigatorOptions['quick_tags_count'] ?? ($compact ? 0 : 8))));
$hintEnabled = !array_key_exists('hint_enabled', $tagNavigatorOptions) || !empty($tagNavigatorOptions['hint_enabled']);
$tagHref = $tagNavigatorOptions['href_builder'] ?? static fn(array $tag): string => url('tag/' . (string)($tag['slug'] ?? ''));
?>
<?php if ($displayMode !== 'globe'): ?>
<div class="tags-cloud tags-cloud--<?= htmlspecialchars($displayMode, ENT_QUOTES, 'UTF-8') ?><?= $compact ? ' tags-cloud--compact' : '' ?>" data-enix-tag-cloud="<?= htmlspecialchars($displayMode, ENT_QUOTES, 'UTF-8') ?>">
    <?php foreach ($tagNavigatorTags as $tag):
        $name = trim((string)($tag['name'] ?? ''));
        if ($name === '') { continue; }
        $href = is_callable($tagHref) ? (string)$tagHref($tag) : '#';
    ?>
    <a href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>" style="font-size:<?= (int)($tag['font_size'] ?? 14) ?>px;">
        <span><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></span>
        <?php if ($showCount): ?><small><?= (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0) ?></small><?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>
<?php else: ?>
<div class="enix-tag-navigator<?= $compact ? ' enix-tag-navigator--compact' : '' ?>" data-enix-tag-navigator data-default-view="<?= htmlspecialchars($globeSubmode, ENT_QUOTES, 'UTF-8') ?>" data-view="<?= htmlspecialchars($globeSubmode, ENT_QUOTES, 'UTF-8') ?>">
    <div class="enix-tag-navigator__toolbar">
        <?php if ($searchEnabled): ?>
        <label class="enix-tag-navigator__search">
            <span class="enix-tag-navigator__search-icon" aria-hidden="true"></span>
            <input type="search" data-tag-search placeholder="Найти тег..." aria-label="Поиск по тегам" autocomplete="off">
        </label>
        <?php endif; ?>
        <?php if ($modeSwitchEnabled): ?>
        <div class="enix-tag-navigator__modes" role="tablist" aria-label="Подрежим глобуса тегов">
            <button type="button" class="enix-tag-navigator__mode" data-tag-view="globe" role="tab">Сфера</button>
            <button type="button" class="enix-tag-navigator__mode" data-tag-view="grid" role="tab">Сетка</button>
        </div>
        <?php endif; ?>
        <button type="button" class="enix-tag-navigator__reset" data-tag-reset title="Сбросить поиск и положение глобуса">Сбросить</button>
    </div>
    <div class="enix-tag-navigator__stage" data-tag-stage>
        <div class="enix-tag-navigator__globe" data-tag-globe tabindex="0" aria-label="Интерактивный глобус тегов. Перетаскивайте мышью или пальцем в любую сторону.">
            <span class="enix-tag-navigator__equator" aria-hidden="true"></span>
            <?php foreach ($tagNavigatorTags as $tag):
                $name = trim((string)($tag['name'] ?? ''));
                if ($name === '') { continue; }
                $href = is_callable($tagHref) ? (string)$tagHref($tag) : '#';
            ?>
            <a class="enix-tag-navigator__item" data-tag-item data-tag-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" draggable="false" href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>" style="--tag-font-size:<?= (int)($tag['font_size'] ?? 14) ?>px">
                <span><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($showCount): ?><small class="enix-tag-navigator__count"><?= (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0) ?></small><?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
        <div class="enix-tag-navigator__empty" data-tag-empty hidden>По вашему запросу теги не найдены.</div>
    </div>
    <?php if ($hintEnabled): ?>
    <div class="enix-tag-navigator__hint">
        <span>Перетаскивайте сферу мышью или пальцем. Ctrl или Alt + колесо — масштаб.</span>
        <span class="enix-tag-navigator__status" data-tag-status>Тегов: <?= count($tagNavigatorTags) ?></span>
    </div>
    <?php endif; ?>
    <?php if ($quickTagsCount > 0): ?>
    <div class="enix-tag-navigator__quick" aria-label="Популярные теги">
        <span class="enix-tag-navigator__quick-title">Популярные:</span>
        <?php foreach (array_slice($tagNavigatorTags, 0, $quickTagsCount) as $tag):
            $name = trim((string)($tag['name'] ?? ''));
            if ($name === '') { continue; }
            $href = is_callable($tagHref) ? (string)$tagHref($tag) : '#';
        ?>
        <a data-tag-quick data-tag-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" draggable="false" href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>">#<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php
require_once __DIR__ . '/helpers.php';
$templateId = preg_replace('/[^a-z0-9_-]/i', '', (string)($enix_template_variant ?? $config['template'] ?? $config['theme'] ?? 'default')) ?: 'default';
$profile = enix_standard_template_profile($templateId, is_array($config ?? null) ? $config : []);
$query = trim((string)($query ?? ''));
$results = is_array($results ?? null) ? array_values($results) : [];
$totalResults = (int)($totalResults ?? 0);
$page = max(1, (int)($page ?? 1));
$totalPages = max(1, (int)($totalPages ?? 1));
$queryTooShort = !empty($queryTooShort);
$minSearchChars = (int)($minSearchChars ?? 1);
$highlight = static function(string $text, string $query): string {
    $safe = enix_standard_html($text);
    $query = trim($query);
    if ($query === '') { return $safe; }
    foreach (preg_split('/\s+/u', $query) ?: [] as $word) {
        $word = trim($word);
        if (enix_standard_strlen($word) < 2) { continue; }
        $safeWord = preg_quote(enix_standard_html($word), '/');
        $safe = preg_replace('/(' . $safeWord . ')/iu', '<mark>$1</mark>', $safe) ?? $safe;
    }
    return $safe;
};
?>
<section class="std-search std-search--<?= enix_standard_html($templateId) ?>">
    <header class="std-archive-hero std-search-hero">
        <span class="std-kicker"><?= enix_standard_html((string)$profile['label']) ?></span>
        <h1>Выдача поиска</h1>
        <p>Найдите публикации, страницы и материалы по ключевым словам.</p>
        <form class="std-search-box" action="<?= enix_standard_html(rtrim((string)($config['site_url'] ?? ''), '/') . '/search') ?>" method="get">
            <input type="search" name="q" value="<?= enix_standard_html($query) ?>" placeholder="Введите запрос…" minlength="<?= max(1, $minSearchChars) ?>">
            <button type="submit">Искать</button>
        </form>
    </header>

    <?php if ($queryTooShort): ?>
        <div class="std-notice is-warning">Запрос слишком короткий. Минимум: <?= max(1, $minSearchChars) ?> символов.</div>
    <?php elseif ($query === ''): ?>
        <div class="std-empty-card"><div>⌕</div><h3>Введите поисковый запрос</h3><p>Результаты появятся после поиска.</p></div>
    <?php elseif (empty($results)): ?>
        <div class="std-empty-card"><div>∅</div><h3>Ничего не найдено</h3><p>По запросу «<?= enix_standard_html($query) ?>» материалов нет.</p></div>
    <?php else: ?>
        <div class="std-search-summary">Найдено: <strong><?= $totalResults ?></strong> по запросу «<?= enix_standard_html($query) ?>»</div>
        <div class="std-search-list">
            <?php foreach ($results as $result): ?>
                <?php if (!is_array($result)) { continue; } ?>
                <?php $title = (string)($result['title'] ?? 'Без названия'); $url = enix_standard_post_url($result); $image = enix_standard_post_image($result); ?>
                <article class="std-search-item">
                    <a class="std-search-thumb" href="<?= enix_standard_html($url) ?>">
                        <?php if ($image !== ''): ?><img src="<?= enix_standard_html($image) ?>" alt="<?= enix_standard_html($title) ?>" loading="lazy"><?php else: ?><span><?= enix_standard_html(enix_standard_first_char($title)) ?></span><?php endif; ?>
                    </a>
                    <div>
                        <div class="std-post-meta"><span><?= enix_standard_html(enix_standard_date($result, $config ?? [])) ?></span><?php if (!empty($result['category_name'])): ?><span><?= enix_standard_html((string)$result['category_name']) ?></span><?php endif; ?></div>
                        <h2><a href="<?= enix_standard_html($url) ?>"><?= $highlight($title, $query) ?></a></h2>
                        <p><?= $highlight(enix_standard_excerpt($result, 220), $query) ?></p>
                        <a class="std-inline-link" href="<?= enix_standard_html($url) ?>">Открыть материал →</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?= enix_standard_render_pagination(['current'=>$page, 'total'=>$totalPages], static fn(int $p): string => '?q=' . urlencode($query) . '&page=' . $p) ?>
    <?php endif; ?>
</section>

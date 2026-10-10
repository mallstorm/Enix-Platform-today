<?php
$query = (string)($query ?? '');
$filters = $filters ?? [];
$sections = $sections ?? [];
$results = $results ?? [];
$pagination = $pagination ?? [];
$min_chars = (int)($min_chars ?? 3);
$baseParams = [
    'q' => $query,
    'type' => (string)($filters['type'] ?? 'all'),
    'section_id' => (int)($filters['section_id'] ?? 0),
    'author_id' => (int)($filters['author_id'] ?? 0),
    'author' => (string)($filters['author'] ?? ''),
    'date_from' => (string)($filters['date_from'] ?? ''),
    'date_to' => (string)($filters['date_to'] ?? ''),
];
?>

<div class="forum-module-shell"><main class="forum-module-main">
<section class="forum-page forum-search-page">
    <header class="forum-search-head">
        <div>
            <h1>Поиск по форуму</h1>
            <p>Темы и сообщения с учетом прав доступа к разделам.</p>
        </div>
        <a class="forum-secondary-btn" href="<?= htmlspecialchars(forum_url()) ?>">К разделам</a>
    </header>

    <form class="forum-search-form" method="get" action="<?= htmlspecialchars(url('forum/search')) ?>">
        <div class="forum-search-form__query">
            <label for="forum-search-q">Запрос</label>
            <input id="forum-search-q" type="search" name="q" value="<?= htmlspecialchars($query) ?>" minlength="<?= $min_chars ?>" maxlength="120" required>
        </div>
        <div>
            <label for="forum-search-type">Искать</label>
            <select id="forum-search-type" name="type">
                <option value="all" <?= ($filters['type'] ?? 'all') === 'all' ? 'selected' : '' ?>>Везде</option>
                <option value="topics" <?= ($filters['type'] ?? '') === 'topics' ? 'selected' : '' ?>>В темах</option>
                <option value="posts" <?= ($filters['type'] ?? '') === 'posts' ? 'selected' : '' ?>>В сообщениях</option>
            </select>
        </div>
        <div>
            <label for="forum-search-section">Раздел</label>
            <select id="forum-search-section" name="section_id">
                <option value="0">Все доступные</option>
                <?php
                $renderOptions = static function (array $items, int $level = 0) use (&$renderOptions, $filters): void {
                    foreach ($items as $item) {
                        $id = (int)($item['id'] ?? 0);
                        $prefix = str_repeat('-- ', $level);
                        ?>
                        <option value="<?= $id ?>" <?= (int)($filters['section_id'] ?? 0) === $id ? 'selected' : '' ?>>
                            <?= htmlspecialchars($prefix . (string)($item['name'] ?? 'Раздел')) ?>
                        </option>
                        <?php
                        if (!empty($item['children'])) {
                            $renderOptions((array)$item['children'], $level + 1);
                        }
                    }
                };
                $renderOptions($sections);
                ?>
            </select>
        </div>
        <div>
            <label for="forum-search-author">Автор</label>
            <input id="forum-search-author" type="search" name="author" value="<?= htmlspecialchars((string)($filters['author'] ?? '')) ?>" maxlength="80">
        </div>
        <div>
            <label for="forum-search-date-from">С даты</label>
            <input id="forum-search-date-from" type="date" name="date_from" value="<?= htmlspecialchars((string)($filters['date_from'] ?? '')) ?>">
        </div>
        <div>
            <label for="forum-search-date-to">По дату</label>
            <input id="forum-search-date-to" type="date" name="date_to" value="<?= htmlspecialchars((string)($filters['date_to'] ?? '')) ?>">
        </div>
        <button type="submit" class="forum-primary-btn">Найти</button>
    </form>

    <?php if ($query !== '' && mb_strlen($query, 'UTF-8') < $min_chars): ?>
    <div class="forum-alert forum-alert--error">Минимальная длина запроса: <?= $min_chars ?> символа.</div>
    <?php elseif ($query !== ''): ?>
    <div class="forum-search-summary">Найдено: <?= (int)($pagination['total_items'] ?? 0) ?></div>
    <?php endif; ?>

    <?php if ($query !== '' && empty($results) && mb_strlen($query, 'UTF-8') >= $min_chars): ?>
    <div class="forum-empty">
        <h2>Ничего не найдено</h2>
        <p>Попробуйте изменить запрос или снять фильтр по разделу.</p>
    </div>
    <?php endif; ?>

    <?php if (!empty($results)): ?>
    <div class="forum-search-results">
        <?php foreach ($results as $row): ?>
        <?php
        $topic = (array)($row['topic'] ?? []);
        $targetUrl = forum_topic_url($topic) . ((string)($row['entity_type'] ?? '') === 'post' ? '#post-' . (int)($row['post_id'] ?? 0) : '');
        $excerpt = (string)($row['content'] ?? '');
        if ($excerpt === '') {
            $excerpt = (string)($row['title'] ?? '');
        }
        ?>
        <article class="forum-search-result">
            <div class="forum-search-result__label">
                <?= (string)($row['entity_type'] ?? '') === 'post' ? 'Сообщение' : 'Тема' ?>
            </div>
            <h2><a href="<?= htmlspecialchars($targetUrl) ?>"><?= htmlspecialchars((string)($row['title'] ?? 'Тема')) ?></a></h2>
            <p><?= htmlspecialchars(generate_description($excerpt, 220)) ?></p>
            <div class="forum-search-result__meta">
                <span><?= htmlspecialchars((string)($row['section_name'] ?? 'Раздел')) ?></span>
                <span><?= htmlspecialchars((string)($row['author_name'] ?? $row['author_username'] ?? 'Пользователь')) ?></span>
                <?php if (!empty($row['created_at'])): ?><span><?= date('d.m.Y H:i', strtotime((string)$row['created_at'])) ?></span><?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <?php if (($pagination['total_pages'] ?? 1) > 1): ?>
    <nav class="forum-pagination" aria-label="Пагинация поиска">
        <?php for ($i = 1; $i <= (int)$pagination['total_pages']; $i++): ?>
        <a class="<?= (int)($pagination['current'] ?? 1) === $i ? 'active' : '' ?>" href="<?= htmlspecialchars(url('forum/search', array_merge($baseParams, ['page' => $i]))) ?>"><?= $i ?></a>
        <?php endfor; ?>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
</section>

</main>
<?php include __DIR__ . '/_active_sidebar.php'; ?>
</div>

<style>
.forum-search-page {
    display: grid;
    gap: 18px;
}
.forum-search-head,
.forum-search-form,
.forum-search-result {
    border: 1px solid rgba(148, 163, 184, .16);
    background: rgba(255, 255, 255, .78);
    border-radius: 12px;
}
.forum-search-head {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    padding: 18px;
}
.forum-search-head h1,
.forum-search-head p {
    margin: 0;
}
.forum-search-head p {
    margin-top: 8px;
    color: #64748b;
}
.forum-search-form {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) minmax(130px, 160px) minmax(180px, 230px) minmax(96px, 120px) minmax(130px, 150px) minmax(130px, 150px) auto;
    gap: 12px;
    align-items: end;
    padding: 16px;
}
.forum-search-form label {
    display: block;
    margin-bottom: 6px;
    color: #475569;
    font-size: .86rem;
}
.forum-search-form input,
.forum-search-form select {
    width: 100%;
    min-height: 40px;
    border-radius: 8px;
    border: 1px solid rgba(148, 163, 184, .36);
    padding: 0 10px;
    background: #fff;
}
.forum-primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding: 0 16px;
    border: 0;
    border-radius: 10px;
    background: #111827;
    color: #fff;
    text-decoration: none;
    cursor: pointer;
}
.forum-search-summary {
    color: #475569;
}
.forum-alert {
    border-radius: 10px;
    padding: 12px 14px;
    font-size: .95rem;
}
.forum-alert--error {
    background: rgba(220, 38, 38, .10);
    color: #991b1b;
}
.forum-empty {
    padding: 28px;
    border: 1px dashed rgba(148, 163, 184, .35);
    border-radius: 12px;
    background: rgba(255, 255, 255, .74);
}
.forum-search-results {
    display: grid;
    gap: 12px;
}
.forum-search-result {
    display: grid;
    gap: 8px;
    padding: 16px 18px;
}
.forum-search-result h2,
.forum-search-result p {
    margin: 0;
}
.forum-search-result p {
    color: #475569;
}
.forum-search-result__label {
    width: fit-content;
    min-height: 24px;
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    padding: 0 10px;
    background: rgba(37, 99, 235, .12);
    color: #1d4ed8;
    font-size: .78rem;
}
.forum-search-result__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    color: #64748b;
    font-size: .85rem;
}
.forum-pagination {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.forum-pagination a {
    min-width: 36px;
    height: 36px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    text-decoration: none;
    color: #111827;
    background: rgba(15, 23, 42, .06);
}
.forum-pagination a.active {
    background: #111827;
    color: #fff;
}
.forum-secondary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding: 0 14px;
    border-radius: 10px;
    background: rgba(15, 23, 42, .06);
    color: #111827;
    text-decoration: none;
    white-space: nowrap;
}
@media (max-width: 860px) {
    .forum-search-head,
    .forum-search-form {
        grid-template-columns: 1fr;
        flex-direction: column;
        align-items: stretch;
    }
}
</style>


<style>
/* Forum module unified skin: same visual language as forum/index.php */
.forum-page,
.forum-topic-page,
.forum-search-page {
    color:#222;
}
.forum-section-head,
.forum-search-head {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:14px;
    padding:16px;
    border:1px solid #d3d8da !important;
    border-radius:4px !important;
    background:linear-gradient(135deg,#ffffff 0%,#eef6f7 100%) !important;
    box-shadow:none !important;
}
.forum-section-head h1,
.forum-search-head h1 {
    color:#050505;
    font-size:1.55rem;
    line-height:1.15;
}
.forum-section-head p,
.forum-search-head p {
    margin-top:5px;
    color:#61717a;
    font-size:.86rem;
}
.forum-primary-btn,
.forum-secondary-btn {
    min-height:36px !important;
    padding:0 13px !important;
    border-radius:4px !important;
    font-size:.86rem !important;
    font-weight:500 !important;
}
.forum-primary-btn {
    border:1px solid #173e57 !important;
    background:#173e57 !important;
    color:#fff !important;
}
.forum-secondary-btn {
    border:1px solid #c9d3d5 !important;
    background:#fff !important;
    color:#314d59 !important;
}
.forum-rules,
.forum-empty,
.forum-topic-card,
.forum-search-form,
.forum-search-result,
.forum-post,
.forum-poll,
.forum-topic-modbar {
    border:1px solid #d3d8da !important;
    border-radius:3px !important;
    background:#fff !important;
    box-shadow:0 1px 2px rgba(15,23,42,.06) !important;
}
.forum-topic-card:hover,
.forum-search-result:hover {
    background:#fbfcfc !important;
}
.forum-badge {
    border-radius:4px !important;
}
.forum-post__author,
.forum-post-author {
    background:#fbfcfc;
}
@media (max-width:760px) {
    .forum-section-head,
    .forum-search-head {
        align-items:flex-start;
        flex-direction:column;
    }
}
</style>
<?php
$__mp_module_skin = __DIR__ . '/../_module_skin.php';
if (!is_file($__mp_module_skin)) {
    $__mp_module_skin = dirname(__DIR__, 2) . '/_module_skin.php';
}
if (is_file($__mp_module_skin)) {
    require $__mp_module_skin;
}
unset($__mp_module_skin);
?>

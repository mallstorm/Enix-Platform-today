<?php
$forum_sections = $forum_sections ?? [];
$forum_stats = (array)($forum_stats ?? []);
$latest_forum_posts = $latest_forum_posts ?? [];
$active_forum_topics = $active_forum_topics ?? [];
$hot_forum_topics = $hot_forum_topics ?? [];
$unanswered_forum_topics = $unanswered_forum_topics ?? [];
$forum_unread_notifications = (int)($forum_unread_notifications ?? 0);
$flash = $flash ?? [];
$user = $user ?? null;

$formatForumDate = static function (?string $value): string {
    $ts = $value ? strtotime($value) : false;
    return $ts ? date('d.m.Y H:i', $ts) : '';
};

$formatForumNumber = static function ($value): string {
    return number_format((int)$value, 0, ',', ' ');
};

$shortText = static function (string $value, int $limit = 96): string {
    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($value, 0, $limit, '...', 'UTF-8');
    }
    return strlen($value) > $limit ? substr($value, 0, $limit - 3) . '...' : $value;
};

$renderTopicMini = static function (array $topic, string $mode = 'default') use ($formatForumDate, $formatForumNumber): void {
    $date = $formatForumDate((string)($topic['last_post_at'] ?? $topic['created_at'] ?? ''));
    ?>
    <article class="forum-topic-mini <?= !empty($topic['is_unread']) ? 'is-unread' : '' ?>">
        <div class="forum-topic-mini__dot" aria-hidden="true"></div>
        <div class="forum-topic-mini__body">
            <a href="<?= htmlspecialchars((string)($topic['topic_url'] ?? forum_topic_url($topic))) ?>">
                <?= htmlspecialchars((string)($topic['title'] ?? 'Тема форума')) ?>
            </a>
            <div class="forum-topic-mini__meta">
                <?php if (!empty($topic['section_name'])): ?><span><?= htmlspecialchars((string)$topic['section_name']) ?></span><?php endif; ?>
                <?php if ($date !== ''): ?><time datetime="<?= htmlspecialchars((string)($topic['last_post_at'] ?? $topic['created_at'] ?? '')) ?>"><?= htmlspecialchars($date) ?></time><?php endif; ?>
            </div>
        </div>
        <?php if ($mode === 'hot'): ?>
        <strong><?= $formatForumNumber($topic['views'] ?? 0) ?></strong>
        <?php else: ?>
        <strong><?= $formatForumNumber($topic['replies_count'] ?? 0) ?></strong>
        <?php endif; ?>
    </article>
    <?php
};

$renderForumRow = static function (array $section) use ($formatForumDate, $formatForumNumber): void {
    $sectionType = (string)($section['type'] ?? 'forum');
    $isLink = $sectionType === 'link';
    $url = $isLink && !empty($section['external_url'])
        ? (string)$section['external_url']
        : forum_section_url($section);
    $lastTopic = is_array($section['last_topic'] ?? null) ? $section['last_topic'] : null;
    $lastAuthor = is_array($section['last_post_author'] ?? null) ? $section['last_post_author'] : null;
    $lastDate = $formatForumDate((string)($section['last_post_at'] ?? ''));
    $lastAuthorName = trim((string)($lastAuthor['name'] ?? $lastAuthor['username'] ?? ''));
    ?>
    <article class="forum-index-row">
        <div class="forum-index-row__icon" aria-hidden="true">
            <span></span>
        </div>

        <div class="forum-index-row__main">
            <h3><a href="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars((string)($section['name'] ?? 'Раздел')) ?></a></h3>
            <?php if (!empty($section['description'])): ?>
            <p><?= htmlspecialchars((string)$section['description']) ?></p>
            <?php endif; ?>
        </div>

        <div class="forum-index-row__count">
            <strong><?= $formatForumNumber($section['topics_count'] ?? 0) ?></strong>
            <span>тем</span>
        </div>

        <div class="forum-index-row__count">
            <strong><?= $formatForumNumber($section['posts_count'] ?? 0) ?></strong>
            <span>сообщений</span>
        </div>

        <div class="forum-index-row__last">
            <?php if ($lastTopic): ?>
            <a class="forum-index-row__last-link" href="<?= htmlspecialchars(forum_topic_url($lastTopic)) ?>">
                <?= htmlspecialchars((string)($lastTopic['title'] ?? 'Последняя тема')) ?>
            </a>
            <div class="forum-index-row__last-meta">
                <?php if ($lastAuthorName !== ''): ?>
                <span>От <?= htmlspecialchars($lastAuthorName) ?></span>
                <?php endif; ?>
                <?php if ($lastDate !== ''): ?>
                <time datetime="<?= htmlspecialchars((string)($section['last_post_at'] ?? '')) ?>"><?= htmlspecialchars($lastDate) ?></time>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <span class="forum-index-muted">Пока нет сообщений</span>
            <?php endif; ?>
        </div>
    </article>
    <?php
};
?>

<section class="forum-index">
    <header class="forum-index__titlebar">
        <div>
            <h1>Форумы</h1>
            <p>Разделы сообщества, свежие обсуждения и темы, где ждут ответа.</p>
        </div>
        <nav class="forum-index__tools" aria-label="Действия форума">
            <a href="<?= htmlspecialchars(url('forum/search')) ?>">Поиск</a>
            <?php if (!empty($user)): ?>
            <a href="<?= htmlspecialchars(url('forum/notifications')) ?>">
                Уведомления<?= $forum_unread_notifications > 0 ? ' (' . $forum_unread_notifications . ')' : '' ?>
            </a>
            <a href="<?= htmlspecialchars(url('forum/subscriptions')) ?>">Подписки</a>
            <?php else: ?>
            <a href="<?= htmlspecialchars(url('login')) ?>">Войти</a>
            <?php endif; ?>
            <?php if (!empty($user) && (int)($user['group_id'] ?? 999) <= 2): ?>
            <a href="<?= htmlspecialchars(url('forum/mod')) ?>">Модерация</a>
            <?php endif; ?>
        </nav>
    </header>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <section class="forum-index-stats" aria-label="Статистика форума">
        <div><strong><?= $formatForumNumber($forum_stats['sections'] ?? 0) ?></strong><span>разделов</span></div>
        <div><strong><?= $formatForumNumber($forum_stats['topics'] ?? 0) ?></strong><span>тем</span></div>
        <div><strong><?= $formatForumNumber($forum_stats['posts'] ?? 0) ?></strong><span>сообщений</span></div>
        <div><strong><?= $formatForumNumber($forum_stats['users'] ?? 0) ?></strong><span>участников</span></div>
    </section>

    <div class="forum-index__shell">
        <div class="forum-index__main">
            <?php if (empty($forum_sections)): ?>
            <div class="forum-index-empty">
                <h2>Разделы форума пока не созданы</h2>
                <p>Добавьте первую категорию или форум через админ-панель.</p>
            </div>
            <?php else: ?>
                <?php foreach ($forum_sections as $section): ?>
                    <?php
                    $children = array_values((array)($section['children'] ?? []));
                    $isCategory = (string)($section['type'] ?? 'forum') === 'category';
                    ?>
                    <section class="forum-index-category">
                        <header class="forum-index-category__head">
                            <h2>
                                <?php if ($isCategory): ?>
                                <?= htmlspecialchars((string)($section['name'] ?? 'Категория')) ?>
                                <?php else: ?>
                                <a href="<?= htmlspecialchars(forum_section_url($section)) ?>"><?= htmlspecialchars((string)($section['name'] ?? 'Раздел')) ?></a>
                                <?php endif; ?>
                            </h2>
                            <?php if (!empty($section['description'])): ?>
                            <p><?= htmlspecialchars((string)$section['description']) ?></p>
                            <?php endif; ?>
                        </header>

                        <div class="forum-index-category__body">
                            <?php if (!empty($children)): ?>
                                <?php foreach ($children as $child): ?>
                                    <?php $renderForumRow((array)$child); ?>
                                <?php endforeach; ?>
                            <?php elseif (!$isCategory): ?>
                                <?php $renderForumRow((array)$section); ?>
                            <?php else: ?>
                            <div class="forum-index-category__empty">В этой категории пока нет разделов.</div>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <aside class="forum-index-side" aria-label="Активность форума">
            <section class="forum-side-block forum-side-block--accent">
                <h2>Активные темы</h2>
                <?php if (empty($active_forum_topics)): ?>
                <div class="forum-side-empty">Активных тем пока нет.</div>
                <?php else: ?>
                <div class="forum-topic-mini-list">
                    <?php foreach ($active_forum_topics as $topic): ?>
                    <?php $renderTopicMini((array)$topic); ?>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>

            <section class="forum-side-block">
                <h2>Последние сообщения</h2>
                <?php if (empty($latest_forum_posts)): ?>
                <div class="forum-side-empty">Новых сообщений пока нет.</div>
                <?php else: ?>
                <div class="forum-index-latest__list">
                    <?php foreach ($latest_forum_posts as $item): ?>
                    <?php
                    $authorName = trim((string)($item['author_name'] ?? 'Пользователь'));
                    $initial = function_exists('mb_substr') ? mb_substr($authorName, 0, 1, 'UTF-8') : substr($authorName, 0, 1);
                    $date = $formatForumDate((string)($item['created_at'] ?? ''));
                    ?>
                    <article class="forum-index-latest__item">
                        <div class="forum-index-latest__avatar" aria-hidden="true"><?= htmlspecialchars($initial !== '' ? $initial : 'F') ?></div>
                        <div class="forum-index-latest__body">
                            <a href="<?= htmlspecialchars((string)($item['topic_url'] ?? '#')) ?>"><?= htmlspecialchars((string)($item['topic_title'] ?? 'Тема форума')) ?></a>
                            <div class="forum-index-latest__meta">
                                <span>От <?= htmlspecialchars($authorName) ?></span>
                                <?php if ($date !== ''): ?>
                                <time datetime="<?= htmlspecialchars((string)($item['created_at'] ?? '')) ?>"><?= htmlspecialchars($date) ?></time>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($item['content'])): ?>
                            <p><?= htmlspecialchars($shortText((string)$item['content'], 118)) ?></p>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>

            <section class="forum-side-block">
                <h2>Горячие темы</h2>
                <?php if (empty($hot_forum_topics)): ?>
                <div class="forum-side-empty">Пока нет популярных тем.</div>
                <?php else: ?>
                <div class="forum-topic-mini-list">
                    <?php foreach ($hot_forum_topics as $topic): ?>
                    <?php $renderTopicMini((array)$topic, 'hot'); ?>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>

            <section class="forum-side-block">
                <h2>Без ответов</h2>
                <?php if (empty($unanswered_forum_topics)): ?>
                <div class="forum-side-empty">Все темы уже получили ответы.</div>
                <?php else: ?>
                <div class="forum-topic-mini-list">
                    <?php foreach ($unanswered_forum_topics as $topic): ?>
                    <?php $renderTopicMini((array)$topic); ?>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>
        </aside>
    </div>
</section>

<style>
.forum-index {
    display: grid;
    gap: 12px;
    color: #222;
}
.forum-index__titlebar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 16px;
    border: 1px solid #d3d8da;
    border-radius: 4px;
    background: linear-gradient(135deg, #ffffff 0%, #eef6f7 100%);
}
.forum-index__titlebar h1,
.forum-index__titlebar p {
    margin: 0;
}
.forum-index__titlebar h1 {
    color: #050505;
    font-size: 1.55rem;
    line-height: 1.15;
}
.forum-index__titlebar p {
    margin-top: 5px;
    color: #61717a;
    font-size: .86rem;
}
.forum-index__tools {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 6px;
}
.forum-index__tools a {
    display: inline-flex;
    align-items: center;
    min-height: 30px;
    padding: 0 10px;
    border: 1px solid #c9d3d5;
    border-radius: 4px;
    background: #fff;
    color: #314d59;
    font-size: .82rem;
    font-weight: 500;
}
.forum-index-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
}
.forum-index-stats div {
    min-height: 74px;
    padding: 14px;
    border: 1px solid #d3d8da;
    border-radius: 4px;
    background: #fff;
    box-shadow: 0 1px 2px rgba(15, 23, 42, .05);
}
.forum-index-stats strong {
    display: block;
    color: #173e57;
    font-size: 1.5rem;
    line-height: 1;
}
.forum-index-stats span {
    display: block;
    margin-top: 7px;
    color: #667782;
    font-size: .78rem;
}
.forum-index__shell {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 292px;
    gap: 12px;
    align-items: start;
}
.forum-index__main,
.forum-index-side,
.forum-topic-mini-list {
    display: grid;
    gap: 12px;
}
.forum-index-category,
.forum-side-block,
.forum-index-empty {
    border: 1px solid #d3d8da;
    border-radius: 3px;
    background: #fff;
    box-shadow: 0 1px 2px rgba(15, 23, 42, .06);
}
.forum-index-category {
    overflow: hidden;
}
.forum-index-category__head {
    min-height: 42px;
    padding: 12px 16px;
    background:
        linear-gradient(90deg, rgba(10, 50, 63, .88), rgba(89, 136, 111, .72)),
        linear-gradient(135deg, #123746, #7d9f86);
    color: #fff;
}
.forum-index-category__head h2,
.forum-index-category__head p,
.forum-side-block h2 {
    margin: 0;
}
.forum-index-category__head h2 {
    font-size: .98rem;
    line-height: 1.2;
}
.forum-index-category__head p {
    margin-top: 5px;
    color: rgba(255,255,255,.78);
    font-size: .78rem;
}
.forum-index-category__head a {
    color: inherit;
}
.forum-index-category__body {
    display: grid;
}
.forum-index-row {
    display: grid;
    grid-template-columns: 44px minmax(0, 1fr) 72px 86px minmax(180px, 210px);
    gap: 10px;
    align-items: center;
    min-height: 66px;
    padding: 10px 12px;
    border-top: 1px solid #eceff0;
    background: #fff;
}
.forum-index-row:first-child {
    border-top: 0;
}
.forum-index-row:hover {
    background: #fbfcfc;
}
.forum-index-row__icon {
    display: flex;
    align-items: center;
    justify-content: center;
}
.forum-index-row__icon span {
    width: 30px;
    height: 30px;
    border: 1px solid #9fc1ca;
    border-radius: 4px;
    background:
        linear-gradient(90deg, transparent 9px, rgba(255,255,255,.7) 9px 11px, transparent 11px),
        linear-gradient(180deg, #eef8fa 0 45%, #e8ba56 45% 58%, #d26f34 58% 100%);
    box-shadow: inset 0 0 0 2px rgba(255,255,255,.55);
}
.forum-index-row__main h3 {
    margin: 0;
    font-size: .9rem;
    line-height: 1.25;
}
.forum-index-row__main h3 a {
    color: #111;
    font-weight: 800;
}
.forum-index-row__main p {
    margin: 5px 0 0;
    color: #667782;
    font-size: .78rem;
    line-height: 1.35;
}
.forum-index-row__count {
    text-align: center;
}
.forum-index-row__count strong {
    display: block;
    color: #56422d;
    font-size: .96rem;
    font-weight: 500;
}
.forum-index-row__count span {
    display: block;
    color: #71818b;
    font-size: .74rem;
}
.forum-index-row__last {
    min-width: 0;
    font-size: .76rem;
    line-height: 1.35;
}
.forum-index-row__last-link {
    display: block;
    overflow: hidden;
    color: #173e57;
    font-weight: 500;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.forum-index-row__last-meta {
    display: grid;
    gap: 1px;
    margin-top: 3px;
    color: #6f7f88;
}
.forum-index-muted,
.forum-index-category__empty,
.forum-side-empty {
    color: #77858d;
}
.forum-index-category__empty,
.forum-index-empty,
.forum-side-empty {
    padding: 18px;
}
.forum-index-empty h2,
.forum-index-empty p {
    margin: 0;
}
.forum-index-empty p {
    margin-top: 6px;
    color: #667782;
}
.forum-side-block {
    overflow: hidden;
}
.forum-side-block h2 {
    padding: 12px 14px;
    border-bottom: 1px solid #e4e8ea;
    color: #111;
    font-size: .9rem;
}
.forum-side-block--accent h2 {
    background: #173e57;
    color: #fff;
}
.forum-topic-mini {
    display: grid;
    grid-template-columns: 10px minmax(0, 1fr) auto;
    gap: 9px;
    align-items: center;
    padding: 10px 12px;
    border-top: 1px solid #edf0f1;
}
.forum-topic-mini:first-child {
    border-top: 0;
}
.forum-topic-mini__dot {
    width: 8px;
    height: 8px;
    border-radius: 999px;
    background: #c3cdd2;
}
.forum-topic-mini.is-unread .forum-topic-mini__dot {
    background: #d26f34;
}
.forum-topic-mini__body {
    min-width: 0;
}
.forum-topic-mini a {
    display: block;
    overflow: hidden;
    color: #173e57;
    font-size: .8rem;
    font-weight: 800;
    line-height: 1.3;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.forum-topic-mini__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 3px 6px;
    margin-top: 3px;
    color: #71818b;
    font-size: .71rem;
}
.forum-topic-mini strong {
    color: #5f6d75;
    font-size: .78rem;
    font-weight: 500;
}
.forum-index-latest__list {
    display: grid;
}
.forum-index-latest__item {
    display: grid;
    grid-template-columns: 32px minmax(0, 1fr);
    gap: 10px;
    padding: 12px;
    border-top: 1px solid #edf0f1;
}
.forum-index-latest__item:first-child {
    border-top: 0;
}
.forum-index-latest__avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    border-radius: 3px;
    background: #5aa6c8;
    color: #fff;
    font-weight: 800;
    text-transform: uppercase;
}
.forum-index-latest__body {
    min-width: 0;
}
.forum-index-latest__body a {
    display: block;
    overflow: hidden;
    color: #173e57;
    font-size: .78rem;
    font-weight: 800;
    line-height: 1.3;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.forum-index-latest__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 3px 6px;
    margin-top: 2px;
    color: #71818b;
    font-size: .72rem;
}
.forum-index-latest__body p {
    margin: 7px 0 0;
    color: #333;
    font-size: .74rem;
    line-height: 1.35;
}
.forum-alert {
    border-radius: 4px;
    padding: 10px 12px;
    font-size: .9rem;
}
.forum-alert--success {
    background: rgba(5, 150, 105, .12);
    color: #065f46;
}
.forum-alert--error {
    background: rgba(220, 38, 38, .10);
    color: #991b1b;
}
@media (max-width: 1100px) {
    .forum-index__shell {
        grid-template-columns: 1fr;
    }
    .forum-index-side {
        order: 2;
    }
}
@media (max-width: 760px) {
    .forum-index__titlebar {
        align-items: flex-start;
        flex-direction: column;
    }
    .forum-index__tools {
        justify-content: flex-start;
    }
    .forum-index-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .forum-index-row {
        grid-template-columns: 36px minmax(0, 1fr);
    }
    .forum-index-row__count,
    .forum-index-row__last {
        grid-column: 2;
        text-align: left;
    }
    .forum-index-row__count {
        display: flex;
        gap: 6px;
    }
}
@media (max-width: 520px) {
    .forum-index-stats {
        grid-template-columns: 1fr;
    }
    .forum-index-row {
        grid-template-columns: 1fr;
    }
    .forum-index-row__icon {
        display: none;
    }
    .forum-index-row__count,
    .forum-index-row__last {
        grid-column: auto;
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

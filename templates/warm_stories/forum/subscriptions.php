<?php
$subscriptions = $subscriptions ?? ['topics' => [], 'sections' => []];
$topicSubscriptions = (array)($subscriptions['topics'] ?? []);
$sectionSubscriptions = (array)($subscriptions['sections'] ?? []);
$flash = $flash ?? [];
?>

<section class="forum-page forum-subscriptions-page">
    <header class="forum-subscriptions-head">
        <div>
            <h1>Подписки форума</h1>
            <p>Темы и разделы, по которым включены уведомления.</p>
        </div>
        <a class="forum-secondary-btn" href="<?= htmlspecialchars(forum_url()) ?>">К форуму</a>
    </header>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <section class="forum-subscription-block">
        <h2>Темы</h2>
        <?php if (empty($topicSubscriptions)): ?>
        <p class="forum-muted-text">Подписок на темы пока нет.</p>
        <?php else: ?>
        <div class="forum-subscription-list">
            <?php foreach ($topicSubscriptions as $item): ?>
            <?php
            $topic = (array)($item['topic'] ?? []);
            $section = (array)($item['section'] ?? []);
            $topic['section'] = $section;
            $topic['section_slug'] = (string)($section['slug'] ?? '');
            ?>
            <article class="forum-subscription-card">
                <div>
                    <h3><a href="<?= htmlspecialchars(forum_topic_url($topic)) ?>"><?= htmlspecialchars((string)($topic['title'] ?? 'Тема')) ?></a></h3>
                    <p><?= htmlspecialchars((string)($section['name'] ?? 'Раздел')) ?> · <?= htmlspecialchars((string)($item['notification_type'] ?? 'site')) ?></p>
                </div>
                <form method="post" action="<?= htmlspecialchars(url('forum/subscriptions/topic/' . (int)($item['id'] ?? 0) . '/delete')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="forum-secondary-btn">Удалить</button>
                </form>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <section class="forum-subscription-block">
        <h2>Разделы</h2>
        <?php if (empty($sectionSubscriptions)): ?>
        <p class="forum-muted-text">Подписок на разделы пока нет.</p>
        <?php else: ?>
        <div class="forum-subscription-list">
            <?php foreach ($sectionSubscriptions as $item): ?>
            <?php $section = (array)($item['section'] ?? []); ?>
            <article class="forum-subscription-card">
                <div>
                    <h3><a href="<?= htmlspecialchars(forum_section_url($section)) ?>"><?= htmlspecialchars((string)($section['name'] ?? 'Раздел')) ?></a></h3>
                    <p><?= htmlspecialchars((string)($item['notification_type'] ?? 'site')) ?></p>
                </div>
                <form method="post" action="<?= htmlspecialchars(url('forum/subscriptions/section/' . (int)($item['id'] ?? 0) . '/delete')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="forum-secondary-btn">Удалить</button>
                </form>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</section>

<style>
.forum-subscriptions-page {
    display: grid;
    gap: 18px;
}
.forum-subscriptions-head,
.forum-subscription-block,
.forum-subscription-card {
    border: 1px solid rgba(148, 163, 184, .16);
    background: rgba(255, 255, 255, .78);
    border-radius: 12px;
}
.forum-subscriptions-head {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    padding: 18px;
}
.forum-subscriptions-head h1,
.forum-subscriptions-head p,
.forum-subscription-card h3,
.forum-subscription-card p {
    margin: 0;
}
.forum-subscriptions-head p,
.forum-subscription-card p,
.forum-muted-text {
    color: #64748b;
}
.forum-subscription-block {
    display: grid;
    gap: 12px;
    padding: 18px;
}
.forum-subscription-list {
    display: grid;
    gap: 10px;
}
.forum-subscription-card {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    padding: 14px 16px;
}
.forum-secondary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding: 0 14px;
    border: 0;
    border-radius: 10px;
    background: rgba(15, 23, 42, .06);
    color: #111827;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
}
.forum-alert {
    border-radius: 10px;
    padding: 12px 14px;
    font-size: .95rem;
}
.forum-alert--success {
    background: rgba(5, 150, 105, .12);
    color: #065f46;
}
.forum-alert--error {
    background: rgba(220, 38, 38, .10);
    color: #991b1b;
}
@media (max-width: 760px) {
    .forum-subscriptions-head,
    .forum-subscription-card {
        flex-direction: column;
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

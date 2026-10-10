<?php
$notifications = array_values((array)($notifications ?? []));
$unreadCount = (int)($unread_count ?? 0);
$flash = $flash ?? [];

$formatForumDate = static function (?string $value): string {
    $ts = $value ? strtotime($value) : false;
    return $ts ? date('d.m.Y H:i', $ts) : '';
};

$notificationTypeLabel = static function (string $type): string {
    return match ($type) {
        'topic' => 'Новая тема',
        'post' => 'Ответ',
        'section' => 'Раздел',
        'warning' => 'Предупреждение',
        'report' => 'Жалоба',
        default => 'Событие',
    };
};
?>

<section class="forum-page forum-notifications-page">
    <header class="forum-notifications-head">
        <div>
            <h1>Уведомления форума</h1>
            <p>Ответы в подписанных темах, новые темы в разделах и важные события форума.</p>
        </div>
        <div class="forum-notifications-head__actions">
            <a class="forum-secondary-btn" href="<?= htmlspecialchars(forum_url()) ?>">К форуму</a>
            <?php if ($unreadCount > 0): ?>
            <form method="post" action="<?= htmlspecialchars(url('forum/notifications/read-all')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="forum-primary-btn">Прочитать все</button>
            </form>
            <?php endif; ?>
        </div>
    </header>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <div class="forum-notifications-summary">
        <div>
            <strong><?= $unreadCount ?></strong>
            <span>новых</span>
        </div>
        <div>
            <strong><?= count($notifications) ?></strong>
            <span>в списке</span>
        </div>
    </div>

    <?php if (empty($notifications)): ?>
    <section class="forum-notifications-empty">
        <h2>Уведомлений пока нет</h2>
        <p>Подпишитесь на интересные темы или разделы, чтобы получать здесь новые ответы и темы.</p>
    </section>
    <?php else: ?>
    <div class="forum-notification-list">
        <?php foreach ($notifications as $item): ?>
        <?php
        $isUnread = empty($item['is_read']);
        $type = (string)($item['entity_type'] ?? '');
        $actor = (array)($item['actor'] ?? []);
        $actorName = trim((string)($actor['name'] ?? $actor['username'] ?? ''));
        $section = (array)($item['section'] ?? []);
        $date = $formatForumDate((string)($item['created_at'] ?? ''));
        ?>
        <article class="forum-notification-card <?= $isUnread ? 'is-unread' : '' ?>">
            <div class="forum-notification-card__mark" aria-hidden="true"></div>
            <div class="forum-notification-card__body">
                <div class="forum-notification-card__meta">
                    <span><?= htmlspecialchars($notificationTypeLabel($type)) ?></span>
                    <?php if (!empty($section['name'])): ?>
                    <span><?= htmlspecialchars((string)$section['name']) ?></span>
                    <?php endif; ?>
                    <?php if ($date !== ''): ?>
                    <time datetime="<?= htmlspecialchars((string)($item['created_at'] ?? '')) ?>"><?= htmlspecialchars($date) ?></time>
                    <?php endif; ?>
                </div>
                <h2><?= htmlspecialchars((string)($item['title'] ?? 'Событие форума')) ?></h2>
                <?php if ($actorName !== ''): ?>
                <p>Автор события: <?= htmlspecialchars($actorName) ?></p>
                <?php endif; ?>
            </div>
            <form method="post" action="<?= htmlspecialchars(url('forum/notifications/' . (int)($item['id'] ?? 0) . '/read')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="<?= $isUnread ? 'forum-primary-btn' : 'forum-secondary-btn' ?>">
                    <?= $isUnread ? 'Открыть' : 'Перейти' ?>
                </button>
            </form>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<style>
.forum-notifications-page {
    display: grid;
    gap: 14px;
    color: #17202a;
}
.forum-notifications-head {
    display: flex;
    justify-content: space-between;
    gap: 18px;
    padding: 18px;
    border: 1px solid #d7dee2;
    border-radius: 6px;
    background: linear-gradient(135deg, #ffffff 0%, #eef6f7 100%);
}
.forum-notifications-head h1,
.forum-notifications-head p,
.forum-notification-card h2,
.forum-notification-card p,
.forum-notifications-empty h2,
.forum-notifications-empty p {
    margin: 0;
}
.forum-notifications-head p,
.forum-notification-card p,
.forum-notifications-empty p {
    color: #64717b;
}
.forum-notifications-head__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: flex-start;
    justify-content: flex-end;
}
.forum-notifications-head__actions form,
.forum-notification-card form {
    margin: 0;
}
.forum-notifications-summary {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}
.forum-notifications-summary div {
    min-height: 70px;
    padding: 14px;
    border: 1px solid #d7dee2;
    border-radius: 6px;
    background: #fff;
}
.forum-notifications-summary strong {
    display: block;
    color: #173e57;
    font-size: 1.5rem;
    line-height: 1;
}
.forum-notifications-summary span {
    display: block;
    margin-top: 6px;
    color: #64717b;
    font-size: .82rem;
}
.forum-notification-list {
    display: grid;
    gap: 10px;
}
.forum-notification-card {
    display: grid;
    grid-template-columns: 12px minmax(0, 1fr) auto;
    gap: 12px;
    align-items: center;
    padding: 14px;
    border: 1px solid #dce3e6;
    border-radius: 6px;
    background: #fff;
}
.forum-notification-card.is-unread {
    border-color: #9dc3cf;
    background: #f5fbfc;
}
.forum-notification-card__mark {
    width: 8px;
    height: 46px;
    border-radius: 999px;
    background: #d6dee2;
}
.forum-notification-card.is-unread .forum-notification-card__mark {
    background: #3284a0;
}
.forum-notification-card__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 5px;
    color: #6b7881;
    font-size: .76rem;
}
.forum-notification-card__meta span,
.forum-notification-card__meta time {
    display: inline-flex;
    align-items: center;
    min-height: 22px;
    padding: 0 8px;
    border-radius: 999px;
    background: #eef3f5;
}
.forum-notification-card h2 {
    color: #17202a;
    font-size: .96rem;
    line-height: 1.3;
}
.forum-primary-btn,
.forum-secondary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 36px;
    padding: 0 13px;
    border: 0;
    border-radius: 5px;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
}
.forum-primary-btn {
    background: #173e57;
    color: #fff;
}
.forum-secondary-btn {
    background: #edf2f4;
    color: #17202a;
}
.forum-notifications-empty {
    padding: 22px;
    border: 1px solid #d7dee2;
    border-radius: 6px;
    background: #fff;
}
.forum-alert {
    border-radius: 5px;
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
@media (max-width: 760px) {
    .forum-notifications-head,
    .forum-notification-card {
        grid-template-columns: 1fr;
        align-items: stretch;
    }
    .forum-notifications-head {
        flex-direction: column;
    }
    .forum-notifications-head__actions {
        justify-content: flex-start;
    }
    .forum-notification-card__mark {
        width: 100%;
        height: 6px;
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

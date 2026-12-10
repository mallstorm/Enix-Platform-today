<?php
$forum_section = $forum_section ?? [];
$topic = $topic ?? [];
$posts = $posts ?? [];
$forum_poll = $forum_poll ?? null;
$attachments_by_post = $attachments_by_post ?? [];
$reactions_by_post = $reactions_by_post ?? [];
$reaction_labels = $reaction_labels ?? ['like' => 'Нравится', 'useful' => 'Полезно', 'agree' => 'Согласен'];
$ranks_by_user = $ranks_by_user ?? [];
$pagination = $pagination ?? [];
$flash = $flash ?? [];
$can_reply = !empty($can_reply);
$can_moderate_section = !empty($can_moderate_section);
$can_edit_posts = $can_edit_posts ?? [];
$is_topic_subscribed = !empty($is_topic_subscribed);
$user = $user ?? null;
$replyUrl = forum_topic_url($topic) . '/reply';

$renderForumContent = static function (string $content): string {
    $escaped = htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $escaped = preg_replace_callback('/\[quote(?:=(?:&quot;)?([^\]&]+)(?:&quot;)?)?\](.*?)\[\/quote\]/isu', static function (array $m): string {
        $author = trim((string)($m[1] ?? ''));
        $body = trim((string)($m[2] ?? ''));
        $caption = $author !== '' ? '<strong>' . htmlspecialchars($author, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' писал:</strong>' : '<strong>Цитата:</strong>';
        return '<blockquote class="forum-quote">' . $caption . '<div>' . nl2br($body) . '</div></blockquote>';
    }, $escaped) ?? $escaped;
    $escaped = preg_replace('/\[b\](.*?)\[\/b\]/isu', '<strong>$1</strong>', $escaped) ?? $escaped;
    $escaped = preg_replace('/\[i\](.*?)\[\/i\]/isu', '<em>$1</em>', $escaped) ?? $escaped;
    $escaped = preg_replace('/\[u\](.*?)\[\/u\]/isu', '<u>$1</u>', $escaped) ?? $escaped;
    $escaped = preg_replace('/\[code\](.*?)\[\/code\]/isu', '<pre class="forum-code"><code>$1</code></pre>', $escaped) ?? $escaped;
    return nl2br($escaped);
};
?>

<div class="forum-module-shell"><main class="forum-module-main">
<section class="forum-page forum-topic-page">
    <nav class="forum-thread-nav" aria-label="Навигация форума"><a href="<?= htmlspecialchars(forum_url()) ?>">Форум</a><span aria-hidden="true">/</span><a href="<?= htmlspecialchars(forum_section_url($forum_section)) ?>"><?= htmlspecialchars((string)($forum_section['name'] ?? 'Раздел')) ?></a></nav>
    <header class="forum-section-head">
        <div>
            <div class="forum-topic-flags">
                <?php if (!empty($topic['is_pinned'])): ?><span class="forum-badge">Закреплена</span><?php endif; ?>
                <?php if (!empty($topic['is_closed'])): ?><span class="forum-badge forum-badge--muted">Закрыта</span><?php endif; ?>
                <?php if (!empty($topic['prefix']['name'])): ?><span class="forum-badge forum-badge--accent"><?= htmlspecialchars((string)$topic['prefix']['name']) ?></span><?php endif; ?>
            </div>
            <h1><?= htmlspecialchars((string)($topic['title'] ?? 'Topic')) ?></h1>
            <p>
                <?= htmlspecialchars((string)($forum_section['name'] ?? 'Forum')) ?>
                <?php if (!empty($topic['author'])): ?>
                    &middot; <?= htmlspecialchars((string)($topic['author']['name'] ?? $topic['author']['username'] ?? 'User')) ?>
                <?php endif; ?>
            </p>
        </div>
        <div class="forum-topic-actions">
            <?php if ($can_reply): ?>
            <a class="forum-primary-btn" href="#forum-quick-reply">Ответить</a>
            <?php endif; ?>
            <?php if (!empty($user)): ?>
            <form method="post" action="<?= htmlspecialchars(forum_topic_url($topic) . '/subscribe') ?>" class="forum-inline-form">
                <?= csrf_field() ?>
                <?php if (!$is_topic_subscribed): ?>
                <select name="notification_type" class="forum-subscribe-mode" aria-label="Тип уведомлений">
                    <option value="site">На сайте</option>
                    <option value="email">Email</option>
                </select>
                <?php endif; ?>
                <button type="submit" class="forum-secondary-btn"><?= $is_topic_subscribed ? 'Отписаться' : 'Подписаться' ?></button>
            </form>
            <?php endif; ?>
            <a class="forum-secondary-btn" href="<?= htmlspecialchars(url('forum/topic/' . (int)($topic['id'] ?? 0) . '/report')) ?>">Жалоба</a>
            <?php if ($can_moderate_section): ?>
            <a class="forum-secondary-btn" href="<?= htmlspecialchars(url('forum/mod')) ?>">Модерация</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($can_moderate_section): ?>
    <div class="forum-topic-modbar">
        <?php
        $topicId = (int)($topic['id'] ?? 0);
        $topicActions = [
            !empty($topic['is_pinned']) ? 'unpin' : 'pin' => !empty($topic['is_pinned']) ? 'Открепить' : 'Закрепить',
            !empty($topic['is_closed']) ? 'open' : 'close' => !empty($topic['is_closed']) ? 'Открыть' : 'Закрыть',
            'hide' => 'Скрыть',
            'publish' => 'Опубликовать',
            'delete_soft' => 'Удалить',
        ];
        foreach ($topicActions as $actionKey => $label):
        ?>
        <form method="post" action="<?= htmlspecialchars(url('forum/mod/topic/' . $topicId . '/' . $actionKey)) ?>">
            <?= csrf_field() ?>
            <button type="submit"><?= htmlspecialchars($label) ?></button>
        </form>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <?php if (is_array($forum_poll) && !empty($forum_poll)): ?>
    <section class="forum-poll" id="forum-poll">
        <header>
            <div>
                <h2><?= htmlspecialchars((string)($forum_poll['question'] ?? 'Опрос')) ?></h2>
                <p>
                    <?= !empty($forum_poll['allow_multiple']) ? 'Можно выбрать несколько вариантов' : 'Можно выбрать один вариант' ?>
                    · <?= (int)($forum_poll['total_votes'] ?? 0) ?> голосов
                    <?php if (!empty($forum_poll['closes_at'])): ?>
                    · до <?= date('d.m.Y H:i', strtotime((string)$forum_poll['closes_at'])) ?>
                    <?php endif; ?>
                </p>
            </div>
            <?php if (!empty($forum_poll['has_user_voted'])): ?><span>Ваш голос учтен</span><?php endif; ?>
            <?php if (!empty($forum_poll['is_expired']) || !empty($forum_poll['is_closed'])): ?><span>Опрос закрыт</span><?php endif; ?>
        </header>

        <?php if (!empty($forum_poll['can_vote'])): ?>
        <form method="post" action="<?= htmlspecialchars(forum_topic_url($topic) . '/vote') ?>" class="forum-poll-form">
            <?= csrf_field() ?>
            <?php foreach ((array)($forum_poll['options'] ?? []) as $option): ?>
            <label class="forum-poll-option">
                <input
                    type="<?= !empty($forum_poll['allow_multiple']) ? 'checkbox' : 'radio' ?>"
                    name="<?= !empty($forum_poll['allow_multiple']) ? 'poll_option_id[]' : 'poll_option_id' ?>"
                    value="<?= (int)($option['id'] ?? 0) ?>"
                    <?= empty($forum_poll['allow_multiple']) ? 'required' : '' ?>
                >
                <span><?= htmlspecialchars((string)($option['option_text'] ?? 'Вариант')) ?></span>
            </label>
            <?php endforeach; ?>
            <button type="submit" class="forum-primary-btn">Голосовать</button>
        </form>
        <?php else: ?>
        <div class="forum-poll-results">
            <?php foreach ((array)($forum_poll['options'] ?? []) as $option): ?>
            <?php $percent = (float)($option['percent'] ?? 0); ?>
            <div class="forum-poll-result <?= !empty($option['is_voted_by_user']) ? 'is-selected' : '' ?>">
                <div>
                    <strong><?= htmlspecialchars((string)($option['option_text'] ?? 'Вариант')) ?></strong>
                    <span><?= (int)($option['votes_count'] ?? 0) ?> · <?= rtrim(rtrim(number_format($percent, 1, ',', ' '), '0'), ',') ?>%</span>
                </div>
                <i style="width: <?= max(0, min(100, $percent)) ?>%"></i>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if (empty($user)): ?>
        <p class="forum-poll-note">Войдите, чтобы проголосовать.</p>
        <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <div class="forum-post-list">
        <?php foreach ($posts as $post): ?>
        <article class="forum-post-card" id="post-<?= (int)($post['id'] ?? 0) ?>">
            <aside class="forum-post-card__author">
                <?php $authorId = (int)($post['author']['id'] ?? $post['user_id'] ?? 0); ?>
                <?php $authorName = (string)($post['author']['name'] ?? $post['author']['username'] ?? $post['author_name'] ?? 'Участник'); ?>
                <span class="forum-post-initial" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr(trim($authorName), 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
                <div class="forum-post-author-meta">
                <?php if ($authorId > 0): ?>
                <strong><a href="<?= htmlspecialchars(url('forum/user/' . $authorId)) ?>"><?= htmlspecialchars($authorName) ?></a></strong>
                <?php else: ?>
                <strong><?= htmlspecialchars($authorName) ?></strong>
                <?php endif; ?>
                <?php $rank = $authorId > 0 ? ($ranks_by_user[$authorId] ?? null) : null; ?>
                <?php if ($rank): ?>
                <em class="forum-post-rank" style="--rank-color: <?= htmlspecialchars((string)($rank['badge_color'] ?? '#64748b')) ?>;">
                    <?= htmlspecialchars((string)($rank['title'] ?? 'Участник')) ?>
                </em>
                <?php endif; ?>
                <span><?= !empty($post['created_at']) ? date('d.m.Y H:i', strtotime((string)$post['created_at'])) : '' ?></span>
                </div>
            </aside>
            <div class="forum-post-card__body">
                <div class="forum-post-card__content"><?= $renderForumContent((string)($post['content'] ?? '')) ?></div>
                <?php if (!empty($post['author']['forum_signature'])): ?>
                <div class="forum-post-signature"><?= $renderForumContent((string)$post['author']['forum_signature']) ?></div>
                <?php endif; ?>
                <?php if (!empty($post['edited_at'])): ?>
                <div class="forum-post-card__edited">
                    Изменено <?= date('d.m.Y H:i', strtotime((string)$post['edited_at'])) ?>
                    <?php if (!empty($post['edit_reason'])): ?>
                    · <?= htmlspecialchars((string)$post['edit_reason']) ?>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php $postAttachments = (array)($attachments_by_post[(int)($post['id'] ?? 0)] ?? []); ?>
                <?php if (!empty($postAttachments)): ?>
                <div class="forum-post-attachments">
                    <strong>Вложения:</strong>
                    <?php foreach ($postAttachments as $attachment): ?>
                    <a href="<?= htmlspecialchars(url('forum/attachment/' . (int)($attachment['id'] ?? 0) . '/download')) ?>">
                        <?= htmlspecialchars((string)($attachment['original_name'] ?? 'file')) ?>
                        <span><?= number_format(((int)($attachment['file_size'] ?? 0)) / 1024, 1, ',', ' ') ?> KB</span>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php
                $postId = (int)($post['id'] ?? 0);
                $postReactions = (array)($reactions_by_post[$postId] ?? []);
                $reactionCounts = (array)($postReactions['counts'] ?? []);
                $currentUserReactions = (array)($postReactions['current_user'] ?? []);
                $reactionUsers = array_values((array)($postReactions['users'] ?? []));
                ?>
                <div class="forum-post-reactions">
                    <?php foreach ($reaction_labels as $reactionType => $reactionLabel): ?>
                    <?php $isActiveReaction = !empty($currentUserReactions[$reactionType]); ?>
                    <form method="post" action="<?= htmlspecialchars(url('forum/post/' . $postId . '/react')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="reaction_type" value="<?= htmlspecialchars((string)$reactionType) ?>">
                        <button type="submit" class="<?= $isActiveReaction ? 'is-active' : '' ?>" <?= empty($user) ? 'disabled' : '' ?>>
                            <?= htmlspecialchars((string)$reactionLabel) ?>
                            <span><?= (int)($reactionCounts[$reactionType] ?? 0) ?></span>
                        </button>
                    </form>
                    <?php endforeach; ?>
                    <?php if (!empty($reactionUsers)): ?>
                    <small title="<?= htmlspecialchars(implode(', ', $reactionUsers)) ?>">
                        <?= htmlspecialchars(implode(', ', array_slice($reactionUsers, 0, 3))) ?><?= count($reactionUsers) > 3 ? '...' : '' ?>
                    </small>
                    <?php endif; ?>
                </div>
                <div class="forum-post-card__tools">
                    <?php if ($can_reply): ?>
                    <a href="<?= htmlspecialchars(forum_topic_url($topic) . '/reply?quote=' . (int)($post['id'] ?? 0)) ?>">Цитировать</a>
                    <?php endif; ?>
                    <?php if (!empty($can_edit_posts[(int)($post['id'] ?? 0)])): ?>
                    <a href="<?= htmlspecialchars(url('forum/post/' . (int)($post['id'] ?? 0) . '/edit')) ?>">Правка</a>
                    <?php endif; ?>
                    <?php if ($can_moderate_section): ?>
                    <form method="post" action="<?= htmlspecialchars(url('forum/mod/post/' . (int)($post['id'] ?? 0) . '/hide')) ?>">
                        <?= csrf_field() ?><button type="submit">Скрыть</button>
                    </form>
                    <form method="post" action="<?= htmlspecialchars(url('forum/mod/post/' . (int)($post['id'] ?? 0) . '/publish')) ?>">
                        <?= csrf_field() ?><button type="submit">Опубликовать</button>
                    </form>
                    <form method="post" action="<?= htmlspecialchars(url('forum/mod/post/' . (int)($post['id'] ?? 0) . '/delete_soft')) ?>">
                        <?= csrf_field() ?><button type="submit">Удалить</button>
                    </form>
                    <?php endif; ?>
                    <a href="<?= htmlspecialchars(url('forum/post/' . (int)($post['id'] ?? 0) . '/report')) ?>">Жалоба</a>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <?php if (($pagination['total_pages'] ?? 1) > 1): ?>
    <nav class="forum-pagination" aria-label="Страницы обсуждения">
        <?php for ($i = 1; $i <= (int)$pagination['total_pages']; $i++): ?>
        <a class="<?= (int)($pagination['current'] ?? 1) === $i ? 'active' : '' ?>" href="<?= htmlspecialchars(forum_topic_url($topic) . ($i > 1 ? '?page=' . $i : '')) ?>"><?= $i ?></a>
        <?php endfor; ?>
    </nav>
    <?php endif; ?>
    <?php if ($can_reply): ?>
    <section class="forum-quick-reply" id="forum-quick-reply" aria-labelledby="forum-quick-reply-head">
        <h2 id="forum-quick-reply-head">Быстрый ответ</h2>
        <form method="post" action="<?= htmlspecialchars($replyUrl) ?>">
            <?= csrf_field() ?>
            <div class="forum-quick-trap" aria-hidden="true"><label>Сайт <input name="forum_website" tabindex="-1" autocomplete="off"></label></div>
            <label for="forum-quick-content">Сообщение</label>
            <textarea id="forum-quick-content" name="content" rows="4" required placeholder="Напишите ответ…"></textarea>
            <div class="forum-quick-reply-actions">
                <button class="forum-primary-btn" name="submit_mode" value="publish" type="submit">Отправить</button>
                <a href="<?= htmlspecialchars($replyUrl) ?>">Развёрнутый редактор и вложения</a>
            </div>
        </form>
    </section>
    <?php endif; ?>
</section>

</main>
<?php include __DIR__ . '/_active_sidebar.php'; ?>
</div>

<style>
.forum-topic-page {
    display: grid;
    gap: 18px;
}
.forum-section-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
}
.forum-section-head h1,
.forum-section-head p {
    margin: 0;
}
.forum-section-head p {
    margin-top: 8px;
    color: #64748b;
}
.forum-topic-actions,
.forum-topic-flags {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.forum-topic-flags {
    margin-bottom: 8px;
}
.forum-inline-form {
    display: inline-flex;
    gap: 6px;
    align-items: center;
    margin: 0;
}
.forum-inline-form .forum-secondary-btn {
    border: 0;
    cursor: pointer;
}
.forum-subscribe-mode {
    min-height: 40px;
    border: 1px solid rgba(148, 163, 184, .35);
    border-radius: 10px;
    background: #fff;
    padding: 0 8px;
    color: #334155;
}
.forum-primary-btn,
.forum-secondary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding: 0 16px;
    border-radius: 10px;
    text-decoration: none;
}
.forum-primary-btn {
    background: #111827;
    color: #fff;
}
.forum-secondary-btn {
    background: rgba(15, 23, 42, .06);
    color: #111827;
}
.forum-badge {
    display: inline-flex;
    align-items: center;
    min-height: 24px;
    padding: 0 10px;
    border-radius: 999px;
    background: rgba(15, 23, 42, .08);
    font-size: .78rem;
}
.forum-badge--accent {
    background: rgba(37, 99, 235, .12);
    color: #1d4ed8;
}
.forum-badge--muted {
    background: rgba(100, 116, 139, .12);
    color: #475569;
}
.forum-post-list {
    display: grid;
    gap: 12px;
}
.forum-post-card {
    display: grid;
    grid-template-columns: 180px minmax(0, 1fr);
    gap: 16px;
    padding: 16px 18px;
    border: 1px solid rgba(148, 163, 184, .16);
    border-radius: 12px;
    background: rgba(255, 255, 255, .78);
}
.forum-post-card__author {
    display: grid;
    align-content: start;
    gap: 6px;
    color: #475569;
    font-size: .9rem;
}
.forum-post-card__author strong {
    color: #111827;
}
.forum-post-card__author a {
    color: inherit;
}
.forum-post-rank {
    display: inline-flex;
    width: fit-content;
    min-height: 22px;
    align-items: center;
    padding: 0 8px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--rank-color) 14%, white);
    color: var(--rank-color);
    font-size: .76rem;
    font-style: normal;
    font-weight: 800;
}
.forum-post-card__content {
    white-space: normal;
    overflow-wrap: anywhere;
    line-height: 1.65;
}
.forum-post-signature {
    margin-top: 14px;
    padding-top: 10px;
    border-top: 1px solid rgba(148, 163, 184, .22);
    color: #64748b;
    font-size: .86rem;
    line-height: 1.45;
}
.forum-quote {
    margin: 0 0 12px;
    padding: 10px 12px;
    border-left: 3px solid #8ab3c2;
    border-radius: 6px;
    background: #f3f8fa;
    color: #394b55;
}
.forum-quote strong {
    display: block;
    margin-bottom: 5px;
    color: #173e57;
}
.forum-code {
    overflow: auto;
    margin: 10px 0;
    padding: 10px 12px;
    border-radius: 6px;
    background: #15202b;
    color: #e7edf2;
}
.forum-post-reactions {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    align-items: center;
    margin-top: 14px;
}
.forum-post-reactions form {
    margin: 0;
}
.forum-post-reactions button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 30px;
    padding: 0 10px;
    border: 1px solid #d6e0e4;
    border-radius: 999px;
    background: #f7fafb;
    color: #173e57;
    cursor: pointer;
    font-size: .8rem;
}
.forum-post-reactions button.is-active {
    border-color: #6ca5b8;
    background: #e5f4f7;
    color: #0e5f78;
    font-weight: 700;
}
.forum-post-reactions button:disabled {
    cursor: default;
    opacity: .58;
}
.forum-post-reactions button span {
    color: #687781;
    font-size: .76rem;
}
.forum-post-reactions small {
    overflow: hidden;
    max-width: 230px;
    color: #64748b;
    font-size: .76rem;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.forum-post-card__tools {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    margin-top: 14px;
    font-size: .86rem;
}
.forum-post-card__tools form {
    margin: 0;
}
.forum-post-card__tools button,
.forum-topic-modbar button {
    border: 0;
    background: transparent;
    color: #8a4f19;
    cursor: pointer;
    font: inherit;
    padding: 0;
}
.forum-post-card__edited {
    margin-top: 12px;
    color: #64748b;
    font-size: .82rem;
}
.forum-post-attachments {
    display: grid;
    gap: 6px;
    margin-top: 14px;
    padding: 10px 12px;
    border-radius: 10px;
    background: rgba(15, 23, 42, .045);
    font-size: .88rem;
}
.forum-post-attachments a {
    display: flex;
    justify-content: space-between;
    gap: 10px;
}
.forum-post-attachments span {
    color: #64748b;
}
.forum-topic-modbar {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding: 10px 12px;
    border: 1px solid rgba(148, 163, 184, .16);
    border-radius: 10px;
    background: rgba(255, 255, 255, .78);
}
.forum-topic-modbar form {
    margin: 0;
}
.forum-topic-modbar button {
    min-height: 30px;
    padding: 0 10px;
    border: 1px solid rgba(148, 163, 184, .28);
    border-radius: 8px;
    background: rgba(15, 23, 42, .06);
    color: #111827;
}
.forum-poll {
    display: grid;
    gap: 12px;
    padding: 16px 18px;
    border: 1px solid #cfdde2;
    border-radius: 10px;
    background: #fff;
}
.forum-poll header {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: flex-start;
}
.forum-poll h2,
.forum-poll p {
    margin: 0;
}
.forum-poll h2 {
    color: #111827;
    font-size: 1.05rem;
}
.forum-poll p,
.forum-poll-note {
    color: #64748b;
    font-size: .86rem;
}
.forum-poll header > span {
    display: inline-flex;
    min-height: 26px;
    align-items: center;
    padding: 0 9px;
    border-radius: 999px;
    background: #edf6f8;
    color: #17566d;
    font-size: .78rem;
    white-space: nowrap;
}
.forum-poll-form {
    display: grid;
    gap: 10px;
    margin: 0;
}
.forum-poll-option {
    display: flex;
    gap: 9px;
    align-items: center;
    padding: 10px 12px;
    border: 1px solid #e3eaed;
    border-radius: 7px;
    background: #f8fbfc;
}
.forum-poll-results {
    display: grid;
    gap: 10px;
}
.forum-poll-result {
    position: relative;
    overflow: hidden;
    min-height: 46px;
    border: 1px solid #e3eaed;
    border-radius: 7px;
    background: #f8fbfc;
}
.forum-poll-result i {
    position: absolute;
    inset: 0 auto 0 0;
    background: linear-gradient(90deg, rgba(90, 166, 200, .28), rgba(226, 146, 64, .22));
}
.forum-poll-result.is-selected {
    border-color: #7db1c2;
}
.forum-poll-result div {
    position: relative;
    z-index: 1;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 12px;
}
.forum-poll-result strong {
    color: #17202a;
}
.forum-poll-result span {
    color: #52636d;
    white-space: nowrap;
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
@media (max-width: 760px) {
    .forum-section-head {
        flex-direction: column;
    }
    .forum-post-card {
        grid-template-columns: 1fr;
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


<style>
/* compact forum controls */
.forum-topic-actions {
    align-items:center !important;
    justify-content:flex-end !important;
    gap:6px !important;
}
.forum-topic-actions .forum-primary-btn,
.forum-topic-actions .forum-secondary-btn,
.forum-topic-actions button,
.forum-topic-modbar .forum-secondary-btn,
.forum-topic-modbar button,
.forum-post-card__tools a,
.forum-post-card__tools button {
    min-height:28px !important;
    height:28px !important;
    padding:0 10px !important;
    border-radius:4px !important;
    font-size:.78rem !important;
    line-height:1 !important;
    font-weight:500 !important;
    box-shadow:none !important;
}
.forum-topic-actions .forum-primary-btn {
    border:1px solid #173e57 !important;
    background:#173e57 !important;
    color:#fff !important;
}
.forum-topic-actions .forum-secondary-btn,
.forum-topic-actions button,
.forum-topic-modbar button,
.forum-post-card__tools button,
.forum-post-card__tools a {
    border:1px solid #cbd5d8 !important;
    background:#fff !important;
    color:#00646c !important;
    text-decoration:none !important;
}
.forum-subscribe-mode {
    min-height:28px !important;
    height:28px !important;
    border-radius:4px !important;
    padding:0 7px !important;
    font-size:.78rem !important;
}
.forum-topic-modbar {
    display:flex !important;
    flex-wrap:wrap !important;
    gap:6px !important;
    padding:10px 12px !important;
}
.forum-topic-modbar form,
.forum-post-card__tools form {
    display:inline-flex !important;
    margin:0 !important;
}
.forum-post-card__tools {
    display:flex !important;
    flex-wrap:wrap !important;
    gap:6px !important;
    align-items:center !important;
    margin-top:12px !important;
}
.forum-post-card__tools a:first-child {
    color:#00646c !important;
}
.forum-post-reactions button {
    min-height:28px !important;
    padding:0 9px !important;
    border-radius:999px !important;
    font-size:.78rem !important;
}
</style>

<style>
/* topic with active sidebar stable layout */
.forum-module-shell .forum-topic-page {
    width:100%;
    max-width:100%;
    min-width:0;
}
.forum-module-shell .forum-section-head {
    align-items:flex-start;
    min-width:0;
}
.forum-module-shell .forum-section-head > div:first-child {
    min-width:0;
}
.forum-module-shell .forum-section-head h1 {
    max-width:100%;
    overflow-wrap:anywhere;
}
.forum-module-shell .forum-topic-actions {
    flex-shrink:0;
}
.forum-module-shell .forum-post-card {
    width:100%;
    max-width:100%;
    min-width:0;
    grid-template-columns:minmax(132px, 170px) minmax(0, 1fr);
}
.forum-module-shell .forum-post-card__content {
    min-width:0;
}
@media (max-width:900px) {
    .forum-module-shell .forum-post-card {
        grid-template-columns:1fr;
    }
    .forum-module-shell .forum-section-head {
        flex-direction:column;
    }
    .forum-module-shell .forum-topic-actions {
        justify-content:flex-start !important;
    }
}
</style>


<style>
/* compact inline post tools, like site edit/publication controls */
.forum-post-card__tools {
    display:flex !important;
    flex-wrap:wrap !important;
    align-items:center !important;
    gap:4px !important;
    margin-top:8px !important;
}
.forum-post-card__tools a,
.forum-post-card__tools button,
.forum-post-card__tools form button,
.forum-post-card__tools form .forum-secondary-btn {
    display:inline-flex !important;
    align-items:center !important;
    justify-content:center !important;
    min-height:21px !important;
    height:21px !important;
    padding:0 6px !important;
    border:1px solid #cfd8dc !important;
    border-radius:4px !important;
    background:#f8fafb !important;
    color:#00646c !important;
    text-decoration:none !important;
    font-size:.66rem !important;
    line-height:1 !important;
    font-weight:500 !important;
    letter-spacing:0 !important;
    box-shadow:none !important;
    text-align:center !important;
    vertical-align:middle !important;
    white-space:nowrap !important;
}
.forum-post-card__tools a:hover,
.forum-post-card__tools button:hover,
.forum-post-card__tools form button:hover,
.forum-post-card__tools form .forum-secondary-btn:hover {
    background:#ffffff !important;
    border-color:#b9c7cc !important;
    color:#173e57 !important;
}
.forum-post-card__tools form {
    display:inline-flex !important;
    align-items:center !important;
    margin:0 !important;
}
</style>

<style>
/* tiny post tools adjustment */
.forum-post-card__tools a,
.forum-post-card__tools button,
.forum-post-card__tools form button,
.forum-post-card__tools form .forum-secondary-btn {
    min-width:auto !important;
}
</style>

<style>
.forum-thread-nav{display:flex;flex-wrap:wrap;gap:6px;font-size:.9rem}
.forum-topic-page .forum-post-card__author{display:flex;gap:8px;align-items:flex-start;flex-wrap:wrap}
.forum-post-author-meta{display:grid;gap:4px;min-width:0;overflow-wrap:anywhere}
.forum-topic-page .forum-post-card__author .forum-post-initial{display:inline-grid;position:relative;flex:none;width:34px;height:34px;place-items:center;border-radius:50%;font-weight:700;color:#174c7b;background:#e7eef6}
.forum-quick-reply{display:grid;gap:8px;scroll-margin-block-start:1rem;border:1px solid var(--border-color,#d9e1ea);border-radius:8px;background:var(--surface-color,var(--card-bg,#fff));color:var(--text-color,var(--text-primary,#162235));padding:clamp(10px,2vw,18px)}
.forum-quick-reply h2,.forum-quick-reply form{margin:0}
.forum-quick-reply h2{font-size:1.14rem}
.forum-quick-reply form{display:grid;gap:7px}
.forum-quick-reply textarea{width:100%;max-width:100%;min-width:0;box-sizing:border-box;padding:8px 10px;resize:vertical;font:inherit;color:inherit;background:transparent;border:1px solid var(--border-color,#d9e1ea);border-radius:6px}
.forum-quick-reply-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
.forum-quick-reply-actions button{border:0;cursor:pointer}
.forum-quick-trap{position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden}
@media(max-width:900px){.forum-topic-page .forum-post-card__author{flex-wrap:nowrap;align-items:center}.forum-topic-page .forum-post-author-meta{display:flex;align-items:baseline;gap:4px 8px;flex-wrap:wrap}}
</style>

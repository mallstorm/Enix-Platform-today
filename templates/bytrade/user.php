<?php
$profile = $profile ?? [];
$posts = array_values((array)($posts ?? []));
$comments = array_values((array)($comments ?? []));
$flash = $flash ?? [];
$profileStats = (array)($profile_stats ?? []);
$forumData = (array)($forum_profile_data ?? []);
$marketData = (array)($marketplace_profile_data ?? []);
$isAdminUser = !empty($is_admin_user);
$isOnline = !empty($is_online);
$themeOptions = (array)($theme_options ?? []);
$allowThemeSwitch = !empty($allow_theme_switch);

$name = trim((string)($profile['name'] ?? $profile['username'] ?? 'Пользователь'));
$username = trim((string)($profile['username'] ?? ''));
$avatar = trim((string)($profile['avatar'] ?? ''));
if ($avatar === '' && !empty($profile['social_avatar'])) {
    $avatar = trim((string)$profile['social_avatar']);
}
$avatarUrl = '';
if ($avatar !== '') {
    if (preg_match('#^https?://#i', $avatar)) {
        $avatarUrl = $avatar;
    } else {
        $avatarRelativePath = ltrim($avatar, '/');
        $avatarUrl = url($avatarRelativePath);
        $avatarFilePath = (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)) . '/' . $avatarRelativePath;
        if (is_file($avatarFilePath)) {
            $avatarUrl .= (str_contains($avatarUrl, '?') ? '&' : '?') . 'v=' . filemtime($avatarFilePath);
        }
    }
}
$initial = function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr($name !== '' ? $name : 'U', 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($name !== '' ? $name : 'U', 0, 1));

$formatDate = static function ($value): string {
    $ts = $value ? strtotime((string)$value) : false;
    return $ts ? date('d.m.Y H:i', $ts) : 'нет данных';
};
$formatDateOnly = static function ($value): string {
    $ts = $value ? strtotime((string)$value) : false;
    return $ts ? date('d.m.Y', $ts) : 'нет данных';
};
$short = static function ($value, int $limit = 150): string {
    $value = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$value)) ?? '');
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($value, 0, $limit, '...', 'UTF-8');
    }
    return strlen($value) > $limit ? substr($value, 0, $limit - 3) . '...' : $value;
};
$productUrl = static function (array $product): string {
    $id = (int)($product['id'] ?? 0);
    $slug = trim((string)($product['slug'] ?? ''));
    return url('marketplace/product/' . $id . ($slug !== '' ? '-' . $slug : ''));
};
$productMap = (array)($marketData['product_map'] ?? []);
$forumTopics = array_values((array)($forumData['topics'] ?? []));
$forumPosts = array_values((array)($forumData['posts'] ?? []));
$marketOrders = array_values((array)($marketData['orders'] ?? []));
$marketFavorites = array_values((array)($marketData['favorites'] ?? []));
$marketAuthorProducts = array_values((array)($marketData['author_products'] ?? []));
$visibility = (string)($profile['profile_visibility'] ?? 'public');
?>

<style>
.profile-shell {
    --profile-bg: #ffffff;
    --profile-soft: #f8fbfc;
    --profile-soft-2: #eef7f8;
    --profile-text: #17202a;
    --profile-title: #111827;
    --profile-muted: #64748b;
    --profile-muted-2: #52636d;
    --profile-accent: #173e57;
    --profile-accent-contrast: #ffffff;
    --profile-border: #d6dee3;
    --profile-border-soft: #edf1f3;
    --profile-shadow: rgba(15,23,42,.05);
    display:grid;
    grid-template-columns:280px minmax(0,1fr);
    gap:16px;
    align-items:start;
    color:var(--profile-text);
}
.profile-side,.profile-main { display:grid; gap:12px; }
.profile-card,.profile-panel,.profile-tabs,.profile-hero { border:1px solid var(--profile-border); border-radius:8px; background:var(--profile-bg); box-shadow:0 1px 2px var(--profile-shadow); color:var(--profile-text); }
.profile-card { padding:14px; }
.profile-card h2,.profile-panel h2,.profile-hero h2 { margin:0; font-size:1rem; color:var(--profile-title); }
.profile-card--identity { text-align:center; padding-bottom:16px; }
.profile-avatar-wrap { position:relative; width:92px; height:92px; margin:0 auto 10px; }
.profile-avatar,.profile-avatar-fallback { width:92px; height:92px; border-radius:12px; object-fit:cover; }
.profile-avatar-fallback { display:flex; align-items:center; justify-content:center; background:var(--profile-accent); color:var(--profile-accent-contrast); font-size:2.3rem; font-weight:800; }
.profile-online { position:absolute; right:-4px; bottom:-4px; width:18px; height:18px; border:3px solid var(--profile-bg); border-radius:50%; background:#94a3b8; }
.profile-online.is-online { background:#16a34a; }
.profile-card--identity h1 { margin:0; font-size:1.25rem; color:var(--profile-title); }
.profile-card--identity p { margin:3px 0 0; color:var(--profile-muted); }
.profile-badges,.profile-tabs { display:flex; flex-wrap:wrap; gap:7px; }
.profile-actions { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); justify-content:center; gap:8px; width:min(100%, 272px); margin-left:auto; margin-right:auto; }
.profile-badges { justify-content:center; margin-top:10px; }
.profile-badges span { padding:5px 10px; border-radius:999px; background:var(--profile-soft); color:var(--profile-muted-2) !important; font-size:.76rem; font-weight:500; border:1px solid var(--profile-border-soft); box-shadow:none; }
.profile-actions { margin-top:12px; justify-content:center; align-items:center; }
.profile-actions a { width:100%; min-width:0; }
.profile-actions a:nth-child(4):last-child { grid-column:2; }
.profile-actions a,.profile-section-head a,.profile-hero a { display:inline-flex; min-height:32px; align-items:center; justify-content:center; padding:0 12px; border-radius:6px; background:var(--profile-accent); color:var(--profile-accent-contrast) !important; text-decoration:none; text-align:center; font-size:.84rem; font-weight:400; line-height:1.2; border:1px solid var(--profile-accent); box-shadow:0 1px 2px var(--profile-shadow); }
.profile-card--facts { padding-block:11px; }
.profile-card--facts h2 { font-size:calc(1rem - 1px); }
.profile-facts { display:grid; gap:5px; margin:7px 0 0; font-size:calc(1em - 1px); line-height:1.25; }
.profile-facts div { display:flex; justify-content:space-between; align-items:baseline; gap:8px; min-width:0; }
.profile-facts dt { flex:0 0 auto; color:var(--profile-muted); }
.profile-facts dd { min-width:0; max-width:68%; margin:0; overflow:hidden; text-align:right; text-overflow:ellipsis; white-space:nowrap; color:var(--profile-text); }
.profile-stat-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; margin:12px 0; }
.profile-stat-grid div { padding:12px; border:1px solid var(--profile-border-soft); border-radius:7px; background:var(--profile-soft); color:var(--profile-text); }
.profile-stat-grid strong { display:block; color:var(--profile-accent); font-size:1.35rem; line-height:1; }
.profile-stat-grid span { display:block; margin-top:6px; color:var(--profile-muted); font-size:.78rem; }
.profile-tabs { position:sticky; top:0; z-index:5; padding:8px; }
.profile-tabs button { min-height:34px; padding:0 11px; border:0; border-radius:6px; background:transparent; color:var(--profile-text); cursor:pointer; }
.profile-tabs button.is-active { background:var(--profile-accent); color:var(--profile-accent-contrast) !important; font-weight:700; }
.profile-panel { display:none; padding:16px; }
.profile-panel.is-active { display:grid; gap:14px; }
.profile-hero { display:flex; justify-content:space-between; gap:16px; align-items:flex-start; padding:16px; background:linear-gradient(135deg,var(--profile-bg),var(--profile-soft-2)); }
.profile-hero p { margin:6px 0 0; color:var(--profile-muted-2); }
.profile-two-col { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
.profile-list { display:grid; gap:10px; }
.profile-list-item { padding:11px 0; border-top:1px solid var(--profile-border-soft); color:var(--profile-text); }
.profile-list-item:first-child { border-top:0; }
.profile-list-item a { display:block; color:var(--profile-accent); font-weight:800; overflow-wrap:anywhere; }
.profile-list-item span { display:block; margin-top:4px; color:var(--profile-muted); font-size:.78rem; }
.profile-list-item p,.profile-empty { margin:6px 0 0; color:var(--profile-muted-2); }
.profile-section-head { display:flex; justify-content:space-between; gap:12px; align-items:center; }
.profile-settings-form { display:grid; gap:14px; }
.profile-form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
.profile-form-grid label { display:grid; gap:6px; color:var(--profile-muted-2); }
.profile-form-wide { grid-column:1 / -1; }
.profile-form-grid input,.profile-form-grid textarea,.profile-form-grid select { width:100%; min-height:38px; padding:8px 10px; border:1px solid var(--profile-border); border-radius:6px; background:var(--profile-bg); color:var(--profile-text); }
.profile-checks { display:grid; gap:8px; padding:12px; border:1px solid var(--profile-border-soft); border-radius:7px; background:var(--profile-soft); color:var(--profile-text); }
.profile-checks label { display:flex; gap:8px; align-items:center; }
.profile-save-btn { justify-self:start; min-height:38px; padding:0 14px; border:1px solid var(--profile-accent); border-radius:6px; background:var(--profile-accent); color:var(--profile-accent-contrast) !important; cursor:pointer; font-weight:700; }
.profile-actions a:hover,.profile-section-head a:hover,.profile-hero a:hover,.profile-save-btn:hover { filter:brightness(.96); color:var(--profile-accent-contrast) !important; }
.profile-actions a *, .profile-section-head a *, .profile-hero a * { color:inherit !important; }
.profile-alert { grid-column:1 / -1; margin-bottom:0; padding:10px 12px; border-radius:6px; }
.profile-alert--error { background:#fee2e2; color:#991b1b; }
.profile-alert--success { background:#dcfce7; color:#14532d; }
@media (max-width: 1040px) { .profile-shell { grid-template-columns:1fr; } .profile-tabs { position:static; } }
@media (max-width: 760px) { .profile-two-col,.profile-form-grid,.profile-stat-grid { grid-template-columns:1fr; } .profile-hero,.profile-section-head { flex-direction:column; } .profile-actions { grid-template-columns:repeat(2, minmax(0, 1fr)); width:min(100%, 220px); } .profile-actions a:nth-child(4):last-child { grid-column:auto; } }
</style>

<section class="profile-shell">
    <?php foreach ($flash as $item): ?>
    <div class="profile-alert profile-alert--<?= htmlspecialchars((string)($item['type'] ?? 'success')) ?>">
        <?= htmlspecialchars((string)($item['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <aside class="profile-side">
        <section class="profile-card profile-card--identity">
            <div class="profile-avatar-wrap">
                <?php if ($avatarUrl !== ''): ?>
                <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="" class="profile-avatar">
                <?php else: ?>
                <div class="profile-avatar-fallback"><?= htmlspecialchars($initial) ?></div>
                <?php endif; ?>
                <?php if (!empty($online_status_enabled)): ?>
                <span class="profile-online <?= $isOnline ? 'is-online' : '' ?>"></span>
                <?php endif; ?>
            </div>
            <h1><?= htmlspecialchars($name) ?></h1>
            <?php if ($username !== ''): ?><p>@<?= htmlspecialchars($username) ?></p><?php endif; ?>
            <div class="profile-badges">
                <span><?= $isAdminUser ? 'Администратор' : 'Пользователь' ?></span>
                <span><?= $isOnline ? 'Онлайн' : 'Оффлайн' ?></span>
            </div>
            <div class="profile-actions">
                <?php if ($isAdminUser): ?><a href="<?= htmlspecialchars(url('admin')) ?>">Админка</a><?php endif; ?>
                <a href="<?= htmlspecialchars(url('messages')) ?>">Сообщения</a>
                <a href="<?= htmlspecialchars(url('forum')) ?>">Форум</a>
                <a href="<?= htmlspecialchars(url('marketplace/account')) ?>">Marketplace</a>
            </div>
        </section>

        <section class="profile-card profile-card--facts">
            <h2>Профиль</h2>
            <dl class="profile-facts">
                <div><dt>Регистрация</dt><dd title="<?= htmlspecialchars($formatDate($profileStats['registered_at'] ?? '')) ?>"><?= htmlspecialchars($formatDateOnly($profileStats['registered_at'] ?? '')) ?></dd></div>
                <div><dt>Email</dt><dd title="<?= htmlspecialchars((string)($profile['email'] ?? '')) ?>"><?= htmlspecialchars((string)($profile['email'] ?? '')) ?></dd></div>
                <div><dt>Сайт</dt><dd><?= !empty($profile['website']) ? '<a href="' . htmlspecialchars((string)$profile['website']) . '" rel="nofollow noopener" target="_blank">Открыть</a>' : 'Не указан' ?></dd></div>
                <div><dt>Приватность</dt><dd><?= htmlspecialchars(['public' => 'Открытый', 'users' => 'Только пользователи', 'private' => 'Закрытый'][$visibility] ?? 'Открытый') ?></dd></div>
            </dl>
        </section>
    </aside>

    <main class="profile-main">
        <nav class="profile-tabs" aria-label="Разделы профиля">
            <button type="button" data-tab="overview" class="is-active">Обзор</button>
            <button type="button" data-tab="posts">Публикации</button>
            <button type="button" data-tab="comments">Комментарии</button>
            <button type="button" data-tab="forum">Форум</button>
            <button type="button" data-tab="marketplace">Marketplace</button>
            <button type="button" data-tab="messages">Сообщения</button>
            <button type="button" data-tab="settings">Настройки</button>
        </nav>

        <section class="profile-panel is-active" data-panel="overview">
            <div class="profile-hero">
                <div>
                    <h2>Обзор активности</h2>
                    <p><?= htmlspecialchars(trim((string)($profile['bio'] ?? '')) !== '' ? (string)$profile['bio'] : 'Краткая сводка по публикациям, форуму и Marketplace.') ?></p>
                </div>
                <a href="#settings" data-jump-tab="settings">Редактировать профиль</a>
            </div>

            <div class="profile-stat-grid">
                <div><strong><?= (int)($profileStats['posts'] ?? 0) ?></strong><span>статей</span></div>
                <div><strong><?= (int)($profileStats['comments'] ?? 0) ?></strong><span>комментариев</span></div>
                <div><strong><?= (int)($profileStats['forum_reactions'] ?? 0) ?></strong><span>реакций получено</span></div>
                <div><strong><?= (int)($profileStats['marketplace_orders'] ?? 0) ?></strong><span>покупок</span></div>
                <div><strong><?= (int)($profileStats['marketplace_favorites'] ?? 0) ?></strong><span>избранных товаров</span></div>
                <div><strong><?= (int)($profileStats['marketplace_author_products'] ?? 0) ?></strong><span>товаров автора</span></div>
            </div>

            <div class="profile-two-col">
                <section class="profile-card">
                    <h2>Последние публикации</h2>
                    <?php if (empty($posts)): ?><p class="profile-empty">Публикаций пока нет.</p><?php endif; ?>
                    <?php foreach (array_slice($posts, 0, 5) as $post): ?>
                    <article class="profile-list-item">
                        <a href="<?= htmlspecialchars(post_url((array)$post)) ?>"><?= htmlspecialchars((string)($post['title'] ?? 'Без названия')) ?></a>
                        <span><?= htmlspecialchars($formatDate($post['created_at'] ?? '')) ?></span>
                    </article>
                    <?php endforeach; ?>
                </section>

                <section class="profile-card">
                    <h2>Форумная активность</h2>
                    <?php if (empty($forumTopics) && empty($forumPosts)): ?><p class="profile-empty">Активности на форуме пока нет.</p><?php endif; ?>
                    <?php foreach (array_slice($forumTopics, 0, 3) as $topic): ?>
                    <article class="profile-list-item">
                        <a href="<?= htmlspecialchars(forum_topic_url((array)$topic)) ?>"><?= htmlspecialchars((string)($topic['title'] ?? 'Тема')) ?></a>
                        <span>Тема · <?= htmlspecialchars($formatDate($topic['created_at'] ?? '')) ?></span>
                    </article>
                    <?php endforeach; ?>
                    <?php foreach (array_slice($forumPosts, 0, 3) as $post): ?>
                    <article class="profile-list-item">
                        <a href="<?= htmlspecialchars(forum_topic_url((array)($post['topic'] ?? [])) . '#post-' . (int)($post['id'] ?? 0)) ?>"><?= htmlspecialchars((string)($post['topic']['title'] ?? 'Тема')) ?></a>
                        <p><?= htmlspecialchars($short($post['content'] ?? '', 110)) ?></p>
                    </article>
                    <?php endforeach; ?>
                </section>
            </div>
        </section>

        <section class="profile-panel" data-panel="posts">
            <h2>Публикации</h2>
            <div class="profile-list">
                <?php if (empty($posts)): ?><p class="profile-empty">Публикаций пока нет.</p><?php endif; ?>
                <?php foreach ($posts as $post): ?>
                <article class="profile-list-item">
                    <a href="<?= htmlspecialchars(post_url((array)$post)) ?>"><?= htmlspecialchars((string)($post['title'] ?? 'Без названия')) ?></a>
                    <span><?= htmlspecialchars($formatDate($post['created_at'] ?? '')) ?></span>
                    <p><?= htmlspecialchars($short($post['excerpt'] ?? $post['content'] ?? '', 170)) ?></p>
                </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="profile-panel" data-panel="comments">
            <h2>Комментарии</h2>
            <div class="profile-list">
                <?php if (empty($comments)): ?><p class="profile-empty">Комментариев пока нет.</p><?php endif; ?>
                <?php foreach ($comments as $comment): ?>
                <article class="profile-list-item">
                    <a href="<?= htmlspecialchars(post_url(['id' => (int)($comment['post_id'] ?? 0), 'slug' => (string)($comment['post_slug'] ?? '')])) ?>">
                        <?= htmlspecialchars((string)($comment['post_title'] ?? 'Публикация')) ?>
                    </a>
                    <p><?= htmlspecialchars($short($comment['content'] ?? '', 190)) ?></p>
                </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="profile-panel" data-panel="forum">
            <div class="profile-section-head">
                <h2>Форум</h2>
                <a href="<?= htmlspecialchars(url('forum/subscriptions')) ?>">Подписки</a>
            </div>
            <div class="profile-stat-grid">
                <div><strong><?= (int)($forumData['stats']['topics_count'] ?? 0) ?></strong><span>тем</span></div>
                <div><strong><?= (int)($forumData['stats']['posts_count'] ?? 0) ?></strong><span>сообщений</span></div>
                <div><strong><?= (int)($forumData['stats']['reactions_received'] ?? 0) ?></strong><span>реакций</span></div>
                <div><strong><?= (int)($forumData['stats']['subscriptions_count'] ?? 0) ?></strong><span>подписок</span></div>
            </div>
            <div class="profile-two-col">
                <section class="profile-card">
                    <h2>Темы</h2>
                    <?php if (empty($forumTopics)): ?><p class="profile-empty">Тем пока нет.</p><?php endif; ?>
                    <?php foreach ($forumTopics as $topic): ?>
                    <article class="profile-list-item"><a href="<?= htmlspecialchars(forum_topic_url((array)$topic)) ?>"><?= htmlspecialchars((string)($topic['title'] ?? 'Тема')) ?></a><span><?= htmlspecialchars($formatDate($topic['created_at'] ?? '')) ?></span></article>
                    <?php endforeach; ?>
                </section>
                <section class="profile-card">
                    <h2>Сообщения</h2>
                    <?php if (empty($forumPosts)): ?><p class="profile-empty">Сообщений пока нет.</p><?php endif; ?>
                    <?php foreach ($forumPosts as $post): ?>
                    <article class="profile-list-item"><a href="<?= htmlspecialchars(forum_topic_url((array)($post['topic'] ?? [])) . '#post-' . (int)($post['id'] ?? 0)) ?>"><?= htmlspecialchars((string)($post['topic']['title'] ?? 'Тема')) ?></a><p><?= htmlspecialchars($short($post['content'] ?? '', 150)) ?></p></article>
                    <?php endforeach; ?>
                </section>
            </div>
        </section>

        <section class="profile-panel" data-panel="marketplace">
            <div class="profile-section-head">
                <h2>Marketplace</h2>
                <a href="<?= htmlspecialchars(url('marketplace/account')) ?>">Кабинет Marketplace</a>
            </div>
            <?php if (empty($marketData['enabled'])): ?>
            <p class="profile-empty">Marketplace выключен или пока недоступен.</p>
            <?php else: ?>
            <div class="profile-two-col">
                <section class="profile-card">
                    <h2>Покупки</h2>
                    <?php if (empty($marketOrders)): ?><p class="profile-empty">Покупок пока нет.</p><?php endif; ?>
                    <?php foreach (array_slice($marketOrders, 0, 8) as $order): ?>
                    <?php $product = (array)($productMap[(int)($order['product_id'] ?? 0)] ?? []); ?>
                    <article class="profile-list-item">
                        <a href="<?= htmlspecialchars(!empty($product) ? $productUrl($product) : url('marketplace/account')) ?>"><?= htmlspecialchars((string)($product['title'] ?? $order['order_code'] ?? 'Заказ')) ?></a>
                        <span><?= htmlspecialchars((string)($order['status'] ?? '')) ?> · <?= htmlspecialchars($formatDate($order['created_at'] ?? '')) ?></span>
                    </article>
                    <?php endforeach; ?>
                </section>
                <section class="profile-card">
                    <h2>Избранное и товары автора</h2>
                    <?php if (empty($marketFavorites) && empty($marketAuthorProducts)): ?><p class="profile-empty">Нет избранного и товаров автора.</p><?php endif; ?>
                    <?php foreach (array_slice($marketFavorites, 0, 5) as $product): ?>
                    <article class="profile-list-item"><a href="<?= htmlspecialchars($productUrl((array)$product)) ?>"><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></a><span>Избранное</span></article>
                    <?php endforeach; ?>
                    <?php foreach (array_slice($marketAuthorProducts, 0, 5) as $product): ?>
                    <article class="profile-list-item"><a href="<?= htmlspecialchars($productUrl((array)$product)) ?>"><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></a><span>Товар автора</span></article>
                    <?php endforeach; ?>
                </section>
            </div>
            <?php endif; ?>
        </section>

        <section class="profile-panel" data-panel="messages">
            <div class="profile-section-head">
                <h2>Сообщения</h2>
                <a href="<?= htmlspecialchars(url('messages')) ?>">Открыть личные сообщения</a>
            </div>
            <p class="profile-empty">Здесь быстрый переход в личные сообщения. Полный почтовый интерфейс находится на отдельной странице.</p>
        </section>

        <section class="profile-panel" data-panel="settings">
            <h2>Настройки профиля</h2>
            <form method="post" enctype="multipart/form-data" class="profile-settings-form">
                <?= csrf_field() ?>
                <div class="profile-form-grid">
                    <label>Имя<input type="text" name="name" required value="<?= htmlspecialchars((string)($profile['name'] ?? '')) ?>"></label>
                    <label>Email<input type="email" name="email" required value="<?= htmlspecialchars((string)($profile['email'] ?? '')) ?>"></label>
                    <label>Год рождения<input type="number" name="birth_year" min="1900" max="<?= (int)date('Y') ?>" value="<?= htmlspecialchars((string)($profile['birth_year'] ?? '')) ?>"></label>
                    <label>Сайт<input type="url" name="website" value="<?= htmlspecialchars((string)($profile['website'] ?? '')) ?>"></label>
                    <label class="profile-form-wide">О себе<textarea name="bio" rows="4"><?= htmlspecialchars((string)($profile['bio'] ?? '')) ?></textarea></label>
                    <label class="profile-form-wide">Аватар<input type="file" name="avatar" accept="image/*"></label>
                    <?php if ($allowThemeSwitch && !empty($themeOptions)): ?>
                    <label>Шаблон профиля<select name="preferred_theme"><option value="">По умолчанию</option><?php foreach ($themeOptions as $themeName): ?><option value="<?= htmlspecialchars((string)$themeName) ?>" <?= (string)($profile['preferred_theme'] ?? '') === (string)$themeName ? 'selected' : '' ?>><?= htmlspecialchars((string)$themeName) ?></option><?php endforeach; ?></select></label>
                    <?php endif; ?>
                    <label>Приватность<select name="profile_visibility"><option value="public" <?= $visibility === 'public' ? 'selected' : '' ?>>Открытый профиль</option><option value="users" <?= $visibility === 'users' ? 'selected' : '' ?>>Только пользователи</option><option value="private" <?= $visibility === 'private' ? 'selected' : '' ?>>Закрытый профиль</option></select></label>
                </div>
                <div class="profile-checks">
                    <label><input type="checkbox" name="show_online_status" value="1" <?= !array_key_exists('show_online_status', $profile) || !empty($profile['show_online_status']) ? 'checked' : '' ?>> Показывать онлайн-статус</label>
                    <label><input type="checkbox" name="email_forum_notifications" value="1" <?= !empty($profile['email_forum_notifications']) ? 'checked' : '' ?>> Email-уведомления форума</label>
                    <label><input type="checkbox" name="email_marketplace_notifications" value="1" <?= !empty($profile['email_marketplace_notifications']) ? 'checked' : '' ?>> Email-уведомления Marketplace</label>
                </div>
                <button type="submit" class="profile-save-btn">Сохранить профиль</button>
            </form>
        </section>
    </main>
</section>

<script>
document.addEventListener('click', function (event) {
    const target = event.target.closest('[data-tab], [data-jump-tab]');
    if (!target) {
        return;
    }
    const tab = target.getAttribute('data-tab') || target.getAttribute('data-jump-tab');
    document.querySelectorAll('.profile-tabs button').forEach((button) => button.classList.toggle('is-active', button.getAttribute('data-tab') === tab));
    document.querySelectorAll('.profile-panel').forEach((panel) => panel.classList.toggle('is-active', panel.getAttribute('data-panel') === tab));
    history.replaceState(null, '', '#' + tab);
});
document.addEventListener('DOMContentLoaded', function () {
    const tab = (location.hash || '').replace('#', '');
    const button = tab ? document.querySelector('.profile-tabs button[data-tab="' + tab + '"]') : null;
    if (button) {
        button.click();
    }
});
</script>

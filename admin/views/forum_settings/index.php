<?php
$forum_settings = $forum_settings ?? [];
$error = $error ?? '';
$success = $success ?? '';
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars((string)$success) ?></div><?php endif; ?>

<form method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

    <div class="card" style="margin-bottom:16px;">
        <div class="card-header"><h3>Модуль и доступ</h3></div>
        <div class="card-body" style="display:grid; gap:14px;">
            <div style="display:flex; gap:10px; align-items:center;">
                <span class="badge <?= !empty($forum_settings['forum_module_enabled']) ? 'badge-success' : 'badge-warning' ?>"><?= !empty($forum_settings['forum_module_enabled']) ? 'Модуль включен' : 'Модуль выключен' ?></span>
                <span style="color:#6b7280;">Включение форума управляется только ползунком в разделе «Модули».</span>
            </div>
            <input type="hidden" name="forum_allow_guest_read" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_allow_guest_read" value="1" <?= !empty($forum_settings['forum_allow_guest_read']) ? 'checked' : '' ?>> Разрешить гостям читать форум</label>
            <input type="hidden" name="forum_allow_guest_profiles" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_allow_guest_profiles" value="1" <?= !empty($forum_settings['forum_allow_guest_profiles']) ? 'checked' : '' ?>> Разрешить гостям видеть форумные профили</label>
            <input type="hidden" name="forum_reports_enabled" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_reports_enabled" value="1" <?= !empty($forum_settings['forum_reports_enabled']) ? 'checked' : '' ?>> Включить жалобы на темы и сообщения</label>
            <input type="hidden" name="forum_seo_enabled" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_seo_enabled" value="1" <?= !empty($forum_settings['forum_seo_enabled']) ? 'checked' : '' ?>> Включить SEO-страницы форума</label>
            <input type="hidden" name="forum_email_notifications" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_email_notifications" value="1" <?= !empty($forum_settings['forum_email_notifications']) ? 'checked' : '' ?>> Отправлять email-уведомления подписчикам</label>
            <input type="hidden" name="forum_show_active_sidebar" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_show_active_sidebar" value="1" <?= !empty($forum_settings['forum_show_active_sidebar']) ? 'checked' : '' ?>> Актуальное всегда отображается справа</label>
            <small style="color:#6b7280;">Если включено, внутренняя колонка «Актуальное» показывается на страницах форума: в теме, разделе, поиске, создании и редактировании.</small>
        </div>
    </div>

    <div class="card" style="margin-bottom:16px;">
        <div class="card-header"><h3>Публикация и модерация</h3></div>
        <div class="card-body" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:14px;">
            <div class="form-group"><label>Тем на страницу</label><input class="form-control" type="number" min="5" max="100" name="forum_topics_per_page" value="<?= (int)($forum_settings['forum_topics_per_page'] ?? 20) ?>"></div>
            <div class="form-group"><label>Сообщений на страницу</label><input class="form-control" type="number" min="5" max="100" name="forum_posts_per_page" value="<?= (int)($forum_settings['forum_posts_per_page'] ?? 20) ?>"></div>
            <div class="form-group"><label>Flood control, сек</label><input class="form-control" type="number" min="0" max="3600" name="forum_flood_seconds" value="<?= (int)($forum_settings['forum_flood_seconds'] ?? 30) ?>"></div>
            <div class="form-group"><label>Окно редактирования, мин</label><input class="form-control" type="number" min="0" max="1440" name="forum_edit_window_minutes" value="<?= (int)($forum_settings['forum_edit_window_minutes'] ?? 15) ?>"></div>
            <div class="form-group"><label>Автозакрытие тем, дней</label><input class="form-control" type="number" min="0" max="3650" name="forum_auto_close_days" value="<?= (int)($forum_settings['forum_auto_close_days'] ?? 0) ?>"></div>
            <div class="form-group"><label>Мин. длина поиска</label><input class="form-control" type="number" min="1" max="50" name="forum_search_min_chars" value="<?= (int)($forum_settings['forum_search_min_chars'] ?? 3) ?>"></div>
            <input type="hidden" name="forum_require_moderation_topics" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_require_moderation_topics" value="1" <?= !empty($forum_settings['forum_require_moderation_topics']) ? 'checked' : '' ?>> Новые темы через премодерацию</label>
            <input type="hidden" name="forum_require_moderation_posts" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_require_moderation_posts" value="1" <?= !empty($forum_settings['forum_require_moderation_posts']) ? 'checked' : '' ?>> Новые ответы через премодерацию</label>
            <div class="form-group"><label>Максимум ссылок в сообщении</label><input class="form-control" type="number" min="0" max="100" name="forum_max_links_per_post" value="<?= (int)($forum_settings['forum_max_links_per_post'] ?? 5) ?>"><small>0 — не ограничивать; превышение отправляет сообщение на премодерацию.</small></div>
            <div class="form-group"><label>Премодерация первых N сообщений</label><input class="form-control" type="number" min="0" max="1000" name="forum_new_user_moderation_posts" value="<?= (int)($forum_settings['forum_new_user_moderation_posts'] ?? 0) ?>"><small>0 — выключено.</small></div>
            <input type="hidden" name="forum_honeypot_enabled" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_honeypot_enabled" value="1" <?= !empty($forum_settings['forum_honeypot_enabled']) ? 'checked' : '' ?>> Honeypot-антиспам</label>
            <div class="form-group" style="grid-column:1 / -1;"><label>Стоп-слова</label><textarea name="forum_stop_words" class="form-control" rows="3" placeholder="casino, viagra, spam"><?= htmlspecialchars((string)($forum_settings['forum_stop_words'] ?? '')) ?></textarea><small>Через запятую или с новой строки. Совпадение отправляет сообщение на премодерацию.</small></div>
        </div>
    </div>

    <div class="card" style="margin-bottom:16px;">
        <div class="card-header"><h3>Профили и оформление</h3></div>
        <div class="card-body" style="display:grid; gap:14px;">
            <input type="hidden" name="forum_allow_signatures" value="0">
            <label style="display:flex; gap:10px; align-items:center;"><input type="checkbox" name="forum_allow_signatures" value="1" <?= !empty($forum_settings['forum_allow_signatures']) ? 'checked' : '' ?>> Разрешить подписи пользователей</label>
        </div>
    </div>

    <div style="display:flex; gap:10px;">
        <button class="btn btn-primary" type="submit">Сохранить настройки</button>
        <a class="btn btn-secondary" href="?page=forum">Назад к форуму</a>
    </div>
</form>

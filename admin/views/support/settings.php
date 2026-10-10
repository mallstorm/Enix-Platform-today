<?php
$s = is_array($support_settings ?? null) ? $support_settings : [];
$retention = (int)($s['closed_retention_days'] ?? 30);
?>
<?php if (!empty($message)): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<form method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
    <label><input type="checkbox" name="enabled" value="1" <?= !empty($support_enabled) ? 'checked' : '' ?>> Включить виджет центра поддержки</label>

    <div class="form-group">
        <label><input type="checkbox" name="operators_online" value="1" <?= !array_key_exists('operators_online', $s) || !empty($s['operators_online']) ? 'checked' : '' ?>> Операторы поддержки сейчас онлайн</label>
        <small>На публичной кнопке отображается зелёная точка при онлайн-статусе и красная — при офлайне. В офлайне посетитель всё равно может оставить сообщение.</small>
    </div>

    <div class="form-group"><label>Заголовок</label><input class="form-control" name="title" value="<?= htmlspecialchars((string)($s['title'] ?? 'Поддержка')) ?>"></div>
    <input type="hidden" name="button_text" value="<?= htmlspecialchars((string)($s['button_text'] ?? 'Написать нам')) ?>">
    <div class="alert alert-info">На сайте используется компактная закреплённая кнопка «Написать нам» с индикатором онлайн или офлайн. Она плавно раскрывается в окно чата. Клик вне окна сворачивает чат без потери переписки, а завершение диалога возвращает виджет в кнопку.</div>

    <div class="form-group"><label>Автоприветствие</label><textarea class="form-control" name="greeting"><?= htmlspecialchars((string)($s['greeting'] ?? 'Здравствуйте! Чем можем помочь?')) ?></textarea></div>
    <div class="form-group"><label>Сообщение вне рабочего времени</label><textarea class="form-control" name="offline_text"><?= htmlspecialchars((string)($s['offline_text'] ?? '')) ?></textarea></div>
    <div class="alert alert-info"><b>Контакты посетителя:</b> имя и email обязательны для нового диалога. Телефон запрашивается необязательно.</div>
    <div class="form-group"><label>Телефон поддержки</label><input class="form-control" name="phone" value="<?= htmlspecialchars((string)($s['phone'] ?? '')) ?>"></div>
    <div class="form-group"><label>Email поддержки</label><input class="form-control" name="email" value="<?= htmlspecialchars((string)($s['email'] ?? '')) ?>"></div>

    <h3>Хранение завершённых диалогов</h3>
    <div class="form-group">
        <label>Автоматически удалять завершённые диалоги</label>
        <select class="form-control" name="closed_retention_days">
            <?php foreach ([1=>'через 1 день',7=>'через 7 дней',30=>'через 30 дней',90=>'через 90 дней',0=>'не удалять автоматически'] as $days=>$label): ?>
                <option value="<?= (int)$days ?>" <?= $retention === (int)$days ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
        </select>
        <small>После завершения чат сразу исчезает у посетителя и уходит из активной очереди. До удаления он доступен в разделе «Завершённые». В архиве оператор может удалить его вручную раньше срока.</small>
    </div>

    <h3>Уведомления операторов</h3>
    <label><input type="checkbox" name="notify_email" value="1" <?= !empty($s['notify_email']) ? 'checked' : '' ?>> Отправлять email-уведомления</label>
    <div class="form-group"><label>Email для уведомлений</label><input class="form-control" name="notification_email" value="<?= htmlspecialchars((string)($s['notification_email'] ?? '')) ?>"></div>
    <label><input type="checkbox" name="notify_cms_messages" value="1" <?= !empty($s['notify_cms_messages']) ? 'checked' : '' ?>> Отправлять личные сообщения CMS операторам</label>
    <div class="form-group"><label>ID пользователей-операторов</label><input class="form-control" name="operator_user_ids" value="<?= htmlspecialchars((string)($s['operator_user_ids'] ?? '')) ?>"><small>Через запятую.</small></div>
    <div class="form-group"><label>Интервал обновления чата, мс</label><input class="form-control" name="poll_interval_ms" type="number" min="2000" value="<?= (int)($s['poll_interval_ms'] ?? 4000) ?>"></div>
    <button class="btn btn-primary">Сохранить</button>
</form>

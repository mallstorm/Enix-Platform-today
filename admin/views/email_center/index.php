<?php
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$section = (string)($section ?? 'overview');
$tabs = (array)($emailCenterTabs ?? []);
$summary = (array)($emailCenterSummary ?? []);
$mailConfig = (array)($mailConfig ?? []);
$emailTemplates = (array)($emailTemplates ?? []);
$emailBlocks = (array)($emailBlocks ?? []);
$mailLog = (array)($mailLog ?? []);
$newsletterData = (array)($newsletterData ?? []);
$subscriberSummary = (array)($subscriberSummary ?? []);
$subscribers = (array)($subscribers ?? []);
$emailQueueStats = (array)($emailQueueStats ?? []);
$emailQueueItems = (array)($emailQueueItems ?? []);
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$csrf = (string)($csrf_token ?? ($_SESSION['csrf_token'] ?? ''));

$emailTemplateTitles = [
    'welcome_user' => 'Регистрация пользователя',
    'password_reset' => 'Сброс пароля',
    'comment_reply' => 'Ответ на комментарий',
    'order_created' => 'Создание заказа',
    'order_paid' => 'Подтверждение оплаты',
];
?>

<?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert alert-success"><?= $h($message) ?></div><?php endif; ?>

<div class="email-center">
    <section class="ec-hero">
        <div>
            <span class="ec-kicker">Единый почтовый модуль CMS</span>
            <h1>Email-центр</h1>
            <p>Email-центр управляет отправкой писем в CMS: SMTP и отправитель, системные шаблоны, массовые рассылки, подписчики, очередь и логи.</p>
        </div>
        <div class="ec-map">
            <div><b>Email-центр</b><span>двигатель почты, настройки и шаблоны</span></div>
            <div><b>Рассылки</b><span>кампании подписчикам внутри Email-центра</span></div>
        </div>
    </section>

    <nav class="ec-tabs">
        <?php foreach ($tabs as $key => $meta): ?>
            <a class="<?= $section === $key ? 'active' : '' ?>" href="?page=email_center&amp;section=<?= $h($key) ?>">
                <strong><?= $h($meta[0] ?? $key) ?></strong>
                <span><?= $h($meta[1] ?? '') ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="ec-stats">
        <article><b><?= $h($summary['mail_driver'] ?? 'mail') ?></b><span>драйвер отправки</span></article>
        <article><b><?= (int)($summary['templates_total'] ?? 0) ?></b><span>системных шаблонов</span></article>
        <article><b><?= (int)($summary['newsletter_jobs'] ?? 0) ?></b><span>задач рассылки</span></article>
        <article><b><?= (int)($summary['newsletter_queued'] ?? 0) ?></b><span>кампаний в очереди</span></article>
        <article><b><?= (int)($summary['email_queue_queued'] ?? 0) ?>/<?= (int)($summary['email_queue_total'] ?? 0) ?></b><span>системная очередь</span></article>
        <article><b><?= (int)($summary['newsletter_sent'] ?? 0) ?></b><span>отправлено рассылкой</span></article>
        <article><b><?= (int)($summary['subscribers_active'] ?? 0) ?>/<?= (int)($summary['subscribers_total'] ?? 0) ?></b><span>активных подписчиков</span></article>
    </div>

    <?php if ($section === 'overview'): ?>
        <div class="ec-grid two">
            <section class="ec-card">
                <h2>Что делает Email-центр</h2>
                <p>Это фундамент почты CMS. Через него должны идти регистрация, сброс пароля, Marketplace-заказы, уведомления форума, личные сообщения и любые системные письма.</p>
                <ul>
                    <li>SMTP, PHP mail и данные отправителя.</li>
                    <li>Системные email-шаблоны и переменные.</li>
                    <li>Тестовая отправка.</li>
                    <li>Системная очередь email_queue для писем регистрации, сброса пароля, Marketplace, форума и уведомлений.</li>
                    <li>Логи отправки и ошибки доставки.</li>
                </ul>
            </section>
            <section class="ec-card">
                <h2>Что делают Рассылки</h2>
                <p>Рассылки — это большой раздел внутри Email-центра для массовых писем подписчикам и пользователям.</p>
                <ul>
                    <li>Создание кампаний.</li>
                    <li>Выбор группы и статуса пользователей.</li>
                    <li>Очередь отправки batch-пакетами.</li>
                    <li>Рассылки используют Email-центр как почтовый двигатель, но ведут собственные кампании и логи получателей.</li>
                    <li>Логи по каждому получателю.</li>
                </ul>
            </section>
        </div>
        <section class="ec-card">
            <h2>Правильная архитектура</h2>
            <div class="ec-architecture">
                <div>Email-центр</div>
                <span>→</span>
                <div>SMTP / отправитель</div>
                <div>Системные шаблоны</div>
                <div>Рассылки</div>
                <div>Очередь</div>
                <div>Логи</div>
            </div>
            <p class="ec-muted">Отдельная карточка «Рассылка» убрана из каталога компонентов: теперь это раздел внутри Email-центра, чтобы не было двух похожих карточек.</p>
        </section>
    <?php endif; ?>

    <?php if ($section === 'smtp'): ?>
        <div class="ec-grid two">
            <section class="ec-card">
                <h2>SMTP и отправитель</h2>
                <form method="post" class="ec-form">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="email_center_action" value="save_smtp_settings">
                    <label><span>Драйвер</span><select name="mail_driver"><option value="mail" <?= (($mailConfig['mail_driver'] ?? 'mail') === 'mail') ? 'selected' : '' ?>>PHP mail()</option><option value="smtp" <?= (($mailConfig['mail_driver'] ?? '') === 'smtp') ? 'selected' : '' ?>>SMTP</option></select></label>
                    <label><span>SMTP host</span><input name="mail_host" value="<?= $h($mailConfig['mail_host'] ?? '') ?>"></label>
                    <label><span>SMTP port</span><input type="number" name="mail_port" value="<?= (int)($mailConfig['mail_port'] ?? 25) ?>"></label>
                    <label><span>Шифрование</span><select name="mail_encryption"><option value="none" <?= (($mailConfig['mail_encryption'] ?? 'none') === 'none') ? 'selected' : '' ?>>Без шифрования</option><option value="ssl" <?= (($mailConfig['mail_encryption'] ?? '') === 'ssl') ? 'selected' : '' ?>>SSL</option><option value="tls" <?= (($mailConfig['mail_encryption'] ?? '') === 'tls') ? 'selected' : '' ?>>TLS / STARTTLS</option><option value="starttls" <?= (($mailConfig['mail_encryption'] ?? '') === 'starttls') ? 'selected' : '' ?>>STARTTLS</option></select></label>
                    <label><span>Логин SMTP</span><input name="mail_username" value="<?= $h($mailConfig['mail_username'] ?? '') ?>"></label>
                    <label><span>Пароль SMTP</span><input type="password" name="mail_password" value="" placeholder="Оставьте пустым, чтобы не менять"></label>
                    <label class="wide ec-check"><input type="checkbox" name="clear_mail_password" value="1"> очистить сохранённый пароль SMTP</label>
                    <label><span>Email отправителя</span><input name="mail_from_email" value="<?= $h($mailConfig['mail_from_email'] ?? '') ?>" placeholder="no-reply@example.com"></label>
                    <label><span>Имя отправителя</span><input name="mail_from_name" value="<?= $h($mailConfig['mail_from_name'] ?? '') ?>" placeholder="Название сайта"></label>
                    <label><span>Reply-To</span><input name="mail_reply_to" value="<?= $h($mailConfig['mail_reply_to'] ?? '') ?>"></label>
                    <label><span>BCC администратору</span><input name="mail_admin_bcc" value="<?= $h($mailConfig['mail_admin_bcc'] ?? '') ?>"></label>
                    <div class="wide"><button class="btn btn-primary">Сохранить настройки SMTP</button></div>
                </form>
            </section>
            <section class="ec-card">
                <h2>Тестовая отправка</h2>
                <form method="post" class="ec-form one">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="email_center_action" value="send_test_email">
                    <label><span>Email получателя</span><input name="test_email" type="email" required placeholder="you@example.com"></label>
                    <button class="btn btn-secondary">Отправить тестовое письмо</button>
                </form>
                <p class="ec-muted">Тест использует текущие настройки Email-центра и пишет результат в `data/logs/mail.log`.</p>
            </section>
        </div>
    <?php endif; ?>

    <?php if ($section === 'templates'): ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
            <input type="hidden" name="email_center_action" value="save_email_templates">
            <div class="ec-template-grid">
                <?php foreach ($emailTemplates as $key => $tpl): ?>
                    <section class="ec-card">
                        <h2>✉️ <?= $h($emailTemplateTitles[$key] ?? ($tpl['title'] ?? $key)) ?></h2>
                        <label class="ec-field"><span>Тема письма</span><input name="email_subject[<?= $h($key) ?>]" value="<?= $h($tpl['subject'] ?? '') ?>" required></label>
                        <label class="ec-field"><span>Текст письма</span><textarea name="email_body[<?= $h($key) ?>]" rows="8" required><?= $h($tpl['body'] ?? '') ?></textarea></label>
                        <div class="ec-vars"><?php foreach ((array)($tpl['variables'] ?? []) as $var): ?><code><?= $h($var) ?></code><?php endforeach; ?></div>
                    </section>
                <?php endforeach; ?>
            </div>
            <section class="ec-card">
                <h2>Справочник переменных</h2>
                <div class="ec-var-grid"><?php foreach ($emailBlocks as $token => $description): ?><div><code><?= $h($token) ?></code><span><?= $h($description) ?></span></div><?php endforeach; ?></div>
            </section>
            <div class="ec-actions">
                <button class="btn btn-primary">Сохранить системные шаблоны</button>
                <button class="btn btn-secondary" name="email_center_action" value="reset_email_templates" onclick="return confirm('Сбросить email-шаблоны к значениям по умолчанию?');">Сбросить по умолчанию</button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($section === 'mailings'): ?>
        <section class="ec-card">
            <h2>Рассылки и кампании</h2>
            <p class="ec-muted">Это рабочий модуль массовых рассылок, открытый внутри Email-центра. Кампании имеют собственные задачи, batch-обработку и логи получателей.</p>
        </section>
        <div class="ec-newsletter-embed">
            <?php
            extract($newsletterData, EXTR_SKIP);
            $newsletterBaseUrl = '?page=email_center&section=mailings';
            $newsletterPage = 'email_center';
            $newsletterView = __DIR__ . '/../newsletter/index.php';
            if (is_file($newsletterView)) {
                include $newsletterView;
            } else {
                echo '<div class="alert alert-error">View рассылок не найден.</div>';
            }
            ?>
        </div>
    <?php endif; ?>

    <?php if ($section === 'queue'): ?>
        <section class="ec-card">
            <h2>Системная очередь писем</h2>
            <p class="ec-muted">Эта очередь предназначена для системных email CMS: регистрация, сброс пароля, Marketplace, форум, уведомления и ручные тесты. Массовые рассылки остаются во вкладке «Рассылки» как отдельные кампании.</p>
            <div class="ec-queue-grid">
                <article><b><?= (int)($emailQueueStats['total'] ?? 0) ?></b><span>всего</span></article>
                <article><b><?= (int)($emailQueueStats['queued'] ?? 0) ?></b><span>ожидают</span></article>
                <article><b><?= (int)($emailQueueStats['processing'] ?? 0) ?></b><span>в работе</span></article>
                <article><b><?= (int)($emailQueueStats['sent'] ?? 0) ?></b><span>отправлены</span></article>
                <article><b><?= (int)($emailQueueStats['failed'] ?? 0) ?></b><span>ошибки</span></article>
            </div>
        </section>

        <div class="ec-grid two">
            <section class="ec-card">
                <h2>Поставить тест в очередь</h2>
                <form method="post" class="ec-form one">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="email_center_action" value="queue_system_test_email">
                    <label><span>Email получателя</span><input name="queue_test_email" type="email" required placeholder="you@example.com"></label>
                    <button class="btn btn-secondary">Добавить тестовое письмо</button>
                </form>
                <p class="ec-muted">Кнопка только ставит письмо в очередь. Отправка выполняется отдельной кнопкой или cron-worker.</p>
            </section>
            <section class="ec-card">
                <h2>Обработка очереди</h2>
                <form method="post" class="ec-form one">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="email_center_action" value="process_email_queue">
                    <label><span>Писем за запуск</span><input type="number" min="1" max="250" name="queue_batch_size" value="20"></label>
                    <button class="btn btn-primary">Обработать системную очередь</button>
                </form>
                <form method="post" class="ec-actions" onsubmit="return confirm('Удалить все отправленные письма из системной очереди?');">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="email_center_action" value="clear_sent_email_queue">
                    <button class="btn btn-secondary">Очистить отправленные</button>
                </form>
            </section>
        </div>

        <section class="ec-card">
            <h2>Последние письма в очереди</h2>
            <?php if (!$emailQueueItems): ?>
                <p class="ec-muted">Системная очередь пока пуста.</p>
            <?php else: ?>
                <div class="table-wrapper ec-queue-table-wrap">
                    <table class="data-table ec-queue-table">
                        <thead><tr><th>ID</th><th>Тип</th><th>Получатель</th><th>Тема</th><th>Статус</th><th>Попытки</th><th>Ошибка</th><th>Дата</th><th>Действия</th></tr></thead>
                        <tbody>
                        <?php foreach ($emailQueueItems as $item): ?>
                            <?php $qid = (int)($item['id'] ?? 0); $qs = (string)($item['status'] ?? 'queued'); ?>
                            <tr>
                                <td>#<?= $qid ?></td>
                                <td><?= $h($item['message_type'] ?? 'system') ?></td>
                                <td><strong><?= $h($item['recipient_email'] ?? '') ?></strong></td>
                                <td><?= $h($item['subject'] ?? '') ?></td>
                                <td><span class="ec-status ec-status-<?= $h($qs) ?>"><?= $h($qs === 'queued' ? 'ожидает' : ($qs === 'sent' ? 'отправлено' : ($qs === 'failed' ? 'ошибка' : $qs))) ?></span></td>
                                <td><?= (int)($item['attempts'] ?? 0) ?></td>
                                <td class="ec-error-cell"><?= $h($item['last_error'] ?? '') ?></td>
                                <td><?= $h($item['created_at'] ?? '') ?></td>
                                <td>
                                    <div class="ec-row-actions">
                                        <?php if ($qs === 'failed'): ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                            <input type="hidden" name="email_center_action" value="retry_email_queue">
                                            <input type="hidden" name="queue_id" value="<?= $qid ?>">
                                            <button class="btn btn-sm btn-secondary">Повтор</button>
                                        </form>
                                        <?php endif; ?>
                                        <form method="post" onsubmit="return confirm('Удалить письмо из системной очереди?');">
                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                            <input type="hidden" name="email_center_action" value="delete_email_queue">
                                            <input type="hidden" name="queue_id" value="<?= $qid ?>">
                                            <button class="btn btn-sm btn-danger">Удалить</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($section === 'subscribers'): ?>
        <section class="ec-card">
            <h2>Подписчики</h2>
            <p>Подписчики теперь не заглушка: их можно добавлять вручную, импортировать списком, менять статус и использовать как аудиторию рассылок. В отправку попадают только активные подписчики.</p>
            <div class="ec-subscriber-grid">
                <article><b><?= (int)($subscriberSummary['total'] ?? 0) ?></b><span>всего подписчиков</span></article>
                <article><b><?= (int)($subscriberSummary['active'] ?? 0) ?></b><span>активных</span></article>
                <article><b><?= (int)($subscriberSummary['pending'] ?? 0) ?></b><span>ожидают подтверждения</span></article>
                <article><b><?= (int)($subscriberSummary['unsubscribed'] ?? 0) ?></b><span>отписались</span></article>
            </div>
            <div class="ec-note">
                <strong>Статус таблицы:</strong>
                <span><?= !empty($subscriberSummary['table_ready']) ? 'email_subscribers готова.' : 'таблица будет создана автоматически после подключения MySQL/первого входа в Email-центр.' ?></span>
            </div>
        </section>

        <div class="ec-grid two">
            <section class="ec-card">
                <h2>Добавить подписчика</h2>
                <form method="post" class="ec-form one">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="email_center_action" value="save_subscriber">
                    <input type="hidden" name="subscriber_id" value="0">
                    <label><span>Email</span><input name="subscriber_email" type="email" required placeholder="user@example.com"></label>
                    <label><span>Имя</span><input name="subscriber_name" placeholder="Имя подписчика"></label>
                    <label><span>Группа / метка</span><input name="subscriber_group" placeholder="news, cinema, clients"></label>
                    <label><span>Статус</span><select name="subscriber_status"><option value="active">Активен</option><option value="pending">Ожидает подтверждения</option><option value="unsubscribed">Отписан</option></select></label>
                    <button class="btn btn-primary">Добавить / обновить</button>
                </form>
            </section>
            <section class="ec-card">
                <h2>Импорт списком</h2>
                <form method="post" class="ec-form one">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="email_center_action" value="import_subscribers">
                    <label><span>Email-адреса</span><textarea name="subscribers_import" rows="8" placeholder="user@example.com&#10;Иван <ivan@example.com>&#10;client@example.com; Клиент"></textarea></label>
                    <label><span>Статус импорта</span><select name="import_status"><option value="active">Сразу активные</option><option value="pending">Ожидают подтверждения</option></select></label>
                    <label><span>Группа / метка для импорта</span><input name="import_group" placeholder="news"></label>
                    <button class="btn btn-secondary">Импортировать подписчиков</button>
                </form>
            </section>
        </div>

        <section class="ec-card">
            <h2>Список подписчиков</h2>
            <?php if (empty($subscribers)): ?>
                <p class="ec-muted">Подписчиков пока нет.</p>
            <?php else: ?>
                <div class="table-wrapper ec-subscriber-table-wrap">
                    <table class="data-table ec-subscriber-table">
                        <thead><tr><th>Email</th><th>Имя</th><th>Статус</th><th>Группа</th><th>Источник</th><th>Дата</th><th>Действия</th></tr></thead>
                        <tbody>
                        <?php foreach ($subscribers as $subscriber): ?>
                            <?php $sid = (int)($subscriber['id'] ?? 0); $st = (string)($subscriber['status'] ?? 'pending'); ?>
                            <tr>
                                <td><strong><?= $h($subscriber['email'] ?? '') ?></strong></td>
                                <td><?= $h($subscriber['name'] ?? '') ?></td>
                                <td><span class="ec-status ec-status-<?= $h($st) ?>"><?= $h($st === 'active' ? 'активен' : ($st === 'unsubscribed' ? 'отписан' : 'ожидает')) ?></span></td>
                                <td><?= $h($subscriber['group_key'] ?? '') ?></td>
                                <td><?= $h($subscriber['source'] ?? '') ?></td>
                                <td><?= $h($subscriber['created_at'] ?? '') ?></td>
                                <td>
                                    <div class="ec-row-actions">
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                            <input type="hidden" name="email_center_action" value="save_subscriber">
                                            <input type="hidden" name="subscriber_id" value="<?= $sid ?>">
                                            <input type="hidden" name="subscriber_email" value="<?= $h($subscriber['email'] ?? '') ?>">
                                            <input type="hidden" name="subscriber_name" value="<?= $h($subscriber['name'] ?? '') ?>">
                                            <input type="hidden" name="subscriber_group" value="<?= $h($subscriber['group_key'] ?? '') ?>">
                                            <input type="hidden" name="subscriber_status" value="active">
                                            <button class="btn btn-sm btn-secondary">Активен</button>
                                        </form>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                            <input type="hidden" name="email_center_action" value="save_subscriber">
                                            <input type="hidden" name="subscriber_id" value="<?= $sid ?>">
                                            <input type="hidden" name="subscriber_email" value="<?= $h($subscriber['email'] ?? '') ?>">
                                            <input type="hidden" name="subscriber_name" value="<?= $h($subscriber['name'] ?? '') ?>">
                                            <input type="hidden" name="subscriber_group" value="<?= $h($subscriber['group_key'] ?? '') ?>">
                                            <input type="hidden" name="subscriber_status" value="unsubscribed">
                                            <button class="btn btn-sm btn-secondary">Отписать</button>
                                        </form>
                                        <form method="post" onsubmit="return confirm('Удалить подписчика из базы?');">
                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                            <input type="hidden" name="email_center_action" value="delete_subscriber">
                                            <input type="hidden" name="subscriber_id" value="<?= $sid ?>">
                                            <button class="btn btn-sm btn-danger">Удалить</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="ec-muted">Показаны последние <?= count($subscribers) ?> записей. Активные подписчики автоматически добавляются к аудитории рассылки, если не выбрана конкретная группа пользователей.</p>
            <?php endif; ?>
            <a class="btn btn-primary" href="?page=email_center&amp;section=mailings">Создать рассылку</a>
        </section>
    <?php endif; ?>

    <?php if ($section === 'logs'): ?>
        <section class="ec-card">
            <h2>Системный mail.log</h2>
            <?php if (!$mailLog): ?>
                <p class="ec-muted">Пока нет записей системной отправки.</p>
            <?php else: ?>
                <div class="ec-log-list"><?php foreach ($mailLog as $row): ?><code><?= $h($row['line'] ?? '') ?></code><?php endforeach; ?></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

<style>
.email-center{display:grid;gap:16px}.ec-hero{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:18px;padding:24px;border-radius:24px;background:linear-gradient(135deg,#0f172a,#1d4ed8);color:#fff;box-shadow:0 18px 50px rgba(15,23,42,.18)}.ec-kicker{display:inline-flex;padding:7px 11px;border-radius:999px;background:rgba(255,255,255,.14);font-weight:800}.ec-hero h1{margin:12px 0 8px;color:#fff;font-size:2rem}.ec-hero p{margin:0;color:rgba(255,255,255,.86);line-height:1.55}.ec-map{display:grid;gap:10px}.ec-map div{padding:14px;border-radius:16px;background:rgba(255,255,255,.13);border:1px solid rgba(255,255,255,.18)}.ec-map b,.ec-map span{display:block}.ec-map span{color:rgba(255,255,255,.8);font-size:.9rem;margin-top:4px}.ec-tabs{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:10px}.ec-tabs a{display:block;text-decoration:none;padding:12px 14px;border-radius:16px;background:#fff;border:1px solid #e5ebf4;color:#101828;box-shadow:0 8px 22px rgba(16,24,40,.045)}.ec-tabs a strong,.ec-tabs a span{display:block}.ec-tabs a span{color:#667085;font-size:.78rem;margin-top:4px}.ec-tabs a.active{background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff}.ec-tabs a.active span{color:rgba(255,255,255,.84)}.ec-stats{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:12px}.ec-stats article,.ec-card{background:#fff;border:1px solid #e5ebf4;border-radius:20px;padding:18px;box-shadow:0 10px 28px rgba(16,24,40,.045)}.ec-stats b{display:block;font-size:1.55rem}.ec-stats span,.ec-muted{color:#667085}.ec-grid{display:grid;gap:16px}.ec-grid.two{grid-template-columns:1fr 1fr}.ec-card h2{margin:0 0 12px}.ec-card ul{margin:10px 0 0;padding-left:20px;color:#475467;line-height:1.55}.ec-architecture{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.ec-architecture div{padding:10px 12px;border-radius:12px;background:#f1f5ff;color:#1e3a8a;font-weight:800}.ec-form{display:grid;grid-template-columns:1fr 1fr;gap:12px}.ec-form.one{grid-template-columns:1fr}.ec-form label span,.ec-field span{display:block;font-weight:800;margin-bottom:6px;color:#344054}.ec-form input,.ec-form select,.ec-field input,.ec-field textarea{width:100%;border:1px solid #d7deea;border-radius:12px;min-height:42px;padding:9px 12px}.ec-field textarea{font-family:Consolas,Monaco,monospace;font-size:.9rem}.ec-form .wide{grid-column:1/-1}.ec-check{display:flex;gap:8px;align-items:center;color:#667085}.ec-check input{width:auto;min-height:auto}.ec-template-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px}.ec-vars,.ec-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}.ec-vars code,.ec-var-grid code{background:#f1f4f8;border:1px solid #dfe6f1;border-radius:7px;padding:3px 7px}.ec-var-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px}.ec-var-grid div{display:flex;justify-content:space-between;gap:10px;padding:8px;border-radius:10px;background:#f8fafc}.ec-newsletter-embed .card{box-shadow:0 10px 28px rgba(16,24,40,.045)}.ec-note{display:grid;gap:5px;margin:12px 0;padding:14px;border-radius:14px;background:#f8fafc;border:1px solid #e5ebf4}.ec-log-list{display:grid;gap:6px;max-height:420px;overflow:auto}.ec-log-list code{display:block;white-space:pre-wrap;word-break:break-word;background:#0f172a;color:#dbeafe;padding:8px;border-radius:8px}@media(max-width:1180px){.ec-hero,.ec-grid.two{grid-template-columns:1fr}.ec-tabs{grid-template-columns:repeat(3,minmax(0,1fr))}.ec-stats{grid-template-columns:repeat(3,minmax(0,1fr))}}@media(max-width:720px){.ec-tabs,.ec-stats,.ec-form{grid-template-columns:1fr}.ec-hero{padding:18px}}
.ec-subscriber-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:14px 0}.ec-subscriber-grid article{border:1px solid #e5ebf4;border-radius:14px;background:#f8fafc;padding:14px}.ec-subscriber-grid b{display:block;font-size:1.5rem}.ec-subscriber-grid span{color:#667085}@media(max-width:720px){.ec-subscriber-grid,.ec-queue-grid{grid-template-columns:1fr}}

.ec-subscriber-table-wrap{margin-top:10px}.ec-subscriber-table td{vertical-align:middle}.ec-status{display:inline-flex;padding:4px 9px;border-radius:999px;font-weight:800;font-size:.82rem;background:#f1f5f9;color:#334155}.ec-status-active{background:#dcfce7;color:#166534}.ec-status-pending{background:#fef3c7;color:#92400e}.ec-status-unsubscribed,.ec-status-failed{background:#fee2e2;color:#991b1b}.ec-status-sent{background:#dcfce7;color:#166534}.ec-status-queued{background:#fef3c7;color:#92400e}.ec-status-processing{background:#dbeafe;color:#1e40af}.ec-queue-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin:14px 0}.ec-queue-grid article{border:1px solid #e5ebf4;border-radius:14px;background:#f8fafc;padding:14px}.ec-queue-grid b{display:block;font-size:1.5rem}.ec-queue-grid span{color:#667085}.ec-error-cell{white-space:normal;word-break:break-word;max-width:280px}.ec-row-actions{display:flex;gap:6px;justify-content:center;align-items:center;flex-wrap:wrap}.ec-row-actions form{margin:0}.ec-row-actions .btn{white-space:nowrap}
</style>

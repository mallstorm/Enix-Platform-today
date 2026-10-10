<?php
$emailTemplates = $emailTemplates ?? [];
$emailBlocks = $emailBlocks ?? [];
$message = $message ?? '';
$error = $error ?? '';

$emailTitleMap = [
    'welcome_user' => 'Регистрация пользователя',
    'password_reset' => 'Сброс пароля',
    'comment_reply' => 'Ответ на комментарий',
    'order_created' => 'Создание заказа',
    'order_paid' => 'Подтверждение оплаты',
];

$emailBlockMap = [
    '{site_title}' => 'Название сайта',
    '{name}' => 'Имя пользователя',
    '{username}' => 'Логин пользователя',
    '{login_url}' => 'URL формы входа',
    '{reset_url}' => 'URL сброса пароля',
    '{post_title}' => 'Название публикации',
    '{post_url}' => 'Ссылка на публикацию',
    '{order_id}' => 'Номер заказа',
    '{product_title}' => 'Название товара',
    '{amount}' => 'Сумма',
    '{currency}' => 'Валюта',
    '{payment_url}' => 'Ссылка на оплату',
    '{download_url}' => 'Ссылка на скачивание',
];
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($message): ?>
<div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="alert alert-info">
    Редактируйте шаблоны email-уведомлений. Поддерживаются переменные-плейсхолдеры, которые подставляются в момент отправки писем.
</div>

<form method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
    <input type="hidden" name="templates_action" value="save_email_templates">

    <div class="email-grid">
        <?php foreach ($emailTemplates as $key => $tpl): ?>
        <section class="card email-card">
            <div class="card-header">
                <h3>✉️ <?= htmlspecialchars((string)($emailTitleMap[$key] ?? ($tpl['title'] ?? $key))) ?></h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label>Тема письма</label>
                    <input type="text" class="form-control" name="email_subject[<?= htmlspecialchars((string)$key) ?>]" value="<?= htmlspecialchars((string)($tpl['subject'] ?? '')) ?>" required>
                </div>

                <div class="form-group">
                    <label>Текст письма</label>
                    <textarea class="form-control" name="email_body[<?= htmlspecialchars((string)$key) ?>]" rows="8" required><?= htmlspecialchars((string)($tpl['body'] ?? '')) ?></textarea>
                </div>

                <?php if (!empty($tpl['variables']) && is_array($tpl['variables'])): ?>
                <div class="vars-list">
                    <?php foreach ($tpl['variables'] as $var): ?>
                    <code><?= htmlspecialchars((string)$var) ?></code>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>
        <?php endforeach; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Справочник переменных</h3>
        </div>
        <div class="card-body">
            <div class="block-grid">
                <?php foreach ($emailBlocks as $token => $description): ?>
                <div class="block-item">
                    <code><?= htmlspecialchars((string)$token) ?></code>
                    <span><?= htmlspecialchars((string)($emailBlockMap[$token] ?? $description)) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="service-actions" style="margin-top:12px;">
        <button type="submit" class="btn btn-primary btn-service">Сохранить E-Mail шаблоны</button>
        <button type="submit"
                class="btn btn-secondary btn-service"
                name="templates_action"
                value="reset_email_templates"
                onclick="return confirm('Сбросить все email-шаблоны к значениям по умолчанию?');">
            Сбросить по умолчанию
        </button>
        <a href="?page=templates" class="btn btn-secondary btn-service">К шаблонам сайта</a>
    </div>
</form>

<style>
.email-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 14px;
}
.email-card textarea {
    min-height: 180px;
    font-family: Consolas, Monaco, monospace;
    font-size: 0.9em;
}
.vars-list {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.vars-list code {
    background: #f1f4f8;
    border: 1px solid #dfe6f1;
    border-radius: 6px;
    padding: 3px 8px;
}
.block-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 8px;
}
.block-item {
    background: #f8fafc;
    border: 1px solid #e5ebf4;
    border-radius: 8px;
    padding: 8px 10px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
</style>

<?php
$flash = $flash ?? [];
$inboxMessages = $inbox_messages ?? [];
$sentMessages = $sent_messages ?? [];
$recipients = $recipients ?? [];
?>

<style>
.messages-wrap{display:grid;grid-template-columns:340px 1fr;gap:18px;margin:20px auto 28px}
.messages-card{background:#fff;border:1px solid #dbe2ef;border-radius:10px;box-shadow:0 12px 24px rgba(15,23,42,.08);overflow:hidden}
.messages-head{padding:16px 18px;background:linear-gradient(135deg,#345ca8,#5576bb);color:#fff}
.messages-body{padding:18px}
.messages-list{display:grid;gap:10px}
.message-item{border:1px solid #e2e8f0;border-radius:10px;padding:12px;background:#f8fafc}
.message-meta{display:flex;justify-content:space-between;gap:10px;color:#64748b;font-size:12px;margin-bottom:8px}
.message-tabs{display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap}
.message-tab{display:inline-flex;padding:8px 12px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-weight:600}
.message-compose .form-group{margin-bottom:12px}
.message-compose input,.message-compose select,.message-compose textarea{width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px}
.message-actions{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:10px}
@media (max-width:900px){.messages-wrap{grid-template-columns:1fr}}
</style>

<div class="messages-wrap">
    <section class="messages-card">
        <div class="messages-head">
            <h1 style="margin:0;font-size:24px;">Личные сообщения</h1>
        </div>
        <div class="messages-body message-compose">
            <?php foreach ($flash as $item): ?>
                <div style="margin-bottom:10px;padding:10px 12px;border-radius:8px;<?= ($item['type'] ?? '') === 'error' ? 'background:#fee2e2;color:#991b1b;' : 'background:#dcfce7;color:#14532d;' ?>">
                    <?= htmlspecialchars((string)($item['message'] ?? '')) ?>
                </div>
            <?php endforeach; ?>

            <form method="post" action="<?= htmlspecialchars(url('messages')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="message_action" value="send">
                <div class="form-group">
                    <label>Получатель</label>
                    <select name="to_user_id" required>
                        <option value="">Выберите пользователя</option>
                        <?php foreach ($recipients as $recipient): ?>
                        <option value="<?= (int)$recipient['id'] ?>"><?= htmlspecialchars((string)($recipient['name'] ?? $recipient['username'] ?? $recipient['email'] ?? '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Тема</label>
                    <input type="text" name="subject" placeholder="Тема сообщения">
                </div>
                <div class="form-group">
                    <label>Сообщение</label>
                    <textarea name="content" rows="8" required placeholder="Введите текст сообщения"></textarea>
                </div>
                <button type="submit" style="width:100%;padding:12px;border:0;border-radius:8px;background:#345ca8;color:#fff;font-weight:700;cursor:pointer;">Отправить</button>
            </form>
        </div>
    </section>

    <section class="messages-card">
        <div class="messages-head">
            <div class="message-tabs">
                <span class="message-tab">Входящие: <?= count($inboxMessages) ?></span>
                <span class="message-tab" style="background:#f8fafc;color:#475569;">Исходящие: <?= count($sentMessages) ?></span>
            </div>
        </div>
        <div class="messages-body">
            <h3 style="margin:0 0 12px;">Входящие</h3>
            <div class="messages-list" style="margin-bottom:20px;">
                <?php if (empty($inboxMessages)): ?>
                <div class="message-item">Сообщений пока нет.</div>
                <?php endif; ?>
                <?php foreach ($inboxMessages as $message): ?>
                <article class="message-item">
                    <div class="message-meta">
                        <span>От: <?= htmlspecialchars((string)($message['from_name'] ?? 'Система')) ?></span>
                        <span><?= htmlspecialchars((string)($message['created_at'] ?? '')) ?></span>
                    </div>
                    <strong style="display:block;margin-bottom:6px;"><?= htmlspecialchars((string)($message['subject'] ?? 'Без темы')) ?></strong>
                    <div><?= nl2br(htmlspecialchars((string)($message['content'] ?? ''))) ?></div>
                    <div class="message-actions">
                        <span style="color:#64748b;font-size:12px;"><?= !empty($message['is_read']) ? 'Прочитано' : 'Новое' ?></span>
                        <form method="post" action="<?= htmlspecialchars(url('messages')) ?>" onsubmit="return confirm('Удалить сообщение?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="message_action" value="delete">
                            <input type="hidden" name="message_id" value="<?= (int)$message['id'] ?>">
                            <button type="submit" style="border:0;background:#ef4444;color:#fff;padding:8px 12px;border-radius:8px;cursor:pointer;">Удалить</button>
                        </form>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>

            <h3 style="margin:0 0 12px;">Исходящие</h3>
            <div class="messages-list">
                <?php if (empty($sentMessages)): ?>
                <div class="message-item">Вы пока ничего не отправляли.</div>
                <?php endif; ?>
                <?php foreach ($sentMessages as $message): ?>
                <article class="message-item">
                    <div class="message-meta">
                        <span>Кому: <?= htmlspecialchars((string)($message['to_name'] ?? 'Пользователь')) ?></span>
                        <span><?= htmlspecialchars((string)($message['created_at'] ?? '')) ?></span>
                    </div>
                    <strong style="display:block;margin-bottom:6px;"><?= htmlspecialchars((string)($message['subject'] ?? 'Без темы')) ?></strong>
                    <div><?= nl2br(htmlspecialchars((string)($message['content'] ?? ''))) ?></div>
                    <div class="message-actions">
                        <span style="color:#64748b;font-size:12px;"><?= !empty($message['is_read']) ? 'Получатель прочитал' : 'Не прочитано' ?></span>
                        <form method="post" action="<?= htmlspecialchars(url('messages')) ?>" onsubmit="return confirm('Удалить сообщение?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="message_action" value="delete">
                            <input type="hidden" name="message_id" value="<?= (int)$message['id'] ?>">
                            <button type="submit" style="border:0;background:#ef4444;color:#fff;padding:8px 12px;border-radius:8px;cursor:pointer;">Удалить</button>
                        </form>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>

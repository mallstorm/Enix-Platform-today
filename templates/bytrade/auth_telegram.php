<?php
/**
 * Telegram OAuth view
 */

$botUsername = (string)($bot_username ?? '');
$callbackUrl = (string)($callback_url ?? '');
?>

<div style="max-width:560px;margin:40px auto;">
    <div style="background:#fff;border-radius:14px;box-shadow:0 10px 30px rgba(0,0,0,.12);overflow:hidden;">
        <div style="padding:24px 28px;background:linear-gradient(135deg,#1f5eff,#2aa5ff);color:#fff;">
            <h1 style="margin:0 0 6px;font-size:24px;">Авторизация через Telegram</h1>
            <p style="margin:0;opacity:.92;">Подтвердите вход через официальный Telegram виджет.</p>
        </div>
        <div style="padding:28px;">
            <?php if (!empty($flash) && is_array($flash)): ?>
                <?php foreach ($flash as $item): ?>
                    <div style="margin-bottom:12px;padding:10px 12px;border-radius:8px;<?= ($item['type'] ?? '') === 'error' ? 'background:#fee2e2;color:#991b1b;' : 'background:#dcfce7;color:#14532d;' ?>">
                        <?= htmlspecialchars((string)($item['message'] ?? '')) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($botUsername !== '' && $callbackUrl !== ''): ?>
                <div style="display:flex;justify-content:center;">
                    <script async src="https://telegram.org/js/telegram-widget.js?22"
                        data-telegram-login="<?= htmlspecialchars($botUsername) ?>"
                        data-size="large"
                        data-userpic="true"
                        data-request-access="write"
                        data-auth-url="<?= htmlspecialchars($callbackUrl) ?>">
                    </script>
                </div>
            <?php else: ?>
                <p style="margin:0 0 12px;color:#7f1d1d;">Настройка Telegram не найдена. Укажите `oauth.telegram.bot_username` и `oauth.telegram.bot_token`.</p>
            <?php endif; ?>

            <div style="margin-top:20px;text-align:center;">
                <a href="<?= htmlspecialchars(url('login')) ?>" style="color:#2563eb;">Вернуться ко входу</a>
            </div>
        </div>
    </div>
</div>

<?php
$summary = is_array($vertical_notification_summary ?? null) ? $vertical_notification_summary : [];
$pending = is_array($vertical_notification_pending ?? null) ? $vertical_notification_pending : [];
$failed = is_array($vertical_notification_failed ?? null) ? $vertical_notification_failed : [];
$sent = is_array($vertical_notification_sent ?? null) ? $vertical_notification_sent : [];
$logs = is_array($vertical_notification_logs ?? null) ? $vertical_notification_logs : [];
$result = is_array($vertical_notifications_result ?? null) ? $vertical_notifications_result : [];
$csrf = htmlspecialchars((string)($csrf_token ?? ''), ENT_QUOTES, 'UTF-8');
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>

<?php if (!empty($message)): ?><div class="alert alert-success"><?= $h($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>

<style>
.vn-hero{display:grid;grid-template-columns:1.25fr .9fr;gap:18px;margin-bottom:18px}.vn-card{border:1px solid #e5e7eb;border-radius:22px;background:#fff;box-shadow:0 16px 42px rgba(15,23,42,.06);overflow:hidden}.vn-pad{padding:22px}.vn-title{margin:0 0 8px;font-size:26px}.vn-muted{color:#64748b;line-height:1.55}.vn-summary{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-top:16px}.vn-metric{padding:13px;border:1px solid #e5e7eb;border-radius:15px;background:#f8fafc}.vn-metric strong{font-size:23px;display:block;color:#0f172a}.vn-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.vn-actions form{margin:0}.vn-grid{display:grid;grid-template-columns:1.1fr 1fr;gap:18px}.vn-list{display:grid;gap:9px}.vn-item{padding:12px 14px;border:1px solid #eef2f7;border-radius:14px;background:#f8fafc}.vn-item.failed{background:#fff1f2;border-color:#fecaca}.vn-item.sent{background:#f0fdf4;border-color:#bbf7d0}.vn-item.processing{background:#eff6ff;border-color:#bfdbfe}.vn-item-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.vn-status{display:inline-flex;align-items:center;border-radius:999px;padding:4px 9px;font-size:12px;font-weight:700;background:#e2e8f0;color:#334155}.vn-status.pending{background:#fef3c7;color:#92400e}.vn-status.sent{background:#dcfce7;color:#166534}.vn-status.failed{background:#fee2e2;color:#991b1b}.vn-status.dismissed{background:#e2e8f0;color:#475569}.vn-body{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:12px;white-space:pre-wrap;max-height:120px;overflow:auto;background:#fff;border:1px solid #eef2f7;border-radius:10px;padding:8px;margin-top:8px;color:#475569}.vn-table{width:100%;border-collapse:separate;border-spacing:0 8px}.vn-table td{background:#f8fafc;border-top:1px solid #eef2f7;border-bottom:1px solid #eef2f7;padding:10px;vertical-align:top}.vn-table td:first-child{border-left:1px solid #eef2f7;border-radius:12px 0 0 12px}.vn-table td:last-child{border-right:1px solid #eef2f7;border-radius:0 12px 12px 0}.vn-small{font-size:12px;color:#64748b}@media(max-width:1100px){.vn-hero,.vn-grid{grid-template-columns:1fr}.vn-summary{grid-template-columns:repeat(3,1fr)}}@media(max-width:640px){.vn-summary{grid-template-columns:1fr 1fr}.vn-item-head{display:block}.vn-table,.vn-table tbody,.vn-table tr,.vn-table td{display:block;width:100%}.vn-table td{border-left:1px solid #eef2f7!important;border-right:1px solid #eef2f7!important;border-radius:0!important}.vn-table tr td:first-child{border-radius:12px 12px 0 0!important}.vn-table tr td:last-child{border-radius:0 0 12px 12px!important}}
</style>

<div class="vn-hero">
    <section class="vn-card vn-pad">
        <h2 class="vn-title">Очередь уведомлений вертикалей</h2>
        <p class="vn-muted">Этот раздел обрабатывает уведомления, которые создают Business Pack 1/2/3 и единый мониторинг вертикалей. Демо-данные не используются. Канал <code>admin_digest</code> доставляется как внутренний административный дайджест, канал <code>email</code> отправляется через <code>mail()</code>, если он доступен на сервере.</p>
        <div class="vn-summary">
            <div class="vn-metric"><strong><?= (int)($summary['pending'] ?? 0) ?></strong><span>ожидают</span></div>
            <div class="vn-metric"><strong><?= (int)($summary['processing'] ?? 0) ?></strong><span>в работе</span></div>
            <div class="vn-metric"><strong><?= (int)($summary['sent'] ?? 0) ?></strong><span>доставлено</span></div>
            <div class="vn-metric"><strong><?= (int)($summary['failed'] ?? 0) ?></strong><span>ошибки</span></div>
            <div class="vn-metric"><strong><?= (int)($summary['dismissed'] ?? 0) ?></strong><span>архив</span></div>
        </div>
        <div class="vn-actions">
            <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="vertical_notifications_action" value="process_pending"><input type="hidden" name="limit" value="25"><button class="btn btn-primary" type="submit">Обработать 25 ожидающих</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="vertical_notifications_action" value="process_pending"><input type="hidden" name="channel" value="admin_digest"><input type="hidden" name="limit" value="50"><button class="btn btn-secondary" type="submit">Только admin-digest</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="vertical_notifications_action" value="retry_failed"><input type="hidden" name="limit" value="50"><button class="btn btn-secondary" type="submit">Повторить ошибки</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="vertical_notifications_action" value="dismiss_sent"><input type="hidden" name="older_than_days" value="30"><button class="btn btn-secondary" type="submit">Архивировать старые</button></form>
        </div>
    </section>
    <aside class="vn-card vn-pad">
        <h3 style="margin-top:0">Cron-запуск</h3>
        <p class="vn-muted">Для автоматической обработки очереди можно поставить cron каждые 5–10 минут:</p>
        <pre class="vn-body">php <?= $h('cron/vertical-notification-worker.php 25') ?></pre>
        <p class="vn-small">Первый аргумент — лимит за запуск. Максимум 200 уведомлений.</p>
    </aside>
</div>

<?php if (!empty($result['items'])): ?>
<div class="admin-card" style="margin-bottom:18px;border-left:4px solid #2563eb">
    <h3 style="margin-top:0">Результат последней операции</h3>
    <div class="vn-list">
    <?php foreach (array_slice((array)$result['items'], 0, 12) as $item): ?>
        <div class="vn-item <?= $h($item['status'] ?? '') ?>">#<?= (int)($item['id'] ?? 0) ?> · <?= $h($item['status'] ?? '') ?> · <?= $h($item['message'] ?? '') ?></div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="vn-grid">
    <section class="vn-card vn-pad">
        <h3 style="margin-top:0">Ожидающие уведомления</h3>
        <div class="vn-list">
        <?php foreach ($pending as $item): ?>
            <article class="vn-item pending">
                <div class="vn-item-head"><div><strong><?= $h($item['subject'] ?? '') ?></strong><br><small><?= $h($item['vertical_key'] ?? '') ?> · <?= $h($item['channel'] ?? '') ?> · <?= $h($item['recipient'] ?? '') ?> · <?= $h($item['created_at'] ?? '') ?></small></div><span class="vn-status pending">pending</span></div>
                <?php if (!empty($item['body'])): ?><div class="vn-body"><?= $h(mb_substr((string)$item['body'], 0, 900)) ?></div><?php endif; ?>
            </article>
        <?php endforeach; ?>
        <?php if (!$pending): ?><p class="vn-muted">Ожидающих уведомлений нет.</p><?php endif; ?>
        </div>
    </section>

    <section class="vn-card vn-pad">
        <h3 style="margin-top:0">Ошибки доставки</h3>
        <div class="vn-list">
        <?php foreach ($failed as $item): ?>
            <article class="vn-item failed">
                <div class="vn-item-head"><div><strong><?= $h($item['subject'] ?? '') ?></strong><br><small><?= $h($item['vertical_key'] ?? '') ?> · <?= $h($item['channel'] ?? '') ?> · <?= $h($item['updated_at'] ?? '') ?></small></div><span class="vn-status failed">failed</span></div>
            </article>
        <?php endforeach; ?>
        <?php if (!$failed): ?><p class="vn-muted">Ошибок доставки нет.</p><?php endif; ?>
        </div>
    </section>
</div>

<div class="admin-card" style="margin-top:18px">
    <h3 style="margin-top:0">Журнал доставки</h3>
    <table class="vn-table">
        <tbody>
        <?php foreach ($logs as $log): ?>
            <tr>
                <td><strong>#<?= (int)($log['queue_id'] ?? 0) ?></strong><br><span class="vn-small"><?= $h($log['created_at'] ?? '') ?></span></td>
                <td><?= $h($log['vertical_key'] ?? '') ?><br><span class="vn-small"><?= $h($log['channel'] ?? '') ?> · <?= $h($log['recipient'] ?? '') ?></span></td>
                <td><span class="vn-status <?= $h($log['status'] ?? '') ?>"><?= $h($log['status'] ?? '') ?></span></td>
                <td><?= $h($log['message'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="4">Журнал доставки пока пуст.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<?php if ($sent): ?>
<div class="admin-card" style="margin-top:18px">
    <h3 style="margin-top:0">Последние доставленные</h3>
    <div class="vn-list">
    <?php foreach ($sent as $item): ?>
        <div class="vn-item sent"><strong><?= $h($item['subject'] ?? '') ?></strong><br><small><?= $h($item['vertical_key'] ?? '') ?> · <?= $h($item['channel'] ?? '') ?> · <?= $h($item['updated_at'] ?? '') ?></small></div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

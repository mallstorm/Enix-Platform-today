<?php
$report = $report ?? null;
$rebuild = $rebuild ?? null;
$search_index = $search_index ?? null;
$cleanup = $cleanup ?? null;
$promotions = $promotions ?? null;
$mail_queue = $mail_queue ?? null;
$expired_bans = $expired_bans ?? null;
$closed_topics = $closed_topics ?? null;
?>

<div class="page-header">
    <h1>Обслуживание форума</h1>
</div>

<?php if ($rebuild): ?>
<div class="alert alert-success">
    Пересчет выполнен: разделов <?= (int)($rebuild['sections'] ?? 0) ?>, тем <?= (int)($rebuild['topics'] ?? 0) ?>.
</div>
<?php endif; ?>
<?php if ($search_index): ?><div class="alert alert-success">Search index: topics <?= (int)($search_index['topics'] ?? 0) ?>, posts <?= (int)($search_index['posts'] ?? 0) ?>.</div><?php endif; ?>
<?php if ($cleanup): ?><div class="alert alert-success">Orphan attachments: <?= (int)($cleanup['orphans'] ?? 0) ?>, deleted rows <?= (int)($cleanup['deleted_rows'] ?? 0) ?>, missing files <?= (int)($cleanup['missing_files'] ?? 0) ?>.</div><?php endif; ?>
<?php if ($promotions): ?><div class="alert alert-success">Promotions: checked <?= (int)($promotions['checked'] ?? 0) ?>, promoted <?= (int)($promotions['promoted'] ?? 0) ?>.</div><?php endif; ?>
<?php if ($mail_queue): ?><div class="alert alert-success">Email queue: processed <?= (int)($mail_queue['processed'] ?? 0) ?>, sent <?= (int)($mail_queue['sent'] ?? 0) ?>, failed <?= (int)($mail_queue['failed'] ?? 0) ?>.</div><?php endif; ?>
<?php if ($expired_bans): ?><div class="alert alert-success">Expired bans lifted: <?= (int)($expired_bans['expired'] ?? 0) ?>.</div><?php endif; ?>
<?php if ($closed_topics): ?><div class="alert alert-success">Автозакрытие тем: проверено <?= (int)($closed_topics['checked'] ?? 0) ?>, закрыто <?= (int)($closed_topics['closed'] ?? 0) ?>.</div><?php endif; ?>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header"><h3>Сервисные операции</h3></div>
    <div class="card-body">
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="maintenance_action" value="diagnose">
                <button class="btn btn-secondary" type="submit">Диагностика агрегатов</button>
            </form>
            <form method="post" onsubmit="return confirm('Пересчитать счетчики разделов и тем?');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="maintenance_action" value="rebuild_stats">
                <button class="btn btn-primary" type="submit">Пересчитать статистику</button>
            </form>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header"><h3>Дополнительные операции</h3></div>
    <div class="card-body">
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="maintenance_action" value="rebuild_search"><button class="btn btn-secondary" type="submit">Пересобрать поиск</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="maintenance_action" value="run_promotions"><button class="btn btn-secondary" type="submit">Запустить promotions</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="maintenance_action" value="process_mail_queue"><input type="hidden" name="mail_limit" value="50"><button class="btn btn-secondary" type="submit">Обработать email-очередь</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="maintenance_action" value="expire_bans"><button class="btn btn-secondary" type="submit">Снять истекшие баны</button></form>
            <form method="post" onsubmit="return confirm('Закрыть старые темы по настройке forum_auto_close_days?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="maintenance_action" value="close_old_topics"><button class="btn btn-secondary" type="submit">Закрыть старые темы</button></form>
            <form method="post" onsubmit="return confirm('Удалить orphan-вложения из базы и файлов?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="maintenance_action" value="cleanup_attachments"><input type="hidden" name="delete_orphans" value="1"><button class="btn btn-warning" type="submit">Очистить orphan-вложения</button></form>
        </div>
    </div>
</div>

<?php if ($report): ?>
<div class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr));">
    <div class="stat-card"><div class="stat-icon blue">F</div><div class="stat-info"><h4><?= (int)($report['sections'] ?? 0) ?></h4><p>Разделов</p></div></div>
    <div class="stat-card"><div class="stat-icon green">T</div><div class="stat-info"><h4><?= (int)($report['topics'] ?? 0) ?></h4><p>Тем</p></div></div>
    <div class="stat-card"><div class="stat-icon orange">P</div><div class="stat-info"><h4><?= (int)($report['posts'] ?? 0) ?></h4><p>Постов</p></div></div>
    <div class="stat-card"><div class="stat-icon red">A</div><div class="stat-info"><h4><?= (int)($report['attachments'] ?? 0) ?></h4><p>Вложений</p></div></div>
</div>

<div class="card">
    <div class="card-header"><h3>Найденные проблемы</h3></div>
    <div class="card-body">
        <?php $findings = (array)($report['findings'] ?? []); ?>
        <?php if (empty($findings)): ?>
        <div class="empty-state" style="padding:26px 8px;"><p>Проблем не найдено.</p></div>
        <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table">
                <thead><tr><th style="width:220px;">Тип</th><th>Описание</th></tr></thead>
                <tbody>
                    <?php foreach ($findings as $finding): ?>
                    <tr>
                        <td><code><?= htmlspecialchars((string)($finding['type'] ?? '')) ?></code></td>
                        <td><?= htmlspecialchars((string)($finding['message'] ?? '')) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

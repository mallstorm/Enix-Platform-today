<?php
$messages = $messages ?? [];
$threads = $threads ?? [];
$filters = $filters ?? [];
$users = $users ?? [];
$summary = $summary ?? ['total' => 0, 'read' => 0, 'unread' => 0, 'today' => 0];
?>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Сообщение отправлено.</div><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><div class="alert alert-success">Сообщение удалено.</div><?php endif; ?>

<div class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;">
    <div class="stat-card"><div class="stat-icon blue">✉</div><div class="stat-info"><h4><?= (int)$summary['total'] ?></h4><p>Всего сообщений</p></div></div>
    <div class="stat-card"><div class="stat-icon green">📬</div><div class="stat-info"><h4><?= (int)$summary['read'] ?></h4><p>Прочитанные</p></div></div>
    <div class="stat-card"><div class="stat-icon orange">🆕</div><div class="stat-info"><h4><?= (int)$summary['unread'] ?></h4><p>Непрочитанные</p></div></div>
    <div class="stat-card"><div class="stat-icon red">📅</div><div class="stat-info"><h4><?= (int)$summary['today'] ?></h4><p>За сегодня</p></div></div>
</div>

<div class="card">
    <div class="card-body">
        <form method="get" style="display:grid;grid-template-columns:minmax(220px,1.15fr) 200px 200px 200px auto;gap:8px;align-items:end;">
            <input type="hidden" name="page" value="messages">
            <div class="form-group" style="margin:0;"><label>Поиск</label><input class="form-control" name="search" value="<?= htmlspecialchars((string)($filters['search'] ?? '')) ?>" placeholder="Отправитель, получатель, тема"></div>
            <div class="form-group" style="margin:0;"><label>Статус</label><select class="form-control" name="status"><option value="">Любой</option><option value="unread" <?= (($filters['status'] ?? '') === 'unread') ? 'selected' : '' ?>>Непрочитанные</option><option value="read" <?= (($filters['status'] ?? '') === 'read') ? 'selected' : '' ?>>Прочитанные</option></select></div>
            <div class="form-group" style="margin:0;"><label>Отправитель</label><select class="form-control" name="from_user_id"><option value="0">Любой</option><?php foreach ($users as $user): ?><option value="<?= (int)$user['id'] ?>" <?= (int)($filters['from_user_id'] ?? 0) === (int)$user['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string)($user['username'] ?? $user['email'] ?? ('user#' . (int)$user['id']))) ?></option><?php endforeach; ?></select></div>
            <div class="form-group" style="margin:0;"><label>Получатель</label><select class="form-control" name="to_user_id"><option value="0">Любой</option><?php foreach ($users as $user): ?><option value="<?= (int)$user['id'] ?>" <?= (int)($filters['to_user_id'] ?? 0) === (int)$user['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string)($user['username'] ?? $user['email'] ?? ('user#' . (int)$user['id']))) ?></option><?php endforeach; ?></select></div>
            <div class="table-actions"><button class="btn btn-primary">Применить</button><a class="btn btn-secondary" href="?page=messages">Сбросить</a></div>
        </form>
    </div>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-header"><h3>Активные переписки</h3></div>
    <div class="card-body">
        <?php if (empty($threads)): ?>
        <div class="empty-state" style="padding:24px 0;">
            <div class="icon">🧵</div>
            <p>Диалогов пока нет.</p>
        </div>
        <?php else: ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;">
            <?php foreach ($threads as $thread): ?>
            <article style="padding:11px 12px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;">
                <div style="display:flex;justify-content:space-between;gap:8px;align-items:flex-start;">
                    <strong style="line-height:1.3;font-size:.94rem;"><?= htmlspecialchars((string)($thread['participants'] ?? 'Диалог')) ?></strong>
                    <?php if ((int)($thread['unread_count'] ?? 0) > 0): ?>
                    <span class="badge badge-warning"><?= (int)$thread['unread_count'] ?> новых</span>
                    <?php endif; ?>
                </div>
                <div style="margin-top:6px;font-weight:600;color:#111827;font-size:.9rem;line-height:1.3;"><?= htmlspecialchars((string)($thread['last_subject'] ?? 'Без темы')) ?></div>
                <div style="margin-top:5px;color:#667085;line-height:1.35;font-size:.82rem;"><?= htmlspecialchars((string)($thread['last_excerpt'] ?? '')) ?></div>
                <div style="margin-top:8px;display:flex;justify-content:space-between;gap:10px;color:#667085;font-size:.8rem;">
                    <span><?= (int)($thread['messages_count'] ?? 0) ?> сообщений</span>
                    <span><?= htmlspecialchars((string)($thread['last_created_at'] ?? '')) ?></span>
                </div>
                <div style="margin-top:9px;">
                    <a class="btn btn-sm btn-secondary" href="?page=messages&action=view&id=<?= (int)($thread['last_message_id'] ?? 0) ?>">Открыть переписку</a>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Личные сообщения</h3></div>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr><th>ID</th><th>От</th><th>Кому</th><th>Тема</th><th>Фрагмент</th><th>Дата</th><th>Статус</th><th>Действия</th></tr>
            </thead>
            <tbody>
                <?php if (empty($messages)): ?><tr><td colspan="8" style="text-align:center;color:#64748b;">Сообщения по текущему фильтру не найдены.</td></tr><?php endif; ?>
                <?php foreach ($messages as $row): ?>
                <tr>
                    <td><?= (int)$row['id'] ?></td>
                    <td><?= htmlspecialchars((string)($row['from_name'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($row['to_name'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($row['subject_label'] ?? 'Без темы')) ?></td>
                    <td style="white-space:normal;word-break:break-word;"><?= nl2br(htmlspecialchars((string)($row['excerpt'] ?? ''))) ?></td>
                    <td><?= htmlspecialchars((string)($row['created_at'] ?? '')) ?></td>
                    <td><span class="badge <?= !empty($row['is_read']) ? 'badge-success' : 'badge-warning' ?>"><?= !empty($row['is_read']) ? 'Прочитано' : 'Новое' ?></span></td>
                    <td><div class="table-actions">
                        <a class="btn btn-sm btn-secondary" href="?page=messages&action=view&id=<?= (int)$row['id'] ?>">Открыть</a>
                        <form method="post" action="?page=messages&action=delete&id=<?= (int)$row['id'] ?>" onsubmit="return confirm('Удалить сообщение?')">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <button class="btn btn-sm btn-danger">Удалить</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

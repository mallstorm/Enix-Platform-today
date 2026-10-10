<?php
$users = $users ?? [];
$groups = $groups ?? [];
$providers = $providers ?? [];
$pagination = $pagination ?? ['current' => 1, 'total' => 1, 'total_items' => count($users)];
$filters = $filters ?? [];
$totalUsers = (int)($pagination['total_items'] ?? count($users));
$bannedUsers = count(array_filter($users, static fn($u) => (($u['status'] ?? '') === 'banned')));
$onlineUsers = count(array_filter($users, static function ($u): bool { $raw = (string)($u['last_seen_at'] ?? ''); $ts = $raw !== '' ? strtotime($raw) : false; return $ts !== false && $ts > (time() - 900); }));
$adminUsers = count(array_filter($users, static fn($u) => (int)($u['group_id'] ?? 99) <= 2));
$message = '';
if (isset($_GET['saved'])) $message = '<div class="alert alert-success">Пользователь сохранён</div>';
if (isset($_GET['deleted'])) {
    $message = ((string)$_GET['deleted'] === 'already')
        ? '<div class="alert alert-success">Пользователь уже был удалён. Повторный запрос безопасно обработан.</div>'
        : '<div class="alert alert-success">Пользователь удалён</div>';
}
if (isset($_GET['error']) && $_GET['error'] === 'self') $message = '<div class="alert alert-error">Нельзя удалить текущего пользователя</div>';
if (isset($_GET['delete_error'])) {
    $flashError = trim((string)($_SESSION['users_flash_error'] ?? ''));
    unset($_SESSION['users_flash_error']);
    if ($flashError === '') {
        $flashError = ((string)$_GET['delete_error'] === 'invalid')
            ? 'Передан некорректный идентификатор пользователя.'
            : 'Удаление пользователя не выполнено.';
    }
    $message = '<div class="alert alert-error">' . htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') . '</div>';
}
if (isset($_GET['bulk'])) $message = '<div class="alert alert-success">Групповое действие выполнено. Обработано: ' . (int)($_GET['affected'] ?? 0) . '</div>';
$queryParams = array_filter($filters, static fn($v) => $v !== '');
$buildPageUrl = static function (int $page) use ($queryParams): string { return '?' . http_build_query(array_merge(['page' => 'users', 'p' => $page], $queryParams)); };
?>
<?= $message ?>
<div class="stats-grid users-stats" style="grid-template-columns:repeat(4, minmax(0,1fr)); margin-bottom:14px;">
    <div class="stat-card"><div class="stat-info"><h4><?= $totalUsers ?></h4><p>Всего</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= $onlineUsers ?></h4><p>Онлайн (15 мин)</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= $bannedUsers ?></h4><p>Заблокировано</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= $adminUsers ?></h4><p>Админ/модератор</p></div></div>
</div>
<div class="card"><div class="card-body">
<form method="get" style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;align-items:end;">
<input type="hidden" name="page" value="users">
<div class="form-group" style="margin:0;"><label>Поиск</label><input type="text" name="search" class="form-control" value="<?= htmlspecialchars((string)($filters['search'] ?? '')) ?>" placeholder="Логин, email, имя"></div>
<div class="form-group" style="margin:0;"><label>IP</label><input type="text" name="ip" class="form-control" value="<?= htmlspecialchars((string)($filters['ip'] ?? '')) ?>" placeholder="IP адрес"></div>
<div class="form-group" style="margin:0;"><label>Группа</label><select name="group" class="form-control"><option value="">Все группы</option><?php foreach ($groups as $group): ?><option value="<?= (int)$group['id'] ?>" <?= ((string)($filters['group'] ?? '') === (string)$group['id']) ? 'selected' : '' ?>><?= htmlspecialchars((string)$group['name']) ?></option><?php endforeach; ?></select></div>
<div class="form-group" style="margin:0;"><label>Статус</label><select name="status" class="form-control"><option value="">Любой</option><option value="active" <?= (($filters['status'] ?? '') === 'active') ? 'selected' : '' ?>>Активен</option><option value="pending" <?= (($filters['status'] ?? '') === 'pending') ? 'selected' : '' ?>>Pending</option><option value="banned" <?= (($filters['status'] ?? '') === 'banned') ? 'selected' : '' ?>>Заблокирован</option></select></div>
<div class="form-group" style="margin:0;"><label>Провайдер</label><select name="provider" class="form-control"><option value="">Любой</option><?php foreach ($providers as $key => $title): ?><option value="<?= htmlspecialchars((string)$key) ?>" <?= (($filters['provider'] ?? '') === $key) ? 'selected' : '' ?>><?= htmlspecialchars((string)$title) ?></option><?php endforeach; ?></select></div>
<div class="form-group" style="margin:0;"><label>Активность</label><select name="activity" class="form-control"><option value="">Любая</option><option value="online" <?= (($filters['activity'] ?? '') === 'online') ? 'selected' : '' ?>>Онлайн</option><option value="offline" <?= (($filters['activity'] ?? '') === 'offline') ? 'selected' : '' ?>>Оффлайн</option></select></div>
<div class="form-group" style="margin:0;"><label>Регистрация с</label><input type="date" name="registered_from" class="form-control" value="<?= htmlspecialchars((string)($filters['registered_from'] ?? '')) ?>"></div>
<div class="form-group" style="margin:0;"><label>Регистрация по</label><input type="date" name="registered_to" class="form-control" value="<?= htmlspecialchars((string)($filters['registered_to'] ?? '')) ?>"></div>
<div class="form-group" style="margin:0;"><label>Вход с</label><input type="date" name="last_login_from" class="form-control" value="<?= htmlspecialchars((string)($filters['last_login_from'] ?? '')) ?>"></div>
<div class="form-group" style="margin:0;"><label>Вход по</label><input type="date" name="last_login_to" class="form-control" value="<?= htmlspecialchars((string)($filters['last_login_to'] ?? '')) ?>"></div>
<div class="table-actions" style="grid-column:span 2;">
    <button type="submit" class="btn btn-primary">Применить</button>
    <a href="?page=users" class="btn btn-secondary">Сбросить</a>
</div>
</form>
</div></div>
<div class="card"><div class="card-header"><h3>Список пользователей</h3><span class="users-muted">Показано: <?= count($users) ?></span></div>
<?php if (empty($users)): ?>
<div class="empty-state" style="padding:32px 10px; text-align:center;"><h3>Пользователи не найдены</h3></div>
<?php else: ?>
<form method="post" action="?page=users&action=bulk" id="users-bulk-form" style="margin: 12px 0; display:flex; gap:8px; align-items:center; flex-wrap:wrap; padding: 0 12px;">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
<select name="bulk_action" id="users-bulk-action" class="form-control" style="max-width:280px;"><option value="">Групповое действие</option><option value="ban">Заблокировать</option><option value="unban">Разблокировать</option><option value="change_group">Сменить группу</option><option value="delete">Удалить</option></select>
<select name="bulk_group_id" id="users-bulk-group" class="form-control" style="max-width:240px; display:none;"><option value="">Выберите группу</option><?php foreach ($groups as $group): ?><option value="<?= (int)$group['id'] ?>"><?= htmlspecialchars((string)$group['name']) ?></option><?php endforeach; ?></select>
<button type="submit" class="btn btn-secondary">Применить</button>
</form>
<div class="table-wrapper"><table class="data-table"><thead><tr><th style="width:42px; text-align:center;"><input type="checkbox" id="users-select-all"></th><th>ID</th><th>Пользователь</th><th>Email</th><th>Группа</th><th>Провайдер</th><th>Активность</th><th>Статус</th><th>Действия</th></tr></thead><tbody>
<?php foreach ($users as $user): ?>
<?php $isBanned = (($user['status'] ?? '') === 'banned'); $lastVisitTs = !empty($user['last_visit']) ? strtotime((string)$user['last_visit']) : false; $lastSeenTs = !empty($user['last_seen_at']) ? strtotime((string)$user['last_seen_at']) : false; $isOnline = $lastSeenTs !== false && $lastSeenTs > (time() - 900); ?>
<tr class="<?= $isBanned ? 'is-banned' : '' ?>">
<td style="text-align:center;"><input type="checkbox" name="ids[]" value="<?= (int)$user['id'] ?>" class="user-row-checkbox" form="users-bulk-form"></td>
<td><?= (int)$user['id'] ?></td>
<td><div class="admin-user-cell"><?php if (!empty($user['avatar_url'])): ?><img class="admin-user-avatar" src="<?= htmlspecialchars((string)$user['avatar_url']) ?>" alt="" loading="lazy"><?php else: ?><div class="admin-user-avatar admin-user-avatar--fallback"><?= htmlspecialchars((string)($user['avatar_initial'] ?? '?')) ?></div><?php endif; ?><div><strong><?= htmlspecialchars((string)$user['username']) ?></strong><?php if (!empty($user['full_name'])): ?><small style="display:block; color:#6b7280;"><?= htmlspecialchars((string)$user['full_name']) ?></small><?php endif; ?></div></div></td>
<td><a href="mailto:<?= htmlspecialchars((string)$user['email']) ?>"><?= htmlspecialchars((string)$user['email']) ?></a></td>
<td><?= htmlspecialchars((string)($user['group_name'] ?? 'Без группы')) ?></td>
<td><span class="badge badge-secondary"><?= htmlspecialchars((string)($providers[$user['auth_provider'] ?: 'local'] ?? 'Локальная')) ?></span></td>
<td><small style="color:#6b7280;"><?= !empty($user['created_at']) ? date('d.m.Y', strtotime((string)$user['created_at'])) : '—' ?></small><br><small style="color:#6b7280;"><?= !empty($user['last_visit']) ? 'Был: ' . date('d.m.Y H:i', strtotime((string)$user['last_visit'])) : 'Нет данных' ?></small></td>
<td><?php if ($isBanned): ?><span class="badge badge-danger">Заблокирован</span><?php elseif ($isOnline): ?><span class="badge badge-success">Онлайн</span><?php elseif (($user['status'] ?? '') === 'pending'): ?><span class="badge badge-warning">Pending</span><?php else: ?><span class="badge badge-secondary">Оффлайн</span><?php endif; ?></td>
<td><div class="table-actions users-actions"><a href="?page=users&action=edit&id=<?= (int)$user['id'] ?>" class="btn btn-sm btn-secondary">Изменить</a><form method="post" action="?page=users&action=ban&id=<?= (int)$user['id'] ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><button type="submit" class="btn btn-sm <?= $isBanned ? 'btn-success' : 'btn-warning' ?>"><?= $isBanned ? 'Разблок.' : 'Блок' ?></button></form><form method="post" action="?page=users&action=delete&id=<?= (int)$user['id'] ?>" class="user-delete-form" data-username="<?= htmlspecialchars((string)$user['username'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><button type="submit" class="btn btn-sm btn-danger">Удалить</button></form></div></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</div>
<?php if (($pagination['total'] ?? 1) > 1): ?><div class="pagination"><?php if (($pagination['current'] ?? 1) > 1): ?><a href="<?= $buildPageUrl((int)$pagination['current'] - 1) ?>">Назад</a><?php endif; ?><?php for ($i = 1; $i <= (int)$pagination['total']; $i++): ?><a href="<?= $buildPageUrl($i) ?>" class="<?= ((int)$pagination['current'] === $i) ? 'active' : '' ?>"><?= $i ?></a><?php endfor; ?><?php if (($pagination['current'] ?? 1) < ($pagination['total'] ?? 1)): ?><a href="<?= $buildPageUrl((int)$pagination['current'] + 1) ?>">Далее</a><?php endif; ?></div><?php endif; ?>
<style>
tr.is-banned { background: #fff7f7; opacity: 0.82; }
.users-actions { display: flex; flex-wrap: wrap; gap: 5px; align-items: center; }
.users-actions .btn { min-height: 30px; height: 30px; line-height: 28px; font-size: 12px; padding: 0 9px; }
.users-stats .stat-card { background: #f3ebdc; min-height: 76px; padding: 10px 12px; border: 1px solid #e4d8c2; }
.users-stats .stat-info h4 { margin-bottom: 2px; }
.admin-user-cell { display:flex; gap:10px; align-items:center; min-width:190px; }
.admin-user-avatar {
    width:36px;
    height:36px;
    flex:0 0 36px;
    border-radius:50%;
    object-fit:cover;
    display:flex;
    align-items:center;
    justify-content:center;
    background:#e2e8f0;
    color:#334155;
    font-weight:700;
}
.admin-user-avatar--fallback { border:1px solid #cbd5e1; }
@media (max-width: 960px) { form[method="get"] { grid-template-columns: 1fr !important; } }
</style>
<script>
(function () {
    const selectAll = document.getElementById('users-select-all');
    const actionSelect = document.getElementById('users-bulk-action');
    const groupSelect = document.getElementById('users-bulk-group');
    const form = document.getElementById('users-bulk-form');
    const rowChecks = () => Array.from(document.querySelectorAll('.user-row-checkbox'));
    selectAll?.addEventListener('change', function () { rowChecks().forEach((cb) => { cb.checked = !!this.checked; }); });
    actionSelect?.addEventListener('change', function () { if (!groupSelect) return; groupSelect.style.display = this.value === 'change_group' ? '' : 'none'; });
    form?.addEventListener('submit', function (event) {
        const selected = rowChecks().filter((cb) => cb.checked).length;
        if (selected === 0) { event.preventDefault(); alert('Выберите хотя бы одного пользователя.'); return; }
        if (actionSelect && actionSelect.value === 'change_group' && groupSelect && !groupSelect.value) { event.preventDefault(); alert('Выберите группу для переноса.'); return; }
        if (actionSelect && actionSelect.value === 'delete' && !confirm('Удалить выбранных пользователей?')) { event.preventDefault(); }
    });

    document.querySelectorAll('.user-delete-form').forEach(function (deleteForm) {
        deleteForm.addEventListener('submit', function (event) {
            const username = String(deleteForm.dataset.username || 'этого пользователя');
            if (!confirm('Удалить пользователя ' + username + '?')) {
                event.preventDefault();
                return;
            }
            const button = deleteForm.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                button.textContent = 'Удаление…';
            }
        });
    });
})();
</script>

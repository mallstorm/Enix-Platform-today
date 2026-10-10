<?php
$bans = $bans ?? [];
$users = $users ?? [];
$state = $state ?? 'active';
$formatDate = static function ($value): string {
    $value = trim((string)$value);
    if ($value === '') {
        return 'Бессрочно';
    }
    $ts = strtotime($value);
    return $ts ? date('d.m.Y H:i', $ts) : $value;
};
?>

<?php if (isset($_GET['saved'])): ?>
<div class="alert alert-success">Баны форума обновлены.</div>
<?php endif; ?>

<div class="forum-bans-layout">
    <section class="card">
        <div class="card-header forum-ban-card-header">
            <h3>Заблокировать пользователя</h3>
            <span class="forum-ban-header-note">0 = бессрочно</span>
        </div>
        <div class="card-body">
            <form method="post" class="forum-ban-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="forum_ban_action" value="ban">
                <div class="form-group">
                    <label>Пользователь</label>
                    <select class="form-control" name="user_id" required>
                        <?php foreach ($users as $user): ?>
                        <option value="<?= (int)$user['id'] ?>"><?= htmlspecialchars((string)($user['username'] ?? $user['name'] ?? '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group forum-ban-days">
                    <label>Дней</label>
                    <div class="forum-ban-days-control">
                        <input class="form-control" type="number" min="0" name="days" value="7" inputmode="numeric" autocomplete="off">
                        <span>дн.</span>
                    </div>
                </div>
                <div class="form-group">
                    <label>Причина</label>
                    <input class="form-control" name="reason" required>
                </div>
                <button class="btn btn-primary" type="submit">Заблокировать</button>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h3>Фильтр</h3></div>
        <div class="card-body">
            <form method="get" class="forum-ban-filter">
                <input type="hidden" name="page" value="forum_bans">
                <div class="form-group">
                    <label>Показать</label>
                    <select class="form-control" name="state">
                        <option value="active" <?= $state === 'active' ? 'selected' : '' ?>>Активные</option>
                        <option value="history" <?= $state === 'history' ? 'selected' : '' ?>>История</option>
                        <option value="all" <?= $state === 'all' ? 'selected' : '' ?>>Все</option>
                    </select>
                </div>
                <button class="btn btn-secondary">Фильтр</button>
            </form>
        </div>
    </section>
</div>

<div class="card">
    <div class="card-header">
        <h3>Список банов</h3>
        <span class="forum-bans-count">Записей: <?= count($bans) ?></span>
    </div>
    <div class="table-wrapper">
        <table class="data-table forum-bans-table">
            <colgroup>
                <col class="col-id">
                <col class="col-user">
                <col class="col-reason">
                <col class="col-issuer">
                <col class="col-date">
                <col class="col-status">
                <col class="col-actions">
            </colgroup>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Пользователь</th>
                    <th>Причина</th>
                    <th>Выдал</th>
                    <th>Срок</th>
                    <th>Статус</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($bans)): ?>
                <tr><td colspan="7" class="forum-bans-empty">Банов нет.</td></tr>
                <?php endif; ?>
                <?php foreach ($bans as $ban): ?>
                <?php
                $isLifted = !empty($ban['lifted_at']);
                $isExpired = !$isLifted && !empty($ban['expires_at']) && strtotime((string)$ban['expires_at']) < time();
                ?>
                <tr>
                    <td><?= (int)$ban['id'] ?></td>
                    <td>
                        <strong><?= htmlspecialchars((string)($ban['user_username'] ?? $ban['user_name'] ?? '')) ?></strong>
                        <?php if (!empty($ban['user_name']) && (string)$ban['user_name'] !== (string)($ban['user_username'] ?? '')): ?>
                        <small><?= htmlspecialchars((string)$ban['user_name']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="forum-bans-reason"><?= htmlspecialchars((string)($ban['reason'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($ban['issuer_username'] ?? $ban['issuer_name'] ?? '')) ?></td>
                    <td>
                        <span><?= htmlspecialchars($formatDate($ban['expires_at'] ?? '')) ?></span>
                        <?php if (!empty($ban['starts_at'])): ?>
                        <small>с <?= htmlspecialchars($formatDate($ban['starts_at'])) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($isLifted): ?>
                        <span class="badge badge-secondary">снят</span>
                        <?php elseif ($isExpired): ?>
                        <span class="badge badge-warning">истек</span>
                        <?php else: ?>
                        <span class="badge badge-danger">активен</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!$isLifted): ?>
                        <form method="post" class="forum-ban-action">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <input type="hidden" name="forum_ban_action" value="lift">
                            <input type="hidden" name="id" value="<?= (int)$ban['id'] ?>">
                            <button class="btn btn-sm btn-secondary">Снять</button>
                        </form>
                        <?php else: ?>
                        <span class="forum-bans-muted">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<style>
.forum-bans-layout {
    display:grid;
    grid-template-columns:minmax(0, 1fr) 250px;
    gap:16px;
    margin-bottom:16px;
}
.forum-bans-layout > .card {
    min-width:0;
}
.forum-ban-card-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:16px;
}
.forum-ban-card-header h3 {
    margin:0;
}
.forum-ban-header-note {
    color:#6b7280;
    font-size:.82rem;
    white-space:nowrap;
}
.forum-ban-form {
    display:grid;
    grid-template-columns:160px 88px minmax(280px, 1fr) 140px;
    gap:12px;
    align-items:end;
}
.forum-ban-form .form-group,
.forum-ban-filter .form-group {
    margin:0;
}
.forum-ban-form .form-control,
.forum-ban-filter .form-control {
    height:42px;
    min-height:42px;
    padding:0 12px;
    font-size:.92rem;
    line-height:42px;
    box-sizing:border-box;
}
.forum-ban-form select.form-control,
.forum-ban-filter select.form-control {
    padding-right:34px;
    background-position:right 12px center;
    line-height:normal;
}
.forum-ban-form .btn,
.forum-ban-filter .btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    height:42px;
    min-height:42px;
    padding:0 14px;
    font-size:.9rem;
    line-height:1;
    text-align:center;
    white-space:nowrap;
}
.forum-ban-filter {
    display:grid;
    grid-template-columns:minmax(0, 1fr) 78px;
    gap:10px;
    align-items:end;
}
.forum-ban-days {
    min-width:0;
}
.forum-ban-days-control {
    display:grid;
    grid-template-columns:minmax(0, 1fr) 30px;
    align-items:center;
    height:42px;
    border:1px solid #d7dce5;
    border-radius:8px;
    overflow:hidden;
    background:#fff;
}
.forum-ban-days-control .form-control {
    height:40px;
    min-height:40px;
    border:0;
    border-radius:0;
    padding:0 4px;
    text-align:center;
    background:none;
    box-shadow:none;
    line-height:40px;
    appearance:textfield;
    -moz-appearance:textfield;
}
.forum-ban-days-control .form-control:focus {
    box-shadow:none;
}
.forum-ban-days-control .form-control::-webkit-outer-spin-button,
.forum-ban-days-control .form-control::-webkit-inner-spin-button {
    margin:0;
    -webkit-appearance:none;
}
.forum-ban-days-control span {
    display:flex;
    align-items:center;
    justify-content:center;
    height:100%;
    border-left:1px solid #edf0f5;
    color:#6b7280;
    font-size:.82rem;
    background:#f8fafc;
}
.forum-bans-count,
.forum-bans-muted,
.forum-bans-table small {
    color:#6b7280;
    font-size:.82rem;
}
.forum-bans-table {
    table-layout:fixed;
    width:100%;
}
.forum-bans-table .col-id { width:64px; }
.forum-bans-table .col-user { width:190px; }
.forum-bans-table .col-reason { width:auto; }
.forum-bans-table .col-issuer { width:170px; }
.forum-bans-table .col-date { width:170px; }
.forum-bans-table .col-status { width:110px; }
.forum-bans-table .col-actions { width:100px; }
.forum-bans-table th,
.forum-bans-table td {
    vertical-align:top;
}
.forum-bans-table strong,
.forum-bans-table small,
.forum-bans-table span {
    display:block;
}
.forum-bans-reason {
    overflow-wrap:anywhere;
    color:#374151;
}
.forum-ban-action {
    margin:0;
}
.forum-bans-empty {
    text-align:center;
    color:#6b7280;
}
@media (max-width: 1100px) {
    .forum-bans-layout,
    .forum-ban-form {
        grid-template-columns:1fr;
    }
    .forum-ban-filter {
        grid-template-columns:1fr;
    }
}
</style>

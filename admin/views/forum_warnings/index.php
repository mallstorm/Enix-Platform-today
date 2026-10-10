<?php
$warning_types = $warning_types ?? [];
$warning_levels = $warning_levels ?? [];
$warnings = $warnings ?? [];
$users = $users ?? [];
?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Дисциплинарные настройки сохранены.</div><?php endif; ?>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header"><h3>Выдать предупреждение</h3></div>
    <div class="card-body">
        <form method="post" style="display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:12px; align-items:end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="forum_warning_action" value="issue">
            <div class="form-group"><label>Пользователь</label><select class="form-control" name="user_id" required><?php foreach ($users as $user): ?><option value="<?= (int)$user['id'] ?>"><?= htmlspecialchars((string)($user['username'] ?? $user['name'] ?? '')) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Тип</label><select class="form-control" name="warning_type_id"><option value="0">Ручное</option><?php foreach ($warning_types as $type): ?><option value="<?= (int)$type['id'] ?>"><?= htmlspecialchars((string)$type['title']) ?> (<?= (int)$type['points'] ?>)</option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Заголовок</label><input class="form-control" name="title" placeholder="Если ручное"></div>
            <div class="form-group"><label>Баллы</label><input class="form-control" type="number" min="0" name="points" value="0"></div>
            <button class="btn btn-primary" type="submit">Выдать</button>
            <div class="form-group" style="grid-column:1/-1;"><label>Заметка</label><input class="form-control" name="notes"></div>
        </form>
    </div>
</div>

<div class="stats-grid" style="grid-template-columns:1fr 1fr; align-items:start;">
    <div class="card">
        <div class="card-header"><h3>Типы предупреждений</h3></div>
        <div class="card-body">
            <form method="post" style="display:grid; grid-template-columns:1fr 90px 110px 90px; gap:8px; align-items:end; margin-bottom:12px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="forum_warning_action" value="save_type">
                <div class="form-group"><label>Название</label><input class="form-control" name="title" required></div>
                <div class="form-group"><label>Баллы</label><input class="form-control" type="number" min="0" name="points" value="1"></div>
                <div class="form-group"><label>Дней</label><input class="form-control" type="number" min="0" name="expires_days" value="30"></div>
                <label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" name="is_active" value="1" checked> Активно</label>
                <button class="btn btn-primary" type="submit" style="grid-column:1/-1;">Добавить тип</button>
            </form>
            <table class="data-table"><thead><tr><th>Название</th><th>Баллы</th><th>Срок</th><th></th></tr></thead><tbody>
                <?php foreach ($warning_types as $type): ?><tr>
                    <td><?= htmlspecialchars((string)$type['title']) ?><?= empty($type['is_active']) ? ' <span class="badge badge-secondary">выкл</span>' : '' ?></td>
                    <td><?= (int)$type['points'] ?></td><td><?= (int)$type['expires_days'] ?> дн.</td>
                    <td><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="forum_warning_action" value="delete_type"><input type="hidden" name="id" value="<?= (int)$type['id'] ?>"><button class="btn btn-sm btn-secondary">Удалить</button></form></td>
                </tr><?php endforeach; ?>
            </tbody></table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Уровни санкций</h3></div>
        <div class="card-body">
            <form method="post" style="display:grid; grid-template-columns:100px 1fr 1fr 90px; gap:8px; align-items:end; margin-bottom:12px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="forum_warning_action" value="save_level">
                <div class="form-group"><label>Порог %</label><input class="form-control" type="number" min="0" max="100" name="threshold_percent" value="50"></div>
                <div class="form-group"><label>Действие</label><select class="form-control" name="action_key"><option value="premoderate">Премодерация</option><option value="posting_lock">Запрет постинга</option><option value="temporary_ban">Временный бан</option><option value="permanent_ban">Постоянный бан</option></select></div>
                <div class="form-group"><label>Параметры</label><input class="form-control" name="action_payload" placeholder='{"days":7}'></div>
                <label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" name="is_active" value="1" checked> Активно</label>
                <button class="btn btn-primary" type="submit" style="grid-column:1/-1;">Добавить уровень</button>
            </form>
            <table class="data-table"><thead><tr><th>Порог</th><th>Действие</th><th></th></tr></thead><tbody>
                <?php foreach ($warning_levels as $level): ?><tr><td><?= (int)$level['threshold_percent'] ?>%</td><td><?= htmlspecialchars((string)$level['action_key']) ?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="forum_warning_action" value="delete_level"><input type="hidden" name="id" value="<?= (int)$level['id'] ?>"><button class="btn btn-sm btn-secondary">Удалить</button></form></td></tr><?php endforeach; ?>
            </tbody></table>
        </div>
    </div>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-header"><h3>История предупреждений</h3></div>
    <div class="table-wrapper"><table class="data-table"><thead><tr><th>ID</th><th>Пользователь</th><th>Причина</th><th>Баллы</th><th>Выдал</th><th>Статус</th><th></th></tr></thead><tbody>
        <?php if (empty($warnings)): ?><tr><td colspan="7" style="text-align:center;color:#6b7280;">Предупреждений нет.</td></tr><?php endif; ?>
        <?php foreach ($warnings as $warning): ?><tr>
            <td><?= (int)$warning['id'] ?></td>
            <td><?= htmlspecialchars((string)($warning['user_username'] ?? $warning['user_name'] ?? '')) ?></td>
            <td><?= htmlspecialchars((string)$warning['title']) ?></td>
            <td><?= (int)$warning['points'] ?></td>
            <td><?= htmlspecialchars((string)($warning['issuer_username'] ?? $warning['issuer_name'] ?? '')) ?></td>
            <td><?= !empty($warning['revoked_at']) ? '<span class="badge badge-secondary">отозвано</span>' : '<span class="badge badge-warning">активно</span>' ?></td>
            <td><?php if (empty($warning['revoked_at'])): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="forum_warning_action" value="revoke"><input type="hidden" name="id" value="<?= (int)$warning['id'] ?>"><button class="btn btn-sm btn-secondary">Отозвать</button></form><?php endif; ?></td>
        </tr><?php endforeach; ?>
    </tbody></table></div>
</div>

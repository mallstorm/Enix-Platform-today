<?php
$sections = $sections ?? [];
$groups = $groups ?? [];
$permissions = $permissions ?? [];
$moderators = $moderators ?? [];
$users = $users ?? [];
$permLabels = [
    'can_view' => 'Видит раздел',
    'can_view_topics' => 'Видит темы',
    'can_create_topics' => 'Создает темы',
    'can_reply' => 'Отвечает',
    'can_upload' => 'Загружает',
    'can_download' => 'Скачивает',
    'can_moderate' => 'Модерирует',
];
?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Права форума сохранены.</div><?php endif; ?>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header"><h3>Матрица прав групп по разделам</h3></div>
    <div class="card-body">
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="matrix_action" value="save_matrix">
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Раздел</th>
                            <th>Группа</th>
                            <?php foreach ($permLabels as $label): ?><th><?= htmlspecialchars($label) ?></th><?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sections as $section): ?>
                            <?php foreach ($groups as $group): ?>
                            <?php
                            $sid = (int)($section['id'] ?? 0);
                            $gid = (int)($group['id'] ?? 0);
                            $grant = (array)($permissions[$sid][$gid] ?? []);
                            ?>
                            <tr>
                                <td><strong><?= htmlspecialchars((string)($section['name'] ?? '')) ?></strong></td>
                                <td><?= htmlspecialchars((string)($group['name'] ?? $group['title'] ?? ('#' . $gid))) ?></td>
                                <?php foreach ($permLabels as $key => $label): ?>
                                <td style="text-align:center;">
                                    <input type="checkbox" name="permissions[<?= $sid ?>][<?= $gid ?>][<?= $key ?>]" value="1" <?= !array_key_exists($key, $grant) || !empty($grant[$key]) ? 'checked' : '' ?>>
                                </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div style="margin-top:12px;"><button class="btn btn-primary" type="submit">Сохранить матрицу</button></div>
        </form>
    </div>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header"><h3>Назначить модератора</h3></div>
    <div class="card-body">
        <form method="post" style="display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; align-items:end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="matrix_action" value="add_moderator">
            <div class="form-group">
                <label>Раздел</label>
                <select class="form-control" name="section_id" required>
                    <?php foreach ($sections as $section): ?><option value="<?= (int)$section['id'] ?>"><?= htmlspecialchars((string)$section['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Пользователь</label>
                <select class="form-control" name="user_id" required>
                    <?php foreach ($users as $user): ?><option value="<?= (int)$user['id'] ?>"><?= htmlspecialchars((string)($user['username'] ?? $user['name'] ?? '')) ?></option><?php endforeach; ?>
                </select>
            </div>
            <label style="display:flex; gap:8px; align-items:center; min-height:38px;"><input type="checkbox" name="is_super" value="1"> Супермодератор</label>
            <button class="btn btn-primary" type="submit">Назначить</button>
        </form>
    </div>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header"><h3>Primary / Secondary / Display группы</h3></div>
    <div class="card-body">
        <form method="post" style="display:grid; grid-template-columns:1fr 1fr 180px 180px auto; gap:12px; align-items:end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="matrix_action" value="save_membership">
            <div class="form-group"><label>Пользователь</label><select class="form-control" name="user_id" required><?php foreach ($users as $user): ?><option value="<?= (int)$user['id'] ?>"><?= htmlspecialchars((string)($user['username'] ?? $user['name'] ?? '')) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Группа</label><select class="form-control" name="group_id" required><?php foreach ($groups as $group): ?><option value="<?= (int)$group['id'] ?>"><?= htmlspecialchars((string)($group['name'] ?? $group['title'] ?? ('#' . (int)$group['id']))) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Тип</label><select class="form-control" name="membership_type"><option value="secondary">Secondary</option><option value="display">Display</option><option value="primary">Primary</option></select></div>
            <div class="form-group"><label>Истекает</label><input class="form-control" name="expires_at" placeholder="YYYY-MM-DD HH:MM:SS"></div>
            <button class="btn btn-primary" type="submit">Сохранить</button>
        </form>
    </div>
    <div class="table-wrapper">
        <table class="data-table">
            <thead><tr><th>ID</th><th>Пользователь</th><th>Группа</th><th>Тип</th><th>Истекает</th><th></th></tr></thead>
            <tbody>
                <?php foreach ((array)($memberships ?? []) as $row): ?>
                <tr>
                    <td><?= (int)$row['id'] ?></td>
                    <td><?= htmlspecialchars((string)($row['username'] ?? $row['name'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($row['group_name'] ?? ('#' . (int)($row['group_id'] ?? 0)))) ?></td>
                    <td><?= htmlspecialchars((string)($row['membership_type'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($row['expires_at'] ?? '')) ?></td>
                    <td><form method="post" onsubmit="return confirm('Удалить связь группы?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="matrix_action" value="delete_membership"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-secondary">Удалить</button></form></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Назначенные модераторы</h3></div>
    <div class="table-wrapper">
        <table class="data-table">
            <thead><tr><th>ID</th><th>Раздел</th><th>Пользователь</th><th>Тип</th><th></th></tr></thead>
            <tbody>
                <?php if (empty($moderators)): ?><tr><td colspan="5" style="text-align:center;color:#6b7280;">Модераторы не назначены.</td></tr><?php endif; ?>
                <?php foreach ($moderators as $row): ?>
                <tr>
                    <td><?= (int)$row['id'] ?></td>
                    <td><?= htmlspecialchars((string)($row['section_name'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($row['user_name'] ?? '')) ?></td>
                    <td><?= !empty($row['is_super']) ? 'Супер' : 'Локальный' ?></td>
                    <td>
                        <form method="post" action="?page=forum_permissions&action=delete_moderator&id=<?= (int)$row['id'] ?>" onsubmit="return confirm('Снять модератора?')">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <button class="btn btn-sm btn-secondary" type="submit">Снять</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$titles = $titles ?? [];
$promotions = $promotions ?? [];
$groups = $groups ?? [];
$users = $users ?? [];
?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Ранги и пользовательские настройки форума сохранены.</div><?php endif; ?>

<div class="stats-grid" style="grid-template-columns:1fr 1fr; align-items:start;">
    <div class="card">
        <div class="card-header"><h3>Ранги по количеству сообщений</h3></div>
        <div class="card-body">
            <form method="post" style="display:grid; grid-template-columns:1fr 100px 110px 90px; gap:8px; align-items:end; margin-bottom:12px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="forum_rank_action" value="save_title">
                <div class="form-group"><label>Название</label><input class="form-control" name="title" required></div>
                <div class="form-group"><label>Постов от</label><input class="form-control" type="number" min="0" name="min_posts" value="0"></div>
                <div class="form-group"><label>Цвет</label><input class="form-control" name="badge_color" placeholder="#173e57"></div>
                <label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" name="is_active" value="1" checked> Активен</label>
                <button class="btn btn-primary" type="submit" style="grid-column:1/-1;">Добавить ранг</button>
            </form>
            <table class="data-table"><thead><tr><th>Ранг</th><th>Постов</th><th>Цвет</th><th></th></tr></thead><tbody>
                <?php foreach ($titles as $title): ?><tr><td><?= htmlspecialchars((string)$title['title']) ?><?= empty($title['is_active']) ? ' <span class="badge badge-secondary">выкл</span>' : '' ?></td><td><?= (int)$title['min_posts'] ?></td><td><?= htmlspecialchars((string)($title['badge_color'] ?? '')) ?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="forum_rank_action" value="delete_title"><input type="hidden" name="id" value="<?= (int)$title['id'] ?>"><button class="btn btn-sm btn-secondary">Удалить</button></form></td></tr><?php endforeach; ?>
            </tbody></table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Promotions групп</h3></div>
        <div class="card-body">
            <form method="post" style="display:grid; grid-template-columns:1fr 1fr 90px 90px; gap:8px; align-items:end; margin-bottom:12px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="forum_rank_action" value="save_promotion">
                <div class="form-group"><label>Название</label><input class="form-control" name="title" required></div>
                <div class="form-group"><label>Целевая группа</label><select class="form-control" name="target_group_id"><?php foreach ($groups as $group): ?><option value="<?= (int)$group['id'] ?>"><?= htmlspecialchars((string)($group['name'] ?? $group['title'] ?? '')) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label>Постов</label><input class="form-control" type="number" min="0" name="min_posts" value="0"></div>
                <div class="form-group"><label>Тем</label><input class="form-control" type="number" min="0" name="min_topics" value="0"></div>
                <div class="form-group"><label>Дней</label><input class="form-control" type="number" min="0" name="min_days_registered" value="0"></div>
                <div class="form-group"><label>Макс. баллов</label><input class="form-control" type="number" min="0" name="max_warning_points" value="0"></div>
                <label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" name="is_active" value="1" checked> Активна</label>
                <button class="btn btn-primary" type="submit">Добавить</button>
            </form>
            <table class="data-table"><thead><tr><th>Название</th><th>Условия</th><th></th></tr></thead><tbody>
                <?php foreach ($promotions as $promo): ?><tr><td><?= htmlspecialchars((string)$promo['title']) ?><?= empty($promo['is_active']) ? ' <span class="badge badge-secondary">выкл</span>' : '' ?></td><td><?= (int)$promo['min_posts'] ?> постов, <?= (int)$promo['min_topics'] ?> тем</td><td><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="forum_rank_action" value="delete_promotion"><input type="hidden" name="id" value="<?= (int)$promo['id'] ?>"><button class="btn btn-sm btn-secondary">Удалить</button></form></td></tr><?php endforeach; ?>
            </tbody></table>
        </div>
    </div>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-header"><h3>Подписи пользователей</h3></div>
    <div class="table-wrapper"><table class="data-table"><thead><tr><th>Пользователь</th><th>Подпись</th><th></th></tr></thead><tbody>
        <?php foreach ($users as $user): ?><tr>
            <form method="post">
                <td><?= htmlspecialchars((string)($user['username'] ?? $user['name'] ?? '')) ?></td>
                <td>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="forum_rank_action" value="save_signature">
                    <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                    <textarea class="form-control" name="forum_signature" rows="2"><?= htmlspecialchars((string)($user['forum_signature'] ?? '')) ?></textarea>
                </td>
                <td><button class="btn btn-sm btn-secondary" type="submit">Сохранить</button></td>
            </form>
        </tr><?php endforeach; ?>
    </tbody></table></div>
</div>

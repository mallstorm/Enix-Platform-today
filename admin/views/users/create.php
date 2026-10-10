<?php
/**
 * Enix Platform - форма пользователя
 */

$user = $user ?? [];
$groups = $groups ?? [];
$errors = $errors ?? [];
$isEdit = !empty($user['id']);
$avatarUrl = (string)($user['avatar_url'] ?? '');
$avatarInitial = (string)($user['avatar_initial'] ?? '?');
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Редактирование пользователя' : 'Новый пользователь' ?></h1>
    <a href="?page=users" class="btn btn-secondary">К списку</a>
</div>

<?php if (isset($_GET['toggled'])): ?>
<div class="alert alert-success">Статус пользователя изменен</div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert alert-error">
    <?php foreach ($errors as $error): ?>
    <div><?= htmlspecialchars((string)$error) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

    <div class="form-grid" style="display:grid; grid-template-columns:1.3fr 1fr; gap:16px;">
        <section class="card">
            <div class="card-header"><h3>Учетные данные</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label for="username">Логин *</label>
                    <input id="username" type="text" name="username" class="form-control" required pattern="[a-zA-Z0-9_]{3,30}"
                           value="<?= htmlspecialchars((string)($user['username'] ?? '')) ?>">
                </div>

                <div class="form-group">
                    <label for="email">Email *</label>
                    <input id="email" type="email" name="email" class="form-control" required
                           value="<?= htmlspecialchars((string)($user['email'] ?? '')) ?>">
                </div>

                <div class="form-group">
                    <label for="name">Имя</label>
                    <input id="name" type="text" name="name" class="form-control"
                           value="<?= htmlspecialchars((string)($user['name'] ?? $user['full_name'] ?? '')) ?>">
                </div>

                <div class="form-group" style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div>
                        <label for="password"><?= $isEdit ? 'Новый пароль' : 'Пароль *' ?></label>
                        <input id="password" type="password" name="password" class="form-control" <?= $isEdit ? '' : 'required' ?>>
                    </div>
                    <div>
                        <label for="password_confirm">Подтверждение</label>
                        <input id="password_confirm" type="password" name="password_confirm" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label for="group_id">Группа доступа</label>
                    <select id="group_id" name="group_id" class="form-control">
                        <?php foreach ($groups as $group): ?>
                        <option value="<?= (int)$group['id'] ?>" <?= ((int)($user['group_id'] ?? 4) === (int)$group['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)$group['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php $isBanned = !empty($user['is_banned']) || (($user['status'] ?? '') === 'banned'); ?>
                <div class="form-group">
                    <label class="custom-checkbox">
                        <input type="checkbox" name="is_banned" value="1" <?= $isBanned ? 'checked' : '' ?>>
                        <span>Заблокировать пользователя</span>
                    </label>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Профиль</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label for="avatar">Аватар</label>
                    <?php if ($avatarUrl !== ''): ?>
                    <div style="margin-bottom:10px;">
                        <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="" style="width:80px; height:80px; border-radius:50%; object-fit:cover;">
                    </div>
                    <?php else: ?>
                    <div style="width:80px; height:80px; margin-bottom:10px; border-radius:50%; display:flex; align-items:center; justify-content:center; background:#e2e8f0; color:#334155; font-weight:800; font-size:28px; border:1px solid #cbd5e1;"><?= htmlspecialchars($avatarInitial) ?></div>
                    <?php endif; ?>
                    <input id="avatar" type="file" name="avatar" class="form-control" accept="image/*">
                    <small style="display:block; margin-top:6px; color:#6b7280;">Аватары сохраняются отдельно: <code>uploads/avatars</code>.</small>
                </div>

                <div class="form-group">
                    <label for="bio">О себе</label>
                    <textarea id="bio" name="bio" rows="5" class="form-control"><?= htmlspecialchars((string)($user['bio'] ?? '')) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="website">Сайт</label>
                    <input id="website" type="url" name="website" class="form-control"
                           value="<?= htmlspecialchars((string)($user['website'] ?? '')) ?>">
                </div>

                <?php if ($isEdit): ?>
                <div style="margin-top:12px; padding:12px; border:1px solid #e5e7eb; border-radius:8px; background:#fafafa;">
                    <div><strong>Регистрация:</strong> <?= !empty($user['created_at']) ? date('d.m.Y H:i', strtotime((string)$user['created_at'])) : '—' ?></div>
                    <div><strong>Последний вход:</strong> <?= !empty($user['last_visit']) ? date('d.m.Y H:i', strtotime((string)$user['last_visit'])) : '—' ?></div>
                    <div><strong>IP регистрации:</strong> <?= htmlspecialchars((string)($user['registration_ip'] ?? '—')) ?></div>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="form-actions" style="margin-top:14px; display:flex; gap:8px;">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить изменения' : 'Создать пользователя' ?></button>
        <a href="?page=users" class="btn btn-secondary">Отмена</a>
    </div>
</form>

<?php
/**
 * Enix Platform - Profile View
 */

$profile = $profile ?? [];
$error = $error ?? '';
$success = $success ?? '';
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success"><?= htmlspecialchars((string)$success) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3>Профиль администратора</h3>
    </div>
    <div class="card-body">
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

            <div class="form-row">
                <div class="form-group">
                    <label>Имя</label>
                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars((string)($profile['name'] ?? $profile['full_name'] ?? '')) ?>">
                </div>
                <div class="form-group">
                    <label>Логин</label>
                    <input type="text" name="username" class="form-control" value="<?= htmlspecialchars((string)($profile['username'] ?? '')) ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars((string)($profile['email'] ?? '')) ?>">
                </div>
            </div>

            <h4 style="margin: 10px 0;">Смена пароля</h4>
            <div class="form-row">
                <div class="form-group">
                    <label>Новый пароль</label>
                    <input type="password" name="new_password" class="form-control">
                </div>
                <div class="form-group">
                    <label>Повторите пароль</label>
                    <input type="password" name="new_password_confirm" class="form-control">
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Сохранить профиль</button>
        </form>
    </div>
</div>


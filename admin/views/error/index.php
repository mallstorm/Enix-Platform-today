<?php
$errorMessage = (string)($error_message ?? 'Неизвестная ошибка');
$errorFile = (string)($error_file ?? '');
$errorLine = (int)($error_line ?? 0);
$errorId = (string)($error_id ?? '');
?>

<div class="card">
    <div class="card-header">
        <h3>Ошибка выполнения в админке</h3>
    </div>
    <div class="card-body">
        <div class="alert alert-error">
            <strong>Ошибка:</strong> <?= htmlspecialchars($errorMessage) ?><br>
            <?php if ($errorFile !== ''): ?>
            <strong>Файл:</strong> <?= htmlspecialchars($errorFile) ?><?= $errorLine > 0 ? ':' . $errorLine : '' ?><br>
            <?php endif; ?>
            <?php if ($errorId !== ''): ?>
            <strong>ID ошибки:</strong> <code><?= htmlspecialchars($errorId) ?></code>
            <?php endif; ?>
        </div>

        <p>Подробный stack trace сохранён в <code>data/logs/admin_runtime_errors.log</code>.</p>
        <div class="table-actions">
            <a href="?page=dashboard" class="btn btn-primary">На dashboard</a>
            <a href="index.php" class="btn btn-secondary">Обновить страницу</a>
            <a href="?page=logs" class="btn btn-secondary">Журналы и аудит</a>
        </div>
    </div>
</div>

<?php
$missingPage = $missingPage ?? (string)($_GET['page'] ?? 'unknown');
$missingAction = $missingAction ?? (string)($_GET['action'] ?? 'index');
$missingTemplate = $missingTemplate ?? '';
?>

<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <div class="icon">⚠️</div>
            <h3>Раздел панели не реализован полностью</h3>
            <p>Для этого маршрута нет рабочего admin-view. Такой экран не считается завершённым модулем и требует отдельной реализации.</p>
            <div style="margin-top:18px;padding:14px 16px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;text-align:left;max-width:760px;margin-left:auto;margin-right:auto;">
                <div><strong>page:</strong> <?= htmlspecialchars($missingPage) ?></div>
                <div><strong>action:</strong> <?= htmlspecialchars($missingAction) ?></div>
                <?php if ($missingTemplate !== ''): ?>
                <div><strong>Ожидаемый шаблон:</strong> <?= htmlspecialchars($missingTemplate) ?></div>
                <?php endif; ?>
            </div>
            <a href="index.php" class="btn btn-primary" style="margin-top:20px;">← Вернуться на главную панели</a>
        </div>
    </div>
</div>

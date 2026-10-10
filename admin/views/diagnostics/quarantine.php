<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$quarantine = is_array($diagnosticsQuarantine ?? null) ? $diagnosticsQuarantine : [];
diag_header($report, 'quarantine', (string)($diagnosticsMessage ?? ''), (string)($diagnosticsError ?? ''));
?>
<div class="diag-panel"><h3>Карантин</h3><p class="diag-muted">Файлы из карантина можно восстановить. В карантин разрешены только безопасные кандидаты: CSS/JS/tmp/bak/log/map/orig вне protected/runtime-путей.</p></div>
<?php if (empty($quarantine)): ?>
<div class="diag-empty">Карантин пуст.</div>
<?php else: ?>
<div class="diag-list">
<?php foreach ($quarantine as $batch): ?>
    <div class="diag-panel">
        <h3>Пакет <?= diag_h($batch['id'] ?? '') ?></h3>
        <p class="diag-muted">Создан: <?= diag_h($batch['created_at'] ?? '') ?> · причина: <?= diag_h($batch['reason'] ?? '') ?></p>
        <?php $items = (array)($batch['items'] ?? []); if (empty($items)): ?>
            <div class="diag-empty small">Файлов в пакете нет.</div>
        <?php else: ?>
        <div class="diag-table-wrap"><table class="diag-table"><thead><tr><th>Файл</th><th>Статус</th><th>Действие</th></tr></thead><tbody>
        <?php foreach ($items as $item): ?>
            <tr><td class="diag-path"><?= diag_h($item['original'] ?? '') ?></td><td><?= !empty($item['restored_at']) ? 'Восстановлен ' . diag_h($item['restored_at']) : 'В карантине' ?></td><td><?php if (empty($item['restored_at'])): ?><form method="post" action="?page=diagnostics&action=restore_quarantine"><input type="hidden" name="csrf_token" value="<?= diag_h($csrf_token ?? '') ?>"><input type="hidden" name="batch_id" value="<?= diag_h($batch['id'] ?? '') ?>"><input type="hidden" name="item_id" value="<?= diag_h($item['id'] ?? '') ?>"><button class="btn" type="submit">Восстановить</button></form><?php else: ?>—<?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php diag_footer(); ?>

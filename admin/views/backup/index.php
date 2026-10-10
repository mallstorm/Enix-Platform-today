<?php
/**
 * Enix Platform - Backup View
 */

$error = $error ?? '';
$success = $success ?? '';
$report = $report ?? [];
$tables = $tables ?? [];
$dbType = $dbType ?? 'mysql';
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>

<?php if (!empty($report)): ?>
<div class="alert alert-info">
    <?php foreach ($report as $k => $v): ?>
    <strong><?= htmlspecialchars((string)$k) ?>:</strong> <?= htmlspecialchars((string)$v) ?>&nbsp;
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px;">
    <div class="card" style="border: 1px solid #e2e4ea;">
        <div class="card-header">
            <h3>Экспорт / Импорт базы текущего движка</h3>
        </div>
        <div class="card-body">
            <p style="margin-bottom: 14px; color: #6b7280;">
                Создайте backup текущей базы и скачайте его, либо импортируйте локальный backup обратно.
                Перед импортом выполняется проверка целостности файла.
            </p>

            <form method="post" style="margin-bottom: 14px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                <input type="hidden" name="backup_action" value="export_local">
                <button type="submit" class="btn btn-primary">Сгенерировать и скачать backup</button>
            </form>

            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                <input type="hidden" name="backup_action" value="import_local">

                <div class="form-group">
                    <label>Файл backup (.sql / .json)</label>
                    <input type="file" name="backup_file" class="form-control" accept=".sql,.json" required>
                </div>
                <button type="submit" class="btn btn-secondary">Импортировать backup</button>
            </form>
        </div>
    </div>

    <div class="card" style="border: 1px solid #e2e4ea;">
        <div class="card-header">
            <h3>Импорт данных из других систем</h3>
        </div>
        <div class="card-body">
            <p style="margin-bottom: 14px; color: #6b7280;">
                Импорт WordPress, DLE, SQL, CSV и RSS больше не смешивается с резервными копиями Enix Platform.
                Для переноса данных используйте единый центр импорта.
            </p>
            <a href="?page=import" class="btn btn-primary">Открыть импорт данных</a>
        </div>
    </div>

    <div class="card" style="border: 1px solid #dbeafe; background: #f8fbff;">
        <div class="card-header">
            <h3>Центр обновлений Enix Platform</h3>
        </div>
        <div class="card-body">
            <p style="margin-bottom: 14px; color: #475467;">
                Загрузите ZIP/TAR.GZ релиз Enix Platform, посмотрите список новых и изменённых файлов, затем примените обновление с автоматическим snapshot перед заменой.
            </p>
            <a href="?page=updates" class="btn btn-primary">Открыть центр обновлений</a>
        </div>
    </div>
</div>

<div class="card" style="margin-top: 20px; border: 1px solid #e2e4ea;">
    <div class="card-header">
        <h3>Оптимизация / ремонт таблиц</h3>
    </div>
    <div class="card-body">
        <?php if ($dbType !== 'mysql'): ?>
        <div class="alert alert-info">
            Блок оптимизации таблиц доступен только при работе через MySQL.
        </div>
        <?php elseif (empty($tables)): ?>
        <div class="empty-state" style="padding: 20px;">
            <p>Таблицы базы данных не найдены.</p>
        </div>
        <?php else: ?>
        <p style="margin-bottom: 12px; color: #6b7280;">
            Выберите таблицы, выполните оптимизацию или ремонт, затем при необходимости скачайте любую таблицу в SQL или TXT.
        </p>

        <form method="post" id="tables-maintenance-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">

            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width:42px; text-align:center;">
                                <input type="checkbox" id="check-all-tables">
                            </th>
                            <th>Таблица</th>
                            <th style="width:120px;">Строк</th>
                            <th style="width:150px;">Объем данных</th>
                            <th style="width:210px;">Скачать</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tables as $table): ?>
                        <tr>
                            <td style="text-align:center;">
                                <input type="checkbox" name="tables[]" value="<?= htmlspecialchars((string)($table['name'] ?? '')) ?>" class="table-check">
                            </td>
                            <td><code><?= htmlspecialchars((string)($table['name'] ?? '')) ?></code></td>
                            <td><?= (int)($table['rows'] ?? 0) ?></td>
                            <td><?= htmlspecialchars((string)($table['size_human'] ?? '0 B')) ?></td>
                            <td>
                                <button type="button" class="btn btn-sm btn-secondary"
                                        onclick='submitTableDownload(<?= json_encode((string)($table['name'] ?? '')) ?>, "sql")'>
                                    ↓ SQL
                                </button>
                                <button type="button" class="btn btn-sm btn-secondary"
                                        onclick='submitTableDownload(<?= json_encode((string)($table['name'] ?? '')) ?>, "txt")'>
                                    ↓ TXT
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="display:flex; gap:10px; margin-top: 14px; flex-wrap: wrap; align-items:center;">
                <button type="submit" name="backup_action" value="optimize_tables" class="btn btn-primary"
                        onclick="return confirm('Оптимизировать выбранные таблицы?');">
                    Оптимизировать выбранные
                </button>
                <button type="submit" name="backup_action" value="repair_tables" class="btn btn-secondary"
                        onclick="return confirm('Запустить ремонт выбранных таблиц?');">
                    Ремонт выбранных
                </button>
                <button type="submit" name="backup_action" value="clear_tables" class="btn btn-danger" style="margin-left:auto; margin-right:18px;"
                        onclick="return confirm('Очистить выбранные таблицы? Данные будут удалены без возможности восстановления.');">
                    Очистка выбранных
                </button>
            </div>
        </form>

        <form method="post" id="table-download-form" style="display:none;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
            <input type="hidden" name="backup_action" value="download_table">
            <input type="hidden" name="table" id="download-table-name" value="">
            <input type="hidden" name="download_format" id="download-table-format" value="sql">
        </form>
        <?php endif; ?>
    </div>
</div>

<style>
@media (max-width: 992px) {
    .page-content > div[style*="grid-template-columns"] {
        grid-template-columns: 1fr !important;
    }
}
</style>

<script>
(function () {
    const all = document.getElementById('check-all-tables');
    const checks = () => Array.from(document.querySelectorAll('.table-check'));

    all?.addEventListener('change', function () {
        checks().forEach((el) => { el.checked = !!this.checked; });
    });

    window.submitTableDownload = function (tableName, format) {
        const form = document.getElementById('table-download-form');
        if (!form || !tableName) return;
        document.getElementById('download-table-name').value = String(tableName);
        document.getElementById('download-table-format').value = String(format || 'sql');
        form.submit();
    };
})();
</script>

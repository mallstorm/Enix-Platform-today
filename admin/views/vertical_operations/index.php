<?php
/** @var array<string,array<string,mixed>> $vertical_operations */
$vertical_operations = is_array($vertical_operations ?? null) ? $vertical_operations : [];
$exports = is_array($vertical_operations_exports ?? null) ? $vertical_operations_exports : [];
$result = is_array($vertical_operation_result ?? null) ? $vertical_operation_result : [];
?>

<?php if (!empty($message)): ?>
<div class="alert alert-success"><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if (!empty($result['url'])): ?>
<div class="admin-card" style="margin-bottom:18px;border-left:4px solid #2563eb">
    <h3>Файл готов</h3>
    <p style="color:#64748b;margin:6px 0 14px">Файл создан в каталоге <code>data/exports/verticals/</code>.</p>
    <a class="btn btn-primary" href="<?= htmlspecialchars((string)$result['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Скачать CSV</a>
    <span style="margin-left:10px;color:#64748b;font-size:13px"><?= htmlspecialchars((string)($result['filename'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
</div>
<?php endif; ?>

<div class="admin-card" style="margin-bottom:18px">
    <h2 style="margin-top:0">Операции сложных вертикалей</h2>
    <p style="max-width:980px;color:#475569;line-height:1.6">
        Это рабочий центр для реальных данных профильных шаблонов. Здесь можно скачать CSV-шаблон,
        импортировать реальные записи и выгрузить данные для бэкапа/переноса. Теперь подключены pack 1, pack 2 и pack 3: от алго-портфеля до бывших showcase-направлений Photo/Video/Realty/AI/Festival. Демо-данные в этом релизе не создаются.
    </p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-top:14px">
        <div style="padding:14px;border:1px solid #e5e7eb;border-radius:14px;background:#f8fafc"><strong><?= count($vertical_operations) ?></strong><br><span style="color:#64748b">вертикалей в операционном центре</span></div>
        <div style="padding:14px;border:1px solid #e5e7eb;border-radius:14px;background:#f8fafc"><strong>CSV</strong><br><span style="color:#64748b">импорт и экспорт</span></div>
        <div style="padding:14px;border:1px solid #e5e7eb;border-radius:14px;background:#f8fafc"><strong>0</strong><br><span style="color:#64748b">демо-записей</span></div>
    </div>
</div>

<style>
.vertical-op-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;align-items:start}.vertical-op-card{border:1px solid #e5e7eb;border-radius:18px;background:#fff;box-shadow:0 10px 30px rgba(15,23,42,.04);overflow:hidden}.vertical-op-head{padding:18px 18px 14px;background:linear-gradient(135deg,#f8fafc,#eef2ff);border-bottom:1px solid #e5e7eb}.vertical-op-head h3{margin:0 0 8px}.vertical-op-purpose{margin:0;color:#64748b;font-size:14px;line-height:1.5}.vertical-op-meta{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}.vertical-op-badge{font-size:12px;padding:5px 8px;border-radius:999px;background:#e0f2fe;color:#075985}.vertical-op-body{padding:16px 18px}.vertical-op-entity{border:1px solid #eef2f7;border-radius:14px;padding:12px;margin-bottom:12px;background:#fff}.vertical-op-row{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px}.vertical-op-title{font-weight:700}.vertical-op-count{font-size:12px;color:#64748b;white-space:nowrap}.vertical-op-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px}.vertical-op-actions form{margin:0}.vertical-op-actions .btn{width:100%;justify-content:center;text-align:center}.vertical-import{grid-column:1/-1;display:grid;grid-template-columns:1fr auto;gap:8px;align-items:center}.vertical-import input[type=file]{min-width:0;width:100%;border:1px solid #dbe3ef;border-radius:10px;padding:8px;background:#f8fafc}.vertical-disabled{opacity:.55}.vertical-export-list{display:grid;gap:8px}.vertical-export-item{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:10px 12px;border:1px solid #eef2f7;border-radius:12px;background:#f8fafc}.vertical-export-item small{color:#64748b}@media(max-width:720px){.vertical-op-grid{grid-template-columns:1fr}.vertical-op-actions{grid-template-columns:1fr}.vertical-import{grid-template-columns:1fr}.vertical-export-item{align-items:flex-start;flex-direction:column}}
</style>

<div class="vertical-op-grid">
<?php foreach ($vertical_operations as $vKey => $vertical): ?>
    <?php $entities = (array)($vertical['entities'] ?? []); ?>
    <section class="vertical-op-card">
        <div class="vertical-op-head">
            <h3><?= htmlspecialchars((string)($vertical['title'] ?? $vKey), ENT_QUOTES, 'UTF-8') ?></h3>
            <p class="vertical-op-purpose"><?= htmlspecialchars((string)($vertical['purpose'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
            <div class="vertical-op-meta">
                <span class="vertical-op-badge">Таблицы: <?= (int)($vertical['ready_entities'] ?? 0) ?>/<?= (int)($vertical['total_entities'] ?? 0) ?></span>
                <span class="vertical-op-badge">Записей: <?= (int)($vertical['total_count'] ?? 0) ?></span>
                <?php if (!empty($vertical['page'])): ?><a class="vertical-op-badge" href="?page=<?= urlencode((string)$vertical['page']) ?>">Админка</a><?php endif; ?>
                <?php if (!empty($vertical['public_url'])): ?><a class="vertical-op-badge" href="<?= htmlspecialchars((string)$vertical['public_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Сайт</a><?php endif; ?>
            </div>
        </div>
        <div class="vertical-op-body">
        <?php foreach ($entities as $eKey => $entity): ?>
            <?php $tableReady = !empty($entity['table_ready']); $canImport = !empty($entity['can_import']); $canExport = !empty($entity['can_export']); ?>
            <div class="vertical-op-entity <?= $tableReady ? '' : 'vertical-disabled' ?>">
                <div class="vertical-op-row">
                    <span class="vertical-op-title"><?= htmlspecialchars((string)($entity['title'] ?? $eKey), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="vertical-op-count"><?= $tableReady ? ((int)($entity['count'] ?? 0) . ' записей') : 'таблица не найдена' ?></span>
                </div>
                <div class="vertical-op-actions">
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="vertical_operation_action" value="csv_template">
                        <input type="hidden" name="vertical" value="<?= htmlspecialchars((string)$vKey, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="entity" value="<?= htmlspecialchars((string)$eKey, ENT_QUOTES, 'UTF-8') ?>">
                        <button class="btn btn-secondary" type="submit" <?= $canImport ? '' : 'disabled' ?>>CSV-шаблон</button>
                    </form>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="vertical_operation_action" value="export_csv">
                        <input type="hidden" name="vertical" value="<?= htmlspecialchars((string)$vKey, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="entity" value="<?= htmlspecialchars((string)$eKey, ENT_QUOTES, 'UTF-8') ?>">
                        <button class="btn btn-primary" type="submit" <?= $canExport && $tableReady ? '' : 'disabled' ?>>Экспорт</button>
                    </form>
                    <form class="vertical-import" method="post" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="vertical_operation_action" value="import_csv">
                        <input type="hidden" name="vertical" value="<?= htmlspecialchars((string)$vKey, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="entity" value="<?= htmlspecialchars((string)$eKey, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="file" name="csv_file" accept=".csv,text/csv" <?= $canImport && $tableReady ? '' : 'disabled' ?>>
                        <button class="btn btn-primary" type="submit" <?= $canImport && $tableReady ? '' : 'disabled' ?>>Импорт</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
</div>

<?php if ($exports): ?>
<div class="admin-card" style="margin-top:18px">
    <h3 style="margin-top:0">Последние CSV-файлы</h3>
    <div class="vertical-export-list">
    <?php foreach ($exports as $file): ?>
        <div class="vertical-export-item">
            <div>
                <strong><?= htmlspecialchars((string)($file['filename'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong><br>
                <small><?= htmlspecialchars((string)($file['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · <?= number_format(((int)($file['size'] ?? 0)) / 1024, 1, ',', ' ') ?> КБ</small>
            </div>
            <a class="btn btn-secondary" href="<?= htmlspecialchars((string)($file['url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Скачать</a>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php
$archives = $archives ?? [];
$history = $history ?? [];
$restoreResult = $restoreResult ?? [];
$selectedToken = (string)($selectedToken ?? '');
$message = $message ?? '';
$error = $error ?? '';
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fmtBool = static fn($v): string => !empty($v) ? 'Да' : 'Нет';
?>

<?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert alert-success"><?= $h($message) ?></div><?php endif; ?>

<div class="card restore-hero">
    <div class="card-header"><h3>Restore Center</h3></div>
    <div class="card-body">
        <p>Центр восстановления использует единый safety-протокол: <strong>Inspect → Dry-run → Verified full checkpoint → Restore → Health-check → Commit/Rollback</strong>. Перед применением Enix Platform проверяет ZIP, manifest, дамп базы, запрещённые пути и автоматически создаёт полный проверенный checkpoint текущего состояния.</p>
        <div class="restore-chain"><span>1. Выбрать backup</span><span>2. Проверить</span><span>3. Dry-run</span><span>4. Verified checkpoint</span><span>5. Восстановить</span><span>6. Health / rollback</span></div>
    </div>
</div>

<?php if (!empty($restoreResult)): ?>
<section class="card restore-summary">
    <div class="card-header"><h3>Сводка проверки / восстановления</h3></div>
    <div class="card-body">
        <div class="restore-status <?= !empty($restoreResult['ok']) ? 'ok' : 'bad' ?>">
            <?= !empty($restoreResult['ok']) ? 'Архив готов / операция успешна' : 'Есть проблема' ?>
        </div>
        <p><?= $h($restoreResult['message'] ?? '') ?></p>
        <?php $archive = (array)($restoreResult['archive'] ?? []); if ($archive): ?>
        <div class="restore-facts">
            <div><b>Архив</b><span><?= $h($archive['name'] ?? '') ?></span></div>
            <div><b>Путь</b><span><?= $h($archive['path'] ?? '') ?></span></div>
            <div><b>Размер</b><span><?= $h($archive['size_human'] ?? '') ?></span></div>
            <div><b>SHA256</b><span class="mono"><?= $h($archive['sha256'] ?? '') ?></span></div>
            <div><b>Файлов внутри</b><span><?= (int)($restoreResult['files_count'] ?? 0) ?></span></div>
            <div><b>Manifest</b><span><?= $fmtBool($restoreResult['manifest_found'] ?? false) ?></span></div>
            <div><b>Дамп MySQL</b><span><?= $fmtBool(((array)($restoreResult['database'] ?? []))['mysql_dump'] ?? false) ?></span></div>
            <div><b>Файловая БД</b><span><?= $fmtBool(((array)($restoreResult['database'] ?? []))['filedb_dump'] ?? false) ?></span></div>
            <div><b>SQLite</b><span><?= $fmtBool(((array)($restoreResult['database'] ?? []))['sqlite_artifacts'] ?? false) ?></span></div>
            <div><b>Config/секреты</b><span><?= $fmtBool($restoreResult['contains_config'] ?? false) ?></span></div>
        </div>
        <?php endif; ?>
        <?php if (!empty($restoreResult['plan'])): $plan=(array)$restoreResult['plan']; ?>
        <div class="alert alert-info"><strong>Dry-run:</strong> будет восстановлено файлов: <?= (int)($plan['restore_files'] ?? 0) ?>; база: <?= $fmtBool($plan['restore_database'] ?? false) ?>; перед apply общий safety-слой создаст verified full checkpoint.</div>
        <?php endif; ?>
        <?php $checkpoint=(array)($restoreResult['checkpoint'] ?? []); if ($checkpoint): ?>
        <div class="alert alert-info"><strong>Safety checkpoint:</strong> <?= $h(basename((string)($checkpoint['archive_path'] ?? ''))) ?> · verified: <?= $fmtBool($checkpoint['verified'] ?? false) ?></div>
        <?php endif; ?>
        <?php if (!empty($restoreResult['current_snapshot'])): ?><div class="alert alert-info">Legacy snapshot архива: <?= $h($restoreResult['current_snapshot']) ?></div><?php endif; ?>
        <?php if (!empty($restoreResult['work_dir'])): ?><div class="alert alert-info">Рабочая папка восстановления: <?= $h($restoreResult['work_dir']) ?></div><?php endif; ?>
        <?php foreach (['warnings'=>'Предупреждения','unsafe_entries'=>'Небезопасные пути','prohibited_entries'=>'Запрещённые пути','root_archive_entries'=>'Архивы из корня'] as $key=>$title): ?>
            <?php if (!empty($restoreResult[$key]) && is_array($restoreResult[$key])): ?>
            <details class="restore-details" open><summary><?= $h($title) ?></summary><ul><?php foreach ($restoreResult[$key] as $item): ?><li><?= $h($item) ?></li><?php endforeach; ?></ul></details>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Проверенные локальные backup-архивы</h3></div>
    <div class="table-wrapper">
        <table class="data-table restore-table">
            <thead><tr><th>Архив</th><th>Дата</th><th>Размер</th><th>Причина</th><th>Проверка</th><th>Действия</th></tr></thead>
            <tbody>
            <?php if (!$archives): ?><tr><td colspan="6" style="text-align:center;color:#64748b;">Локальные архивы не найдены в data/backups/cloud_sync/.</td></tr><?php endif; ?>
            <?php foreach ($archives as $archive): $token=(string)($archive['token'] ?? ''); ?>
                <tr class="<?= $selectedToken === $token ? 'is-selected' : '' ?>">
                    <td><strong><?= $h($archive['name'] ?? '') ?></strong><div class="restore-path"><?= $h($archive['path'] ?? '') ?></div><div class="mono restore-sha"><?= $h($archive['sha256'] ?? '') ?></div></td>
                    <td><?= $h($archive['mtime'] ?? '') ?></td>
                    <td><?= $h($archive['size_human'] ?? '') ?></td>
                    <td><?= $h($archive['reason'] ?: 'manual') ?></td>
                    <td><span class="badge <?= !empty($archive['verified_hint']) ? 'badge-success' : 'badge-secondary' ?>"><?= !empty($archive['verified_hint']) ? 'OK' : 'Проверить' ?></span></td>
                    <td>
                        <div class="restore-actions">
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>"><input type="hidden" name="token" value="<?= $h($token) ?>"><button class="btn btn-sm btn-secondary" name="restore_action" value="inspect">Проверить</button></form>
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>"><input type="hidden" name="token" value="<?= $h($token) ?>"><button class="btn btn-sm btn-secondary" name="restore_action" value="dry_run">Dry-run</button></form>
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>"><input type="hidden" name="token" value="<?= $h($token) ?>"><button class="btn btn-sm btn-secondary" name="restore_action" value="prepare">Распаковать для проверки</button></form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card danger-card" style="margin-top:16px;">
    <div class="card-header"><h3>Применить восстановление</h3></div>
    <div class="card-body">
        <p>Используйте только после проверки и dry-run. Перед apply Enix Platform автоматически создаст и проверит полный checkpoint текущих файлов, базы и конфигурации. Если post-restore health-check не пройдёт, система попытается автоматически вернуть этот checkpoint.</p>
        <form method="post" class="restore-apply-form">
            <input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>">
            <div class="form-group"><label>Token архива</label><input class="form-control" name="token" value="<?= $h($selectedToken) ?>" placeholder="Выберите архив кнопкой Проверить"></div>
            <label class="restore-check"><input type="checkbox" name="restore_files" value="1" checked> восстановить файлы Enix Platform</label>
            <label class="restore-check"><input type="checkbox" name="restore_database" value="1" checked> восстановить базу данных из дампа</label>
            <div class="form-group"><label>Контрольная фраза</label><input class="form-control" name="confirmation" placeholder="ВОССТАНОВИТЬ"></div>
            <button class="btn btn-danger" name="restore_action" value="apply" onclick="return confirm('Восстановление перезапишет рабочие файлы/базу после создания verified checkpoint. Продолжить?');">Восстановить из архива</button>
        </form>
    </div>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-header"><h3>История Restore Center</h3></div>
    <div class="table-wrapper"><table class="data-table"><thead><tr><th>Дата</th><th>Действие</th><th>Статус</th><th>Архив</th><th>Сообщение</th></tr></thead><tbody>
    <?php if (!$history): ?><tr><td colspan="5" style="text-align:center;color:#64748b;">История восстановления пока пуста.</td></tr><?php endif; ?>
    <?php foreach ($history as $row): ?><tr><td><?= $h($row['created_at'] ?? '') ?></td><td><?= $h($row['action'] ?? '') ?></td><td><?= $h($row['status'] ?? '') ?></td><td><?= $h($row['archive'] ?? '') ?></td><td><?= $h($row['message'] ?? '') ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
</div>

<style>
.restore-chain{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}.restore-chain span{background:#eef4ff;border:1px solid #cfe0ff;border-radius:999px;padding:6px 10px;font-weight:700;color:#1e4f9a}.restore-status{display:inline-flex;padding:8px 12px;border-radius:999px;font-weight:800;margin-bottom:10px}.restore-status.ok{background:#dcfce7;color:#166534}.restore-status.bad{background:#fee2e2;color:#991b1b}.restore-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin:12px 0}.restore-facts div{background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px;min-width:0}.restore-facts b{display:block;color:#475569;font-size:.85em;margin-bottom:4px}.restore-facts span{word-break:break-word}.mono{font-family:Consolas,Monaco,monospace;font-size:.88em}.restore-path,.restore-sha{font-size:.84em;color:#64748b;word-break:break-word}.restore-actions{display:flex;gap:6px;flex-wrap:wrap;align-items:center}.restore-actions form{margin:0}.restore-details{margin-top:10px;background:#fff7ed;border:1px solid #fed7aa;border-radius:10px;padding:8px 10px}.restore-table tr.is-selected{background:#f0f7ff}.danger-card{border-color:#fecaca}.restore-apply-form{display:grid;gap:10px;max-width:720px}.restore-check{display:flex;gap:8px;align-items:center;color:#334155}
</style>
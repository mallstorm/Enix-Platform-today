<?php
$status = is_array($migrationStatus ?? null) ? $migrationStatus : [];
$pending = (array)($status['pending'] ?? []);
$applied = (array)($status['applied'] ?? []);
$changed = (array)($status['changed'] ?? []);
$history = (array)($status['history'] ?? []);
$lock = (array)($status['lock'] ?? []);
$mysqlReady = !empty($status['active_engine_ready'] ?? $status['mysql_ready']);
$statusReliable = !empty($status['status_reliable']);
?>
<?php if (!empty($flash)): ?>
<div class="alert alert-<?= htmlspecialchars((string)($flash['level'] ?? 'info')) ?>"><?= htmlspecialchars((string)($flash['message'] ?? '')) ?></div>
<?php endif; ?>

<div class="card" style="margin-bottom:16px;">
  <div class="card-header"><h3>Состояние миграций базы данных</h3></div>
  <div class="card-body">
    <div class="migration-summary-grid">
      <div class="migration-summary"><strong><?= htmlspecialchars((string)($status['runtime_mode'] ?? 'unknown')) ?></strong><span>Текущий режим БД</span></div>
      <div class="migration-summary"><strong><?= $statusReliable ? count($pending) : '—' ?></strong><span>Ожидают применения</span></div>
      <div class="migration-summary"><strong><?= $statusReliable ? count($applied) : '—' ?></strong><span>Применено</span></div>
      <div class="migration-summary"><strong><?= $statusReliable ? count($changed) : '—' ?></strong><span>Изменённых файлов</span></div>
    </div>
    <?php if (!$mysqlReady): ?>
      <div class="alert alert-warning" style="margin-top:14px;">Активный SQL-движок не готов. В MYSQL_ACTIVE, SQLITE_ACTIVE и RECOVERY миграции выполняются через единый адаптер и отражаются в событийном журнале.</div>
    <?php endif; ?>
    <?php if (!empty($lock['active'])): ?>
      <div class="alert alert-warning" style="margin-top:14px;">Миграции уже выполняются другим процессом. Lock создан: <?= htmlspecialchars((string)($lock['created_at'] ?? '')) ?>.</div>
    <?php endif; ?>
    <?php if (!empty($changed)): ?>
      <div class="alert alert-error" style="margin-top:14px;">Обнаружены изменённые файлы уже применённых миграций. Автоматический запуск заблокирован до ручной проверки контрольных сумм.</div>
    <?php endif; ?>
  </div>
</div>

<div class="card" style="margin-bottom:16px;">
  <div class="card-header"><h3>Ожидающие миграции</h3></div>
  <div class="card-body">
    <?php if (!$statusReliable): ?>
      <div class="alert alert-warning">Список миграций временно недоступен: активный SQL-движок не предоставил достоверный журнал миграций.</div>
    <?php elseif (empty($pending)): ?>
      <div class="alert alert-success">Неприменённых миграций нет.</div>
    <?php else: ?>
      <div class="table-wrapper">
        <table class="data-table">
          <thead><tr><th>Версия</th><th>Файл</th><th>Тип</th><th>SHA-256</th></tr></thead>
          <tbody>
          <?php foreach ($pending as $migration): ?>
            <tr>
              <td><code><?= htmlspecialchars((string)($migration['version'] ?? '')) ?></code></td>
              <td><?= htmlspecialchars((string)($migration['file'] ?? '')) ?></td>
              <td><?= strtoupper(htmlspecialchars((string)($migration['type'] ?? ''))) ?></td>
              <td><code class="migration-checksum"><?= htmlspecialchars((string)($migration['checksum'] ?? '')) ?></code></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <form method="post" action="?page=migrations&action=apply" style="margin-top:16px;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <label class="migration-confirm"><input type="checkbox" name="backup_confirmed" value="1" required> Я создал резервную копию файлов сайта и базы данных.</label>
        <div class="table-actions" style="margin-top:12px;">
          <a class="btn btn-secondary" href="?page=backup">Перейти к резервным копиям</a>
          <button class="btn btn-primary" type="submit" <?= (!$mysqlReady || !empty($lock['active']) || !empty($changed)) ? 'disabled' : '' ?> onclick="return confirm('Применить все ожидающие миграции базы данных?');">Применить все миграции</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($changed)): ?>
<div class="card" style="margin-bottom:16px;">
  <div class="card-header"><h3>Изменённые применённые миграции</h3></div>
  <div class="card-body">
    <div class="alert alert-warning" style="margin-bottom:12px;">
      Файлы ниже уже были применены раньше, но их содержимое на диске изменилось. Если изменение ожидаемое и файл проверен, можно принять текущую контрольную сумму. Это не выполняет SQL повторно и не меняет схему базы, а только синхронизирует журнал миграций с проверенным файлом.
    </div>
    <form method="post" action="?page=migrations&action=accept_checksums" onsubmit="return confirm('Принять текущие контрольные суммы выбранных применённых миграций? SQL повторно выполняться не будет.');">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
      <div class="table-wrapper"><table class="data-table">
        <thead><tr><th></th><th>Версия</th><th>Файл</th><th>Записанная сумма</th><th>Текущая сумма</th></tr></thead>
        <tbody><?php foreach ($changed as $migration): ?><tr>
          <td><input type="checkbox" name="versions[]" value="<?= htmlspecialchars((string)($migration['version'] ?? '')) ?>" checked></td>
          <td><?= htmlspecialchars((string)($migration['version'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string)($migration['file'] ?? '')) ?></td>
          <td><code class="migration-checksum"><?= htmlspecialchars((string)($migration['recorded_checksum'] ?? '')) ?></code></td>
          <td><code class="migration-checksum"><?= htmlspecialchars((string)($migration['current_checksum'] ?? '')) ?></code></td>
        </tr><?php endforeach; ?></tbody>
      </table></div>
      <label class="migration-confirm" style="display:block;margin-top:14px;"><input type="checkbox" name="checksum_review_confirmed" value="1" required> Я вручную проверил изменённые файлы миграций и понимаю, что SQL повторно выполняться не будет.</label>
      <div class="table-actions" style="margin-top:12px;">
        <button class="btn btn-warning" type="submit">Принять текущие контрольные суммы</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><h3>История применённых миграций</h3></div>
  <div class="card-body">
    <?php if (empty($history)): ?><p>История пока пуста.</p><?php else: ?>
      <div class="table-wrapper"><table class="data-table">
        <thead><tr><th>Версия</th><th>Название</th><th>Статус</th><th>Время</th><th>Кто применил</th><th>Дата</th></tr></thead>
        <tbody><?php foreach ($history as $row): ?><tr>
          <td><code><?= htmlspecialchars((string)($row['version'] ?? '')) ?></code></td>
          <td><?= htmlspecialchars((string)($row['name'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string)($row['status'] ?? 'applied')) ?></td>
          <td><?= (int)($row['execution_time_ms'] ?? 0) ?> мс</td>
          <td><?= (int)($row['applied_by'] ?? 0) ?: 'CLI / legacy' ?></td>
          <td><?= htmlspecialchars((string)($row['executed_at'] ?? '')) ?></td>
        </tr><?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </div>
</div>
<style>
.migration-summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}.migration-summary{border:1px solid #e5ebf4;border-radius:10px;padding:12px;background:#fbfcff}.migration-summary strong{display:block;font-size:1.35rem}.migration-summary span{font-size:.84rem;color:#6a7688}.migration-checksum{font-size:.76rem;word-break:break-all}.migration-confirm{display:flex;gap:8px;align-items:flex-start;color:#3d4858}
</style>

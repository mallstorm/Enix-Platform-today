<?php
$preview = is_array($factoryResetPreview ?? null) ? $factoryResetPreview : [];
$result = is_array($factoryResetResult ?? null) ? $factoryResetResult : null;
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

<?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert alert-success"><?= $h($message) ?></div><?php endif; ?>

<div class="fr-hero">
    <div>
        <h2>Фабричный сброс Enix Platform</h2>
        <p>Раздел возвращает систему к дефолтовому состоянию как «сброс Windows к заводским настройкам». Действие необратимое: пользовательский контент, таблицы и файлы очищаются согласно выбранному режиму.</p>
    </div>
    <div class="fr-badge">ENIX PLATFORM 2.3 LTS Core</div>
</div>

<div class="fr-grid">
    <section class="card fr-card">
        <div class="card-header"><h3>1. Вернуть дефолтовое состояние</h3></div>
        <div class="card-body">
            <p class="fr-muted">Enix Platform пересоберёт базу по базовой схеме, очистит пользовательские файлы и вернёт внешний вид к дефолтному шаблону. Профиль администратора, логин, email и пароль будут сохранены.</p>
            <ul class="fr-list">
                <li>Сохраняются администраторы.</li>
                <li>Очищаются публикации, страницы, комментарии, форум, маркетплейс, кино-каталог, рассылки и runtime-таблицы.</li>
                <li>Очищаются uploads/cache/logs/backups/update staging.</li>
                <li>Шаблон и лицо сайта возвращаются к <strong>Синий стандарт / default</strong>.</li>
            </ul>
            <form method="post" class="fr-form" onsubmit="return confirm('Точно вернуть Enix Platform в дефолтовое состояние с сохранением администратора?');">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>">
                <input type="hidden" name="reset_mode" value="default_keep_admin">
                <label>Контрольная фраза</label>
                <input class="form-control" name="confirm_phrase" placeholder="ВЕРНУТЬ ДЕФОЛТ" autocomplete="off" required>
                <button class="btn btn-warning" type="submit">Вернуть дефолтовое состояние</button>
            </form>
        </div>
    </section>

    <section class="card fr-card fr-danger-card">
        <div class="card-header"><h3>2. Полностью перейти в чистый install</h3></div>
        <div class="card-body">
            <p class="fr-muted">Enix Platform удалит таблицы, пользовательские файлы, runtime-данные и конфигурацию. После обновления браузера сайт откроет установщик заново.</p>
            <ul class="fr-list">
                <li>Администратор <strong>не сохраняется</strong>.</li>
                <li>Удаляются все таблицы с текущим префиксом.</li>
                <li>Удаляются <code>data/config.enc</code>, <code>data/config.php</code> и ключи.</li>
                <li>Следующий вход: <code>/install/</code>.</li>
            </ul>
            <form method="post" class="fr-form" onsubmit="return confirm('Это полностью удалит данные CMS и вернёт сайт в install. Продолжить?');">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>">
                <input type="hidden" name="reset_mode" value="clean_install">
                <label>Контрольная фраза</label>
                <input class="form-control" name="confirm_phrase" placeholder="ЧИСТАЯ УСТАНОВКА" autocomplete="off" required>
                <button class="btn btn-danger" type="submit">Очистить всё и открыть install</button>
            </form>
        </div>
    </section>
</div>

<section class="card" style="margin-top:16px;">
    <div class="card-header"><h3>Сводка перед сбросом</h3></div>
    <div class="card-body">
        <div class="fr-summary-grid">
            <div><span>Тип БД</span><strong><?= $h($preview['database_type'] ?? '—') ?></strong></div>
            <div><span>Префикс таблиц</span><strong><?= $h($preview['table_prefix'] ?? '—') ?></strong></div>
            <div><span>Таблиц MySQL</span><strong><?= (int)($preview['mysql_tables_count'] ?? 0) ?></strong></div>
            <div><span>Установщик</span><strong><?= !empty($preview['install_available']) ? 'Доступен' : 'Не найден' ?></strong></div>
            <div><span>Базовая схема</span><strong><?= !empty($preview['schema_available']) ? 'Доступна' : 'Не найдена' ?></strong></div>
            <div><span>SQLite</span><strong><?= $h($preview['sqlite_path'] ?? '—') ?></strong></div>
        </div>
        <?php if (!empty($preview['cleanable_dirs'])): ?>
            <h4 style="margin-top:16px;">Очищаемые runtime-директории</h4>
            <div class="fr-paths">
                <?php foreach ((array)$preview['cleanable_dirs'] as $dir): ?><code><?= $h($dir) ?></code><?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="card" style="margin-top:16px;">
    <div class="card-header"><h3>Правила безопасности</h3></div>
    <div class="card-body">
        <div class="fr-note">
            Перед фабричным сбросом рекомендуется создать внешний backup. В режиме «чистый install» CMS намеренно не оставляет локальную копию внутри сайта, потому что задача режима — полностью очистить пользовательские данные и runtime-файлы.
        </div>
    </div>
</section>

<style>
.fr-hero{background:linear-gradient(135deg,#0f3f79,#2563eb);color:#fff;border-radius:16px;padding:22px;display:flex;justify-content:space-between;gap:16px;align-items:flex-start;box-shadow:0 16px 36px rgba(15,63,121,.18)}
.fr-hero h2{margin:0 0 8px;font-size:1.6rem}.fr-hero p{margin:0;max-width:900px;opacity:.92}.fr-badge{background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.22);border-radius:999px;padding:8px 12px;white-space:nowrap;font-weight:700}
.fr-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-top:16px}.fr-card .card-body{display:flex;flex-direction:column;gap:12px}.fr-muted{color:#5d6b82;margin:0}.fr-list{margin:0;padding-left:20px;color:#334155}.fr-list li{margin:5px 0}.fr-form{display:grid;gap:8px;margin-top:auto}.fr-form label{font-weight:700;color:#334155}.fr-danger-card{border-color:#fecaca}.fr-summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px}.fr-summary-grid div{border:1px solid #e5ebf4;border-radius:10px;padding:10px 12px;background:#f8fafc;display:flex;flex-direction:column;gap:3px}.fr-summary-grid span{font-size:.86rem;color:#64748b}.fr-summary-grid strong{color:#0f172a;word-break:break-word}.fr-paths{display:flex;flex-wrap:wrap;gap:8px}.fr-paths code{background:#f1f5f9;border:1px solid #e2e8f0;border-radius:8px;padding:5px 8px}.fr-note{background:#fff7ed;border:1px solid #fed7aa;color:#7c2d12;border-radius:12px;padding:12px 14px}
@media(max-width:980px){.fr-grid{grid-template-columns:1fr}.fr-hero{flex-direction:column}.fr-badge{white-space:normal}}
</style>

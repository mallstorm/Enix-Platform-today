<?php
$robotsContent = (string)($robotsContent ?? '');
$robotsCurrentContent = (string)($robotsCurrentContent ?? '');
$robotsHistory = is_array($robotsHistory ?? null) ? $robotsHistory : [];
$robotsStatus = is_array($robotsStatus ?? null) ? $robotsStatus : [];
$robotsAudit = is_array($robotsAudit ?? null) ? $robotsAudit : [];
$robotsDiff = is_array($robotsDiff ?? null) ? $robotsDiff : [];
$robotsSettings = is_array($robotsSettings ?? null) ? $robotsSettings : [];
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$csrf = $h($csrf_token ?? '');
$useSeoPolicy = !empty($robotsSettings['use_seo_policy']);
$editorPlaceholder = "Окно пустое. Нажмите «Выгрузить в окно» для текущего robots.txt или «Сгенерировать» для нового файла с учётом структуры CMS и SEO-политики.";
$levelLabels = ['ok' => 'OK', 'info' => 'Инфо', 'warning' => 'Внимание', 'danger' => 'Риск'];
$levelIcons = ['ok' => '✓', 'info' => 'i', 'warning' => '!', 'danger' => '×'];
$auditCounts = ['danger' => 0, 'warning' => 0, 'info' => 0, 'ok' => 0];
foreach ($robotsAudit as $auditItem) {
    $auditLevel = (string)($auditItem['level'] ?? 'info');
    if (!array_key_exists($auditLevel, $auditCounts)) {
        $auditLevel = 'info';
    }
    $auditCounts[$auditLevel]++;
}
?>

<style>
.robots-shell{display:flex;flex-direction:column;gap:16px;max-width:100%;overflow-x:hidden}.robots-hero{display:flex;justify-content:space-between;gap:18px;align-items:stretch;padding:22px;border:1px solid #dfe7f3;border-radius:22px;background:linear-gradient(135deg,#f8fbff 0%,#eef5ff 54%,#f8fafc 100%);box-shadow:0 16px 38px rgba(25,45,85,.07)}.robots-kicker{font-size:12px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#5375a5}.robots-hero h2{margin:4px 0 8px;font-size:28px;line-height:1.12;color:#17233a}.robots-hero p{margin:0;max-width:820px;color:#52627a;line-height:1.55}.robots-hero-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end}.robots-alert{padding:12px 14px;border-radius:14px;border:1px solid;font-weight:650}.robots-alert.ok{background:#ecfdf3;border-color:#b8efcd;color:#166534}.robots-alert.bad{background:#fff1f2;border-color:#fecdd3;color:#9f1239}.robots-status-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.robots-stat{padding:16px;border:1px solid #e3eaf5;border-radius:18px;background:#fff;box-shadow:0 10px 24px rgba(20,35,70,.045);min-width:0}.robots-stat b{display:block;font-size:18px;color:#17233a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.robots-stat span{display:block;margin-top:4px;color:#68768d;font-size:12px}.robots-pill{display:inline-flex;align-items:center;gap:7px;border-radius:999px;padding:7px 10px;font-size:12px;font-weight:800;border:1px solid #dbe7f4;background:#fff;color:#43536b;max-width:100%;white-space:normal}.robots-pill.ok{background:#ecfdf3;border-color:#b8efcd;color:#166534}.robots-pill.warn{background:#fff7ed;border-color:#fed7aa;color:#9a3412}.robots-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(300px,340px);gap:16px;align-items:start;max-width:100%;overflow-x:hidden}.robots-panel{border:1px solid #e2e9f4;border-radius:20px;background:#fff;box-shadow:0 12px 28px rgba(20,35,70,.05);overflow:hidden;min-width:0}.robots-panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:16px 18px;border-bottom:1px solid #edf2f8;background:#fbfdff}.robots-panel-head h3{margin:0;color:#17233a;font-size:17px}.robots-panel-head p{margin:5px 0 0;color:#68768d;font-size:13px;line-height:1.45}.robots-panel-body{padding:16px 18px;min-width:0;overflow:hidden}.robots-editor-panel .robots-panel-body{padding-bottom:14px}.robots-editor{display:block;width:100%!important;height:620px!important;min-height:620px!important;max-height:none!important;box-sizing:border-box;border:1px solid #cfd9ea;border-radius:18px;padding:16px;background:#0f172a;color:#e5edf8;font-family:Consolas,Menlo,Monaco,monospace;font-size:13px;line-height:1.52;white-space:pre-wrap!important;word-break:break-word;overflow-wrap:anywhere;overflow-y:auto;overflow-x:hidden!important;resize:vertical;box-shadow:inset 0 0 0 1px rgba(255,255,255,.03)}.robots-editor:focus{outline:2px solid rgba(59,130,246,.35);border-color:#60a5fa}.robots-actions{display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin-top:12px;max-width:100%}.robots-actions-left,.robots-actions-right{display:flex;gap:10px;flex-wrap:wrap;align-items:center;min-width:0}.robots-actions .btn{white-space:normal}.robots-settings-card{display:flex;gap:12px;align-items:flex-start;padding:13px;border:1px dashed #cbd8ea;background:#f8fafc;border-radius:16px}.robots-switch-line{display:flex;gap:10px;align-items:flex-start;color:#35445d;font-size:13px;line-height:1.45}.robots-switch-line input{margin-top:3px}.robots-side{display:flex;flex-direction:column;gap:16px;max-height:760px;overflow-y:auto;overflow-x:hidden;padding-right:2px}.robots-side .robots-panel{box-shadow:0 8px 18px rgba(20,35,70,.045)}.robots-audit-summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-bottom:12px}.robots-audit-summary span{display:block;text-align:center;border-radius:12px;border:1px solid #e5edf7;background:#f8fafc;padding:8px 6px;color:#475569;font-size:12px;font-weight:800}.robots-audit-summary b{display:block;font-size:16px;color:#17233a}.robots-audit-list{display:flex;flex-direction:column;gap:8px;max-height:430px;overflow-y:auto;overflow-x:hidden;padding-right:4px}.robots-audit-item{display:grid;grid-template-columns:26px minmax(0,1fr);gap:9px;padding:10px;border-radius:14px;border:1px solid #e5edf7;background:#fbfdff}.robots-audit-item .ico{width:26px;height:26px;border-radius:9px;display:grid;place-items:center;font-weight:900;font-size:13px}.robots-audit-item strong{display:block;color:#1e293b;font-size:13px;line-height:1.25}.robots-audit-item p{margin:4px 0 0;color:#66758b;font-size:12px;line-height:1.36}.robots-audit-item.ok .ico{background:#dcfce7;color:#166534}.robots-audit-item.info .ico{background:#e0f2fe;color:#075985}.robots-audit-item.warning .ico{background:#ffedd5;color:#9a3412}.robots-audit-item.danger .ico{background:#ffe4e6;color:#9f1239}.robots-diff{display:grid;grid-template-columns:1fr 1fr;gap:12px}.robots-diff-box{border:1px solid #e5edf7;border-radius:16px;overflow:hidden;min-width:0}.robots-diff-box h4{margin:0;padding:10px 12px;background:#f8fafc;border-bottom:1px solid #e5edf7;font-size:13px}.robots-diff-box pre{margin:0;padding:12px;max-height:260px;overflow:auto;font-size:12px;line-height:1.45;background:#0f172a;color:#e5edf8;white-space:pre-wrap;word-break:break-word}.robots-history-table{width:100%;border-collapse:collapse}.robots-history-table th,.robots-history-table td{padding:10px;border-bottom:1px solid #eef2f7;text-align:left;vertical-align:middle}.robots-history-table th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#f8fafc}.robots-history-table code{font-size:12px}.robots-note{border-left:4px solid #3b82f6;background:#eff6ff;padding:12px 14px;border-radius:14px;color:#334155;font-size:13px;line-height:1.5}.robots-empty{padding:18px;border:1px dashed #cbd8ea;border-radius:16px;color:#64748b;background:#f8fafc;text-align:center}.robots-danger-hint{border-left:4px solid #f59e0b;background:#fff7ed;padding:12px 14px;border-radius:14px;color:#7c2d12;font-size:13px;line-height:1.5}.robots-small-actions{display:flex;gap:8px;flex-wrap:wrap}.robots-small-actions form{display:inline}.robots-submitbar{position:sticky;bottom:0;background:rgba(255,255,255,.94);backdrop-filter:blur(8px);padding-top:10px}.robots-current-preview{max-height:180px;overflow:auto;background:#0f172a;color:#e5edf8;border-radius:16px;padding:14px;font-family:Consolas,Menlo,Monaco,monospace;font-size:12px;line-height:1.48;white-space:pre-wrap;word-break:break-word}.robots-muted{color:#64748b;font-size:12px}.robots-inline-form{margin:0}.robots-seo-source{display:flex;flex-direction:column;gap:8px}.robots-chip-row{display:flex;gap:8px;flex-wrap:wrap}.robots-compact-note{margin-top:8px;color:#64748b;font-size:12px;line-height:1.35}@media (max-width:1280px){.robots-layout{grid-template-columns:minmax(0,1fr) minmax(285px,320px)}.robots-editor{height:560px!important;min-height:560px!important}}@media (max-width:1200px){.robots-layout{grid-template-columns:1fr}.robots-side{max-height:none;overflow:visible;padding-right:0}.robots-audit-list{max-height:360px}.robots-status-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.robots-hero{flex-direction:column}.robots-hero-actions{justify-content:flex-start}}@media (max-width:720px){.robots-status-grid,.robots-diff,.robots-audit-summary{grid-template-columns:1fr}.robots-editor{height:460px!important;min-height:460px!important}.robots-actions{align-items:stretch}.robots-actions-left,.robots-actions-right,.robots-actions button{width:100%}.robots-actions button{justify-content:center}.robots-panel-head{padding:14px}.robots-panel-body{padding:14px}}
</style>

<div class="robots-shell">
    <?php if ($error !== ''): ?><div class="robots-alert bad"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($message !== ''): ?><div class="robots-alert ok"><?= $h($message) ?></div><?php endif; ?>

    <section class="robots-hero">
        <div>
            <div class="robots-kicker">SEO / Robots.txt</div>
            <h2>Robots-модуль</h2>
            <p>Редактор, генератор, проверка и история версий robots.txt. Файл пишет только Robots-модуль, а SEO-политика передаёт ему правила для системных запретов, Yandex Clean-param и служебных GET-параметров.</p>
        </div>
        <div class="robots-hero-actions">
            <span class="robots-pill <?= !empty($robotsStatus['exists']) ? 'ok' : 'warn' ?>"><?= !empty($robotsStatus['exists']) ? 'Файл найден' : 'Файл не создан' ?></span>
            <span class="robots-pill <?= !empty($robotsStatus['writable']) ? 'ok' : 'warn' ?>"><?= !empty($robotsStatus['writable']) ? 'Доступен для записи' : 'Нет записи' ?></span>
            <span class="robots-pill <?= !empty($robotsStatus['seo_policy_active']) ? 'ok' : 'warn' ?>"><?= !empty($robotsStatus['seo_policy_active']) ? 'SEO-политика учитывается' : 'SEO-политика не учитывается' ?></span>
        </div>
    </section>

    <div class="robots-status-grid">
        <div class="robots-stat"><b><?= $h($robotsStatus['updated_at'] ?? 'не создан') ?></b><span>Последнее изменение</span></div>
        <div class="robots-stat"><b><?= $h($robotsStatus['size_human'] ?? '0 B') ?></b><span>Размер файла</span></div>
        <div class="robots-stat"><b><?= (int)($robotsStatus['history_count'] ?? 0) ?></b><span>Версий в истории</span></div>
        <div class="robots-stat"><b><?= $h($robotsStatus['seo_preset'] ?? '—') ?></b><span>Активный SEO-пресет</span></div>
    </div>

    <section class="robots-panel">
        <div class="robots-panel-head">
            <div>
                <h3>Связь с SEO-политикой</h3>
                <p>Robots-модуль остаётся владельцем robots.txt. Эта галочка только разрешает генератору брать из SEO-политики Clean-param Яндекса и служебные правила.</p>
            </div>
        </div>
        <div class="robots-panel-body robots-seo-source">
            <form method="post" class="robots-inline-form">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="modules_action" value="save_robots_settings">
                <input type="hidden" name="robots_content" value="<?= $h($robotsContent) ?>">
                <label class="robots-settings-card robots-switch-line">
                    <input type="checkbox" name="use_seo_policy" value="1" <?= $useSeoPolicy ? 'checked' : '' ?>>
                    <span><strong>Учитывать SEO-политику при генерации robots.txt</strong><br>Если выключить, генератор создаст только базовые системные запреты без Clean-param и правил SEO-пресета. Уже сохранённый robots.txt не изменится, пока админ не нажмёт «Сгенерировать» и «Загрузить на хост».</span>
                </label>
                <div style="margin-top:10px;"><button type="submit" class="btn btn-secondary">Сохранить настройку</button></div>
            </form>
            <div class="robots-chip-row">
                <span class="robots-pill">Clean-param: <?= (int)($robotsStatus['clean_param_count'] ?? 0) ?></span>
                <span class="robots-pill <?= !empty($robotsStatus['has_sitemap']) ? 'ok' : 'warn' ?>">Sitemap: <?= !empty($robotsStatus['has_sitemap']) ? 'указан' : 'не найден в файле' ?></span>
                <?php if (!empty($robotsStatus['sitemap_url'])): ?><span class="robots-pill"><?= $h($robotsStatus['sitemap_url']) ?></span><?php endif; ?>
            </div>
        </div>
    </section>

    <div class="robots-layout">
        <section class="robots-panel robots-editor-panel">
            <div class="robots-panel-head">
                <div>
                    <h3>Окно выгрузки и редактирования</h3>
                    <p>Здесь можно загрузить текущий файл, сгенерировать новый вариант, сравнить с хостом и сохранить. Перед сохранением создаётся snapshot.</p>
                </div>
            </div>
            <div class="robots-panel-body">
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <textarea name="robots_content" class="form-control robots-editor" spellcheck="false" wrap="soft" placeholder="<?= $h($editorPlaceholder) ?>"><?= $h($robotsContent) ?></textarea>
                    <div class="robots-actions robots-submitbar">
                        <div class="robots-actions-left">
                            <button type="submit" name="modules_action" value="load_robots_to_editor" class="btn btn-secondary">Выгрузить в окно</button>
                            <button type="submit" name="modules_action" value="generate_robots_template" class="btn btn-secondary">Сгенерировать</button>
                            <button type="submit" name="modules_action" value="compare_robots_file" class="btn btn-secondary">Сравнить</button>
                        </div>
                        <div class="robots-actions-right">
                            <button type="submit" name="modules_action" value="save_robots_file" class="btn btn-primary" onclick="return confirm('Загрузить содержимое окна как новый robots.txt? Перед записью будет создана резервная версия.');">Загрузить на хост</button>
                        </div>
                    </div>
                </form>
                <div class="robots-danger-hint" style="margin-top:14px;">Пагинацию вида <code>/page/2</code>, <code>/page/3</code>, <code>?page=2</code> лучше закрывать через <strong>noindex, follow</strong> в SEO-политике, а не через <code>Disallow</code>. Так робот увидит ссылки дальше, но не заберёт страницы пагинации в выдачу.</div>
            </div>
        </section>

        <div class="robots-side">
            <section class="robots-panel">
                <div class="robots-panel-head"><div><h3>Проверка файла</h3><p>Быстрый аудит текущего файла или содержимого окна редактора.</p></div></div>
                <div class="robots-panel-body">
                    <div class="robots-audit-summary">
                        <span><b><?= (int)$auditCounts['danger'] ?></b>Риски</span>
                        <span><b><?= (int)$auditCounts['warning'] ?></b>Внимание</span>
                        <span><b><?= (int)$auditCounts['info'] ?></b>Инфо</span>
                        <span><b><?= (int)$auditCounts['ok'] ?></b>OK</span>
                    </div>
                    <div class="robots-audit-list">
                    <?php foreach ($robotsAudit as $item): ?>
                        <?php $level = (string)($item['level'] ?? 'info'); ?>
                        <div class="robots-audit-item <?= $h($level) ?>">
                            <div class="ico"><?= $h($levelIcons[$level] ?? 'i') ?></div>
                            <div>
                                <strong><?= $h($item['title'] ?? '') ?> <span class="robots-muted">· <?= $h($levelLabels[$level] ?? $level) ?></span></strong>
                                <p><?= $h($item['text'] ?? '') ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    </div>
                    <div class="robots-compact-note">Список замечаний теперь компактный: если проверок много, прокручивается только этот блок, а не вся правая колонка.</div>
                </div>
            </section>

            <section class="robots-panel">
                <div class="robots-panel-head"><div><h3>Текущий robots.txt на хосте</h3><p>Быстрый просмотр без загрузки в редактор.</p></div></div>
                <div class="robots-panel-body"><pre class="robots-current-preview"><?= $h($robotsCurrentContent) ?></pre></div>
            </section>
        </div>
    </div>

    <?php if (!empty($robotsDiff) && empty($robotsDiff['same'])): ?>
    <section class="robots-panel">
        <div class="robots-panel-head"><div><h3>Сравнение с текущим robots.txt</h3><p>Показываются строки, которые появятся или исчезнут после сохранения содержимого окна.</p></div></div>
        <div class="robots-panel-body robots-diff">
            <div class="robots-diff-box"><h4>Будет добавлено</h4><pre><?php foreach ((array)($robotsDiff['added'] ?? []) as $line): ?>+ <?= $h($line) . "\n" ?><?php endforeach; ?></pre></div>
            <div class="robots-diff-box"><h4>Будет удалено</h4><pre><?php foreach ((array)($robotsDiff['removed'] ?? []) as $line): ?>- <?= $h($line) . "\n" ?><?php endforeach; ?></pre></div>
        </div>
    </section>
    <?php elseif (!empty($robotsDiff) && !empty($robotsDiff['same'])): ?>
    <div class="robots-alert ok">Содержимое окна совпадает с текущим robots.txt на хосте.</div>
    <?php endif; ?>

    <section class="robots-panel">
        <div class="robots-panel-head">
            <div>
                <h3>История версий</h3>
                <p>Каждое сохранение и откат создают резервные версии. Хранится до 25 файлов истории.</p>
            </div>
        </div>
        <div class="robots-panel-body">
            <?php if (empty($robotsHistory)): ?>
                <div class="robots-empty">История ещё не сформирована. После первого сохранения здесь появятся версии для отката.</div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="robots-history-table">
                        <thead><tr><th>Дата</th><th>Размер</th><th>Файл</th><th style="width:220px;">Действия</th></tr></thead>
                        <tbody>
                            <?php foreach ($robotsHistory as $row): ?>
                            <tr>
                                <td><?= $h($row['created_at'] ?? '') ?></td>
                                <td><?= $h($row['size_human'] ?? '') ?></td>
                                <td><code><?= $h($row['file'] ?? '') ?></code></td>
                                <td>
                                    <div class="robots-small-actions">
                                        <form method="post" onsubmit="return confirm('Восстановить robots.txt из этой версии?');">
                                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                            <input type="hidden" name="modules_action" value="restore_robots_file">
                                            <input type="hidden" name="robots_version" value="<?= $h($row['file'] ?? '') ?>">
                                            <button type="submit" class="btn btn-sm btn-secondary">Откатить</button>
                                        </form>
                                        <form method="post" onsubmit="return confirm('Удалить эту сохранённую версию robots.txt?');">
                                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                            <input type="hidden" name="modules_action" value="delete_robots_version">
                                            <input type="hidden" name="robots_version" value="<?= $h($row['file'] ?? '') ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Удалить</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <div class="robots-note">Robots.txt не является защитой приватных данных. Для <code>/data/</code>, <code>/database/</code>, ключей, backup и failover должны оставаться серверные запреты доступа. Этот модуль снижает риск обхода добросовестными поисковыми роботами и помогает не плодить мусорные URL в индексе.</div>
</div>

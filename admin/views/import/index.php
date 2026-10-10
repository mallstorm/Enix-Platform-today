<?php $groups = $importGroups ?? []; ?>
<style>
.import-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(265px,1fr));gap:14px}
.import-card{display:flex;gap:14px;align-items:stretch;border:1px solid #e0e4ea;border-radius:12px;background:#fff;padding:16px;transition:transform .16s ease,box-shadow .16s ease,border-color .16s ease}
.import-card:hover{transform:translateY(-2px);border-color:#bfdbfe;box-shadow:0 10px 24px rgba(15,23,42,.08)}
.import-card__icon{width:62px;height:62px;flex:0 0 62px;border-radius:16px;display:block}
.import-card__content{display:flex;min-width:0;flex:1;flex-direction:column;gap:7px}
.import-card__title{margin:0;font-size:1rem;color:#172033}
.import-card__description{margin:0;color:#667085;font-size:.88rem;line-height:1.45}
.import-card__meta{color:#667085;font-size:.78rem}
.import-card__action{align-self:flex-start;margin-top:auto;margin-bottom:2px}
.import-card--compact{min-height:108px}
@media(max-width:620px){.import-grid{grid-template-columns:1fr}.import-card__icon{width:54px;height:54px;flex-basis:54px}}
</style>
<div class="alert alert-info">
    Импортёр построен вокруг безопасной загрузки резервной копии. Для большинства CMS загрузите <strong>.sql</strong>, <strong>.sql.gz</strong> или <strong>.zip</strong>: команды дампа не исполняются, из файла извлекаются только разрешённые сущности. Подключение по хосту и порту оставлено внутри мастера как дополнительный профессиональный режим.
</div>
<?php foreach ($groups as $group): ?>
<div class="card" style="margin-bottom:22px;">
    <div class="card-header"><h3><?= htmlspecialchars((string)($group['title'] ?? 'Источники')) ?></h3></div>
    <div class="card-body">
        <div class="import-grid">
            <?php foreach ((array)($group['items'] ?? []) as $item):
                $asset = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($item['icon_asset'] ?? 'sql_backup_auto'))) ?: 'sql_backup_auto';
                $sourceKind = (string)($item['source_kind'] ?? 'file');
            ?>
            <article class="import-card">
                <img class="import-card__icon" src="assets/icons/importers/<?= htmlspecialchars($asset) ?>.svg" alt="" aria-hidden="true" loading="lazy">
                <div class="import-card__content">
                    <h4 class="import-card__title"><?= htmlspecialchars((string)($item['name'] ?? 'Импорт')) ?></h4>
                    <p class="import-card__description"><?= htmlspecialchars((string)($item['description'] ?? '')) ?></p>
                    <div class="import-card__meta">Основной источник: <?= $sourceKind === 'sql_dump' ? 'загрузка SQL-бэкапа' : 'файл экспорта' ?></div>
                    <a href="?page=import&action=source&id=<?= urlencode((string)($item['key'] ?? '')) ?>" class="btn btn-primary import-card__action">Открыть мастер</a>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>
<div class="card">
    <div class="card-header"><h3>Дополнительные источники публикаций</h3></div>
    <div class="card-body">
        <div class="import-grid">
            <article class="import-card import-card--compact">
                <img class="import-card__icon" src="assets/icons/importers/csv.svg" alt="" aria-hidden="true" loading="lazy">
                <div class="import-card__content">
                    <h4 class="import-card__title">CSV публикаций</h4>
                    <p class="import-card__description">Импорт публикаций из табличного файла с гибким сопоставлением колонок.</p>
                    <a href="?page=import&action=csv" class="btn btn-secondary import-card__action">Открыть CSV-импорт</a>
                </div>
            </article>
            <article class="import-card import-card--compact">
                <img class="import-card__icon" src="assets/icons/importers/rss.svg" alt="" aria-hidden="true" loading="lazy">
                <div class="import-card__content">
                    <h4 class="import-card__title">RSS / Atom</h4>
                    <p class="import-card__description">Импорт записей из RSS- и Atom-лент с предварительным просмотром.</p>
                    <a href="?page=import&action=rss" class="btn btn-secondary import-card__action">Открыть RSS-импорт</a>
                </div>
            </article>
        </div>
    </div>
</div>

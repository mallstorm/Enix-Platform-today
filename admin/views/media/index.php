<?php
$files = is_array($files ?? null) ? $files : [];
$mediaCenter = is_array($mediaCenter ?? null) ? $mediaCenter : [];
$mcFiles = is_array($mediaCenter['files'] ?? null) ? $mediaCenter['files'] : $files;
$stats = is_array($mediaCenter['stats'] ?? null) ? $mediaCenter['stats'] : [];
$issues = is_array($mediaCenter['issues'] ?? null) ? $mediaCenter['issues'] : [];
$segments = is_array($mediaCenter['segments'] ?? null) ? $mediaCenter['segments'] : [];
$activity = is_array($mediaCenter['activity'] ?? null) ? $mediaCenter['activity'] : [];
$trash = is_array($mediaCenter['trash'] ?? null) ? $mediaCenter['trash'] : [];
$settingsSummary = is_array($mediaCenter['settings'] ?? null) ? $mediaCenter['settings'] : [];
$audit = is_array($mediaCenter['audit'] ?? null) ? $mediaCenter['audit'] : [];
$tabs = is_array($mediaCenter['tabs'] ?? null) ? $mediaCenter['tabs'] : [];
$error = (string)($error ?? '');
$success = (string)($success ?? '');
$externalResult = is_array($externalResult ?? null) ? $externalResult : [];
$downloadSummary = is_array($downloadSummary ?? null) ? $downloadSummary : [];
$pickerMode = !empty($pickerMode) || ((string)($_GET['mode'] ?? '') === 'picker') || ((string)($_GET['picker'] ?? '') === '1');
$pickerTarget = preg_replace('/[^A-Za-z0-9_\-:.]/', '', (string)($pickerTarget ?? ($_GET['target'] ?? ''))) ?: '';
$pickerInsert = preg_replace('/[^a-z_]/', '', (string)($pickerInsert ?? ($_GET['insert'] ?? 'image'))) ?: 'image';
$activeTab = preg_replace('/[^a-z_]/', '', (string)($_GET['tab'] ?? 'overview')) ?: 'overview';
$validTabs = array_column($tabs, 'key');
if (!in_array($activeTab, $validTabs, true)) { $activeTab = 'overview'; }
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$mediaIdFallback = static function (string $relative): string {
    $digits = preg_replace('/\D+/', '', sprintf('%u', crc32($relative))) ?: '0';
    return 'id_' . substr(str_pad($digits, 5, '0', STR_PAD_LEFT), -5);
};
$mediaPayloadJson = static function (array $file) use ($mediaIdFallback): string {
    $relative = (string)($file['relative'] ?? '');
    $mediaId = (string)($file['media_id'] ?? ($file['id_code'] ?? ''));
    if ($mediaId === '' && $relative !== '') { $mediaId = $mediaIdFallback($relative); }
    $payload = [
        'id' => $mediaId,
        'name' => (string)($file['display_name'] ?? ($file['name'] ?? '')),
        'physicalName' => (string)($file['name'] ?? ''),
        'url' => (string)($file['url'] ?? ''),
        'download' => (string)($file['download_url'] ?? ''),
        'embed' => (string)($file['embed_code'] ?? ('[media:' . $mediaId . ']')),
        'size' => (string)($file['size_human'] ?? ''),
        'type' => (string)($file['category_label'] ?? ''),
        'mime' => (string)($file['mime_type'] ?? ''),
        'relative' => $relative,
        'preview' => (string)($file['preview_url'] ?? ''),
        'isImage' => !empty($file['is_image']) || (($file['category'] ?? '') === 'images'),
    ];
    return htmlspecialchars((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
};
$mediaIdentityHtml = static function (array $file) use ($h, $mediaIdFallback): string {
    $relative = (string)($file['relative'] ?? '');
    $mediaId = (string)($file['media_id'] ?? ($file['id_code'] ?? ''));
    if ($mediaId === '' && $relative !== '') { $mediaId = $mediaIdFallback($relative); }
    $name = (string)($file['display_name'] ?? ($file['name'] ?? ''));
    $url = (string)($file['url'] ?? '');
    $html = '<div class="mc-file-cell"><b>' . $h($name) . '</b><span class="mc-id-chip static">' . $h($mediaId) . '</span>';
    $html .= '<details class="mc-tech-details"><summary>Технически</summary>';
    if ($relative !== '') { $html .= '<div><b>Путь:</b> <code>' . $h($relative) . '</code></div>'; }
    if ($url !== '') { $html .= '<div><b>URL:</b> <code>' . $h($url) . '</code></div>'; }
    $html .= '</details></div>';
    return $html;
};
$csrf = (string)($csrf_token ?? '');
$externalEndpoint = trim((string)($_POST['external_endpoint'] ?? 'https://iimg.su/api/1/upload'));
$externalApiKey = trim((string)($_POST['external_api_key'] ?? ''));
$externalApiKeyField = trim((string)($_POST['external_api_key_field'] ?? 'api_key'));
$externalFileField = trim((string)($_POST['external_file_field'] ?? 'source'));

$typeCounts = [
    'all' => count($mcFiles),
    'images' => (int)($stats['images'] ?? 0),
    'videos' => (int)($stats['videos'] ?? 0),
    'documents' => (int)($stats['documents'] ?? 0),
    'archives' => (int)($stats['archives'] ?? 0),
    'unused' => (int)($stats['unused'] ?? 0),
    'attention' => (int)($stats['attention'] ?? 0) + (int)($stats['danger'] ?? 0),
];

$recentFiles = array_slice($mcFiles, 0, 12);
$largeFiles = array_values(array_filter($mcFiles, static fn($f) => !empty($f['large'])));
$securityFiles = array_values(array_filter($mcFiles, static fn($f) => ($f['security_status'] ?? 'ok') !== 'ok'));
$unusedFiles = array_values(array_filter($mcFiles, static fn($f) => empty($f['used'])));
$imageFiles = array_values(array_filter($mcFiles, static fn($f) => ($f['category'] ?? '') === 'images'));
$mediaMultiformatEnabled = !empty($settingsSummary['multiformat_enabled']);
$mediaMultiformatExtensions = (string)($settingsSummary['multiformat_extensions'] ?? 'pdf,txt,rtf,md,csv,doc,docx,xls,xlsx,ppt,pptx,odt,ods,odp,mp4,webm,mov,mp3,wav,zip,rar,7z');
$mediaUploadAccept = $mediaMultiformatEnabled ? '' : ' accept="image/*"';
$folderMap = [];
foreach ($mcFiles as $file) {
    $dir = trim((string)dirname((string)($file['relative'] ?? '')), '.');
    $dir = $dir === '' ? '/' : $dir;
    $folderMap[$dir]['count'] = (int)($folderMap[$dir]['count'] ?? 0) + 1;
    $folderMap[$dir]['size'] = (int)($folderMap[$dir]['size'] ?? 0) + (int)($file['size'] ?? 0);
}
ksort($folderMap);

if ($pickerMode) {
    $pickerSourceFiles = $mediaMultiformatEnabled ? $mcFiles : $imageFiles;
    $pickerFiles = array_values(array_filter($pickerSourceFiles, static fn($f) => ($mediaMultiformatEnabled || ($f['category'] ?? '') === 'images') && !empty($f['relative'])));
    ?>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($success !== ''): ?><div class="alert alert-success"><?= $h($success) ?></div><?php endif; ?>
    <div class="mc-picker-shell" data-picker-target="<?= $h($pickerTarget) ?>" data-picker-insert="<?= $h($pickerInsert) ?>">
        <div class="mc-picker-head">
            <div>
                <div class="mc-kicker">ENIX Media Center</div>
                <h2>Выбор медиафайла</h2>
                <p>Выберите изображение или, если включена мультиформатность, документ/файл из библиотеки. URL не показывается: в редактор передаётся медиа-ID.</p>
            </div>
            <div class="mc-picker-actions">
                <a class="btn btn-secondary" href="?page=media&tab=upload" target="_blank" rel="noopener">Загрузить новое</a>
                <button type="button" class="btn btn-secondary" onclick="mcPickerClose()">Закрыть</button>
            </div>
        </div>
        <div class="mc-toolbar">
            <input type="search" class="mc-search mc-picker-search" placeholder="Поиск по имени или ID" oninput="mcPickerFilter()">
            <span class="mc-muted"><?= $mediaMultiformatEnabled ? 'Медиафайлов' : 'Изображений' ?>: <?= (int)count($pickerFiles) ?></span>
        </div>
        <?php if (empty($pickerFiles)): ?>
            <div class="mc-empty">Файлы не найдены. Загрузите файл в Media Center.</div>
        <?php else: ?>
            <div class="mc-picker-grid">
                <?php foreach ($pickerFiles as $file):
                    $relative = (string)($file['relative'] ?? '');
                    $mediaId = (string)($file['media_id'] ?? ($file['id_code'] ?? ''));
                    if ($mediaId === '' && $relative !== '') { $mediaId = $mediaIdFallback($relative); }
                    $name = (string)($file['display_name'] ?? ($file['name'] ?? ''));
                    $payloadJson = $mediaPayloadJson($file);
                ?>
                    <?php $isPickerImage = (($file['category'] ?? '') === 'images') && !empty($file['preview_url']); ?>
                    <article class="mc-picker-item" data-name="<?= $h($name . ' ' . $mediaId . ' ' . $relative) ?>">
                        <?php if ($isPickerImage): ?>
                            <button type="button" class="mc-picker-thumb" onclick="mcOpenPreview(<?= $payloadJson ?>)" title="Просмотр">
                                <img src="<?= $h($file['preview_url'] ?? '') ?>" alt="<?= $h($name) ?>">
                            </button>
                        <?php else: ?>
                            <div class="mc-picker-thumb mc-picker-file-icon" aria-hidden="true"><span>📄</span></div>
                        <?php endif; ?>
                        <div class="mc-picker-body">
                            <b title="<?= $h($name) ?>"><?= $h($name) ?></b>
                            <span class="mc-id-chip static"><?= $h($mediaId) ?></span>
                            <span class="mc-muted"><?= $h($file['size_human'] ?? '') ?><?= !empty($file['width']) ? ' · ' . (int)$file['width'] . '×' . (int)$file['height'] : '' ?></span>
                            <button type="button" class="btn btn-primary mc-picker-select" onclick="mcPickerChoose(<?= $payloadJson ?>)">Выбрать</button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div id="mcPreviewModal" class="mc-modal" hidden>
        <div class="mc-modal-backdrop" onclick="mcClosePreview()"></div>
        <div class="mc-modal-box mc-preview-box" role="dialog" aria-modal="true" aria-label="Просмотр изображения">
            <button type="button" class="mc-modal-close" onclick="mcClosePreview()" aria-label="Закрыть">×</button>
            <div class="mc-preview-stage"><img id="mcPreviewImage" src="" alt=""></div>
            <aside class="mc-preview-side">
                <h3 id="mcPreviewName">—</h3>
                <div class="mc-info-list">
                    <div><span>ID</span><b id="mcPreviewId">—</b></div>
                    <div><span>Размер</span><b id="mcPreviewSize">—</b></div>
                    <div><span>Тип</span><b id="mcPreviewType">—</b></div>
                </div>
                <div class="mc-modal-actions"><button type="button" class="btn btn-primary" onclick="mcPickerChooseCurrent()">Выбрать</button><a id="mcPreviewDownload" class="btn btn-secondary" href="#">Скачать</a><button type="button" class="btn btn-secondary" onclick="mcClosePreview()">Закрыть</button></div>
            </aside>
        </div>
    </div>

    <style>
    .sidebar,.top-bar,.page-header{display:none!important}.admin-wrapper{display:block!important}.main-content{margin:0!important;width:100%!important}.page-content{padding:0!important}.mc-picker-shell{max-width:1180px;margin:0 auto;padding:14px;display:grid;gap:14px}.mc-picker-head{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:18px;border:1px solid #e5e7eb;border-radius:18px;background:linear-gradient(135deg,#f8fafc,#eef6ff)}.mc-picker-head h2{margin:.15rem 0}.mc-picker-head p{margin:0;color:#64748b}.mc-picker-actions{display:flex;gap:8px;flex-wrap:wrap}.mc-toolbar{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.mc-search{min-width:min(100%,320px);border:1px solid #cbd5e1;border-radius:12px;padding:10px 12px}.mc-picker-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px}.mc-picker-item{border:1px solid #e5e7eb;border-radius:16px;background:#fff;overflow:hidden;display:grid;min-width:0}.mc-picker-thumb{height:150px;border:0;background:#f8fafc;display:flex;align-items:center;justify-content:center;cursor:pointer}.mc-picker-thumb img{max-width:100%;max-height:100%;object-fit:contain}.mc-picker-body{padding:10px;display:grid;gap:7px;min-width:0}.mc-picker-body b{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.mc-picker-select{width:100%;justify-content:center}.mc-id-chip{display:inline-flex;align-items:center;justify-content:center;width:max-content;border:1px solid #bfdbfe;background:#eff6ff;color:#1e40af;border-radius:999px;padding:4px 9px;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-weight:800;font-size:12px;line-height:1}.mc-muted{color:#64748b;font-size:12px}.mc-empty{padding:24px;border:1px dashed #cbd5e1;border-radius:16px;color:#64748b;text-align:center}.mc-modal[hidden]{display:none}.mc-modal{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:18px}.mc-modal-backdrop{position:absolute;inset:0;background:rgba(15,23,42,.78);backdrop-filter:blur(4px)}.mc-modal-box{position:relative;z-index:1;background:#fff;border-radius:18px;box-shadow:0 24px 90px rgba(0,0,0,.35);max-width:min(1100px,96vw);max-height:94vh;overflow:auto;padding:18px}.mc-preview-box{display:grid;grid-template-columns:minmax(0,1fr) 310px;gap:16px;width:min(1180px,96vw)}.mc-preview-stage{min-height:60vh;background:#0f172a;border-radius:14px;display:flex;align-items:center;justify-content:center;overflow:hidden}.mc-preview-stage img{max-width:100%;max-height:80vh;object-fit:contain}.mc-preview-side{display:grid;gap:12px;align-content:start}.mc-info-list{display:grid;gap:8px}.mc-info-list div{display:grid;grid-template-columns:90px minmax(0,1fr);gap:10px;border:1px solid #e5e7eb;border-radius:12px;padding:10px;background:#f8fafc}.mc-info-list span{color:#64748b;font-size:12px;text-transform:uppercase;font-weight:800}.mc-modal-actions{display:flex;gap:8px;flex-wrap:wrap}.mc-modal-close{position:absolute;top:10px;right:10px;width:36px;height:36px;border:0;border-radius:999px;background:#0f172a;color:#fff;font-size:24px;line-height:1;cursor:pointer}@media(max-width:700px){.mc-picker-head{display:grid}.mc-picker-grid{grid-template-columns:1fr}.mc-picker-thumb{height:46vw;min-height:160px}.mc-modal{padding:10px;align-items:stretch}.mc-modal-box{width:100%;max-height:calc(100vh - 20px);padding:14px}.mc-preview-box{grid-template-columns:1fr}.mc-preview-stage{min-height:44vh}.mc-modal-actions .btn{width:100%;justify-content:center}body{overflow-x:hidden}}
    
.mc-picker-file-icon span{font-size:42px}.mc-actions-line{display:flex;gap:10px;flex-wrap:wrap}.mc-toggle-line{display:flex!important;align-items:flex-start;gap:10px;border:1px solid #e5e7eb;border-radius:14px;background:#f8fafc;padding:12px}.mc-toggle-line input{margin-top:4px}.mc-toggle-line span{display:grid;gap:3px}.mc-toggle-line em{font-style:normal;color:#64748b;font-size:12px}.mc-media-settings-form textarea{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace}.mc-actions{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:7px!important;align-items:center!important;justify-content:stretch!important;width:100%!important;flex-wrap:nowrap!important}.mc-actions form{display:contents!important;margin:0!important}.mc-icon-btn{width:100%!important;min-width:0!important}.mc-action-label{display:none!important}@media(max-width:700px){.mc-actions{grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:6px!important}.mc-icon-btn{height:42px!important;border-radius:12px!important;flex-direction:row!important}.mc-icon-btn svg{width:16px!important;height:16px!important}}
</style>
    <script>
    let mcCurrentPreview = null;
    function mcNormalizePayload(payload){ return Object.assign({id:'',name:'',url:'',download:'',embed:'',size:'',type:'',mime:'',relative:'',physicalName:'',preview:'',isImage:false}, payload || {}); }
    function mcSetText(id, value){ const el = document.getElementById(id); if (el) el.textContent = value || '—'; }
    function mcOpenPreview(payload){ payload = mcNormalizePayload(payload); mcCurrentPreview = payload; const img = document.getElementById('mcPreviewImage'); if (img) { img.src = payload.preview || payload.url || ''; img.alt = payload.name || payload.id || 'media'; } mcSetText('mcPreviewName', payload.name); mcSetText('mcPreviewId', payload.id); mcSetText('mcPreviewSize', payload.size); mcSetText('mcPreviewType', payload.type || payload.mime); const dl = document.getElementById('mcPreviewDownload'); if (dl) dl.href = payload.download || '#'; const modal = document.getElementById('mcPreviewModal'); if (modal) modal.hidden = false; }
    function mcClosePreview(){ const modal = document.getElementById('mcPreviewModal'); if (modal) modal.hidden = true; const img = document.getElementById('mcPreviewImage'); if (img) img.src = ''; }
    function mcPickerFilter(){ const q = (document.querySelector('.mc-picker-search')?.value || '').toLowerCase(); document.querySelectorAll('.mc-picker-item').forEach(row => { row.style.display = !q || String(row.dataset.name || '').toLowerCase().includes(q) ? '' : 'none'; }); }
    function mcPickerChoose(payload){ payload = mcNormalizePayload(payload); const shell = document.querySelector('.mc-picker-shell'); const message = {type:'enix:media-selected', media:payload, target:shell?.dataset.pickerTarget || '', insert:shell?.dataset.pickerInsert || 'image'}; if (window.parent && window.parent !== window) { window.parent.postMessage(message, '*'); } else if (window.opener) { window.opener.postMessage(message, '*'); window.close(); } }
    function mcPickerChooseCurrent(){ if (mcCurrentPreview) mcPickerChoose(mcCurrentPreview); }
    function mcPickerClose(){ if (window.parent && window.parent !== window) { window.parent.postMessage({type:'enix:media-picker-close'}, '*'); } else { window.close(); } }
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { mcClosePreview(); } });
    </script>
    <?php
    return;
}

$fmtBytes = static function (int $bytes): string {
    if ($bytes < 1024) { return $bytes . ' B'; }
    $kb = $bytes / 1024;
    if ($kb < 1024) { return number_format($kb, 1) . ' KB'; }
    $mb = $kb / 1024;
    if ($mb < 1024) { return number_format($mb, 2) . ' MB'; }
    return number_format($mb / 1024, 2) . ' GB';
};

$segmentTotal = 0;
foreach ($segments as $segment) { $segmentTotal += max(0, (int)($segment['count'] ?? 0)); }
$dashParts = [];
$legendItems = [];
foreach ($segments as $segment) {
    $count = max(0, (int)($segment['count'] ?? 0));
    if ($count <= 0 || $segmentTotal <= 0) { continue; }
    $value = round(($count / $segmentTotal) * 100, 2);
    $dashParts[] = $value . ' ' . max(0, 100 - $value);
    $legendItems[] = $segment;
}
?>

<?php if ($error !== ''): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
<?php if ($success !== ''): ?><div class="alert alert-success"><?= $h($success) ?></div><?php endif; ?>
<?php if (isset($_GET['trashed'])): ?><div class="alert alert-success">Файл перенесён в корзину Media Center.</div><?php endif; ?>

<div class="mc-shell">
    <div class="mc-hero">
        <div>
            <div class="mc-kicker">ENIX Media Center</div>
            <h2>Центр управления медиафайлами</h2>
            <p>Библиотека, загрузка, использование, оптимизация, безопасность, корзина и журнал в одном отдельном модуле. Вкладка «Настройки → Изображения» остаётся источником глобальных правил обработки.</p>
        </div>
        <div class="mc-hero-actions">
            <a class="btn btn-primary" href="?page=media&tab=upload">Загрузить файлы</a>
            <a class="btn btn-secondary" href="?page=settings#images">Настройки изображений</a>
            <a class="btn btn-secondary" href="?page=media&action=stats">Статистика скачиваний</a>
        </div>
    </div>

    <nav class="mc-tabs">
        <?php foreach ($tabs as $tab): $key = (string)($tab['key'] ?? 'overview'); ?>
            <a class="mc-tab <?= $activeTab === $key ? 'active' : '' ?>" href="?page=media&tab=<?= $h($key) ?>"><?= $h($tab['title'] ?? $key) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($activeTab === 'overview'): ?>
        <section class="mc-overview-grid">
            <div class="mc-card mc-donut-card">
                <div class="mc-card-head"><span>Состав хранилища</span><h3>Медиа по типам</h3></div>
                <div class="mc-donut-wrap">
                    <svg viewBox="0 0 42 42" class="mc-donut" aria-label="Диаграмма типов файлов">
                        <circle class="mc-donut-bg" cx="21" cy="21" r="15.9155"></circle>
                        <?php $offset = 25; foreach ($segments as $segment):
                            $count = max(0, (int)($segment['count'] ?? 0));
                            if ($segmentTotal <= 0 || $count <= 0) { continue; }
                            $value = ($count / $segmentTotal) * 100;
                        ?>
                            <circle class="mc-donut-seg" cx="21" cy="21" r="15.9155" stroke="<?= $h($segment['color'] ?? '#64748b') ?>" stroke-dasharray="<?= number_format($value, 2, '.', '') ?> <?= number_format(100 - $value, 2, '.', '') ?>" stroke-dashoffset="<?= number_format($offset, 2, '.', '') ?>"></circle>
                        <?php $offset -= $value; endforeach; ?>
                        <text x="21" y="20" class="mc-donut-num"><?= (int)($stats['total'] ?? 0) ?></text>
                        <text x="21" y="24" class="mc-donut-label">файлов</text>
                    </svg>
                    <div class="mc-legend">
                        <?php foreach ($segments as $segment): ?>
                            <div><i style="background:<?= $h($segment['color'] ?? '#64748b') ?>"></i><span><?= $h($segment['label'] ?? '') ?></span><b><?= (int)($segment['count'] ?? 0) ?></b></div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="mc-index-grid">
                <div class="mc-index-card"><span>Состояние медиа</span><strong><?= (int)($stats['health_index'] ?? 100) ?>%</strong><em>безопасность + целостность</em></div>
                <div class="mc-index-card"><span>Оптимизация</span><strong><?= (int)($stats['optimization_index'] ?? 100) ?>%</strong><em>размеры, WebP, превью</em></div>
                <div class="mc-index-card"><span>Использование</span><strong><?= (int)($stats['usage_index'] ?? 100) ?>%</strong><em>где найден файл</em></div>
                <div class="mc-index-card"><span>Безопасность</span><strong><?= (int)($stats['security_index'] ?? 100) ?>%</strong><em>расширения и SVG</em></div>
            </div>
        </section>

        <section class="mc-stat-grid">
            <div class="mc-stat"><span>Всего</span><strong><?= (int)($stats['total'] ?? 0) ?></strong><em><?= $h($stats['size_human'] ?? '0 B') ?></em></div>
            <div class="mc-stat"><span>Изображения</span><strong><?= (int)($stats['images'] ?? 0) ?></strong><em>WebP нет: <?= (int)($stats['webp_missing'] ?? 0) ?></em></div>
            <div class="mc-stat"><span>Не используется</span><strong><?= (int)($stats['unused'] ?? 0) ?></strong><em>проверить перед корзиной</em></div>
            <div class="mc-stat"><span>Требует внимания</span><strong><?= (int)($stats['attention'] ?? 0) + (int)($stats['danger'] ?? 0) ?></strong><em>без автоудаления</em></div>
            <div class="mc-stat"><span>Корзина</span><strong><?= (int)($stats['trash_count'] ?? 0) ?></strong><em><?= $h($stats['trash_size_human'] ?? '0 B') ?></em></div>
        </section>

        <section class="mc-two-col">
            <div class="mc-card">
                <div class="mc-card-head"><span>Что происходит сейчас</span><h3>Рабочее состояние</h3></div>
                <div class="mc-activity-list">
                    <?php foreach ($activity as $item): ?>
                        <div class="mc-activity <?= $h($item['state'] ?? 'ok') ?>"><span><?= $h($item['label'] ?? '') ?></span><b><?= $h($item['value'] ?? '') ?></b></div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="mc-card">
                <div class="mc-card-head"><span>Тонкие места</span><h3>Что проверить</h3></div>
                <?php if (empty($issues)): ?>
                    <div class="mc-empty">Критичных замечаний по медиа-хранилищу не найдено.</div>
                <?php else: ?>
                    <div class="mc-issue-list">
                        <?php foreach ($issues as $issue): ?>
                            <article class="mc-issue <?= $h($issue['level'] ?? 'info') ?>">
                                <b><?= $h($issue['title'] ?? '') ?></b>
                                <p><?= $h($issue['text'] ?? '') ?></p>
                                <small><?= $h($issue['solution'] ?? '') ?></small>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="mc-card">
            <div class="mc-card-head"><span>Последние</span><h3>Недавние медиа</h3></div>
            <?php $list = $recentFiles; include __DIR__ . '/_media_grid.php'; ?>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'library'): ?>
        <section class="mc-card">
            <div class="mc-card-head"><span>Библиотека</span><h3>Файлы uploads</h3></div>
            <div class="mc-filter-row">
                <?php foreach ($typeCounts as $key => $count): ?>
                    <button type="button" class="mc-filter" data-filter="<?= $h($key) ?>"><?= $h(['all'=>'Все','images'=>'Изображения','videos'=>'Видео','documents'=>'Документы','archives'=>'Архивы','unused'=>'Не используется','attention'=>'Внимание'][$key] ?? $key) ?> <b><?= (int)$count ?></b></button>
                <?php endforeach; ?>
                <input type="search" class="form-control mc-search" placeholder="Поиск по имени или ID" oninput="mcFilterMedia()">
            </div>
            <?php $list = $mcFiles; include __DIR__ . '/_media_grid.php'; ?>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'upload'): ?>
        <section class="mc-two-col">
            <div class="mc-card">
                <div class="mc-card-head"><span>Локальная загрузка</span><h3>Загрузить в медиатеку</h3></div>
                <form method="post" enctype="multipart/form-data" class="mc-upload-box">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <label class="mc-dropzone">
                        <input type="file" name="media_files[]" multiple<?= $mediaUploadAccept ?>>
                        <strong>Перетащи файлы сюда или нажми для выбора</strong>
                        <span>По умолчанию разрешены только изображения. Документы, PDF, Word, TXT, видео и архивы доступны после включения мультиформатности во вкладке «Настройки» Media Center.</span>
                    </label>
                    <button type="submit" name="upload_media" value="1" class="btn btn-primary">Загрузить в Media Center</button>
                </form>
            </div>
            <div class="mc-card">
                <div class="mc-card-head"><span>Внешний хостинг</span><h3>Отправить изображение</h3></div>
                <form method="post" enctype="multipart/form-data" class="mc-form-grid">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <label>Изображение<input type="file" name="external_image" accept="image/*" class="form-control"></label>
                    <label>API endpoint<input type="text" name="external_endpoint" class="form-control" value="<?= $h($externalEndpoint) ?>"></label>
                    <label>Поле файла<input type="text" name="external_file_field" class="form-control" value="<?= $h($externalFileField) ?>"></label>
                    <label>Поле API ключа<input type="text" name="external_api_key_field" class="form-control" value="<?= $h($externalApiKeyField) ?>"></label>
                    <label>API ключ<input type="text" name="external_api_key" class="form-control" value="<?= $h($externalApiKey) ?>"></label>
                    <button type="submit" name="upload_external" value="1" class="btn btn-secondary">Отправить на внешний сервис</button>
                </form>
                <?php if (!empty($externalResult['url'])): ?>
                    <div class="mc-copy-result">
                        <b>Внешняя ссылка получена</b>
                        <span class="mc-muted">URL скрыт из основного интерфейса и доступен только в техническом блоке.</span>
                        <details class="mc-tech-details"><summary>Технически</summary><code><?= $h($externalResult['url']) ?></code></details>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'folders'): ?>
        <section class="mc-card">
            <div class="mc-card-head"><span>Физические папки</span><h3>Структура uploads</h3></div>
            <div class="table-wrapper"><table class="data-table"><thead><tr><th>Папка</th><th>Файлов</th><th>Размер</th><th>Назначение</th></tr></thead><tbody>
                <?php foreach ($folderMap as $folder => $row): ?>
                    <tr><td><code><?= $h($folder) ?></code></td><td><?= (int)($row['count'] ?? 0) ?></td><td><?= $h($fmtBytes((int)($row['size'] ?? 0))) ?></td><td><?= str_starts_with($folder, 'media/') ? 'Media Center' : 'Существующее хранилище / legacy' ?></td></tr>
                <?php endforeach; ?>
            </tbody></table></div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'usage'): ?>
        <section class="mc-card">
            <div class="mc-card-head"><span>Использование файлов</span><h3>Где найден файл</h3></div>
            <div class="table-wrapper"><table class="data-table"><thead><tr><th>Файл</th><th>Статус</th><th>Где используется</th><th>Действия</th></tr></thead><tbody>
                <?php foreach ($mcFiles as $file): $usage = (array)($file['usage'] ?? []); ?>
                    <tr class="mc-row" data-name="<?= $h(($file['name'] ?? '') . ' ' . ($file['relative'] ?? '')) ?>" data-type="<?= $h($file['category'] ?? 'other') ?>" data-used="<?= !empty($file['used']) ? '1' : '0' ?>" data-security="<?= $h($file['security_status'] ?? 'ok') ?>">
                        <td><?= $mediaIdentityHtml($file) ?></td>
                        <td><span class="mc-pill <?= !empty($file['used']) ? 'ok' : 'idle' ?>"><?= $h($file['usage_label'] ?? '') ?></span></td>
                        <td>
                            <?php if (empty($usage)): ?>—<?php else: ?>
                                <?php foreach (array_slice($usage, 0, 5) as $u): ?><div><b><?= $h($u['source'] ?? '') ?></b> · <?= $h($u['title'] ?? '') ?></div><?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td><?php $one = $file; include __DIR__ . '/_media_actions.php'; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody></table></div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'optimization'): ?>
        <section class="mc-two-col">
            <div class="mc-card">
                <div class="mc-card-head"><span>Оптимизация</span><h3>WebP и превью</h3></div>
                <p class="mc-muted">Media Center использует правила из «Настройки → Изображения». Оригиналы не удаляются. Варианты создаются в служебной папке <code>uploads/media/_variants</code> и не показываются как отдельные файлы библиотеки.</p>
                <form method="post" class="mc-inline-form">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="media_center_action" value="create_webp_batch">
                    <button class="btn btn-primary" onclick="return confirm('Создать недостающие WebP для первых 30 подходящих изображений?');">Создать недостающие WebP</button>
                </form>
            </div>
            <div class="mc-card">
                <div class="mc-card-head"><span>Тяжёлые файлы</span><h3>Кандидаты на оптимизацию</h3></div>
                <?php $list = array_slice($largeFiles, 0, 12); include __DIR__ . '/_media_grid.php'; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'security'): ?>
        <section class="mc-card">
            <div class="mc-card-head"><span>Безопасность</span><h3>Проверка uploads</h3></div>
            <div class="mc-security-actions">
                <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="media_center_action" value="protect_uploads"><button class="btn btn-primary">Защитить uploads/.htaccess</button></form>
                <div class="mc-muted">Проверяются опасные расширения, двойные расширения, SVG с JavaScript/HTML, MIME-несоответствия и отсутствие .htaccess.</div>
            </div>
            <?php if (empty($securityFiles)): ?>
                <div class="mc-empty">Подозрительных файлов не найдено.</div>
            <?php else: ?>
                <div class="table-wrapper"><table class="data-table"><thead><tr><th>Файл</th><th>Статус</th><th>Причина</th><th>Действия</th></tr></thead><tbody>
                    <?php foreach ($securityFiles as $file): ?>
                        <tr><td><?= $mediaIdentityHtml($file) ?></td><td><span class="mc-pill <?= $h($file['security_status'] ?? 'attention') ?>"><?= $h($file['security_label'] ?? '') ?></span></td><td><?= $h($file['security']['reason'] ?? '') ?></td><td><?php $one = $file; include __DIR__ . '/_media_actions.php'; ?></td></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'trash'): ?>
        <section class="mc-card">
            <div class="mc-card-head"><span>Корзина</span><h3>Безопасное удаление</h3></div>
            <div class="mc-security-actions">
                <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="media_center_action" value="empty_trash"><button class="btn btn-secondary" onclick="return confirm('Очистить корзину Media Center навсегда?');">Очистить корзину</button></form>
                <div class="mc-muted">Обычное удаление переносит файлы сюда. Восстановление возвращает файл в исходный путь или в безопасный restored-путь при конфликте.</div>
            </div>
            <?php if (empty($trash)): ?>
                <div class="mc-empty">Корзина пуста.</div>
            <?php else: ?>
                <div class="table-wrapper"><table class="data-table"><thead><tr><th>Файл</th><th>Размер</th><th>Удалён</th><th>Действия</th></tr></thead><tbody>
                    <?php foreach ($trash as $item): ?>
                        <?php
                        $trashRelative = (string)($item['original_relative'] ?? ($item['relative'] ?? ''));
                        $trashId = $trashRelative !== '' ? $mediaIdFallback($trashRelative) : '';
                        ?>
                        <tr><td><div class="mc-file-cell"><b><?= $h($item['name'] ?? '') ?></b><?php if ($trashId !== ''): ?><span class="mc-id-chip static"><?= $h($trashId) ?></span><?php endif; ?><details class="mc-tech-details"><summary>Технически</summary><div><b>В корзине:</b> <code><?= $h($item['relative'] ?? '') ?></code></div><div><b>Исходный путь:</b> <code><?= $h($item['original_relative'] ?? '') ?></code></div></details></div></td><td><?= $h($item['size_human'] ?? '') ?></td><td><?= $h($item['deleted_at'] ?? '') ?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="media_center_action" value="restore_trash"><input type="hidden" name="trash_token" value="<?= $h($item['token'] ?? '') ?>"><button class="badge-action badge-action-edit">Восстановить</button></form></td></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'journal'): ?>
        <section class="mc-card">
            <div class="mc-card-head"><span>Журнал</span><h3>Действия Media Center</h3></div>
            <?php if (empty($audit)): ?><div class="mc-empty">Журнал пока пуст.</div><?php else: ?>
                <div class="table-wrapper"><table class="data-table"><thead><tr><th>Дата</th><th>Действие</th><th>Файл</th><th>Пользователь</th></tr></thead><tbody>
                    <?php foreach ($audit as $row): ?><tr><td><?= $h($row['at'] ?? '') ?></td><td><?= $h($row['action'] ?? '') ?></td><td><code><?= $h($row['file'] ?? '') ?></code></td><td><?= $h($row['user'] ?? '') ?></td></tr><?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($activeTab === 'settings'): ?>

<section class="mc-card">
    <div class="mc-card-head"><span>Настройки</span><h3>Режимы загрузки Media Center</h3></div>
    <div class="mc-settings-grid">
        <div><span>Текущий режим</span><b><?= $mediaMultiformatEnabled ? 'мультиформатный' : 'только изображения' ?></b></div>
        <div><span>Макс. вес файла</span><b><?= (int)($settingsSummary['max_upload_mb'] ?? 20) ?> MB</b></div>
        <div><span>Auto WebP</span><b><?= !empty($settingsSummary['auto_webp']) ? 'включено' : 'выключено' ?></b></div>
        <div><span>Превью</span><b><?= !empty($settingsSummary['create_thumbnails']) ? 'включены' : 'выключены' ?></b></div>
        <div><span>SVG</span><b><?= !empty($settingsSummary['allow_svg']) ? 'разрешён' : 'запрещён' ?></b></div>
        <div><span>Корзина</span><b><?= (int)($settingsSummary['trash_retention_days'] ?? 30) ?> дней</b></div>
    </div>
    <form method="post" class="mc-form-grid mc-media-settings-form">
        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
        <input type="hidden" name="media_center_action" value="save_media_center_settings">
        <label class="mc-toggle-line">
            <input type="checkbox" name="media_multiformat_enabled" value="1" <?= $mediaMultiformatEnabled ? 'checked' : '' ?>>
            <span><b>Включить мультиформатность</b><em>После включения можно загружать документы, PDF, Word, TXT, видео, аудио и архивы из безопасного списка.</em></span>
        </label>
        <label>Разрешённые расширения в мультиформатном режиме
            <textarea name="media_multiformat_extensions" class="form-control" rows="3"><?= $h($mediaMultiformatExtensions) ?></textarea>
        </label>
        <label>Максимальный размер файла, MB
            <input type="number" name="files_max_upload_mb" class="form-control" min="1" max="2048" value="<?= (int)($settingsSummary['max_upload_mb'] ?? 20) ?>">
        </label>
        <div class="mc-actions-line">
            <button type="submit" class="btn btn-primary">Сохранить настройки Media Center</button>
            <a class="btn btn-secondary" href="?page=settings#images">Настройки → Изображения</a>
        </div>
    </form>
    <p class="mc-muted">Media Center остаётся медиа-хранилищем CMS. Если мультиформатность выключена, загрузка ограничена изображениями: JPG, PNG, WEBP, GIF, SVG и близкими форматами.</p>
</section>
    <?php endif; ?>
</div>

<div id="mcPreviewModal" class="mc-modal mc-preview-modal" hidden>
    <div class="mc-modal-backdrop" onclick="mcClosePreview()"></div>
    <section class="mc-modal-box mc-preview-box" role="dialog" aria-modal="true" aria-labelledby="mcPreviewTitle">
        <button type="button" class="mc-modal-close" onclick="mcClosePreview()" aria-label="Закрыть">×</button>
        <div class="mc-preview-stage"><img id="mcPreviewImage" src="" alt=""></div>
        <div class="mc-preview-side">
            <h3 id="mcPreviewTitle">Просмотр изображения</h3>
            <div class="mc-info-list">
                <div><span>Файл</span><b id="mcPreviewName"></b></div>
                <div><span>ID</span><b id="mcPreviewId"></b></div>
                <div><span>Размер</span><b id="mcPreviewSize"></b></div>
                <div><span>Тип</span><b id="mcPreviewType"></b></div>
            </div>
            <div class="mc-modal-actions">
                <a id="mcPreviewDownload" class="btn btn-primary" href="#">Скачать</a>
                <button type="button" class="btn btn-secondary" onclick="mcClosePreview()">Закрыть</button>
            </div>
        </div>
    </section>
</div>
<style>
.mc-shell{display:grid;gap:16px}.mc-hero{display:flex;justify-content:space-between;gap:16px;align-items:center;padding:18px;border:1px solid #dbeafe;background:linear-gradient(135deg,#eff6ff,#f8fafc);border-radius:18px}.mc-kicker{font-weight:800;color:#2563eb;text-transform:uppercase;font-size:12px;letter-spacing:.08em}.mc-hero h2{margin:4px 0 6px;font-size:24px}.mc-hero p{margin:0;color:#475569;max-width:820px;line-height:1.5}.mc-hero-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}.mc-tabs{display:flex;gap:8px;overflow-x:auto;padding:4px 0}.mc-tab{white-space:nowrap;text-decoration:none;border:1px solid #e5e7eb;background:#fff;color:#334155;padding:9px 12px;border-radius:999px;font-weight:700;font-size:13px}.mc-tab.active{background:#1e3a8a;color:#fff;border-color:#1e3a8a}.mc-overview-grid{display:grid;grid-template-columns:minmax(320px,1fr) minmax(320px,1fr);gap:16px}.mc-card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:16px;box-shadow:0 8px 24px rgba(15,23,42,.04)}.mc-card-head{display:flex;flex-direction:column;gap:2px;margin-bottom:14px}.mc-card-head span{color:#64748b;font-size:12px;text-transform:uppercase;font-weight:800;letter-spacing:.08em}.mc-card-head h3{margin:0;font-size:18px}.mc-donut-wrap{display:grid;grid-template-columns:220px 1fr;gap:18px;align-items:center}.mc-donut{width:220px;height:220px;transform:rotate(-90deg)}.mc-donut-bg{fill:none;stroke:#e5e7eb;stroke-width:4}.mc-donut-seg{fill:none;stroke-width:4;stroke-linecap:round}.mc-donut-num{font-size:7px;font-weight:800;fill:#0f172a;text-anchor:middle;transform:rotate(90deg);transform-origin:21px 21px}.mc-donut-label{font-size:3px;fill:#64748b;text-anchor:middle;transform:rotate(90deg);transform-origin:21px 21px}.mc-legend{display:grid;gap:8px}.mc-legend div{display:grid;grid-template-columns:12px 1fr auto;gap:8px;align-items:center}.mc-legend i{width:12px;height:12px;border-radius:50%;display:block}.mc-index-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.mc-index-card,.mc-stat{border:1px solid #e5e7eb;border-radius:14px;padding:14px;background:#f8fafc;display:grid;gap:5px}.mc-index-card span,.mc-stat span{color:#64748b;font-size:13px}.mc-index-card strong,.mc-stat strong{font-size:30px;color:#0f172a}.mc-index-card em,.mc-stat em{font-style:normal;color:#64748b;font-size:12px}.mc-stat-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px}.mc-two-col{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px}.mc-activity-list,.mc-issue-list{display:grid;gap:8px}.mc-activity{display:flex;justify-content:space-between;gap:12px;border:1px solid #e5e7eb;border-radius:12px;padding:10px 12px}.mc-activity.ok{background:#f0fdf4;border-color:#bbf7d0}.mc-activity.attention{background:#fffbeb;border-color:#fde68a}.mc-activity.idle{background:#f8fafc}.mc-issue{border:1px solid #e5e7eb;border-radius:12px;padding:12px;background:#f8fafc}.mc-issue p{margin:5px 0;color:#475569}.mc-issue small{color:#64748b}.mc-issue.danger{background:#fef2f2;border-color:#fecaca}.mc-issue.attention{background:#fffbeb;border-color:#fde68a}.mc-empty{padding:16px;border:1px dashed #cbd5e1;border-radius:12px;color:#64748b;background:#f8fafc}.mc-filter-row{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}.mc-filter{border:1px solid #e5e7eb;background:#fff;border-radius:999px;padding:8px 10px;cursor:pointer}.mc-filter.active{background:#1e3a8a;color:#fff}.mc-search{max-width:320px}.mc-media-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:12px}.mc-media-item{border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;background:#fff}.mc-media-preview{height:150px;background:#f8fafc;display:flex;align-items:center;justify-content:center;color:#64748b;text-decoration:none}.mc-media-preview img{max-width:100%;max-height:100%;object-fit:contain}.mc-file-icon{font-size:38px}.mc-media-body{padding:11px;display:grid;gap:7px}.mc-media-name{font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.mc-media-meta{color:#64748b;font-size:12px;line-height:1.4}.mc-media-actions,.mc-actions{display:flex;gap:6px;flex-wrap:wrap}.mc-pill{display:inline-flex;padding:4px 8px;border-radius:999px;background:#f1f5f9;color:#475569;font-weight:700;font-size:12px}.mc-pill.ok{background:#dcfce7;color:#166534}.mc-pill.idle{background:#f1f5f9;color:#475569}.mc-pill.attention{background:#fef3c7;color:#92400e}.mc-pill.danger{background:#fee2e2;color:#991b1b}.mc-upload-box,.mc-form-grid{display:grid;gap:12px}.mc-dropzone{border:2px dashed #93c5fd;background:#eff6ff;border-radius:16px;padding:24px;text-align:center;display:grid;gap:8px;cursor:pointer}.mc-dropzone input{display:none}.mc-dropzone span,.mc-muted{color:#64748b;line-height:1.5}.mc-copy-result{margin-top:12px;border:1px solid #e5e7eb;background:#f8fafc;border-radius:12px;padding:12px;display:grid;gap:8px}.mc-security-actions{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-bottom:14px}.mc-inline-form{display:flex;gap:10px;flex-wrap:wrap}.mc-settings-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:14px}.mc-settings-grid div{padding:14px;border:1px solid #e5e7eb;border-radius:14px;background:#f8fafc;display:grid;gap:5px}.mc-settings-grid span{color:#64748b}.mc-settings-grid b{font-size:18px}.data-table code{white-space:normal;word-break:break-all}@media(max-width:1100px){.mc-hero,.mc-two-col,.mc-overview-grid{grid-template-columns:1fr;display:grid}.mc-stat-grid,.mc-index-grid,.mc-settings-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.mc-donut-wrap{grid-template-columns:1fr}.mc-donut{margin:auto}}@media(max-width:640px){.mc-stat-grid,.mc-index-grid,.mc-settings-grid{grid-template-columns:1fr}.mc-hero-actions{justify-content:flex-start}.mc-media-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.mc-media-preview{height:120px}.mc-card{padding:12px}.mc-hero{padding:14px}}

.mc-file-cell{display:grid;gap:6px;min-width:0}.mc-id-chip{display:inline-flex;align-items:center;justify-content:center;width:max-content;border:1px solid #bfdbfe;background:#eff6ff;color:#1e40af;border-radius:999px;padding:4px 9px;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-weight:800;font-size:12px;line-height:1}.mc-id-chip.static{cursor:default}.mc-tech-details{font-size:12px;color:#64748b}.mc-tech-details summary{cursor:pointer;width:max-content;max-width:100%;color:#475569;font-weight:700}.mc-tech-details code{display:inline-block;max-width:100%;white-space:normal;overflow-wrap:anywhere;word-break:break-word;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;padding:2px 5px}.mc-actions{display:flex;gap:7px;flex-wrap:wrap;align-items:center;justify-content:center}.mc-actions form{margin:0}.mc-icon-btn{width:44px;height:36px;display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:11px;text-decoration:none;cursor:pointer;color:#fff;background:#475569;box-shadow:0 4px 12px rgba(15,23,42,.10);transition:transform .12s ease,opacity .12s ease}.mc-icon-btn:hover{transform:translateY(-1px);opacity:.92}.mc-icon-download{background:#1e3a8a}.mc-icon-delete{background:#dc2626}.mc-icon-open{background:#334155}.mc-icon-replace{background:#7c3aed}.mc-replace-input{display:none!important}.mc-preview-button{border:0;width:100%;cursor:pointer}.mc-media-item{min-width:0}.mc-media-body{min-width:0}.mc-media-meta{display:grid;gap:5px;min-width:0}.mc-modal[hidden]{display:none}.mc-modal{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:18px}.mc-modal-backdrop{position:absolute;inset:0;background:rgba(15,23,42,.78);backdrop-filter:blur(4px)}.mc-modal-box{position:relative;z-index:1;background:#fff;border-radius:18px;box-shadow:0 24px 90px rgba(0,0,0,.35);max-width:min(1100px,96vw);max-height:94vh;overflow:auto;padding:18px}.mc-preview-box{display:grid;grid-template-columns:minmax(0,1fr) 310px;gap:16px;width:min(1180px,96vw)}.mc-preview-stage{min-height:60vh;background:#0f172a;border-radius:14px;display:flex;align-items:center;justify-content:center;overflow:hidden}.mc-preview-stage img{max-width:100%;max-height:80vh;object-fit:contain}.mc-preview-side{display:grid;gap:12px;align-content:start}.mc-preview-side h3{margin:0}.mc-info-list{display:grid;gap:8px}.mc-info-list div{display:grid;grid-template-columns:90px minmax(0,1fr);gap:10px;border:1px solid #e5e7eb;border-radius:12px;padding:10px;background:#f8fafc}.mc-info-list span{color:#64748b;font-size:12px;text-transform:uppercase;font-weight:800}.mc-info-list b{min-width:0;overflow-wrap:anywhere}.mc-modal-actions{display:flex;gap:8px;flex-wrap:wrap}.mc-modal-close{position:absolute;top:10px;right:10px;width:36px;height:36px;border:0;border-radius:999px;background:#0f172a;color:#fff;font-size:24px;line-height:1;cursor:pointer}.mc-copy-result .mc-muted{font-size:13px}.mc-shell,.mc-card,.mc-media-grid,.table-wrapper{max-width:100%;min-width:0}@media(max-width:700px){.mc-media-grid{grid-template-columns:1fr!important}.mc-actions{gap:7px;justify-content:center}.mc-icon-btn{width:clamp(54px,18vw,72px);height:42px;border-radius:12px}.mc-modal{padding:10px;align-items:stretch}.mc-modal-box{width:100%;max-height:calc(100vh - 20px);padding:14px}.mc-preview-box{grid-template-columns:1fr}.mc-preview-stage{min-height:44vh}.mc-info-list div{grid-template-columns:1fr}.mc-modal-actions .btn{width:100%;justify-content:center}.table-wrapper{overflow:visible!important}.mc-card .data-table{display:block;width:100%;min-width:0}.mc-card .data-table thead{display:none}.mc-card .data-table tbody,.mc-card .data-table tr,.mc-card .data-table td{display:block;width:100%;box-sizing:border-box}.mc-card .data-table tr{border:1px solid #e5e7eb;border-radius:14px;margin:0 0 10px;padding:10px;background:#fff}.mc-card .data-table td{border:0!important;padding:7px 0!important;overflow-wrap:anywhere}.mc-tabs{scrollbar-width:none}.mc-tabs::-webkit-scrollbar{display:none}}

.mc-action-label{display:none}.mc-info-list div{min-width:0}@media(max-width:700px){.mc-action-label{display:block;font-size:9px;line-height:1;font-weight:800}.mc-icon-btn{width:clamp(56px,18vw,72px)!important;height:46px!important;border-radius:13px!important;flex-direction:column;gap:2px}.mc-actions{gap:8px!important;justify-content:center!important}.mc-icon-btn svg{width:15px;height:15px}}


.mc-picker-file-icon span{font-size:42px}.mc-actions-line{display:flex;gap:10px;flex-wrap:wrap}.mc-toggle-line{display:flex!important;align-items:flex-start;gap:10px;border:1px solid #e5e7eb;border-radius:14px;background:#f8fafc;padding:12px}.mc-toggle-line input{margin-top:4px}.mc-toggle-line span{display:grid;gap:3px}.mc-toggle-line em{font-style:normal;color:#64748b;font-size:12px}.mc-media-settings-form textarea{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace}.mc-actions{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:7px!important;align-items:center!important;justify-content:stretch!important;width:100%!important;flex-wrap:nowrap!important}.mc-actions form{display:contents!important;margin:0!important}.mc-icon-btn{width:100%!important;min-width:0!important}.mc-action-label{display:none!important}@media(max-width:700px){.mc-actions{grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:6px!important}.mc-icon-btn{height:42px!important;border-radius:12px!important;flex-direction:row!important}.mc-icon-btn svg{width:16px!important;height:16px!important}}
</style>

<script>
let mcActiveFilter = 'all';
document.querySelectorAll('.mc-filter').forEach(btn => btn.addEventListener('click', () => { mcActiveFilter = btn.dataset.filter || 'all'; document.querySelectorAll('.mc-filter').forEach(b => b.classList.remove('active')); btn.classList.add('active'); mcFilterMedia(); }));
function mcFilterMedia(){
    const q = (document.querySelector('.mc-search')?.value || '').toLowerCase();
    document.querySelectorAll('.mc-row,.mc-media-item').forEach(row => {
        const name = (row.dataset.name || '').toLowerCase();
        const type = row.dataset.type || 'other';
        const used = row.dataset.used || '0';
        const security = row.dataset.security || 'ok';
        let ok = !q || name.includes(q);
        if (mcActiveFilter === 'images') ok = ok && type === 'images';
        if (mcActiveFilter === 'videos') ok = ok && type === 'videos';
        if (mcActiveFilter === 'documents') ok = ok && type === 'documents';
        if (mcActiveFilter === 'archives') ok = ok && type === 'archives';
        if (mcActiveFilter === 'unused') ok = ok && used === '0';
        if (mcActiveFilter === 'attention') ok = ok && security !== 'ok';
        row.style.display = ok ? '' : 'none';
    });
}
let mcCurrentPreview = null;
function mcNormalizePayload(payload){ return Object.assign({id:'',name:'',url:'',download:'',size:'',type:'',mime:'',relative:'',physicalName:'',preview:'',isImage:false}, payload || {}); }
function mcAbsoluteMediaUrl(url) { const raw = String(url || ''); if (!raw) return ''; if (/^https?:\/\//i.test(raw)) return raw; if (raw.startsWith('/')) return (window.location.origin || '') + raw; return (window.location.origin || '') + '/' + raw.replace(/^\.\.\//, '').replace(/^\//, ''); }
function mcSetText(id, value){ const el = document.getElementById(id); if (el) el.textContent = value || '—'; }
function mcOpenPreview(payload){ payload = mcNormalizePayload(payload); mcCurrentPreview = payload; const img = document.getElementById('mcPreviewImage'); if (img) { img.src = payload.preview || payload.url || ''; img.alt = payload.name || payload.id || 'media'; } mcSetText('mcPreviewName', payload.name); mcSetText('mcPreviewId', payload.id); mcSetText('mcPreviewSize', payload.size); mcSetText('mcPreviewType', payload.type || payload.mime); const dl = document.getElementById('mcPreviewDownload'); if (dl) dl.href = payload.download || mcAbsoluteMediaUrl(payload.url) || '#'; const modal = document.getElementById('mcPreviewModal'); if (modal) modal.hidden = false; }
function mcClosePreview(){ const modal = document.getElementById('mcPreviewModal'); if (modal) modal.hidden = true; const img = document.getElementById('mcPreviewImage'); if (img) img.src = ''; }
function mcOpenReplace(inputId){ const input = document.getElementById(inputId); if (input) input.click(); }
function mcConfirmReplace(input){ if (!input || !input.files || !input.files.length) return; if (confirm('Заменить текущий файл выбранным? ID останется прежним, URL останется скрытым.')) { input.form.submit(); } else { input.value = ''; } }
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { mcClosePreview(); } });

</script>

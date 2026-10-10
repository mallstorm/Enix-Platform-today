<?php
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$stats = is_array($stats ?? null) ? $stats : [];
$sources = is_array($sources ?? null) ? $sources : [];
$inbox = is_array($inbox ?? null) ? $inbox : [];
$logs = is_array($logs ?? null) ? $logs : [];
$queue = is_array($queue ?? null) ? $queue : [];
$rules = is_array($rules ?? null) ? $rules : [];
$notifications = is_array($notifications ?? null) ? $notifications : [];
$autoimport = is_array($autoimport ?? null) ? $autoimport : [];
$flow_doctor = is_array($flow_doctor ?? null) ? $flow_doctor : [];
$settings = is_array($settings ?? null) ? $settings : [];
$categories = is_array($categories ?? null) ? $categories : [];
$diagnostics = is_array($diagnostics ?? null) ? $diagnostics : null;
$preview = is_array($preview ?? null) ? $preview : null;
$crawler_probe = is_array($crawler_probe ?? null) ? $crawler_probe : null;
$rules_preview = is_array($rules_preview ?? null) ? $rules_preview : null;
$spider_probe = is_array($spider_probe ?? null) ? $spider_probe : null;
$icrawl = is_array($icrawl ?? null) ? $icrawl : [];
$icrawl_report = is_array($icrawl['report'] ?? null) ? $icrawl['report'] : null;
$icrawl_recent = is_array($icrawl['recent'] ?? null) ? $icrawl['recent'] : [];
$section = (string)($section ?? ($_GET['section'] ?? ''));
$readiness = is_array($readiness ?? null) ? $readiness : [];
$flash = is_array($flash ?? null) ? $flash : null;
$csrf = (string)($csrf_token ?? '');
$editId = (int)($_GET['edit_source'] ?? 0);
$editSource = null;
foreach ($sources as $s) { if ((int)($s['id'] ?? 0) === $editId) { $editSource = $s; break; } }
$srcValue = static function(array $src, string $key, $default = '') { return $src[$key] ?? $default; };
$logSummary = static function($json): string {
    $data = is_string($json) ? json_decode($json, true) : (is_array($json) ? $json : null);
    if (!is_array($data)) { return trim((string)$json); }
    $parts = [];
    foreach ([
        'items_found'=>'найдено', 'imported'=>'импорт', 'created'=>'создано', 'updated'=>'обновлено',
        'published'=>'опубликовано', 'scheduled'=>'запланировано', 'duplicates'=>'дубли', 'errors'=>'ошибки',
        'images'=>'картинки', 'duration_ms'=>'время, мс'
    ] as $key=>$label) { if (array_key_exists($key, $data)) { $parts[] = $label . ': ' . (is_scalar($data[$key]) ? $data[$key] : json_encode($data[$key], JSON_UNESCAPED_UNICODE)); } }
    if (!$parts && isset($data['message'])) { $parts[] = (string)$data['message']; }
    return $parts ? implode(' · ', $parts) : 'Технические детали доступны в раскрытии.';
};

$inboxQuality = static function(array $row): array {
    $payload = json_decode((string)($row['raw_payload_json'] ?? ''), true);
    $payload = is_array($payload) ? $payload : [];
    $score = (int)($payload['extract_score'] ?? $payload['quality_score'] ?? 0);
    $hasImage = trim((string)($row['image_media_id'] ?? $row['image_url'] ?? $payload['image_url'] ?? '')) !== '';
    $problems = [];
    if (!$hasImage) { $problems[] = 'нет картинки'; }
    if ($score > 0 && $score < 60) { $problems[] = 'низкий балл'; }
    if (!empty($payload['extract_warnings'])) { foreach ((array)$payload['extract_warnings'] as $w) { $problems[] = (string)$w; } }
    return ['score'=>$score, 'has_image'=>$hasImage, 'problems'=>$problems];
};

$taxonomyView = static function(array $row): string {
    $payload = json_decode((string)($row['raw_payload_json'] ?? ''), true);
    if (!is_array($payload)) { $payload = $row; }
    $labels = [];
    foreach (['source_categories','source_tags','tags','categories','keywords'] as $key) {
        $val = $row[$key] ?? $payload[$key] ?? null;
        if (is_string($val)) {
            $decoded = json_decode($val, true);
            if (is_array($decoded)) { $val = $decoded; }
        }
        foreach ((array)$val as $v) {
            $v = trim((string)$v);
            if ($v !== '') { $labels[$v] = true; }
        }
    }
    $tax = $row['source_taxonomy_json'] ?? $payload['source_taxonomy'] ?? $payload['source_taxonomy_json'] ?? null;
    if (is_string($tax)) { $tax = json_decode($tax, true); }
    if (is_array($tax)) {
        foreach (['category','section','rubric'] as $key) {
            $v = trim((string)($tax[$key] ?? ''));
            if ($v !== '') { $labels[$v] = true; }
        }
        foreach (['categories','tags','keywords'] as $key) {
            foreach ((array)($tax[$key] ?? []) as $v) {
                $v = trim((string)$v);
                if ($v !== '') { $labels[$v] = true; }
            }
        }
    }
    $out = array_slice(array_keys($labels), 0, 8);
    return $out ? implode(', ', $out) : '—';
};

$statusView = static function($status): array {
    $status = (string)$status;
    $map = [
        'new'=>['новый','warn'], 'preview'=>['предпросмотр','warn'], 'pending'=>['ожидает','warn'],
        'moderation'=>['на модерации','warn'], 'draft'=>['черновик','warn'], 'published'=>['опубликовано','ok'],
        'scheduled'=>['запланировано','ok'], 'scheduled_cancelled'=>['план отменён','warn'],
        'duplicate'=>['дубль','warn'], 'rejected'=>['отклонено','warn'], 'error'=>['ошибка','err'],
        'failed'=>['ошибка','err'], 'retry'=>['повтор','warn'], 'cancelled'=>['отменено','warn']
    ];
    return $map[$status] ?? [$status !== '' ? $status : '—', 'warn'];
};
$sourceNextStep = static function(array $source): string {
    $found = (int)($source['last_items_found'] ?? 0);
    $imported = (int)($source['last_imported_count'] ?? 0);
    $images = (int)($source['last_image_count'] ?? 0);
    $health = (string)($source['health_status'] ?? 'unknown');
    if ($health === 'error') { return 'Проверьте ошибку источника и запустите диагностику повторно.'; }
    if ($found > 0 && $imported <= 0) { return 'Найдено ' . $found . ' материалов. Следующий шаг: предпросмотр и выбор записей для импорта.'; }
    if ($imported > 0) { return 'Импортировано ' . $imported . ' материалов, картинок: ' . $images . '. Проверьте ленту входящих или публикации.'; }
    if ($health === 'ok') { return 'Источник готов. Запустите предпросмотр, чтобы увидеть материалы перед импортом.'; }
    return 'Источник ещё не проверен. Начните с диагностики или iCrawl-проверки.';
};

$sourceNeedsSelectors = static function(array $source): bool {
    if (($source['type'] ?? '') !== 'crawl') { return false; }
    $cfg = json_decode((string)($source['crawl_config_json'] ?? '{}'), true);
    $cfg = is_array($cfg) ? $cfg : [];
    foreach (['card_selector','title_selector','link_selector','content_selector'] as $k) {
        if (trim((string)($cfg[$k] ?? '')) !== '') { return false; }
    }
    return true;
};
$sourceCfg = static function(array $source): array {
    $cfg = json_decode((string)($source['crawl_config_json'] ?? '{}'), true);
    return is_array($cfg) ? $cfg : [];
};

$queueStatusView = static function($status): array {
    $status = (string)$status;
    $map = [
        'pending'=>['ожидает времени','warn'], 'published'=>['опубликовано','ok'], 'failed'=>['ошибка','err'],
        'retry'=>['повтор','warn'], 'cancelled'=>['отменено','warn'], 'deleted'=>['удалено','warn']
    ];
    return $map[$status] ?? [$status !== '' ? $status : '—', 'warn'];
};
$sourceTitles = [];
foreach ($sources as $srcRow) { $sourceTitles[(int)($srcRow['id'] ?? 0)] = (string)($srcRow['title'] ?? ('#'.(int)($srcRow['id'] ?? 0))); }

$readySourcesCount = 0;
$enabledSourcesCount = 0;
$sourceErrorCount = 0;
$foundNotImportedCount = 0;
foreach ($sources as $srcRow) {
    $health = (string)($srcRow['health_status'] ?? 'unknown');
    if ($health === 'ok') { $readySourcesCount++; }
    if ($health === 'error') { $sourceErrorCount++; }
    if (!empty($srcRow['enabled'])) { $enabledSourcesCount++; }
    if ((int)($srcRow['last_items_found'] ?? 0) > 0 && (int)($srcRow['last_imported_count'] ?? 0) === 0) { $foundNotImportedCount++; }
}
$inboxNeedsActionCount = 0;
$inboxDoneCount = 0;
foreach ($inbox as $row) {
    $st = (string)($row['status'] ?? '');
    if (in_array($st, ['new','preview','pending','moderation','draft','error'], true)) { $inboxNeedsActionCount++; }
    if (in_array($st, ['published','scheduled'], true)) { $inboxDoneCount++; }
}
$queueProblemCount = 0;
foreach ($queue as $row) { if ((string)($row['status'] ?? '') === 'failed') { $queueProblemCount++; } }
$icrawlReady = count($icrawl_recent) > 0 || count($sources) > 0;
$flowSteps = [
    ['n'=>1, 'title'=>'Проверить ресурс', 'text'=>$icrawlReady ? 'iCrawl уже использовался или есть созданные источники.' : 'Начните с iCrawl: введите сайт и получите способ подключения.', 'status'=>$icrawlReady ? 'ok' : 'warn', 'href'=>'?page=rss_inbound&section=icrawl'],
    ['n'=>2, 'title'=>'Создать источник', 'text'=>count($sources) > 0 ? 'Источники созданы: '.count($sources).'. Готовых: '.$readySourcesCount.'.' : 'Создайте RSS, Spider Auto или HTML Crawl из отчёта iCrawl.', 'status'=>count($sources) > 0 ? ($sourceErrorCount > 0 ? 'warn' : 'ok') : 'warn', 'href'=>'#source-form'],
    ['n'=>3, 'title'=>'Предпросмотр', 'text'=>$foundNotImportedCount > 0 ? 'Есть найденные материалы, которые ещё не импортированы.' : ($readySourcesCount > 0 ? 'Рабочие источники готовы к предпросмотру.' : 'После диагностики откройте предпросмотр источника.'), 'status'=>$foundNotImportedCount > 0 ? 'warn' : ($readySourcesCount > 0 ? 'ok' : 'warn'), 'href'=>'#inbox'],
    ['n'=>4, 'title'=>'Разобрать входящие', 'text'=>$inboxNeedsActionCount > 0 ? 'Требуют действия: '.$inboxNeedsActionCount.'. Используйте фильтры и массовое действие.' : (count($inbox) > 0 ? 'Входящие обработаны или не требуют срочного действия.' : 'После импорта материалы появятся во входящих.'), 'status'=>$inboxNeedsActionCount > 0 ? 'warn' : (count($inbox) > 0 ? 'ok' : 'warn'), 'href'=>'#inbox'],
    ['n'=>5, 'title'=>'Публикация и cron', 'text'=>$enabledSourcesCount > 0 ? 'Автоимпорт включён для источников: '.$enabledSourcesCount.'.' : 'Автоимпорт выключен. Ручной импорт работает независимо.', 'status'=>$queueProblemCount > 0 ? 'err' : ($enabledSourcesCount > 0 ? 'ok' : 'warn'), 'href'=>'#autoimport'],
];
$finalChecklist = [
    ['title'=>'iCrawl проверка', 'status'=>$icrawlReady ? 'ok' : 'warn', 'text'=>$icrawlReady ? 'Есть отчёты iCrawl или созданные источники.' : 'Пока нет проверенного ресурса. Начните с iCrawl.'],
    ['title'=>'Рабочий источник', 'status'=>$readySourcesCount > 0 ? 'ok' : 'warn', 'text'=>$readySourcesCount > 0 ? 'Готовых источников: '.$readySourcesCount.'.' : 'Нет источника со статусом готов.'],
    ['title'=>'Выбор перед импортом', 'status'=>'ok', 'text'=>'Предпросмотр импортирует только отмеченные чекбоксами записи. Отдельных кнопок «Выбрать все» нет.'],
    ['title'=>'Входящие', 'status'=>$inboxNeedsActionCount > 0 ? 'warn' : (count($inbox) > 0 ? 'ok' : 'warn'), 'text'=>$inboxNeedsActionCount > 0 ? 'Требуют действия: '.$inboxNeedsActionCount.'.' : (count($inbox) > 0 ? 'Входящие не требуют срочного действия.' : 'После импорта записи появятся здесь.')],
    ['title'=>'Очередь publish_at', 'status'=>$queueProblemCount > 0 ? 'err' : 'ok', 'text'=>$queueProblemCount > 0 ? 'Есть ошибки в очереди: '.$queueProblemCount.'.' : 'Ошибок отложенной публикации не видно.'],
    ['title'=>'Автоимпорт', 'status'=>$enabledSourcesCount > 0 ? 'ok' : 'warn', 'text'=>$enabledSourcesCount > 0 ? 'Cron-источников включено: '.$enabledSourcesCount.'.' : 'Автоимпорт выключен. Ручной режим работает.'],
];
?>
<style>
.rssic-wrap{display:grid;gap:18px;min-width:0;color:#102033}.rssic-card{background:#fff;border:1px solid #e5e7eb;border-radius:18px;box-shadow:0 10px 26px rgba(15,23,42,.06);padding:18px;min-width:0}.rssic-head{display:grid;grid-template-columns:minmax(0,1fr) 210px;gap:18px;align-items:stretch}.rssic-title{display:flex;align-items:center;gap:12px;margin:0 0 8px}.rssic-title-mark{width:42px;height:42px;border-radius:14px;background:linear-gradient(135deg,#eef2ff,#f8fafc);border:1px solid #e2e8f0;display:inline-grid;place-items:center;font-weight:900;color:#334155}.rssic-card h2,.rssic-card h3{margin:0 0 10px;color:#102033}.rssic-muted{color:#64748b;line-height:1.55}.rssic-small{font-size:.88rem}.rssic-kpis{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:10px}.rssic-kpi{background:linear-gradient(180deg,#f8fbff,#fff);border:1px solid #e5e7eb;border-radius:16px;padding:13px;min-width:0}.rssic-kpi span{display:block;color:#64748b;font-size:.86rem}.rssic-kpi b{font-size:24px;display:block;color:#102033}.rssic-section-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:12px}.rssic-section-head>div{min-width:0}.rssic-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}.rssic-actions>form{display:inline-flex;margin:0;align-items:center}.rssic-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:34px;border-radius:9px;padding:7px 10px;border:1px solid #d9dee9;background:#f5f6f9;color:#2f3a4c;text-decoration:none;font-weight:800;cursor:pointer;line-height:1.12;box-shadow:0 1px 0 rgba(15,23,42,.03);font-family:inherit;font-size:.9rem}.rssic-btn:hover{background:#eef1f6;color:#182235}.rssic-btn-primary{background:#2f3a4c;color:#fff;border-color:#2f3a4c;box-shadow:0 8px 18px rgba(47,58,76,.12)}.rssic-btn-primary:hover{background:#1f2937;color:#fff}.rssic-btn-danger{background:#fff1f2;color:#be123c;border-color:#fecdd3}.rssic-btn-good{background:#ecfdf5;color:#047857;border-color:#bbf7d0}.rssic-select,.rssic-input{min-height:34px;border:1px solid #d9dee9;border-radius:10px;padding:8px 12px;background:#fff;color:#172033;font:inherit;font-weight:700;max-width:100%}.rssic-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.rssic-form-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.rssic-form-grid label{display:grid;gap:6px;font-weight:700;color:#334155}.rssic-form-grid input,.rssic-form-grid select,.rssic-form-grid textarea{width:100%;border:1px solid #cbd5e1;border-radius:12px;padding:10px;background:#fff}.rssic-form-grid textarea{min-height:86px}.rssic-checks{display:flex;flex-wrap:wrap;gap:12px}.rssic-checks label{display:flex;gap:7px;align-items:center;font-weight:700}.rssic-table-wrap{overflow:auto;max-width:100%;border:1px solid #eef2f7;border-radius:14px}.rssic-table{width:100%;border-collapse:collapse;min-width:920px;background:#fff}.rssic-table th,.rssic-table td{padding:9px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top}.rssic-table th{background:#f8fafc;color:#475569;font-size:.82rem;text-transform:uppercase;letter-spacing:.02em}.rssic-table tr:last-child td{border-bottom:0}.rssic-badge{display:inline-flex;align-items:center;border-radius:999px;padding:4px 8px;font-weight:800;font-size:12px;background:#e0f2fe;color:#075985}.rssic-badge.ok{background:#dcfce7;color:#166534}.rssic-badge.warn{background:#fff7ed;color:#9a3412}.rssic-badge.err{background:#ffe4e6;color:#be123c}.rssic-alert{padding:12px 14px;border-radius:14px;border:1px solid #dbe4ee;background:#f8fbff}.rssic-alert.ok{background:#ecfdf5;border-color:#bbf7d0}.rssic-alert.err{background:#fff1f2;border-color:#fecdd3}.rssic-tabs{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.rssic-tabs a{padding:8px 10px;border-radius:999px;border:1px solid #dbe4ee;text-decoration:none;font-weight:800;color:#344054;background:#fff}.rssic-tabs a:hover{background:#f8fafc}.rssic-preview-title{font-weight:900;color:#102033}.rssic-thumb{width:74px;height:54px;object-fit:cover;border-radius:10px;border:1px solid #e5e7eb;background:#f8fafc}.rssic-code, .rssic-card code{white-space:pre-wrap;word-break:break-word}.rssic-code{background:#0f172a;color:#e2e8f0;border-radius:14px;padding:12px;overflow:auto}.rssic-health{display:grid;gap:4px;font-size:.86rem}.rssic-empty{border:1px dashed #cbd5e1;background:#f8fafc;border-radius:14px;padding:16px;color:#64748b}.rssic-progress{height:8px;border-radius:999px;background:#e5e7eb;overflow:hidden;margin-top:10px}.rssic-progress>i{display:block;height:100%;background:#16a34a;border-radius:999px}.rssic-flow-doctor{display:grid;grid-template-columns:220px minmax(0,1fr);gap:16px;align-items:stretch}.rssic-flow-steps{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px}.rssic-flow-step{position:relative;border:1px solid #e5e7eb;border-radius:16px;padding:12px;background:#fff;text-decoration:none;color:#102033;min-width:0}.rssic-flow-step:hover{background:#f8fafc}.rssic-flow-step-num{width:28px;height:28px;border-radius:999px;display:inline-grid;place-items:center;font-weight:950;background:#e2e8f0;color:#334155;margin-bottom:8px}.rssic-flow-step.ok .rssic-flow-step-num{background:#dcfce7;color:#166534}.rssic-flow-step.warn .rssic-flow-step-num{background:#fff7ed;color:#9a3412}.rssic-flow-step.err .rssic-flow-step-num{background:#ffe4e6;color:#be123c}.rssic-flow-step strong{display:block;font-size:.96rem}.rssic-flow-step span{display:block;margin-top:5px;color:#64748b;font-size:.84rem;line-height:1.35}.rssic-doctor-score{border-radius:18px;background:linear-gradient(180deg,#f8fbff,#fff);border:1px solid #e5e7eb;padding:14px;display:grid;gap:8px;align-content:center}.rssic-doctor-score b{font-size:34px;color:#102033}.rssic-doctor-checks{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.rssic-doctor-check{border:1px solid #e5e7eb;border-radius:14px;padding:10px;background:#fff}.rssic-doctor-check strong{display:block;color:#102033}.rssic-doctor-actions{display:grid;gap:8px;margin-top:12px}.rssic-doctor-action{border-left:4px solid #dbe4ee;padding:8px 10px;background:#f8fafc;border-radius:10px}.rssic-mobile-card{display:none}.rssic-separator{height:1px;background:#eef2f7;margin:12px 0}.rssic-score{display:grid;place-items:center;width:138px;height:138px;border-radius:34px;background:linear-gradient(135deg,#ecfdf5,#eff6ff);border:1px solid #dbeafe;font-size:42px;font-weight:950;color:#047857}.rssic-found-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.rssic-found{border:1px solid #e5e7eb;border-radius:14px;padding:12px;background:#f8fafc}.rssic-found b{display:block}.rssic-percent-row{display:grid;grid-template-columns:190px minmax(0,1fr) 54px;gap:10px;align-items:center;margin:7px 0}.rssic-meter{height:9px;background:#e5e7eb;border-radius:999px;overflow:hidden}.rssic-meter i{display:block;height:100%;background:#16a34a}.rssic-icrawl-hero{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:18px;align-items:center}.rssic-table-note{display:none;color:#64748b;font-size:.86rem;margin-top:8px}.rssic-advanced{border:1px solid #e5e7eb;border-radius:14px;padding:12px;margin-top:12px;background:#fbfdff}.rssic-advanced summary{cursor:pointer;font-weight:900;color:#334155}.rssic-source-actions{gap:7px}.rssic-tech-details{margin-top:6px}.rssic-tech-details summary{cursor:pointer;color:#64748b;font-weight:800}.rssic-mini-actions .rssic-btn{min-height:30px;padding:6px 9px;font-size:.84rem}.rssic-source-warn{margin-top:6px;padding:7px 9px;border-radius:10px;background:#fff7ed;color:#9a3412;border:1px solid #fed7aa;font-size:.84rem}.rssic-flow-hint{border-left:4px solid #2f3a4c;background:#f8fafc;padding:10px 12px;border-radius:12px;margin-top:10px}.rssic-compact-note{font-size:.84rem;color:#64748b}.rssic-inline-check{display:inline-flex;align-items:center;gap:7px;color:#64748b;font-weight:800;font-size:.86rem;white-space:nowrap}.rssic-inbox-actions{align-items:center}.rssic-count-pill{display:inline-flex;align-items:center;justify-content:center;min-width:22px;height:22px;border-radius:999px;background:#e2e8f0;color:#334155;font-size:.78rem;font-weight:900}@media(max-width:1180px){.rssic-head,.rssic-grid{grid-template-columns:minmax(0,1fr)}.rssic-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}.rssic-form-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.rssic-section-head{display:grid}}@media(max-width:760px){.rssic-flow-doctor{grid-template-columns:1fr}.rssic-flow-steps{grid-template-columns:1fr}.rssic-doctor-checks{grid-template-columns:1fr}.rssic-found-grid{grid-template-columns:minmax(0,1fr)}.rssic-icrawl-hero{grid-template-columns:minmax(0,1fr)}.rssic-score{width:100%;height:auto;min-height:110px}.rssic-percent-row{grid-template-columns:minmax(0,1fr)}.rssic-card{padding:14px;border-radius:16px}.rssic-kpis,.rssic-form-grid{grid-template-columns:minmax(0,1fr)}.rssic-actions{display:grid;grid-template-columns:minmax(0,1fr);width:100%}.rssic-actions>form{display:grid}.rssic-btn,.rssic-select,.rssic-input{width:100%}.rssic-table-wrap{display:none}.rssic-table-note{display:block}.rssic-mobile-card{display:grid;gap:8px;border:1px solid #e5e7eb;border-radius:14px;padding:12px;margin-top:10px;background:#fff}.rssic-mobile-card code{font-size:.82rem}.rssic-tabs{overflow:auto;flex-wrap:nowrap;padding-bottom:4px}.rssic-tabs a{white-space:nowrap}.rssic-title{align-items:flex-start}.rssic-title-mark{flex:0 0 auto}}
.rssic-selector-box{border:1px solid #e5e7eb;background:#fbfdff;border-radius:14px;padding:10px}.rssic-selector-box code{display:block;margin-top:3px}.rssic-state-line{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}.rssic-more-box{position:relative}.rssic-more-box[open] summary{background:#eef1f6}.rssic-more-menu{position:absolute;right:0;z-index:20;min-width:230px;background:#fff;border:1px solid #e5e7eb;border-radius:14px;box-shadow:0 14px 36px rgba(15,23,42,.16);padding:10px}.rssic-more-menu .rssic-btn{width:100%;justify-content:flex-start;margin-bottom:6px}@media(max-width:760px){.rssic-more-menu{position:static;box-shadow:none;margin-top:8px}.rssic-selector-box{padding:9px}}
.rssic-final-checklist{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.rssic-final-item{border:1px solid #e5e7eb;background:#fbfdff;border-radius:14px;padding:12px;display:grid;gap:5px}.rssic-final-item strong{display:flex;align-items:center;gap:8px}.rssic-final-dot{width:10px;height:10px;border-radius:50%;background:#f59e0b;display:inline-block}.rssic-final-item.ok .rssic-final-dot{background:#16a34a}.rssic-final-item.err .rssic-final-dot{background:#dc2626}.rssic-final-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}.rssic-help-line{border-left:4px solid #e2e8f0;padding:8px 10px;background:#f8fafc;border-radius:10px;color:#475569}.rssic-mode-hints{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.rssic-mode-hint{border:1px solid #e5e7eb;border-radius:14px;padding:10px;background:#fff}.rssic-mode-hint b{display:block;margin-bottom:4px}@media(max-width:980px){.rssic-final-checklist,.rssic-mode-hints{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:760px){.rssic-final-checklist,.rssic-mode-hints{grid-template-columns:minmax(0,1fr)}}
</style>

<div class="rssic-wrap">
  <?php if ($flash): ?>
    <div class="rssic-alert <?= !empty($flash['ok']) ? 'ok' : 'err' ?>">
      <strong><?= !empty($flash['ok']) ? '✓' : '!' ?> <?= $h($flash['message'] ?? '') ?></strong>
      <?php if (!empty($flash['details'])): ?><div class="rssic-muted"><?= $h($logSummary($flash['details'])) ?></div><details class="rssic-tech-details"><summary>Технические детали</summary><code><?= $h(json_encode($flash['details'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></code></details><?php endif; ?>
    </div>
  <?php endif; ?>

  <section class="rssic-head">
    <div class="rssic-card">
      <h2 class="rssic-title"><span class="rssic-title-mark">RSS</span><span>RSS-центр публикаций</span></h2>
      <p class="rssic-muted">Комбайн входящих новостей: RSS/Atom источники, HTML crawl по CSS-селекторам, предпросмотр, антидубли, картинки в ENIX Media Center, черновики, модерация, автопубликация и очередь publish_at.</p>
      <p class="rssic-muted rssic-small" style="margin-bottom:0">Верхняя панель действий отключена: управление находится внутри рабочих карточек RSS-центра.</p>
    </div>
    <div class="rssic-card">
      <h3>Состояние RSS-центра</h3>
      <div style="font-size:42px;font-weight:900;color:#16a34a"><?= (int)($readiness['score'] ?? 0) ?>%</div>
      <div class="rssic-progress"><i style="width:<?= max(0,min(100,(int)($readiness['score'] ?? 0))) ?>%"></i></div>
      <p class="rssic-muted">Внутренних проверок: <?= (int)($readiness['ok'] ?? 0) ?> / <?= (int)($readiness['total'] ?? 0) ?></p>
    </div>
  </section>

  <nav class="rssic-tabs" aria-label="Навигация RSS-центра"><a href="?page=rss_inbound&section=icrawl">iCrawl</a><a href="#source-form">Источники</a><a href="#inbox">Входящие</a><a href="#rules">Правила</a><a href="#schedule">Очередь</a><a href="#notifications">Оповещения</a><a href="#settings">Настройки</a><a href="#logs">Журнал</a></nav>

  <section class="rssic-kpis" aria-label="Показатели RSS-центра">
    <div class="rssic-kpi"><span>Источники</span><b><?= (int)($stats['sources'] ?? 0) ?></b></div>
    <div class="rssic-kpi"><span>Автоимпорт</span><b><?= (int)($stats['active'] ?? 0) ?></b></div>
    <div class="rssic-kpi"><span>Входящие</span><b><?= (int)($stats['inbox'] ?? 0) ?></b></div>
    <div class="rssic-kpi"><span>Импорт</span><b><?= (int)($stats['imported'] ?? 0) ?></b></div>
    <div class="rssic-kpi"><span>Дубли</span><b><?= (int)($stats['duplicates'] ?? 0) ?></b></div>
    <div class="rssic-kpi"><span>Ошибки</span><b><?= (int)($stats['errors'] ?? 0) ?></b></div>
    <div class="rssic-kpi"><span>Очередь</span><b><?= (int)($stats['scheduled'] ?? 0) ?></b></div>
  </section>


  <section class="rssic-card rssic-flow-summary" id="rss-flow-summary">
    <div class="rssic-section-head">
      <div>
        <h3>Сводка RSS-потока</h3>
        <p class="rssic-muted" style="margin:0">Одна компактная сводка без дублирующих мастеров и чеклистов: показывает состояние источников, входящих, ошибок и ближайшее действие.</p>
      </div>
      <div class="rssic-actions rssic-mini-actions"><a class="rssic-btn" href="?page=rss_inbound&section=icrawl">iCrawl</a><a class="rssic-btn" href="#source-form">Источники</a><a class="rssic-btn" href="#inbox">Входящие</a></div>
    </div>
    <?php
      $flowScore = (int)($flow_doctor['score'] ?? ($readiness['score'] ?? 0));
      $nextAction = 'Проверьте ресурс через iCrawl или откройте предпросмотр рабочего источника.';
      if ($sourceErrorCount > 0) { $nextAction = 'Есть источник с ошибкой: откройте диагностику и журнал.'; }
      elseif ($foundNotImportedCount > 0) { $nextAction = 'Есть найденные материалы без импорта: откройте предпросмотр и отметьте нужные записи.'; }
      elseif ($inboxNeedsActionCount > 0) { $nextAction = 'Есть входящие без финального действия: примените модерацию, публикацию или расписание.'; }
      elseif ($readySourcesCount > 0) { $nextAction = 'Источники готовы: можно запустить предпросмотр, ручной импорт или автоимпорт.'; }
      elseif (count($sources) === 0) { $nextAction = 'Источников ещё нет: начните с iCrawl и создайте RSS, Spider Auto или HTML Crawl.'; }
    ?>
    <div class="rssic-flow-compact">
      <div class="rssic-doctor-score"><span class="rssic-muted">Готовность потока</span><b><?= $flowScore ?>%</b><div class="rssic-progress"><i style="width:<?= max(0,min(99,$flowScore)) ?>%"></i></div></div>
      <div class="rssic-doctor-checks">
        <div class="rssic-doctor-check"><span class="rssic-badge <?= count($sources)>0?'ok':'warn' ?>">источники</span><strong><?= count($sources) ?></strong><span class="rssic-muted rssic-small">готовых: <?= $readySourcesCount ?>, ошибок: <?= $sourceErrorCount ?></span></div>
        <div class="rssic-doctor-check"><span class="rssic-badge <?= $inboxNeedsActionCount>0?'warn':'ok' ?>">входящие</span><strong><?= count($inbox) ?></strong><span class="rssic-muted rssic-small">требуют действия: <?= $inboxNeedsActionCount ?></span></div>
        <div class="rssic-doctor-check"><span class="rssic-badge <?= $enabledSourcesCount>0?'ok':'warn' ?>">автоимпорт</span><strong><?= $enabledSourcesCount ?></strong><span class="rssic-muted rssic-small">ручной импорт работает отдельно</span></div>
        <div class="rssic-doctor-check"><span class="rssic-badge <?= $queueProblemCount>0?'err':'ok' ?>">очередь</span><strong><?= count($queue) ?></strong><span class="rssic-muted rssic-small">ошибок: <?= $queueProblemCount ?></span></div>
      </div>
    </div>
    <p class="rssic-help-line" style="margin-top:12px"><b>Ближайшее действие:</b> <?= $h($nextAction) ?></p>
  </section>



  <section class="rssic-card rssic-autoimport-card" id="autoimport">
    <div class="rssic-section-head"><div><h3>Автоимпорт и cron</h3><p class="rssic-muted" style="margin:0">Здесь видно, что именно будет запускаться автоматически. Ручная диагностика, предпросмотр и импорт работают независимо от автоимпорта.</p></div><div class="rssic-actions"><form method="post" action="?page=rss_inbound&action=run_now"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn" type="submit">Запустить автоимпорт</button></form></div></div>
    <div class="rssic-grid">
      <div><b>Автоисточников включено:</b> <?= (int)($autoimport['enabled'] ?? 0) ?></div>
      <div><b>Готовы к запуску сейчас:</b> <?= (int)($autoimport['due'] ?? 0) ?></div>
      <div><b>Рабочих источников:</b> <?= (int)($autoimport['ready'] ?? 0) ?></div>
      <div><b>Ошибок источников:</b> <?= (int)($autoimport['errors'] ?? 0) ?></div>
      <div><b>Следующий запуск:</b> <?= $h(($autoimport['next_run_at'] ?? '') ?: 'не рассчитан') ?></div>
      <div><b>Источник:</b> <?= $h(($autoimport['next_source'] ?? '') ?: '—') ?></div>
      <div><b>Cron-файл:</b> <code><?= $h($autoimport['cron'] ?? 'cron/rss_inbound_run.php') ?></code></div>
      <div><b>Выключено:</b> <?= (int)($autoimport['disabled'] ?? 0) ?></div>
    </div>
    <p class="rssic-muted" style="margin:12px 0 0"><?= $h($autoimport['recommendation'] ?? '') ?></p>
  </section>



  <?php if ($section === 'icrawl'): ?>
  <section class="rssic-card" id="icrawl">
    <div class="rssic-icrawl-hero">
      <div>
        <h3>iCrawl Сервис</h3>
        <p class="rssic-muted">Введите сайт или раздел. Сервис проверит RSS/Atom, sitemap, robots.txt, OpenGraph, Schema.org, новостные ссылки, картинки и покажет техническую пригодность ресурса для подключения к RSS-центру. Юридические выводы не даются: только техническое состояние и рекомендации ENIX.</p>
      </div>
      <a class="rssic-btn" href="?page=rss_inbound">← Назад в RSS-центр</a>
    </div>
    <form method="post" action="?page=rss_inbound&action=icrawl_check" style="margin-top:14px">
      <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
      <div class="rssic-form-grid">
        <label>URL сайта или раздела <input name="url" placeholder="https://site.com/ или https://site.com/news" required></label>
        <label>Режим проверки <select name="mode"><option value="quick">Быстрая проверка</option><option value="deep">Глубокая проверка</option></select></label>
        <label>&nbsp;<button class="rssic-btn rssic-btn-primary" type="submit">Проверить ресурс</button></label>
      </div>
    </form>
  </section>

  <?php if ($icrawl_report): ?>
    <?php
      $x=(array)($icrawl_report['extractability'] ?? []);
      $feeds=(array)($icrawl_report['feeds'] ?? []);
      $sitemaps=(array)($icrawl_report['sitemaps'] ?? []);
      $behavior=(array)($icrawl_report['behavior'] ?? []);
      $sections=(array)($icrawl_report['sections'] ?? []);
      $warnings=(array)($icrawl_report['warnings'] ?? []);
      $score=(int)($icrawl_report['score'] ?? 0);
      $matrix=(array)($icrawl_report['source_matrix'] ?? []);
      $plan=(array)($icrawl_report['recommended_plan'] ?? []);
      $sampleArticles=(array)($icrawl_report['sample_articles'] ?? []);
      $profile=(array)($icrawl_report['extraction_profile'] ?? []);
      $sampleUrls=(array)($icrawl_report['sample_urls'] ?? []);
      $selectors=(array)($icrawl_report['selector_suggestions'] ?? []);
      $recommended=(string)($icrawl_report['recommended_mode'] ?? '');
      $reportHost = (string)parse_url((string)($icrawl_report['url'] ?? ''), PHP_URL_HOST);
      $displayTitle = trim((string)($icrawl_report['display_title'] ?? $icrawl_report['title'] ?? ''));
      $plainTitle = mb_strtolower(preg_replace('~[^a-zа-я0-9]+~iu', '', $displayTitle) ?: '', 'UTF-8');
      $plainHost = mb_strtolower(preg_replace('~[^a-zа-я0-9]+~iu', '', preg_replace('~^www\.~i', '', $reportHost) ?: '') ?: '', 'UTF-8');
      if ($displayTitle === '' || ($plainHost !== '' && ($plainTitle === $plainHost || str_starts_with($plainTitle, $plainHost)))) {
        $displayTitle = trim((string)($icrawl_report['page_title'] ?? ''));
      }
      if ($displayTitle === '' || ($plainHost !== '' && mb_strtolower(preg_replace('~[^a-zа-я0-9]+~iu', '', $displayTitle) ?: '', 'UTF-8') === $plainHost)) {
        $displayTitle = trim((string)($icrawl_report['description'] ?? ''));
      }
      $displayTitle = $displayTitle !== '' ? mb_substr($displayTitle, 0, 120, 'UTF-8') : 'Ресурс';
      if (!$plan) {
        if ($recommended === 'rss' && !empty($feeds['rss'])) {
          $plan = ['Создать RSS-источник из найденной ленты и проверить предпросмотр.', 'Если RSS не содержит картинок, включить дозагрузку OpenGraph/первой картинки со страницы материала.'];
        } elseif ($recommended === 'atom' && !empty($feeds['atom'])) {
          $plan = ['Создать Atom-источник и проверить поля даты, изображения и категорий.', 'Первые материалы лучше отправлять на модерацию.'];
        } elseif ($recommended === 'news_sitemap' && !empty($sitemaps['news_sitemap'])) {
          $plan = ['Создать News Sitemap источник.', 'Включить Spider Auto для открытия карточек и извлечения полного текста/изображений.'];
        } elseif ($recommended === 'sitemap' && !empty($sitemaps['sitemap'])) {
          $plan = ['Создать Sitemap Spider источник.', 'Добавить URL-фильтры /news/ или /article/, чтобы не брать служебные страницы.'];
        } elseif ($recommended === 'spider_auto' || $sampleUrls) {
          $plan = ['Создать Spider Auto источник и выполнить Spider-пробу.', 'Оставить импорт на модерации до проверки первых материалов.'];
        } elseif ($recommended === 'html_crawl') {
          $plan = ['Создать HTML Crawl источник и указать селекторы карточки/заголовка/текста.', 'Использовать этот режим, если автоматическое извлечение нестабильно.'];
        }
      }
      $feedCount=count((array)($feeds['rss'] ?? []))+count((array)($feeds['atom'] ?? []));
      $sitemapCount=count((array)($sitemaps['sitemap'] ?? []))+count((array)($sitemaps['news_sitemap'] ?? []));
      if (!$profile || ((int)($profile['feed_count'] ?? 0)===0 && $feedCount>0) || ((int)($profile['candidate_url_count'] ?? 0)===0 && $sampleUrls)) {
        $avg=0;
        if ($sampleArticles) { $avg=(int)round(array_sum(array_map(static fn($a)=>(int)($a['score'] ?? 0), $sampleArticles))/max(1,count($sampleArticles))); }
        if ($avg===0) {
          $feedScores=[];
          foreach (['rss','atom'] as $fk) { foreach ((array)($feeds[$fk] ?? []) as $fr) { $feedScores[]=(int)($fr['quality_score'] ?? 0); } }
          foreach (['news_sitemap','sitemap'] as $sk) { foreach ((array)($sitemaps[$sk] ?? []) as $sr) { $feedScores[]=(int)($sr['quality_score'] ?? 0); } }
          $avg=$feedScores ? (int)round(array_sum($feedScores)/count($feedScores)) : max(0,min(99,$score));
        }
        $profile=['feed_count'=>$feedCount,'sitemap_count'=>$sitemapCount,'candidate_url_count'=>count($sampleUrls),'sample_article_count'=>count($sampleArticles),'sample_avg_score'=>$avg,'complexity'=>$avg>=75?'низкая':($avg>=50?'средняя':'высокая')];
      }
      $createTypes=[];
      if (!empty($feeds['rss'])) { $createTypes['rss']='Создать RSS-источник'; }
      if (!empty($feeds['atom'])) { $createTypes['atom']='Создать Atom-источник'; }
      if (!empty($sitemaps['news_sitemap'])) { $createTypes['news_sitemap']='Создать News Sitemap'; }
      if (!empty($sitemaps['sitemap'])) { $createTypes['sitemap']='Создать Sitemap'; }
      if ($sampleUrls || $sampleArticles || in_array($recommended, ['spider_auto','sitemap','news_sitemap'], true)) { $createTypes['spider_auto']='Создать Spider Auto'; }
      if ($sampleUrls || (int)($x['titles'] ?? 0)>35 || (int)($x['text'] ?? 0)>35 || $recommended==='html_crawl') { $createTypes['html_crawl']='Создать HTML Crawl'; }
    ?>
    <section class="rssic-card">
      <div class="rssic-icrawl-hero">
        <div>
          <h3><?= $h($displayTitle) ?></h3>
          <p class="rssic-muted" style="margin-top:0"><code><?= $h($icrawl_report['url'] ?? '') ?></code></p>
          <p><?= $h($sections['summary'] ?? '') ?></p>
          <p class="rssic-muted">Тематика: <?= $h($icrawl_report['topic_guess'] ?? 'не определена') ?> · Язык: <?= $h($icrawl_report['language'] ?? '—') ?> · Рекомендация: <b><?= $h($icrawl_report['recommended_mode'] ?? '') ?></b></p>
        </div>
        <div class="rssic-score"><?= $score ?>%</div>
      </div>
      <?php if (!empty($icrawl_report['description'])): ?><p class="rssic-muted"><?= $h($icrawl_report['description']) ?></p><?php endif; ?>
      <div class="rssic-actions rssic-mini-actions" style="margin-top:10px">
        <form method="post" action="?page=rss_inbound&action=icrawl_rerun"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="report_id" value="<?= (int)($icrawl_report['id'] ?? 0) ?>"><input type="hidden" name="mode" value="quick"><button class="rssic-btn" type="submit">Повторить проверку</button></form>
        <form method="post" action="?page=rss_inbound&action=icrawl_rerun"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="report_id" value="<?= (int)($icrawl_report['id'] ?? 0) ?>"><input type="hidden" name="mode" value="deep"><button class="rssic-btn" type="submit">Глубокая перепроверка</button></form>
        <a class="rssic-btn" href="?page=rss_inbound&action=icrawl_export_report&report_id=<?= (int)($icrawl_report['id'] ?? 0) ?>">Экспорт JSON</a>
        <form method="post" action="?page=rss_inbound&action=icrawl_delete_report" onsubmit="return confirm('Удалить этот iCrawl отчёт? Источники и публикации не удаляются.');"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="report_id" value="<?= (int)($icrawl_report['id'] ?? 0) ?>"><button class="rssic-btn rssic-btn-danger" type="submit">Удалить отчёт</button></form>
      </div>
      <div class="rssic-actions" style="margin-top:14px">
        <?php if (!$createTypes): ?>
          <span class="rssic-muted">iCrawl пока не нашёл готовый источник для создания. Используйте глубокую проверку или настройте HTML Crawl вручную.</span>
        <?php else: foreach ($createTypes as $tp=>$label): ?>
          <form method="post" action="?page=rss_inbound&action=icrawl_create_source"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="report_id" value="<?= (int)($icrawl_report['id'] ?? 0) ?>"><input type="hidden" name="source_type" value="<?= $h($tp) ?>"><button class="rssic-btn<?= ($icrawl_report['recommended_mode'] ?? '')===$tp ? ' rssic-btn-primary' : '' ?>" type="submit"><?= $h($label) ?></button></form>
        <?php endforeach; endif; ?>
      </div>
    </section>

    <section class="rssic-grid">
      <div class="rssic-card">
        <h3>Рекомендация ENIX</h3>
        <?php if ($plan): ?><ol><?php foreach ($plan as $step): ?><li><?= $h($step) ?></li><?php endforeach; ?></ol><?php else: ?><p class="rssic-muted">Сначала выполните проверку ресурса.</p><?php endif; ?>
      </div>
      <div class="rssic-card">
        <h3>Профиль извлечения</h3>
        <p><b>Сложность:</b> <?= $h($profile['complexity'] ?? '—') ?> · <b>Средний балл материалов:</b> <?= (int)($profile['sample_avg_score'] ?? 0) ?>%</p>
        <p class="rssic-muted">Feed: <?= (int)($profile['feed_count'] ?? 0) ?> · Sitemap: <?= (int)($profile['sitemap_count'] ?? 0) ?> · Кандидатов URL: <?= (int)($profile['candidate_url_count'] ?? 0) ?> · Проб материалов: <?= (int)($profile['sample_article_count'] ?? 0) ?></p>
      </div>
    </section>

    <section class="rssic-card">
      <h3>iCrawl Selector Builder</h3>
      <p class="rssic-muted">Если RSS/Sitemap недостаточно, iCrawl пытается подобрать CSS-селекторы для HTML Crawl. Это не ручная настройка: при создании HTML Crawl источника найденные селекторы будут подставлены автоматически.</p>
      <?php if (!$selectors): ?>
        <div class="rssic-empty">Селекторы пока не рассчитаны. Выполните глубокую проверку ресурса.</div>
      <?php else: ?>
        <?php $selConfidence=(int)($selectors['confidence'] ?? 0); $selClass=$selConfidence>=70?'ok':($selConfidence>=45?'warn':'err'); ?>
        <p><b>Уверенность:</b> <span class="rssic-badge <?= $selClass ?>"><?= $selConfidence ?>% · <?= $h($selectors['confidence_label'] ?? '') ?></span> <?= $h($selectors['note'] ?? '') ?></p>
        <div class="rssic-grid">
          <?php foreach (['card_selector'=>'Карточка списка','title_selector'=>'Заголовок','link_selector'=>'Ссылка','image_selector'=>'Картинка','date_selector'=>'Дата','excerpt_selector'=>'Краткое описание','content_selector'=>'Полный текст','next_page_selector'=>'Следующая страница','pagination_selector'=>'Пагинация'] as $sk=>$sl): if (!empty($selectors[$sk])): ?>
            <div class="rssic-selector-box"><b><?= $h($sl) ?></b><code><?= $h($selectors[$sk]) ?></code></div>
          <?php endif; endforeach; ?>
        </div>
        <div class="rssic-actions rssic-mini-actions" style="margin-top:12px">
          <form method="post" action="?page=rss_inbound&action=icrawl_create_source"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="report_id" value="<?= (int)($icrawl_report['id'] ?? 0) ?>"><input type="hidden" name="source_type" value="html_crawl"><button class="rssic-btn<?= $selConfidence>=45?' rssic-btn-primary':'' ?>" type="submit"><?= $selConfidence>=45 ? 'Создать HTML Crawl с селекторами' : 'Создать HTML Crawl fallback' ?></button></form>
          <span class="rssic-muted">Если уверенность низкая, источник всё равно сможет использовать auto fallback, но ручная доводка селекторов повысит точность.</span>
        </div>
      <?php endif; ?>
    </section>

    <section class="rssic-card">
      <h3>Что найдено</h3>
      <div class="rssic-found-grid">
        <?php foreach ([['RSS',$icrawl_report['has_rss'] ?? 0],['Atom',$icrawl_report['has_atom'] ?? 0],['Sitemap',$icrawl_report['has_sitemap'] ?? 0],['News Sitemap',$icrawl_report['has_news_sitemap'] ?? 0],['Robots.txt',$icrawl_report['has_robots'] ?? 0],['OpenGraph',$icrawl_report['has_og'] ?? 0],['Schema Article',$icrawl_report['has_schema_article'] ?? 0],['Новостные ссылки',count((array)($icrawl_report['sample_urls'] ?? []))>0]] as $f): ?>
          <div class="rssic-found"><b><?= $h($f[0]) ?></b><?= !empty($f[1]) ? '<span class="rssic-badge ok">найдено</span>' : '<span class="rssic-badge warn">не найдено</span>' ?></div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="rssic-grid">
      <div class="rssic-card"><h3>Поведение ресурса</h3><p><?= $h($sections['behavior_text'] ?? 'Ресурс проверен технически. Ниже показаны параметры ответа, если они доступны.') ?></p><p class="rssic-muted"><?= $h($sections['robots_text'] ?? '') ?></p><?php if ($behavior): ?><details class="rssic-tech-details"><summary>Показать технический JSON</summary><div class="rssic-code"><?= $h(json_encode($behavior, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?></div></details><?php else: ?><div class="rssic-empty">Подробные HTTP-параметры не сохранены для этого отчёта. Запустите новую проверку, чтобы обновить блок поведения ресурса.</div><?php endif; ?></div>
      <div class="rssic-card"><h3>Сложности</h3><?php if (!$warnings): ?><p class="rssic-muted">Критичных технических сложностей не найдено.</p><?php else: ?><ul><?php foreach ($warnings as $w): ?><li><?= $h($w) ?></li><?php endforeach; ?></ul><?php endif; ?></div>
    </section>

    <section class="rssic-card">
      <h3>Что можно извлечь</h3>
      <?php foreach (['titles'=>'Заголовки','text'=>'Текст','images'=>'Картинки','dates'=>'Даты','categories'=>'Категории','tags'=>'Теги','authors'=>'Авторы','links'=>'Ссылки','schema'=>'Schema.org'] as $k=>$label): $v=(int)($x[$k] ?? 0); ?>
        <div class="rssic-percent-row"><b><?= $h($label) ?></b><span class="rssic-meter"><i style="width:<?= max(0,min(99,$v)) ?>%"></i></span><span><?= $v ?>%</span></div>
      <?php endforeach; ?>
    </section>

    <?php if ($matrix): ?>
    <section class="rssic-card">
      <h3>Матрица способов подключения</h3>
      <div class="rssic-table-wrap"><table class="rssic-table"><thead><tr><th>Способ</th><th>Балл</th><th>Статус</th><th>Комментарий</th></tr></thead><tbody>
        <?php foreach ($matrix as $m): ?><tr><td><b><?= $h($m['title'] ?? $m['mode'] ?? '') ?></b><?= ($icrawl_report['recommended_mode'] ?? '')===($m['mode'] ?? '') ? ' <span class="rssic-badge ok">рекомендовано</span>' : '' ?></td><td><?= (int)($m['score'] ?? 0) ?>%</td><td><?= $h($m['status'] ?? '') ?></td><td><?= $h($m['note'] ?? '') ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php foreach ($matrix as $m): ?><article class="rssic-mobile-card"><strong><?= $h($m['title'] ?? '') ?> — <?= (int)($m['score'] ?? 0) ?>%</strong><span><?= $h($m['status'] ?? '') ?></span><p class="rssic-muted"><?= $h($m['note'] ?? '') ?></p></article><?php endforeach; ?>
    </section>
    <?php endif; ?>

    <?php if ($sampleArticles): ?>
    <section class="rssic-card">
      <h3>Проба найденных материалов</h3>
      <p class="rssic-muted">iCrawl открыл несколько найденных URL и оценил, насколько уверенно извлекаются заголовок, текст, дата и картинка.</p>
      <div class="rssic-table-wrap"><table class="rssic-table"><thead><tr><th>Материал</th><th>Балл</th><th>Текст</th><th>Картинка</th><th>Дата</th><th>Проблемы</th></tr></thead><tbody>
        <?php foreach ($sampleArticles as $a): ?><tr><td><b><?= $h($a['title'] ?? '') ?></b><br><code><?= $h($a['url'] ?? '') ?></code></td><td><?= (int)($a['score'] ?? 0) ?>%</td><td><?= (int)($a['text_length'] ?? 0) ?> зн.</td><td><?= !empty($a['image']) ? '<span class="rssic-badge ok">есть</span>' : '<span class="rssic-badge warn">нет</span>' ?></td><td><?= !empty($a['date']) ? $h($a['date']) : '<span class="rssic-badge warn">нет</span>' ?></td><td><?= $h(implode('; ', (array)($a['warnings'] ?? []))) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php foreach ($sampleArticles as $a): ?><article class="rssic-mobile-card"><strong><?= $h($a['title'] ?? $a['url'] ?? '') ?></strong><span>Балл: <?= (int)($a['score'] ?? 0) ?>% · Текст: <?= (int)($a['text_length'] ?? 0) ?> зн.</span><code><?= $h($a['url'] ?? '') ?></code></article><?php endforeach; ?>
    </section>
    <?php endif; ?>

    <section class="rssic-grid">
      <div class="rssic-card"><h3>Источники данных</h3><?php foreach (['rss'=>'RSS','atom'=>'Atom'] as $k=>$label): $rows=(array)($feeds[$k] ?? []); if ($rows): ?><h4><?= $h($label) ?></h4><?php foreach ($rows as $r): ?><p><code><?= $h($r['url'] ?? '') ?></code><br><span class="rssic-muted">items: <?= (int)($r['items'] ?? 0) ?> · качество: <?= (int)($r['quality_score'] ?? 0) ?>% · картинки: <?= !empty($r['has_images'])?'да':'нет' ?> · даты: <?= !empty($r['has_dates'])?'да':'нет' ?> · категории: <?= !empty($r['has_categories'])?'да':'нет' ?> · <?= $h($r['source'] ?? '') ?></span></p><?php endforeach; endif; endforeach; ?><?php foreach (['news_sitemap'=>'News Sitemap','sitemap'=>'Sitemap'] as $k=>$label): $rows=(array)($sitemaps[$k] ?? []); if ($rows): ?><h4><?= $h($label) ?></h4><?php foreach ($rows as $r): ?><p><code><?= $h($r['url'] ?? '') ?></code><br><span class="rssic-muted">URL: <?= (int)($r['items'] ?? 0) ?> · news: <?= (int)($r['news_items'] ?? 0) ?> · качество: <?= (int)($r['quality_score'] ?? 0) ?>% · lastmod: <?= $h($r['lastmod'] ?? '') ?></span></p><?php endforeach; endif; endforeach; ?></div>
      <div class="rssic-card"><h3>Примеры новостных URL</h3><?php $urls=(array)($icrawl_report['sample_urls'] ?? []); if (!$urls): ?><p class="rssic-muted">Похожие на новости ссылки не найдены.</p><?php else: foreach (array_slice($urls,0,12) as $u): ?><p><code><?= $h($u) ?></code></p><?php endforeach; endif; ?></div>
    </section>
  <?php endif; ?>

  <?php if ($icrawl_recent): ?>
  <section class="rssic-card"><div class="rssic-section-head"><h3>Последние iCrawl проверки</h3><form method="post" action="?page=rss_inbound&action=icrawl_clear_history" onsubmit="return confirm('Очистить всю историю iCrawl-проверок? Источники и публикации не удаляются.');"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn rssic-btn-danger" type="submit">Очистить историю</button></form></div><div class="rssic-table-wrap"><table class="rssic-table"><thead><tr><th>Дата</th><th>Сайт</th><th>URL</th><th>Оценка</th><th>Рекомендация</th><th>Действия</th></tr></thead><tbody><?php foreach ($icrawl_recent as $r): ?><tr><td><?= $h($r['created_at'] ?? '') ?></td><td><?= $h($r['display_title'] ?? $r['title'] ?? '') ?></td><td><code><?= $h($r['url'] ?? '') ?></code></td><td><?= (int)($r['score'] ?? 0) ?>%</td><td><?= $h($r['recommended_mode'] ?? '') ?></td><td><div class="rssic-actions rssic-mini-actions"><a class="rssic-btn" href="?page=rss_inbound&section=icrawl&report_id=<?= (int)($r['id'] ?? 0) ?>">Открыть</a><form method="post" action="?page=rss_inbound&action=icrawl_rerun"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="report_id" value="<?= (int)($r['id'] ?? 0) ?>"><input type="hidden" name="mode" value="deep"><button class="rssic-btn" type="submit">Перепроверить</button></form><a class="rssic-btn" href="?page=rss_inbound&action=icrawl_export_report&report_id=<?= (int)($r['id'] ?? 0) ?>">JSON</a><form method="post" action="?page=rss_inbound&action=icrawl_delete_report" onsubmit="return confirm('Удалить этот iCrawl отчёт?');"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="report_id" value="<?= (int)($r['id'] ?? 0) ?>"><button class="rssic-btn rssic-btn-danger" type="submit">Удалить</button></form></div></td></tr><?php endforeach; ?></tbody></table></div><?php foreach ($icrawl_recent as $r): ?><article class="rssic-mobile-card"><strong><?= $h($r['display_title'] ?? $r['title'] ?? $r['url'] ?? '') ?></strong><span><?= $h($r['created_at'] ?? '') ?> · <?= (int)($r['score'] ?? 0) ?>% · <?= $h($r['recommended_mode'] ?? '') ?></span><code><?= $h($r['url'] ?? '') ?></code><div class="rssic-actions rssic-mini-actions"><a class="rssic-btn" href="?page=rss_inbound&section=icrawl&report_id=<?= (int)($r['id'] ?? 0) ?>">Открыть</a><a class="rssic-btn" href="?page=rss_inbound&action=icrawl_export_report&report_id=<?= (int)($r['id'] ?? 0) ?>">JSON</a></div></article><?php endforeach; ?></section>
  <?php endif; ?>

  <?php return; endif; ?>

  <section class="rssic-card" id="source-form">
    <h3><?= $editSource ? 'Редактировать источник' : 'Добавить источник' ?></h3>
    <form method="post" action="?page=rss_inbound&action=save_source">
      <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
      <input type="hidden" name="id" value="<?= (int)($editSource['id'] ?? 0) ?>">
      <div class="rssic-form-grid">
        <label>Название источника <input name="title" value="<?= $h($srcValue((array)$editSource, 'title')) ?>" placeholder="Например: Новости технологий"></label>
        <label>Тип источника <select name="type"><option value="rss" <?= $srcValue((array)$editSource,'type','rss')==='rss'?'selected':'' ?>>RSS</option><option value="atom" <?= $srcValue((array)$editSource,'type')==='atom'?'selected':'' ?>>Atom</option><option value="crawl" <?= $srcValue((array)$editSource,'type')==='crawl'?'selected':'' ?>>HTML crawl</option><option value="spider_auto" <?= $srcValue((array)$editSource,'type')==='spider_auto'?'selected':'' ?>>Spider Auto</option><option value="sitemap" <?= $srcValue((array)$editSource,'type')==='sitemap'?'selected':'' ?>>Sitemap Spider</option><option value="news_sitemap" <?= $srcValue((array)$editSource,'type')==='news_sitemap'?'selected':'' ?>>News Sitemap</option></select></label>
        <label>URL источника <input name="url" value="<?= $h($srcValue((array)$editSource, 'url')) ?>" placeholder="https://example.com/rss.xml" required></label>
        <label>Категория назначения <select name="default_category_id"><option value="0">Авто / первая категория</option><?php foreach ($categories as $cat): ?><option value="<?= (int)($cat['id'] ?? 0) ?>" <?= (int)($srcValue((array)$editSource,'default_category_id',0))===(int)($cat['id'] ?? 0)?'selected':'' ?>><?= $h($cat['name'] ?? ('#'.($cat['id'] ?? ''))) ?></option><?php endforeach; ?></select></label>
        <label>Режим публикации <select name="import_mode"><option value="preview" <?= $srcValue((array)$editSource,'import_mode','moderation')==='preview'?'selected':'' ?>>Только предпросмотр</option><option value="draft" <?= $srcValue((array)$editSource,'import_mode')==='draft'?'selected':'' ?>>Черновик</option><option value="moderation" <?= $srcValue((array)$editSource,'import_mode','moderation')==='moderation'?'selected':'' ?>>На модерацию</option><option value="schedule" <?= $srcValue((array)$editSource,'import_mode')==='schedule'?'selected':'' ?>>Запланировать</option><option value="publish" <?= $srcValue((array)$editSource,'import_mode')==='publish'?'selected':'' ?>>Публиковать сразу</option></select></label>
        <label>Лимит за запуск <input type="number" min="1" max="100" name="item_limit" value="<?= (int)$srcValue((array)$editSource,'item_limit',20) ?>"></label>
        <label>Интервал, минут <input type="number" min="15" name="fetch_interval_minutes" value="<?= (int)$srcValue((array)$editSource,'fetch_interval_minutes',60) ?>"></label>
        <?php $editCfg = json_decode((string)$srcValue((array)$editSource,'crawl_config_json','{}'), true); $editCfg = is_array($editCfg) ? $editCfg : []; ?>
      </div>
      <div class="rssic-flow-hint"><b>Простой сценарий:</b> сначала проверьте ресурс в iCrawl, затем создайте рекомендованный источник. CSS-селекторы, Spider-фильтры и расписание ниже спрятаны в расширенные настройки.</div>
      <details class="rssic-advanced" <?= $editSource ? 'open' : '' ?>>
        <summary>Расширенные настройки источника: расписание, качество, HTML Crawl, Spider Auto</summary>
        <div class="rssic-form-grid" style="margin-top:12px">
        <label>Планирование <select name="schedule_mode"><option value="step" <?= ($editCfg['schedule_mode'] ?? 'step')==='step'?'selected':'' ?>>шагом после последней новости</option><option value="slots" <?= ($editCfg['schedule_mode'] ?? '')==='slots'?'selected':'' ?>>по слотам времени</option><option value="source_time" <?= ($editCfg['schedule_mode'] ?? '')==='source_time'?'selected':'' ?>>по времени источника</option></select></label>
        <label>Шаг, минут <input type="number" min="5" max="1440" name="schedule_step_minutes" value="<?= (int)($editCfg['schedule_step_minutes'] ?? 60) ?>"></label>
        <label>Слоты публикации <input name="schedule_slots" value="<?= $h($editCfg['schedule_slots'] ?? ($settings['default_slots'] ?? '09:00,12:00,15:00,18:00')) ?>" placeholder="09:00,12:00,15:00,18:00"></label>
        <label>Мин. длина текста <input type="number" min="0" max="20000" name="quality_min_content_chars" value="<?= (int)($editCfg['quality_min_content_chars'] ?? 0) ?>" placeholder="0 = не проверять"></label>
        <label>Стоп-слова <textarea name="quality_stop_words" placeholder="по одному через запятую или с новой строки"><?= $h($editCfg['quality_stop_words'] ?? '') ?></textarea></label>
        <label>CSS-селектор карточки <input name="card_selector" value="<?= $h(json_decode((string)$srcValue((array)$editSource,'crawl_config_json','{}'), true)['card_selector'] ?? '') ?>" placeholder=".news-item"></label>
        <label>CSS-селектор заголовка <input name="title_selector" value="<?= $h(json_decode((string)$srcValue((array)$editSource,'crawl_config_json','{}'), true)['title_selector'] ?? '') ?>" placeholder=".news-title"></label>
        <label>CSS-селектор ссылки <input name="link_selector" value="<?= $h(json_decode((string)$srcValue((array)$editSource,'crawl_config_json','{}'), true)['link_selector'] ?? '') ?>" placeholder="a"></label>
        <label>CSS-селектор картинки <input name="image_selector" value="<?= $h(json_decode((string)$srcValue((array)$editSource,'crawl_config_json','{}'), true)['image_selector'] ?? '') ?>" placeholder="img"></label>
        <label>CSS-селектор полного текста <input name="content_selector" value="<?= $h(json_decode((string)$srcValue((array)$editSource,'crawl_config_json','{}'), true)['content_selector'] ?? '') ?>" placeholder=".article-content"></label>
        <label>Селектор следующей страницы <input name="next_page_selector" value="<?= $h($editCfg['next_page_selector'] ?? '') ?>" placeholder="a.next"></label>
        <label>Селектор пагинации <input name="pagination_selector" value="<?= $h($editCfg['pagination_selector'] ?? '') ?>" placeholder=".pagination a"></label>
        <label>Лимит страниц crawl <input type="number" min="1" max="10" name="page_limit" value="<?= (int)($editCfg['page_limit'] ?? 1) ?>"></label>
        <label>Пауза между запросами, мс <input type="number" min="0" max="5000" name="request_delay_ms" value="<?= (int)($editCfg['request_delay_ms'] ?? 0) ?>"></label>
        <label>Base URL для относительных ссылок <input name="base_url" value="<?= $h($editCfg['base_url'] ?? '') ?>" placeholder="https://example.com"></label>
        <label>User-Agent crawler <input name="crawler_user_agent" value="<?= $h($editCfg['crawler_user_agent'] ?? '') ?>" placeholder="ENIX RSS Inbound Center"></label><label>Spider режим <select name="spider_mode"><option value="hybrid" <?= ($editCfg['spider_mode'] ?? 'hybrid')==='hybrid'?'selected':'' ?>>Hybrid</option><option value="sitemap" <?= ($editCfg['spider_mode'] ?? '')==='sitemap'?'selected':'' ?>>Sitemap</option><option value="news_sitemap" <?= ($editCfg['spider_mode'] ?? '')==='news_sitemap'?'selected':'' ?>>News Sitemap</option><option value="auto_link" <?= ($editCfg['spider_mode'] ?? '')==='auto_link'?'selected':'' ?>>Auto Link</option></select></label><label>Spider глубина <input type="number" min="1" max="3" name="spider_depth" value="<?= (int)($editCfg['spider_depth'] ?? 1) ?>"></label><label>Spider лимит страниц <input type="number" min="1" max="80" name="spider_page_limit" value="<?= (int)($editCfg['spider_page_limit'] ?? 20) ?>"></label><label>Мин. балл статьи <input type="number" min="1" max="99" name="spider_min_score" value="<?= (int)($editCfg['spider_min_score'] ?? 45) ?>"></label><label>URL должен содержать <textarea name="spider_include_url" placeholder="/news/
/article/"><?= $h($editCfg['spider_include_url'] ?? '') ?></textarea></label><label>URL исключить <textarea name="spider_exclude_url" placeholder="/login
/search
/tag"><?= $h($editCfg['spider_exclude_url'] ?? '') ?></textarea></label>
        <label>Детальная: заголовок <input name="detail_title_selector" value="<?= $h($editCfg['detail_title_selector'] ?? '') ?>" placeholder="h1"></label>
        <label>Детальная: дата <input name="detail_date_selector" value="<?= $h($editCfg['detail_date_selector'] ?? '') ?>" placeholder="time,.date"></label>
        <label>Детальная: картинка <input name="detail_image_selector" value="<?= $h($editCfg['detail_image_selector'] ?? '') ?>" placeholder=".article-cover img"></label>
        <label>Детальная: описание <input name="detail_excerpt_selector" value="<?= $h($editCfg['detail_excerpt_selector'] ?? '') ?>" placeholder=".lead,.summary"></label>
        </div>
      </details>
      <div class="rssic-checks" style="margin-top:12px">
        <label><input type="checkbox" name="enabled" value="1" <?= $srcValue((array)$editSource,'enabled',1)?'checked':'' ?>> Автоимпорт включён</label>
        <label><input type="checkbox" name="download_images" value="1" <?= $srcValue((array)$editSource,'download_images',1)?'checked':'' ?>> Загружать картинки</label>
        <label><input type="checkbox" name="localize_content_images" value="1" <?= $srcValue((array)$editSource,'localize_content_images',1)?'checked':'' ?>> Локализовать картинки текста</label>
        <label><input type="checkbox" name="append_source_link" value="1" <?= $srcValue((array)$editSource,'append_source_link',1)?'checked':'' ?>> Добавлять ссылку на источник</label>
        <label><input type="checkbox" name="update_existing" value="1" <?= $srcValue((array)$editSource,'update_existing',0)?'checked':'' ?>> Обновлять существующие</label>
        <label><input type="checkbox" name="fetch_detail" value="1" <?= !empty($editCfg['fetch_detail'])?'checked':'' ?>> Crawl: открывать карточку</label>
        <label><input type="checkbox" name="fetch_og_image" value="1" <?= !empty($editCfg['fetch_og_image'])?'checked':'' ?>> Брать OG-картинку со страницы</label>
        <label><input type="checkbox" name="respect_robots" value="1" <?= !empty($editCfg['respect_robots'])?'checked':'' ?>> Crawl: учитывать robots.txt</label>
        <label><input type="checkbox" name="quality_require_image" value="1" <?= !empty($editCfg['quality_require_image'])?'checked':'' ?>> Отклонять материалы без картинки</label>
        <label><input type="checkbox" name="quality_require_date" value="1" <?= !empty($editCfg['quality_require_date'])?'checked':'' ?>> Отклонять материалы без даты источника</label>
      </div>
      <div class="rssic-actions" style="margin-top:14px"><button class="rssic-btn rssic-btn-primary" type="submit">Сохранить источник</button><?php if ($editSource): ?><a class="rssic-btn" href="?page=rss_inbound">Отмена</a><?php endif; ?></div>
    </form>
  </section>


  <section class="rssic-card" id="rules">
    <div class="rssic-section-head"><div><h3>Правила сортировки и редакторские сценарии</h3><p class="rssic-muted" style="margin:0">Правила назначают рубрики, теги, статус, автора и publish_at до создания публикации. Форма свернута, чтобы не перегружать экран.</p></div><div class="rssic-actions rssic-mini-actions"><button class="rssic-btn" type="button" onclick="var d=document.getElementById('rss-rule-editor'); if(d) d.open=!d.open;">Добавить правило</button><form id="rss-seed-rules" method="post" action="?page=rss_inbound&action=seed_rules"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn" type="submit">Шаблоны</button></form></div></div>
    <details id="rss-rule-editor" class="rssic-advanced">
      <summary>Новая настройка правила</summary>
    <form method="post" action="?page=rss_inbound&action=save_rule" style="margin-top:12px">
      <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
      <div class="rssic-form-grid">
        <label>Название правила <input name="title" placeholder="OpenAI → тег ИИ"></label>
        <label>Источник <select name="source_id"><option value="0">Все источники</option><?php foreach ($sources as $s): ?><option value="<?= (int)($s['id'] ?? 0) ?>"><?= $h($s['title'] ?? '') ?></option><?php endforeach; ?></select></label>
        <label>Приоритет <input type="number" name="priority" value="100" min="1" max="9999"></label>
        <label>Условие <select name="condition_type">
          <option value="title_contains">Заголовок содержит</option><option value="title_not_contains">Заголовок не содержит</option><option value="title_equals">Заголовок точно равен</option><option value="title_regex">Заголовок по regex</option>
          <option value="text_contains">Текст содержит</option><option value="text_not_contains">Текст не содержит</option><option value="text_regex">Текст по regex</option>
          <option value="rss_category_contains">RSS category / теги содержит</option><option value="source_is">Источник содержит</option><option value="link_contains">Ссылка содержит</option><option value="link_not_contains">Ссылка не содержит</option><option value="author_contains">Автор содержит</option>
          <option value="has_image">Есть картинка</option><option value="no_image">Нет картинки</option><option value="published_after">Дата источника после</option><option value="published_before">Дата источника до</option>
        </select></label>
        <label>Значение условия <input name="condition_value" placeholder="OpenAI / 2026-06-27 / /AI|OpenAI/iu"></label>
        <label>Действие <select name="action_type"><option value="category">Назначить категорию ID</option><option value="tag">Добавить один тег</option><option value="tags">Добавить несколько тегов</option><option value="status">Поставить статус</option><option value="schedule">Запланировать</option><option value="reject">Отклонить</option><option value="author">Назначить автора ID</option><option value="mark_important">Пометить важным</option><option value="append_source">Принудительно добавить ссылку на источник</option></select></label>
        <label>Значение действия <input name="action_value" placeholder="3 / ИИ,Технологии / moderation / +2 hours"></label>
        <label>Заметка <input name="notes" placeholder="Для редактора: почему правило нужно"></label>
      </div>
      <div class="rssic-checks" style="margin-top:12px"><label><input type="checkbox" name="enabled" value="1" checked> Активно</label><label><input type="checkbox" name="stop_processing" value="1"> Остановить следующие правила после совпадения</label></div>
      <div class="rssic-actions rssic-mini-actions" style="margin-top:14px"><button class="rssic-btn rssic-btn-primary" type="submit">Сохранить</button><button class="rssic-btn" type="button" onclick="document.getElementById('rss-seed-rules').submit();">Шаблоны</button></div>
    </form>
    </details>

    <div class="rssic-actions" style="margin-top:14px">
      <?php foreach ($sources as $s): ?><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)($s['id'] ?? 0) ?>&tool=rules_preview#rules">Проверить правила: <?= $h($s['title'] ?? ('#'.($s['id'] ?? ''))) ?></a><?php endforeach; ?>
    </div>

    <?php if ($rules_preview): ?>
      <div class="rssic-alert <?= !empty($rules_preview['ok']) ? 'ok' : 'err' ?>" style="margin-top:14px"><strong><?= $h($rules_preview['message'] ?? '') ?></strong></div>
      <?php $rpItems = (array)($rules_preview['items'] ?? []); if ($rpItems): ?>
      <div class="rssic-table-wrap" style="margin-top:14px"><table class="rssic-table"><thead><tr><th>Материал</th><th>Совпавшие правила</th><th>Итог</th></tr></thead><tbody>
        <?php foreach ($rpItems as $it): ?><tr><td><?php if (!empty($it['image_url'])): ?><img class="rssic-thumb" src="<?= $h($it['image_url']) ?>" alt=""><?php endif; ?><strong><?= $h($it['title'] ?? '') ?></strong><br><span class="rssic-muted"><?= $h($it['published_at'] ?? '') ?></span><br><code><?= $h($it['link'] ?? '') ?></code></td><td><?php $ms=(array)($it['matches'] ?? []); if (!$ms): ?><span class="rssic-badge warn">нет совпадений</span><?php else: foreach ($ms as $m): ?><div><span class="rssic-badge ok">#<?= (int)($m['id'] ?? 0) ?></span> <b><?= $h($m['title'] ?? '') ?></b><br><span class="rssic-muted"><?= $h(($m['action'] ?? '').': '.($m['value'] ?? '')) ?></span></div><?php endforeach; endif; ?></td><td><b>Категория:</b> <?= (int)($it['final_category_id'] ?? 0) ?><br><b>Теги:</b> <?= $h(implode(', ', (array)($it['final_tags'] ?? []))) ?><br><b>Статус:</b> <?= $h($it['final_import_mode'] ?? '') ?><br><b>Publish at:</b> <?= $h($it['final_publish_at'] ?? '') ?><?= !empty($it['rejected']) ? '<br><span class="rssic-badge err">отклонён правилом</span>' : '' ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($rules): ?>
      <div class="rssic-table-wrap" style="margin-top:14px"><table class="rssic-table"><thead><tr><th>Приоритет</th><th>Правило</th><th>Условие</th><th>Действие</th><th>Срабатывания</th><th>Статус</th><th></th></tr></thead><tbody>
      <?php foreach ($rules as $rule): ?><tr><td><?= (int)($rule['priority'] ?? 0) ?></td><td><strong><?= $h($rule['title'] ?? '') ?></strong><br><span class="rssic-muted">Источник: <?= (int)($rule['source_id'] ?? 0) ?: 'все' ?><?= !empty($rule['stop_processing']) ? ' · стоп после совпадения' : '' ?></span><?php if (!empty($rule['notes'])): ?><br><span class="rssic-muted"><?= $h($rule['notes']) ?></span><?php endif; ?></td><td><?= $h($rule['condition_type'] ?? '') ?>: <code><?= $h($rule['condition_value'] ?? '') ?></code></td><td><?= $h($rule['action_type'] ?? '') ?>: <code><?= $h($rule['action_value'] ?? '') ?></code></td><td><?= (int)($rule['matched_count'] ?? 0) ?><br><span class="rssic-muted"><?= $h($rule['last_matched_at'] ?? '') ?></span></td><td><?= !empty($rule['enabled']) ? '<span class="rssic-badge ok">активно</span>' : '<span class="rssic-badge warn">выключено</span>' ?></td><td><div class="rssic-actions"><form method="post" action="?page=rss_inbound&action=toggle_rule"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="id" value="<?= (int)($rule['id'] ?? 0) ?>"><button class="rssic-btn" type="submit"><?= !empty($rule['enabled'])?'Выключить':'Включить' ?></button></form><form method="post" action="?page=rss_inbound&action=delete_rule" onsubmit="return confirm('Удалить правило?');"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="id" value="<?= (int)($rule['id'] ?? 0) ?>"><button class="rssic-btn rssic-btn-danger" type="submit">Удалить</button></form></div></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php foreach ($rules as $rule): ?><article class="rssic-mobile-card"><strong><?= $h($rule['title'] ?? '') ?></strong><span><?= $h(($rule['condition_type'] ?? '').': '.($rule['condition_value'] ?? '')) ?></span><span><?= $h(($rule['action_type'] ?? '').': '.($rule['action_value'] ?? '')) ?></span><span>Срабатывания: <?= (int)($rule['matched_count'] ?? 0) ?></span></article><?php endforeach; ?>
    <?php else: ?><p class="rssic-muted" style="margin-top:14px">Правил пока нет. Можно добавить вручную или нажать “Добавить шаблоны правил”.</p><?php endif; ?>
  </section>

  <section class="rssic-card">
    <div class="rssic-section-head">
      <div>
        <h3>Источники</h3>
        <p class="rssic-muted" style="margin:0">Здесь управляются RSS/Atom/Crawl-источники, диагностика, предпросмотр и запуск импорта.</p>
      </div>
      <div class="rssic-actions">
        <a class="rssic-btn rssic-btn-primary" href="#source-form">+ Добавить источник</a>
        <form method="post" action="?page=rss_inbound&action=run_now"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn" type="submit">Запустить автоимпорт</button></form>
        <form method="post" action="?page=rss_inbound&action=publish_due"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn" type="submit">Опубликовать очередь</button></form>
      </div>
    </div>
    <?php if (!$sources): ?>
      <div class="rssic-empty">Источников пока нет. Оптимальный путь: сначала проверьте ресурс через iCrawl, затем создайте RSS/Spider/HTML Crawl источник с готовыми настройками.</div>
    <?php else: ?>
      <div class="rssic-table-wrap"><table class="rssic-table"><thead><tr><th>Источник</th><th>Тип</th><th>Режим</th><th>Состояние</th><th>Проверка / расписание</th><th>Здоровье</th><th>Ошибка</th><th>Действия</th></tr></thead><tbody>
      <?php foreach ($sources as $source): ?>
        <tr>
          <?php $scfg=$sourceCfg((array)$source); ?>
          <td><strong><?= $h($source['title'] ?? '') ?></strong><br><code><?= $h($source['url'] ?? '') ?></code><?php if (($source['type'] ?? '')==='crawl' && (int)($scfg['icrawl_selector_confidence'] ?? 0)>0): ?><div class="rssic-compact-note">iCrawl селекторы: <?= (int)($scfg['icrawl_selector_confidence'] ?? 0) ?>%<?= !empty($scfg['icrawl_selector_note']) ? ' · '.$h($scfg['icrawl_selector_note']) : '' ?></div><?php endif; ?><?php if ($sourceNeedsSelectors((array)$source)): ?><div class="rssic-source-warn">HTML Crawl без ручных селекторов. Будет использован iCrawl/Spider Auto fallback; для точности можно заполнить селекторы вручную.</div><?php endif; ?></td>
          <td><span class="rssic-badge"><?= $h(strtoupper((string)($source['type'] ?? 'rss'))) ?></span></td>
          <td><?= $h($source['import_mode'] ?? 'moderation') ?></td>
          <td><span class="rssic-badge <?= $h($source['state_class'] ?? 'warn') ?>"><?= $h($source['state_label'] ?? 'требует проверки') ?></span><br><span class="rssic-badge <?= $h($source['automation_class'] ?? 'warn') ?>"><?= $h($source['automation_label'] ?? 'автоимпорт выключен') ?></span></td>
          <td><div class="rssic-health"><span>Последняя: <?= $h(($source['last_checked_at'] ?? '') ?: '—') ?></span><span>Следующая: <?= $h(($source['next_check_at'] ?? '') ?: '—') ?></span><span class="rssic-badge <?= $h($source['due_class'] ?? 'warn') ?>"><?= $h($source['due_label'] ?? 'автоимпорт выключен') ?></span></div></td>
          <td><div class="rssic-health"><span class="rssic-badge <?= ($source['health_status'] ?? 'unknown') === 'ok' ? 'ok' : (($source['health_status'] ?? '') === 'error' ? 'err' : 'warn') ?>"><?= $h($source['health_status'] ?? 'unknown') ?></span><span class="rssic-muted">Найдено: <?= (int)($source['last_items_found'] ?? 0) ?> · Импорт: <?= (int)($source['last_imported_count'] ?? 0) ?> · Дубли: <?= (int)($source['last_duplicate_count'] ?? 0) ?></span><span class="rssic-muted">Время: <?= (int)($source['last_duration_ms'] ?? 0) ?> ms · Картинки: <?= (int)($source['last_image_count'] ?? 0) ?></span><span class="rssic-compact-note"><?= $h($sourceNextStep((array)$source)) ?></span></div></td>
          <td><?= $h($source['last_error'] ?? '') ?></td>
          <td><div class="rssic-actions rssic-source-actions rssic-mini-actions"><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)$source['id'] ?>&tool=diagnose">Диагностика</a><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)$source['id'] ?>&tool=preview">Предпросмотр</a><?php if (($source['type'] ?? '') === 'crawl'): ?><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)$source['id'] ?>&tool=crawl_probe#crawler">Crawl-проба</a><?php endif; ?><?php if (in_array(($source['type'] ?? ''), ['spider_auto','sitemap','news_sitemap'], true)): ?><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)$source['id'] ?>&tool=spider_probe#spider">Spider-проба</a><?php endif; ?><details class="rssic-more-box"><summary class="rssic-btn">Ещё</summary><div class="rssic-more-menu"><form method="post" action="?page=rss_inbound&action=import_source"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="source_id" value="<?= (int)$source['id'] ?>"><button class="rssic-btn rssic-btn-good" type="submit">Импортировать всё</button></form><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)$source['id'] ?>&tool=rules_preview#rules">Правила</a><a class="rssic-btn" href="?page=rss_inbound&edit_source=<?= (int)$source['id'] ?>#source-form">Редактировать</a><form method="post" action="?page=rss_inbound&action=toggle_source"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$source['id'] ?>"><button class="rssic-btn" type="submit"><?= !empty($source['enabled'])?'Отключить автоимпорт':'Включить автоимпорт' ?></button></form><form method="post" action="?page=rss_inbound&action=delete_source" onsubmit="return confirm('Удалить источник? Публикации не удаляются.');"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$source['id'] ?>"><button class="rssic-btn rssic-btn-danger" type="submit">Удалить</button></form></div></details></div></td>
        </tr>
      <?php endforeach; ?></tbody></table></div>
      <?php foreach ($sources as $source): ?><article class="rssic-mobile-card"><strong><?= $h($source['title'] ?? '') ?></strong><code><?= $h($source['url'] ?? '') ?></code><span><?= $h($source['state_label'] ?? 'требует проверки') ?> · <?= $h($source['automation_label'] ?? 'автоимпорт выключен') ?> · <?= $h($source['import_mode'] ?? '') ?> · здоровье: <?= $h($source['health_status'] ?? 'unknown') ?></span><span class="rssic-muted">Найдено: <?= (int)($source['last_items_found'] ?? 0) ?> · Импорт: <?= (int)($source['last_imported_count'] ?? 0) ?> · Дубли: <?= (int)($source['last_duplicate_count'] ?? 0) ?> · Картинки: <?= (int)($source['last_image_count'] ?? 0) ?></span><span class="rssic-muted">Следующая проверка: <?= $h(($source['next_check_at'] ?? '') ?: '—') ?> · <?= $h($source['due_label'] ?? '') ?></span><?php if ($sourceNeedsSelectors((array)$source)): ?><div class="rssic-source-warn">HTML Crawl без селекторов.</div><?php endif; ?><div class="rssic-actions"><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)$source['id'] ?>&tool=preview">Предпросмотр</a><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)$source['id'] ?>&tool=rules_preview#rules">Правила</a><?php if (($source['type'] ?? '') === 'crawl'): ?><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)$source['id'] ?>&tool=crawl_probe#crawler">Crawl-проба</a><?php endif; ?><?php if (in_array(($source['type'] ?? ''), ['spider_auto','sitemap','news_sitemap'], true)): ?><a class="rssic-btn" href="?page=rss_inbound&source_id=<?= (int)$source['id'] ?>&tool=spider_probe#spider">Spider-проба</a><?php endif; ?><a class="rssic-btn" href="?page=rss_inbound&edit_source=<?= (int)$source['id'] ?>#source-form">Редактировать</a></div></article><?php endforeach; ?>
    <?php endif; ?>
  </section>

  <section class="rssic-card" id="crawler">
    <h3>HTML Crawler</h3>
    <p class="rssic-muted">HTML Crawl — fallback-режим для сайтов без RSS/Atom/Sitemap. Если iCrawl смог определить CSS-селекторы, они подставляются автоматически. Если селекторов нет, HTML Crawl больше не выглядит сломанным: он пробует безопасный iCrawl/Spider Auto fallback и показывает найденные материалы в пробе.</p>
    <?php if (!$crawler_probe): ?>
      <div class="rssic-actions"><a class="rssic-btn" href="?page=rss_inbound&section=icrawl">Открыть iCrawl</a><a class="rssic-btn" href="#source-form">Создать ручной Crawl</a></div>
      <p class="rssic-muted">Если HTML Crawl создан пустым, система попробует автоматическое обнаружение через Spider fallback. Ручные CSS-селекторы нужны только для точной доводки сложных сайтов.</p>
    <?php else: ?>
      <div class="rssic-alert <?= !empty($crawler_probe['ok']) ? 'ok' : 'err' ?>"><strong><?= $h($crawler_probe['message'] ?? '') ?></strong></div>
      <div class="rssic-grid" style="margin-top:12px">
        <div><b>Источник:</b> <code><?= $h($crawler_probe['url'] ?? '') ?></code></div>
        <div><b>Найдено:</b> <?= (int)($crawler_probe['items_found'] ?? 0) ?></div>
        <div><b>Время:</b> <?= (int)($crawler_probe['duration_ms'] ?? 0) ?> ms</div>
        <div><b>Селекторы:</b> <code><?= $h(json_encode($crawler_probe['selector_stats'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></code></div>
      </div>
      <?php $crawlItems = (array)($crawler_probe['items'] ?? []); if ($crawlItems): ?>
      <div class="rssic-table-wrap" style="margin-top:14px"><table class="rssic-table"><thead><tr><th>Картинка</th><th>Заголовок</th><th>Дата</th><th>Ссылка</th></tr></thead><tbody>
        <?php foreach ($crawlItems as $item): ?><tr><td><?php if (!empty($item['image_url'])): ?><img class="rssic-thumb" src="<?= $h($item['image_url']) ?>" alt=""><?php endif; ?></td><td><strong><?= $h($item['title'] ?? '') ?></strong><br><span class="rssic-muted"><?= $h($item['excerpt'] ?? '') ?></span></td><td><?= $h($item['published_at'] ?? '') ?></td><td><code><?= $h($item['link'] ?? '') ?></code></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php foreach ($crawlItems as $item): ?><article class="rssic-mobile-card"><?php if (!empty($item['image_url'])): ?><img class="rssic-thumb" src="<?= $h($item['image_url']) ?>" alt=""><?php endif; ?><strong><?= $h($item['title'] ?? '') ?></strong><span class="rssic-muted"><?= $h($item['published_at'] ?? '') ?></span><span><?= $h($item['excerpt'] ?? '') ?></span><code><?= $h($item['link'] ?? '') ?></code></article><?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>
  </section>



  <?php if ($spider_probe): ?>
  <section class="rssic-card" id="spider">
    <h3>Spider Auto — проба источника</h3>
    <div class="rssic-alert <?= !empty($spider_probe['ok']) ? 'ok' : 'err' ?>"><strong><?= $h($spider_probe['message'] ?? '') ?></strong></div>
    <div class="rssic-grid" style="margin-top:12px"><div><b>Формат:</b> <?= $h($spider_probe['format'] ?? 'Spider Auto') ?></div><div><b>Найдено:</b> <?= (int)($spider_probe['items_found'] ?? 0) ?></div><div><b>Средний балл:</b> <?= (int)($spider_probe['avg_score'] ?? 0) ?>%</div><div><b>Первая запись:</b> <?= $h($spider_probe['first_title'] ?? '') ?></div></div>
    <p class="rssic-muted">Для просмотра найденных материалов нажмите “Предпросмотр” у Spider-источника. Материалы с низким баллом можно оставить на модерацию или отфильтровать правилами качества.</p>
  </section>
  <?php endif; ?>

  <?php if ($diagnostics): ?>
  <section class="rssic-card">
    <h3>Диагностика источника</h3>
    <div class="rssic-alert <?= !empty($diagnostics['ok']) ? 'ok' : 'err' ?>"><strong><?= $h($diagnostics['message'] ?? '') ?></strong></div>
    <div class="rssic-grid" style="margin-top:12px"><div><b>Формат:</b> <?= $h($diagnostics['format'] ?? '—') ?></div><div><b>Размер:</b> <?= (int)($diagnostics['bytes'] ?? 0) ?> байт</div><div><b>Найдено:</b> <?= (int)($diagnostics['items_found'] ?? 0) ?></div><div><b>Время:</b> <?= (int)($diagnostics['duration_ms'] ?? 0) ?> ms</div><div><b>Первая запись:</b> <?= $h($diagnostics['first_title'] ?? '') ?></div><div><b>Картинка:</b> <code><?= $h($diagnostics['first_image'] ?? '') ?></code></div></div>
  </section>
  <?php endif; ?>

  <?php if ($preview): ?>
  <section class="rssic-card">
    <h3>Предпросмотр входящих материалов</h3>
    <div class="rssic-alert <?= !empty($preview['ok']) ? 'ok' : 'err' ?>"><strong><?= $h($preview['message'] ?? '') ?></strong></div>
    <?php $items = (array)($preview['items'] ?? []); if ($items): ?>
    <form id="rss-preview-import" method="post" action="?page=rss_inbound&action=import_source">
      <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="source_id" value="<?= (int)(($preview['source']['id'] ?? 0)) ?>">
      <input type="hidden" name="selection_mode" value="selected">
      <div class="rssic-actions rssic-mini-actions" style="margin:12px 0"><button class="rssic-btn rssic-btn-primary" type="submit">Импортировать выбранные</button><span class="rssic-count-pill" data-rssic-selected-count="rss-preview-import">0</span><span class="rssic-muted">Импортируются только отмеченные записи. Для выбора всех используйте чекбокс в шапке таблицы.</span></div>
      <div class="rssic-table-wrap"><table class="rssic-table"><thead><tr><th><label title="Выбрать все записи"><input type="checkbox" data-rss-preview-select-all checked></label></th><th>Картинка</th><th>Заголовок</th><th>Дата</th><th>Рубрика/теги источника</th><th>Качество</th><th>Дубль</th><th>Будущий статус</th></tr></thead><tbody>
      <?php foreach ($items as $item): ?>
        <tr><td><input type="checkbox" name="selected[]" value="<?= (int)($item['preview_index'] ?? 0) ?>" <?= !empty($item['duplicate']) ? '' : 'checked' ?>></td><td><?php if (!empty($item['image_url'])): ?><img class="rssic-thumb" src="<?= $h($item['image_url']) ?>" alt=""><?php endif; ?></td><td><div class="rssic-preview-title"><?= $h($item['title'] ?? '') ?></div><div class="rssic-muted"><?= $h($item['excerpt'] ?? '') ?></div><code><?= $h($item['link'] ?? '') ?></code></td><td><?= $h($item['published_at'] ?? '') ?></td><td><?= $h($taxonomyView((array)$item)) ?></td><td><?= empty($item['quality_ok']) ? '<span class="rssic-badge warn">'.$h($item['quality_reason'] ?? 'фильтр').'</span>' : '<span class="rssic-badge ok">OK</span>' ?></td><td><?= !empty($item['duplicate']) ? '<span class="rssic-badge warn">да: '.$h($item['duplicate_reason'] ?? '').'</span>' : '<span class="rssic-badge ok">нет</span>' ?></td><td><?= $h($preview['source']['import_mode'] ?? '') ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
      <?php foreach ($items as $item): ?><article class="rssic-mobile-card"><label><input type="checkbox" form="rss-preview-import" name="selected[]" value="<?= (int)($item['preview_index'] ?? 0) ?>" <?= !empty($item['duplicate']) ? '' : 'checked' ?>> <strong><?= $h($item['title'] ?? '') ?></strong></label><?php if (!empty($item['image_url'])): ?><img class="rssic-thumb" src="<?= $h($item['image_url']) ?>" alt=""><?php endif; ?><span class="rssic-muted"><?= $h($item['published_at'] ?? '') ?> · <?= $h($preview['source']['import_mode'] ?? '') ?> · <?= $h($taxonomyView((array)$item)) ?></span><span>Качество: <?= empty($item['quality_ok']) ? $h($item['quality_reason'] ?? 'фильтр') : 'OK' ?> · Дубль: <?= !empty($item['duplicate']) ? 'да' : 'нет' ?></span><code><?= $h($item['link'] ?? '') ?></code></article><?php endforeach; ?>
    </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="rssic-grid">
    <div class="rssic-card" id="inbox">
      <h3>Лента входящих</h3>
      <?php if (!$inbox): ?><div class="rssic-empty">Пока нет входящих записей. Запустите предпросмотр или импорт по источнику.</div><?php else: ?>
      <form id="rss-inbox-bulk" method="post" action="?page=rss_inbound&action=bulk_inbox">
        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
        <div class="rssic-actions rssic-inbox-actions" style="margin:10px 0 10px">
          <input class="rssic-input" type="search" data-rssic-inbox-search placeholder="Быстрый фильтр по заголовку, источнику или ссылке">
          <select class="rssic-select" data-rssic-inbox-status><option value="">Все статусы</option><option value="new">Новые</option><option value="preview">Предпросмотр</option><option value="moderation">На модерации</option><option value="draft">Черновики</option><option value="scheduled">Запланированные</option><option value="published">Опубликованные</option><option value="rejected">Отклонённые</option><option value="error">Ошибки</option></select>
          <select class="rssic-select" data-rssic-inbox-source><option value="">Все источники</option><?php foreach ($sources as $srcOpt): ?><option value="<?= (int)($srcOpt['id'] ?? 0) ?>"><?= $h($srcOpt['title'] ?? ('#'.($srcOpt['id'] ?? ''))) ?></option><?php endforeach; ?></select>
          <span class="rssic-count-pill" data-rssic-visible-inbox><?= count($inbox) ?></span>
        </div>
        <div class="rssic-actions rssic-inbox-actions" style="margin:10px 0 14px">
          <select name="bulk_action" class="rssic-select" required>
            <option value="">Массовое действие</option>
            <option value="draft">Создать/перевести в черновик</option>
            <option value="moderation">Отправить на модерацию</option>
            <option value="schedule">Запланировать</option>
            <option value="publish">Опубликовать</option>
            <option value="reject">Отклонить</option>
            <option value="reimage">Перезагрузить картинки</option>
            <option value="delete">Удалить из входящих</option>
          </select>
          <input class="rssic-select" type="datetime-local" name="publish_at" title="Время публикации для действия Запланировать">
          <button class="rssic-btn rssic-btn-primary" type="submit">Применить</button>
          <span class="rssic-count-pill" data-rssic-selected-count="rss-inbox-bulk">0</span>
          <label class="rssic-inline-check"><input type="checkbox" name="apply_to_all" value="1"> применить ко всем входящим</label>
        </div>
        <div class="rssic-table-wrap"><table class="rssic-table"><thead><tr><th><input type="checkbox" class="rssic-select-all" data-target="inbox_ids[]" title="Выбрать все"></th><th>Дата</th><th>Источник</th><th>Заголовок</th><th>Рубрика/теги источника</th><th>Качество</th><th>Статус</th><th>Post ID</th></tr></thead><tbody><?php foreach ($inbox as $row): $q=$inboxQuality((array)$row); $rowSourceId=(int)($row['source_id'] ?? 0); $rowSourceTitle=$sourceTitles[$rowSourceId] ?? (string)($row['source_title'] ?? ('#'.$rowSourceId)); $rowSearch=trim(($row['title'] ?? '').' '.$rowSourceTitle.' '.($row['source_link'] ?? '')); ?><tr data-rssic-inbox-row data-status="<?= $h((string)($row['status'] ?? '')) ?>" data-source="<?= $rowSourceId ?>" data-search="<?= $h(mb_strtolower($rowSearch, 'UTF-8')) ?>"><td><input type="checkbox" name="inbox_ids[]" value="<?= (int)($row['id'] ?? 0) ?>"></td><td><?= $h($row['created_at'] ?? '') ?></td><td><?= $h($rowSourceTitle) ?></td><td><?= $h($row['title'] ?? '') ?><br><code><?= $h($row['source_link'] ?? '') ?></code></td><td><?= $h($taxonomyView((array)$row)) ?></td><td><span class="rssic-badge <?= !empty($q['has_image']) ? 'ok' : 'warn' ?>"><?= !empty($q['has_image']) ? 'картинка есть' : 'без картинки' ?></span><?php if ((int)$q['score'] > 0): ?><br><span class="rssic-muted">Балл: <?= (int)$q['score'] ?>%</span><?php endif; ?><?php if (!empty($q['problems'])): ?><br><span class="rssic-muted"><?= $h(implode(' · ', array_slice((array)$q['problems'],0,3))) ?></span><?php endif; ?></td><?php [$stLabel,$stClass] = $statusView($row['status'] ?? ''); ?><td><span class="rssic-badge <?= $h($stClass) ?>"><?= $h($stLabel) ?></span></td><td><?php if ((int)($row['post_id'] ?? 0)>0): ?><a class="rssic-btn" href="?page=posts&action=edit&id=<?= (int)($row['post_id'] ?? 0) ?>">Post #<?= (int)($row['post_id'] ?? 0) ?></a><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?php foreach ($inbox as $row): $q=$inboxQuality((array)$row); $rowSourceId=(int)($row['source_id'] ?? 0); $rowSourceTitle=$sourceTitles[$rowSourceId] ?? (string)($row['source_title'] ?? ('#'.$rowSourceId)); $rowSearch=trim(($row['title'] ?? '').' '.$rowSourceTitle.' '.($row['source_link'] ?? '')); ?><article class="rssic-mobile-card" data-rssic-inbox-row data-status="<?= $h((string)($row['status'] ?? '')) ?>" data-source="<?= $rowSourceId ?>" data-search="<?= $h(mb_strtolower($rowSearch, 'UTF-8')) ?>"><label><input type="checkbox" name="inbox_ids[]" value="<?= (int)($row['id'] ?? 0) ?>"> <strong><?= $h($row['title'] ?? '') ?></strong></label><?php [$stLabel,$stClass] = $statusView($row['status'] ?? ''); ?><span><?= $h($rowSourceTitle) ?> · <?= $h($stLabel) ?> · <?= $h($taxonomyView((array)$row)) ?> · <?= !empty($q['has_image']) ? 'картинка есть' : 'без картинки' ?><?= (int)$q['score']>0 ? ' · балл '.(int)$q['score'].'%' : '' ?></span><?php if ((int)($row['post_id'] ?? 0)>0): ?><a class="rssic-btn" href="?page=posts&action=edit&id=<?= (int)($row['post_id'] ?? 0) ?>">Открыть публикацию #<?= (int)($row['post_id'] ?? 0) ?></a><?php endif; ?><code><?= $h($row['source_link'] ?? '') ?></code></article><?php endforeach; ?>
        <div class="rssic-actions" style="margin-top:10px"><span class="rssic-muted">Отметьте нужные материалы галочками. Чекбокс в шапке таблицы выбирает или снимает все строки.</span></div>
      </form>
      <?php endif; ?>
    </div>
    <div class="rssic-card" id="schedule">
      <h3>Очередь публикаций</h3>
      <p class="rssic-muted">Управление publish_at: очередь показывает только материалы с отложенной публикацией. Записи “на модерации” и “черновики” находятся во входящих и в публикациях CMS.</p>
      <?php if (!$queue): ?><div class="rssic-empty">Очередь публикаций пустая. Запланированные материалы появятся здесь.</div><?php else: ?>
      <form method="post" action="?page=rss_inbound&action=queue_action">
        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
        <div class="rssic-actions" style="margin:10px 0 14px">
          <select name="queue_action" class="rssic-select">
            <option value="">Действие с очередью</option>
            <option value="publish_now">Опубликовать сейчас</option>
            <option value="reschedule">Перенести время</option>
            <option value="retry">Повторить после ошибки</option>
            <option value="cancel">Отменить</option>
            <option value="delete">Удалить из очереди</option>
          </select>
          <input class="rssic-select" type="datetime-local" name="queue_publish_at" title="Новое время для действия Перенести время">
          <button class="rssic-btn rssic-btn-primary" type="submit">Применить к очереди</button>
        </div>
        <div class="rssic-table-wrap"><table class="rssic-table"><thead><tr><th><input type="checkbox" class="rssic-select-all" data-target="queue_ids[]" title="Выбрать все"></th><th>Publish at</th><th>Post</th><th>Источник</th><th>Статус</th><th>Попытки</th><th>Ошибки</th></tr></thead><tbody><?php foreach ($queue as $row): ?><tr><td><input type="checkbox" name="queue_ids[]" value="<?= (int)($row['id'] ?? 0) ?>"></td><td><?= $h($row['publish_at'] ?? '') ?></td><td><?= (int)($row['post_id'] ?? 0) ?></td><td><?= (int)($row['source_id'] ?? 0) ?></td><?php [$qstLabel,$qstClass] = $queueStatusView($row['status'] ?? ''); ?><td><span class="rssic-badge <?= $h($qstClass) ?>"><?= $h($qstLabel) ?></span></td><td><?= (int)($row['attempts'] ?? 0) ?></td><td><?= $h($row['last_error'] ?? '') ?></td></tr><?php endforeach; ?></tbody></table></div>
      </form>
      <?php foreach ($queue as $row): ?><article class="rssic-mobile-card"><label><input type="checkbox" form="rss-queue-bulk-mobile" name="queue_ids[]" value="<?= (int)($row['id'] ?? 0) ?>"> <strong>Post #<?= (int)($row['post_id'] ?? 0) ?></strong></label><span><?= $h($row['publish_at'] ?? '') ?> · <?php [$mqstLabel,$mqstClass] = $queueStatusView($row['status'] ?? ''); ?><?= $h($mqstLabel) ?> · попытки: <?= (int)($row['attempts'] ?? 0) ?></span><?php if (!empty($row['last_error'])): ?><code><?= $h($row['last_error']) ?></code><?php endif; ?></article><?php endforeach; ?>
      <form id="rss-queue-bulk-mobile" class="rssic-actions" method="post" action="?page=rss_inbound&action=queue_action" style="margin-top:10px"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><select name="queue_action" class="rssic-select"><option value="publish_now">Опубликовать сейчас</option><option value="reschedule">Перенести</option><option value="retry">Повторить</option><option value="cancel">Отменить</option><option value="delete">Удалить</option></select><input class="rssic-select" type="datetime-local" name="queue_publish_at"><button class="rssic-btn rssic-btn-primary" type="submit">Применить</button></form>
      <?php endif; ?>
    </div>
  </section>



  <section class="rssic-card" id="notifications">
    <h3>Оповещения RSS-центра</h3>
    <p class="rssic-muted">Сюда попадают ошибки источников, проблемы плановой публикации, отклонения фильтрами качества и системные уведомления RSS-комбайна.</p>
    <div class="rssic-actions" style="margin:10px 0 14px">
      <form method="post" action="?page=rss_inbound&action=notifications_read"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn" type="submit">Отметить прочитанными</button></form>
      <form method="post" action="?page=rss_inbound&action=notifications_clear"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn" type="submit">Очистить прочитанные</button></form>
    </div>
    <?php if (!$notifications): ?><div class="rssic-empty">Пока нет RSS-оповещений.</div><?php else: ?>
    <div class="rssic-table-wrap"><table class="rssic-table"><thead><tr><th>Дата</th><th>Уровень</th><th>Тип</th><th>Событие</th><th>Контекст</th></tr></thead><tbody>
      <?php foreach ($notifications as $note): ?><tr><td><?= $h($note['created_at'] ?? '') ?></td><td><span class="rssic-badge <?= (($note['level'] ?? '')==='error')?'err':((($note['level'] ?? '')==='warning')?'warn':'ok') ?>"><?= $h($note['level'] ?? '') ?></span><?= empty($note['is_read']) ? ' <span class="rssic-badge warn">новое</span>' : '' ?></td><td><?= $h($note['type'] ?? '') ?></td><td><?= $h($note['title'] ?? $note['message'] ?? '') ?></td><td><span><?= $h($logSummary($note['context_json'] ?? '')) ?></span><details class="rssic-tech-details"><summary>JSON</summary><code><?= $h($note['context_json'] ?? '') ?></code></details></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php foreach ($notifications as $note): ?><article class="rssic-mobile-card"><span><span class="rssic-badge <?= (($note['level'] ?? '')==='error')?'err':((($note['level'] ?? '')==='warning')?'warn':'ok') ?>"><?= $h($note['level'] ?? '') ?></span><?= empty($note['is_read']) ? ' <span class="rssic-badge warn">новое</span>' : '' ?></span><strong><?= $h($note['title'] ?? $note['message'] ?? '') ?></strong><span class="rssic-muted"><?= $h($note['created_at'] ?? '') ?> · <?= $h($note['type'] ?? '') ?></span><span><?= $h($logSummary($note['context_json'] ?? '')) ?></span><details class="rssic-tech-details"><summary>JSON</summary><code><?= $h($note['context_json'] ?? '') ?></code></details></article><?php endforeach; ?>
    <?php endif; ?>
  </section>

  <section class="rssic-card" id="settings">
    <h3>Настройки безопасности и обслуживания</h3>
    <div class="rssic-grid">
      <div><b>Лимит RSS/Atom:</b> <?= (int)($settings['max_feed_mb'] ?? 2) ?> MB</div>
      <div><b>Лимит HTML crawl:</b> <?= (int)($settings['max_html_mb'] ?? 3) ?> MB</div>
      <div><b>Лимит картинки:</b> <?= (int)($settings['max_image_mb'] ?? 6) ?> MB</div>
      <div><b>Типы картинок:</b> <?= $h(implode(', ', (array)($settings['image_mimes'] ?? []))) ?></div>
      <div><b>Cron:</b> <code><?= $h($settings['cron'] ?? 'cron/rss_inbound_run.php') ?></code></div>
      <div><b>Меню:</b> <?= $h($settings['rss_menu_location'] ?? 'Компоненты → RSS-центр публикаций') ?></div>
      <div><b>Фильтры качества:</b> <?= $h($settings['quality_gates'] ?? '') ?></div>
      <div><b>Оповещения:</b> <?= $h($settings['notifications'] ?? '') ?></div>
    </div>
    <div class="rssic-actions" style="margin-top:14px"><form method="post" action="?page=rss_inbound&action=cleanup"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn" type="submit">Очистить старые входящие и журнал</button></form><form method="post" action="?page=rss_inbound&action=migrate_legacy"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn" type="submit">Перенести legacy RSS-источники</button></form></div>
  </section>

  <section class="rssic-card" id="logs">
    <div class="rssic-section-head"><div><h3>Журнал импорта</h3><p class="rssic-muted" style="margin:0">История проверок, импортов, ошибок источников и действий RSS-комбайна.</p></div><div class="rssic-actions"><form method="post" action="?page=rss_inbound&action=clear_logs" onsubmit="return confirm('Очистить весь журнал импорта RSS-центра?');"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><button class="rssic-btn rssic-btn-danger" type="submit">Очистить журнал полностью</button></form></div></div>
    <?php if (!$logs): ?><div class="rssic-empty">Журнал пока пустой.</div><?php else: ?><div class="rssic-table-wrap"><table class="rssic-table"><thead><tr><th>Дата</th><th>Уровень</th><th>Источник</th><th>Событие</th><th>Контекст</th></tr></thead><tbody><?php foreach ($logs as $log): ?><tr><td><?= $h($log['created_at'] ?? '') ?></td><td><span class="rssic-badge <?= (($log['level'] ?? '')==='error')?'err':((($log['level'] ?? '')==='warning')?'warn':'ok') ?>"><?= $h($log['level'] ?? '') ?></span></td><td><?= (int)($log['source_id'] ?? 0) ?></td><td><?= $h($log['message'] ?? '') ?></td><td><span><?= $h($logSummary($log['context_json'] ?? '')) ?></span><details class="rssic-tech-details"><summary>JSON</summary><code><?= $h($log['context_json'] ?? '') ?></code></details></td></tr><?php endforeach; ?></tbody></table></div><?php foreach ($logs as $log): ?><article class="rssic-mobile-card"><span><span class="rssic-badge <?= (($log['level'] ?? '')==='error')?'err':((($log['level'] ?? '')==='warning')?'warn':'ok') ?>"><?= $h($log['level'] ?? '') ?></span> <span class="rssic-muted"><?= $h($log['created_at'] ?? '') ?></span></span><strong><?= $h($log['message'] ?? '') ?></strong><span class="rssic-muted">Источник: <?= (int)($log['source_id'] ?? 0) ?></span><span><?= $h($logSummary($log['context_json'] ?? '')) ?></span><details class="rssic-tech-details"><summary>JSON</summary><code><?= $h($log['context_json'] ?? '') ?></code></details></article><?php endforeach; ?><?php endif; ?>
  </section>
</div>
<script>
(function(){
  function wireBulk(formSelector, checkboxName){
    var form=document.querySelector(formSelector); if(!form) return;
    form.addEventListener('submit', function(e){
      var action=form.querySelector('select[name$="action"]');
      if(action && !action.value){ e.preventDefault(); alert('Выберите действие.'); return false; }
      var applyAll=form.querySelector('input[name="apply_to_all"]');
      var checked=form.querySelectorAll('input[name="'+checkboxName+'[]"]:checked');
      if(!checked.length && !(applyAll && applyAll.checked)){ e.preventDefault(); alert('Выберите хотя бы одну запись чекбоксом в таблице или отметьте “применить ко всем входящим”.'); return false; }
    });
  }
  document.querySelectorAll('.rssic-select-all').forEach(function(master){
    master.addEventListener('change', function(){
      var target=master.getAttribute('data-target');
      if(!target) return;
      var scope=master.closest('form') || document;
      scope.querySelectorAll('input[name="'+target+'"]').forEach(function(cb){ cb.checked=master.checked; }); updateSelectedCounters();
    });
  });
  function updateSelectedCounters(){
    document.querySelectorAll('[data-rssic-selected-count]').forEach(function(el){
      var id=el.getAttribute('data-rssic-selected-count');
      var form=document.getElementById(id);
      if(!form) return;
      el.textContent='выбрано: '+form.querySelectorAll('input[type="checkbox"][name$="[]"]:checked').length;
    });
  }
  document.addEventListener('change', function(e){ if(e.target && e.target.matches('input[type="checkbox"]')) updateSelectedCounters(); });
  updateSelectedCounters();
  function filterInbox(){
    var q=(document.querySelector('[data-rssic-inbox-search]')||{}).value||''; q=q.toLowerCase();
    var st=(document.querySelector('[data-rssic-inbox-status]')||{}).value||'';
    var src=(document.querySelector('[data-rssic-inbox-source]')||{}).value||'';
    var visible=0;
    document.querySelectorAll('[data-rssic-inbox-row]').forEach(function(row){
      var ok=true;
      if(q && (row.getAttribute('data-search')||'').toLowerCase().indexOf(q)===-1) ok=false;
      if(st && (row.getAttribute('data-status')||'')!==st) ok=false;
      if(src && (row.getAttribute('data-source')||'')!==src) ok=false;
      row.style.display=ok?'':'none'; if(ok) visible++;
    });
    var c=document.querySelector('[data-rssic-visible-inbox]'); if(c) c.textContent='показано: '+visible;
  }
  ['input','change'].forEach(function(ev){ document.addEventListener(ev,function(e){ if(e.target && (e.target.matches('[data-rssic-inbox-search]') || e.target.matches('[data-rssic-inbox-status]') || e.target.matches('[data-rssic-inbox-source]'))) filterInbox(); }); });
  filterInbox();
  wireBulk('form[action*="bulk_inbox"]','inbox_ids');
  wireBulk('form[action*="queue_action"]','queue_ids');
})();
</script>


<script>
(function(){
  function previewBoxes(){
    var form = document.getElementById('rss-preview-import');
    return form ? Array.prototype.slice.call(form.querySelectorAll('input[name="selected[]"]')) : [];
  }
  document.addEventListener('change', function(e){
    if (e.target && e.target.matches('[data-rss-preview-select-all]')) {
      previewBoxes().forEach(function(cb){ cb.checked = e.target.checked; }); var c=document.querySelector('[data-rssic-selected-count="rss-preview-import"]'); if(c){ c.textContent='выбрано: '+previewBoxes().filter(function(cb){return cb.checked;}).length; }
    }
  });
})();
</script>

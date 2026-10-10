<?php
if (!function_exists('diag_h')) {
    function diag_h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
    function diag_tab_url(string $tab): string { return '?page=diagnostics&action=' . rawurlencode($tab); }
    function diag_severity_label(string $severity): string {
        return ['critical'=>'Критично','high'=>'Высокий','medium'=>'Средний','low'=>'Низкий','info'=>'Инфо'][$severity] ?? $severity;
    }
    function diag_status_label(string $status): string {
        return ['ok'=>'OK','warning'=>'Внимание','danger'=>'Проблема'][$status] ?? $status;
    }
    function diag_section_label(string $section): string {
        return [
            'release'=>'LTS-релиз','release_meta'=>'Release meta','required_files'=>'Файлы релиза','runtime_clean'=>'Runtime чистота','schema'=>'Схема','module_contracts'=>'Контракты','environment'=>'Среда','migrations'=>'Миграции','hotfix'=>'Hotfix','dead_code'=>'Мёртвый код','templates'=>'Шаблоны',
            'assets'=>'Assets','database'=>'База','routes'=>'Маршруты','updates'=>'Обновления','logs'=>'Логи','plan'=>'План'
        ][$section] ?? $section;
    }
    function diag_findings(array $report, ?string $section = null, ?array $severity = null): array {
        $rows = (array)($report['findings'] ?? []);
        return array_values(array_filter($rows, static function($f) use ($section, $severity) {
            if ($section !== null && (string)($f['section'] ?? '') !== $section) { return false; }
            if ($severity !== null && !in_array((string)($f['severity'] ?? ''), $severity, true)) { return false; }
            return true;
        }));
    }

    function diag_release_sections(): array {
        return ['release','release_meta','required_files','runtime_clean','schema','updates','migrations','module_contracts'];
    }
    function diag_live_sections(): array {
        return ['environment','module_contracts','database','routes','logs','templates','assets','updates','migrations','hotfix','dead_code'];
    }
    function diag_is_release_finding(array $f): bool {
        $section = (string)($f['section'] ?? '');
        if (in_array($section, ['release','release_meta','required_files','runtime_clean','schema'], true)) { return true; }
        $title = mb_strtolower((string)($f['title'] ?? ''), 'UTF-8');
        $message = mb_strtolower((string)($f['message'] ?? ''), 'UTF-8');
        return str_contains($title, 'релиз') || str_contains($message, 'clean') || str_contains($message, 'release') || str_contains($message, 'чист');
    }
    function diag_is_live_finding(array $f): bool {
        $section = (string)($f['section'] ?? '');
        if (in_array($section, ['environment','database','routes','logs','templates'], true)) { return true; }
        if ($section === 'module_contracts') { return true; }
        if ($section === 'migrations') {
            $title = mb_strtolower((string)($f['title'] ?? ''), 'UTF-8');
            return !str_contains($title, 'историческ');
        }
        if ($section === 'updates') { return true; }
        return !diag_is_release_finding($f);
    }
    function diag_release_findings(array $report, ?array $severity = null): array {
        $rows = (array)($report['findings'] ?? []);
        return array_values(array_filter($rows, static function($f) use ($severity) {
            $f = (array)$f;
            if ($severity !== null && !in_array((string)($f['severity'] ?? ''), $severity, true)) { return false; }
            return diag_is_release_finding($f) || in_array((string)($f['section'] ?? ''), diag_release_sections(), true);
        }));
    }
    function diag_live_findings(array $report, ?array $severity = null): array {
        $rows = (array)($report['findings'] ?? []);
        return array_values(array_filter($rows, static function($f) use ($severity) {
            $f = (array)$f;
            if ($severity !== null && !in_array((string)($f['severity'] ?? ''), $severity, true)) { return false; }
            return diag_is_live_finding($f);
        }));
    }
    function diag_impact_label(string $level): string {
        return ['critical'=>'критично','high'=>'высоко','medium'=>'средне','low'=>'низко','info'=>'инфо','none'=>'нет'][$level] ?? $level;
    }
    function diag_finding_impacts(array $f): array {
        $sev = (string)($f['severity'] ?? 'medium');
        $section = (string)($f['section'] ?? '');
        $title = mb_strtolower((string)($f['title'] ?? ''), 'UTF-8');
        $release = $sev;
        $site = $sev;
        if (in_array($section, ['release','release_meta','required_files','runtime_clean','schema'], true)) {
            $site = in_array($sev, ['critical','high'], true) ? 'low' : 'info';
            $release = $sev;
        } elseif ($section === 'migrations' && str_contains($title, 'историческ')) {
            $site = 'low';
            $release = $sev;
        } elseif ($section === 'module_contracts') {
            $site = in_array($sev, ['critical','high'], true) ? 'high' : 'medium';
            $release = $sev;
        } elseif ($section === 'database') {
            $site = in_array($sev, ['critical','high'], true) ? 'high' : 'medium';
            $release = in_array($sev, ['critical','high'], true) ? $sev : 'medium';
        } elseif ($section === 'updates') {
            $site = in_array($sev, ['critical','high'], true) ? 'medium' : 'low';
            $release = $sev;
        }
        return ['site'=>$site, 'release'=>$release];
    }
    function diag_context_pills(array $f): string {
        $impact = diag_finding_impacts($f);
        return '<span class="diag-context-pill site">Сайт: ' . diag_h(diag_impact_label((string)$impact['site'])) . '</span>'
            . '<span class="diag-context-pill release">Релиз: ' . diag_h(diag_impact_label((string)$impact['release'])) . '</span>';
    }
    function diag_super_enabled(): bool {
        return !empty($_SESSION['diagnostics_super_privileges']);
    }
    function diag_safe_identifier(string $id): string {
        $id = trim($id);
        if (str_contains($id, '.')) { $id = basename(str_replace('\\', '/', $id)); }
        return preg_match('/^[A-Za-z0-9_]+$/', $id) ? $id : '';
    }
    function diag_logical_table(array $f): string {
        $raw = (string)($f['evidence']['logical_table'] ?? $f['path'] ?? '');
        $raw = diag_safe_identifier($raw);
        $prefix = (string)($GLOBALS['config']['database']['prefix'] ?? $GLOBALS['config']['prefix'] ?? '');
        $prefix = preg_match('/^[A-Za-z0-9_]+$/', $prefix) ? $prefix : '';
        if ($prefix !== '' && str_starts_with($raw, $prefix)) { return substr($raw, strlen($prefix)); }
        return $raw;
    }
    function diag_core_protection_reason(array $f): string {
        $section = (string)($f['section'] ?? '');
        $path = str_replace('\\', '/', trim((string)($f['path'] ?? '')));
        $path = ltrim($path, '/');
        if ($section === 'database') {
            $table = diag_logical_table($f);
            $protectedTables = ['migrations','settings','users','user_groups','sessions','admin_logs','security_events','extension_registry','module_contracts','backup_records','restore_history'];
            return in_array($table, $protectedTables, true) || $table === '' || str_starts_with($table, 'sqlite_') ? '🔒 Защищено ядром' : '';
        }
        if ($path === '' || $path === '.' || $path === '/') { return '🔒 Защищено ядром'; }
        $protectedExact = ['.htaccess','index.php','RELEASE.json','enix-release.json','admin/index.php','vendor/autoload.php','composer.json','composer.lock','data/config.php','data/config.enc','data/database.sqlite'];
        if (in_array($path, $protectedExact, true)) { return '🔒 Защищено ядром'; }
        foreach (['core/','install/','config/','vendor/','data/database/','data/failover/','data/backups/','data/security/','data/keys/','uploads/','data/uploads/'] as $prefix) {
            if ($path === rtrim($prefix, '/') || str_starts_with($path, $prefix)) { return '🔒 Защищено ядром'; }
        }
        return '';
    }
    function diag_is_core_protected_finding(array $f): bool {
        return diag_core_protection_reason($f) !== '';
    }
    function diag_super_action_type(array $f): string {
        if (diag_is_core_protected_finding($f)) { return 'core_protected'; }
        $section = (string)($f['section'] ?? '');
        $path = trim((string)($f['path'] ?? ''));
        if ($section === 'database') { return 'drop_table'; }
        if ($path !== '') { return 'delete_path'; }
        return 'unsupported';
    }
    function diag_can_select_finding(array $f): bool {
        if (diag_super_enabled()) {
            return !diag_is_core_protected_finding($f) && diag_super_action_type($f) !== 'unsupported';
        }
        $section = (string)($f['section'] ?? '');
        $severity = (string)($f['severity'] ?? 'medium');
        if (!empty($f['quarantineable'])) { return true; }
        if ($section === 'database') { return true; }
        if ($section === 'updates' && in_array($severity, ['low', 'medium'], true)) { return true; }
        return false;
    }
    function diag_action_hint(array $f): string {
        if (diag_is_core_protected_finding($f)) { return '🔒 Защищено ядром'; }
        if (diag_super_enabled()) {
            return (string)($f['section'] ?? '') === 'database' ? 'Супер-режим: удалить таблицу' : 'Супер-режим: удалить/очистить';
        }
        $section = (string)($f['section'] ?? '');
        if (!empty($f['quarantineable'])) { return 'Файл можно перенести в карантин'; }
        if ($section === 'database') { return 'Только ручная проверка БД, без удаления'; }
        if ($section === 'updates') { return 'Кандидат для безопасной очистки'; }
        return 'Только просмотр';
    }
    function diag_nav(string $tab): void {
        $items = [
            'overview' => 'Обзор', 'release' => 'LTS-релиз', 'conflicts' => 'Конфликты', 'migrations' => 'Миграции', 'code' => 'Код',
            'database' => 'База', 'templates' => 'Шаблоны', 'assets' => 'Assets', 'routes' => 'Маршруты',
            'logs' => 'Логи', 'cleanup' => 'Очистка', 'quarantine' => 'Карантин', 'history' => 'История'
        ];
        echo '<div class="diag-nav" role="navigation" aria-label="Разделы диагностики">';
        foreach ($items as $key => $title) {
            $active = $tab === $key ? ' active' : '';
            echo '<a class="diag-nav-item' . $active . '" href="' . diag_h(diag_tab_url($key)) . '">' . diag_h($title) . '</a>';
        }
        echo '</div>';
    }
    function diag_header(?array $report = null, string $tab = 'overview', string $message = '', string $error = ''): void {
        echo '<style>' . diag_css() . '</style>';
        echo '<div class="diag-wrap">';
        echo '<div class="diag-hero"><div><div class="diag-kicker">Обслуживание CMS</div><h2>Диагностика и очистка</h2><p>Контроль здоровья живой CMS, журналов, базы, миграций и отдельная проверка готовности LTS-релиза без смешивания смыслов.</p></div>';
        echo '<div class="diag-hero-actions"><a class="btn btn-primary" href="?page=diagnostics&action=scan">🔎 Запустить диагностику</a>';
        if ($report) { echo '<a class="btn" href="?page=diagnostics&action=download_report&id=' . diag_h((string)($report['id'] ?? '')) . '">⬇ JSON</a>'; }
        echo '</div></div>';
        if ($message !== '') { echo '<div class="diag-alert ok">' . diag_h($message) . '</div>'; }
        if ($error !== '') { echo '<div class="diag-alert bad">' . diag_h($error) . '</div>'; }
        diag_super_panel();
        diag_nav($tab);
    }
    function diag_csrf_token(): string {
        $candidates = [
            $GLOBALS['csrf_token'] ?? null,
            $_SESSION['csrf_token'] ?? null,
        ];
        foreach ($candidates as $token) {
            if (is_string($token) && $token !== '') {
                return $token;
            }
        }
        return '';
    }

    function diag_super_panel(): void {
        $enabled = diag_super_enabled();
        $csrf = diag_h(diag_csrf_token());
        echo '<div class="diag-super-panel' . ($enabled ? ' active' : '') . '">';
        echo '<div><strong>' . ($enabled ? 'Режим супер-привилегий включён' : 'Режим супер-привилегий') . '</strong>';
        echo '<p>В этом режиме прямые действия доступны только во вкладке «Очистка». Элементы ядра всегда помечаются как «🔒 Защищено ядром» и не удаляются.</p></div>';
        echo '<form method="post" action="?page=diagnostics&action=toggle_super" onsubmit="return ' . ($enabled ? 'true' : 'confirm(\'Вы переходите в режим супер-привилегий. Действуете на свой страх и риск. Ядро CMS останется защищённым. Продолжить?\')') . ';">';
        echo '<input type="hidden" name="csrf_token" value="' . $csrf . '">';
        if ($enabled) {
            echo '<button class="diag-switch on" type="submit" name="enable_super_privileges" value="0"><span></span>Включено</button>';
        } else {
            echo '<button class="diag-switch" type="submit" name="enable_super_privileges" value="1"><span></span>Выключено</button>';
        }
        echo '</form></div>';
    }
    function diag_footer(): void { echo '</div>'; }

    function diag_level_name(int $score): string {
        if ($score >= 85) { return 'Отлично'; }
        if ($score >= 70) { return 'Стабильно'; }
        if ($score >= 50) { return 'Требует внимания'; }
        return 'Нужно проверить';
    }
    function diag_metric_class(int $score, bool $inverse = false): string {
        if ($inverse) {
            return $score <= 35 ? 'good' : ($score <= 65 ? 'warn' : 'bad');
        }
        return $score >= 75 ? 'good' : ($score >= 50 ? 'warn' : 'bad');
    }
    function diag_fallback_health(array $report): array {
        $summary = (array)($report['summary'] ?? []);
        $live = diag_live_findings($report);
        $release = diag_release_findings($report);
        $countBy = static function(array $rows): array {
            $out = ['critical'=>0,'high'=>0,'medium'=>0,'low'=>0,'info'=>0,'total'=>count($rows)];
            foreach ($rows as $row) { $s=(string)($row['severity'] ?? 'medium'); if(isset($out[$s])){$out[$s]++;} }
            return $out;
        };
        $liveS = $countBy($live);
        $relS = $countBy($release);
        $score = static function(array $s, string $scope): int {
            $v = 100;
            if ($scope === 'release') {
                $v -= min(50, (int)$s['critical'] * 20);
                $v -= min(35, (int)$s['high'] * 5);
                $v -= min(20, (int)ceil((int)$s['medium'] * .7));
                $v -= min(8, (int)ceil((int)$s['low'] * .12));
            } else {
                $v -= min(40, (int)$s['critical'] * 18);
                $v -= min(28, (int)$s['high'] * 4);
                $v -= min(14, (int)ceil((int)$s['medium'] * .45));
                $v -= min(5, (int)ceil((int)$s['low'] * .05));
            }
            return max(5, min(100, $v));
        };
        $updateFindings = diag_findings($report, 'updates');
        $updateHigh = diag_findings($report, 'updates', ['critical','high']);
        $emailContractFindings = array_values(array_filter(diag_findings($report, 'module_contracts'), static function($f) {
            $hay = mb_strtolower((string)($f['title'] ?? '') . ' ' . (string)($f['message'] ?? '') . ' ' . (string)($f['path'] ?? '') . ' ' . json_encode((array)($f['evidence'] ?? []), JSON_UNESCAPED_UNICODE), 'UTF-8');
            return str_contains($hay, 'email') || str_contains($hay, 'newsletter') || str_contains($hay, 'рассыл') || str_contains($hay, 'подпис');
        }));
        $components = [
            ['name'=>'База данных','state'=>'active','note'=>'Подключена в runtime','group'=>'core'],
            ['name'=>'Активный шаблон','state'=>'active','note'=>(string)($report['runtime']['active_template'] ?? 'default'),'group'=>'core'],
            ['name'=>'Админка CMS','state'=>'active','note'=>'Диагностика открылась','group'=>'core'],
            ['name'=>'Центр обновлений','state'=>count($updateFindings) > 0 ? 'attention':'ready','note'=>count($updateFindings) > 0 ? ('Есть ' . count($updateFindings) . ' update/runtime находок; это чаще cleanup/policy, не обязательно поломка') : 'Staging/tmp/update-runtime чистые по отчёту','group'=>'system'],
            ['name'=>'Cloud Sync / Backup','state'=>count($updateHigh) > 0 ? 'attention':'ready','note'=>count($updateHigh) > 0 ? 'Проверь backup/update policy и исключения архивов' : 'Проверяется по backup policy','group'=>'system'],
            ['name'=>'Центр расширений','state'=>'ready','note'=>'Установка и управление расширениями','group'=>'system'],
            ['name'=>'ENIX Commander','state'=>'active','note'=>'Рабочее расширение файлового менеджера','group'=>'extension'],
            ['name'=>'Email Center','state'=>count($emailContractFindings) > 0 ? 'attention':'idle','note'=>count($emailContractFindings) > 0 ? ('Найдены контрактные замечания Email/Newsletter: ' . count($emailContractFindings) . '. Важно, если модуль используется') : 'Доступен; активность зависит от настроек и задач рассылки','group'=>'module'],
            ['name'=>'RSS / Telegram / OAuth','state'=>'idle','note'=>'Доступно, активность зависит от настроек','group'=>'integration'],
        ];
        $dist = ['active'=>0,'ready'=>0,'idle'=>0,'attention'=>0]; foreach($components as $c){$dist[$c['state']]++;}
        $load = min(100, 10 + min(25, (int)($summary['critical'] ?? 0) * 6 + (int)($summary['high'] ?? 0) * 2) + min(20, (int)ceil(((int)($summary['medium'] ?? 0) + (int)($summary['low'] ?? 0)) / 16)));
        return [
            'live_score'=>$score($liveS,'site'), 'lts_score'=>$score($relS,'release'), 'load_percent'=>$load,
            'load_label'=>$load >= 75 ? 'Высокая' : ($load >= 45 ? 'Умеренная' : 'Спокойная'),
            'usage_score'=>max(0, min(100, (int)round((($dist['active']*100)+($dist['ready']*75)+($dist['idle']*35)+($dist['attention']*20))/max(1,array_sum($dist))))),
            'component_distribution'=>$dist, 'components'=>$components,
            'processes'=>[
                ['name'=>'Найдено live-проблем','value'=>count($live),'unit'=>'шт','status'=>count($live)>0?'attention':'ok'],
                ['name'=>'LTS-замечания','value'=>count($release),'unit'=>'шт','status'=>count($release)>0?'attention':'ok'],
                ['name'=>'В карантин','value'=>(int)($summary['quarantineable'] ?? 0),'unit'=>'кандидатов','status'=>(int)($summary['quarantineable'] ?? 0)>0?'attention':'ok'],
            ],
            'live_summary'=>$liveS, 'release_summary'=>$relS,
        ];
    }
    function diag_health(array $report): array {
        $health = (array)($report['health'] ?? []);
        return !empty($health) ? $health : diag_fallback_health($report);
    }
    function diag_state_label(string $state): string {
        return ['active'=>'Подключено и работает','ready'=>'Подключено и готово','idle'=>'Есть, но не используется','attention'=>'Требует внимания'][$state] ?? $state;
    }
    function diag_state_icon(string $state): string {
        return ['active'=>'●','ready'=>'●','idle'=>'○','attention'=>'!'][$state] ?? '•';
    }
    function diag_operational_dashboard(?array $report): void {
        if (!$report) { diag_score_card($report); return; }
        $h = diag_health($report);
        $dist = (array)($h['component_distribution'] ?? []);
        $active = (int)($dist['active'] ?? 0); $ready = (int)($dist['ready'] ?? 0); $idle = (int)($dist['idle'] ?? 0); $attention = (int)($dist['attention'] ?? 0);
        $total = max(1, $active + $ready + $idle + $attention);
        $p1 = round($active / $total * 100, 2);
        $p2 = round(($active + $ready) / $total * 100, 2);
        $p3 = round(($active + $ready + $idle) / $total * 100, 2);
        $live = (int)($h['live_score'] ?? 0); $load = (int)($h['load_percent'] ?? 0); $usage = (int)($h['usage_score'] ?? 0); $lts = (int)($h['lts_score'] ?? 0);
        echo '<div class="diag-ops-dashboard">';
        echo '<div class="diag-donut-card">';
        echo '<div class="diag-donut" style="--p1:' . diag_h((string)$p1) . '%;--p2:' . diag_h((string)$p2) . '%;--p3:' . diag_h((string)$p3) . '%;"><div><strong>' . $live . '%</strong><span>CMS</span></div></div>';
        echo '<h3>Состояние CMS: ' . diag_h(diag_level_name($live)) . '</h3>';
        echo '<p>Индекс теперь показывает реальное состояние живой CMS, а не штраф за все найденные релизные замечания.</p>';
        echo '<div class="diag-donut-legend"><span><i class="active"></i>Работает: ' . $active . '</span><span><i class="ready"></i>Готово: ' . $ready . '</span><span><i class="idle"></i>Не используется: ' . $idle . '</span><span><i class="attention"></i>Внимание: ' . $attention . '</span></div>';
        echo '</div>';
        echo '<div class="diag-metrics-grid">';
        echo '<div class="diag-metric ' . diag_h(diag_metric_class($live)) . '"><b>' . $live . '%</b><span>Индекс здоровья CMS</span><small>Сайт, админка, БД, шаблоны и runtime.</small></div>';
        echo '<div class="diag-metric ' . diag_h(diag_metric_class($load, true)) . '"><b>' . $load . '%</b><span>Нагрузка CMS</span><small>' . diag_h((string)($h['load_label'] ?? '')) . ': runtime, логи, backup, update, карантин.</small></div>';
        echo '<div class="diag-metric ' . diag_h(diag_metric_class($usage)) . '"><b>' . $usage . '%</b><span>Использование возможностей</span><small>Что подключено, готово, простаивает или требует настройки.</small></div>';
        echo '<div class="diag-metric ' . diag_h(diag_metric_class($lts)) . '"><b>' . $lts . '%</b><span>Готовность LTS-релиза</span><small>Отдельно от здоровья живого сайта.</small></div>';
        echo '</div></div>';
    }
    function diag_processes_panel(array $report): void {
        $h = diag_health($report); $processes = (array)($h['processes'] ?? []);
        echo '<div class="diag-panel"><h3>Что происходит сейчас</h3><p class="diag-muted">Внутренняя нагрузка CMS: отчёты, карантин, update-runtime, backup/runtime и журналы.</p><div class="diag-process-grid">';
        foreach ($processes as $p) {
            $status = (string)($p['status'] ?? 'ok');
            echo '<div class="diag-process ' . diag_h($status) . '"><span>' . diag_h((string)($p['name'] ?? '')) . '</span><strong>' . diag_h((string)($p['value'] ?? '0')) . ' ' . diag_h((string)($p['unit'] ?? '')) . '</strong></div>';
        }
        echo '</div></div>';
    }
    function diag_components_panel(array $report): void {
        $h = diag_health($report); $components = (array)($h['components'] ?? []);
        $groups = ['active'=>[], 'ready'=>[], 'idle'=>[], 'attention'=>[]];
        foreach ($components as $c) { $groups[(string)($c['state'] ?? 'idle')][] = (array)$c; }
        echo '<div class="diag-panel"><h3>Подключено / работает / не используется</h3><p class="diag-muted">Это обзор функциональности: он не пугает, а показывает, что реально включено, что готово к работе и что требует настройки.</p><div class="diag-component-columns">';
        foreach (['active','ready','idle','attention'] as $state) {
            echo '<div class="diag-component-col state-' . diag_h($state) . '"><h4>' . diag_h(diag_state_label($state)) . '</h4>';
            if (empty($groups[$state])) { echo '<div class="diag-empty small">Нет элементов.</div>'; }
            foreach ($groups[$state] as $c) {
                echo '<div class="diag-component"><b>' . diag_h(diag_state_icon($state)) . ' ' . diag_h((string)($c['name'] ?? '')) . '</b><span>' . diag_h((string)($c['note'] ?? '')) . '</span></div>';
            }
            echo '</div>';
        }
        echo '</div></div>';
    }


    function diag_tab_summary(?array $report, string $tab = ''): void {
        if (!$report) {
            echo '<div class="diag-empty small"><strong>Отчёта ещё нет.</strong><br>Запусти диагностику, чтобы увидеть показатели этой вкладки.</div>';
            return;
        }
        $h = diag_health($report);
        $live = (int)($h['live_score'] ?? 0);
        $load = (int)($h['load_percent'] ?? 0);
        $usage = (int)($h['usage_score'] ?? 0);
        $lts = (int)($h['lts_score'] ?? 0);
        echo '<div class="diag-tab-summary">';
        echo '<div class="diag-tab-mini ' . diag_h(diag_metric_class($live)) . '"><b>' . $live . '%</b><span>Здоровье CMS</span></div>';
        echo '<div class="diag-tab-mini ' . diag_h(diag_metric_class($load, true)) . '"><b>' . $load . '%</b><span>Нагрузка</span></div>';
        echo '<div class="diag-tab-mini ' . diag_h(diag_metric_class($usage)) . '"><b>' . $usage . '%</b><span>Использование</span></div>';
        echo '<div class="diag-tab-mini ' . diag_h(diag_metric_class($lts)) . '"><b>' . $lts . '%</b><span>LTS-релиз</span></div>';
        echo '</div>';
    }

    function diag_section_finding_map(): array {
        return [
            'release' => ['release','release_meta','required_files','runtime_clean','schema','updates','migrations','module_contracts'],
            'conflicts' => ['hotfix','logs','routes','migrations','updates','dead_code'],
            'migrations' => ['migrations'],
            'code' => ['dead_code','routes'],
            'database' => ['database','module_contracts'],
            'templates' => ['templates'],
            'assets' => ['assets'],
            'routes' => ['routes'],
            'updates' => ['updates'],
            'logs' => ['logs'],
        ];
    }

    function diag_tab_findings(array $report, string $tab, ?array $severity = null): array {
        if ($tab === 'release') { return diag_release_findings($report, $severity); }
        $map = diag_section_finding_map();
        $sections = $map[$tab] ?? [$tab];
        $rows = [];
        foreach ($sections as $section) {
            foreach (diag_findings($report, $section, $severity) as $row) { $rows[] = $row; }
        }
        return $rows;
    }

    function diag_tab_context_note(string $tab): string {
        return [
            'release' => 'Это вкладка готовности clean/LTS-сборки. Низкий LTS-score не равен поломке живого сайта.',
            'conflicts' => 'Здесь только просмотр конфликтов. Действия вынесены в «Очистка» и «Карантин».',
            'migrations' => 'Исторические миграции чаще важны для LTS-релиза; PHP-миграции без return true могут влиять на применение обновлений.',
            'code' => 'Мёртвый код и сироты — кандидаты для ревизии. Не всё надо удалять сразу.',
            'database' => 'База показывает подозрительные таблицы и контракты модулей. Удаление БД не выполняется на этой вкладке.',
            'templates' => 'Шаблоны влияют на живой сайт сильнее всего, если затронут активный шаблон.',
            'assets' => 'Assets CSS/JS — это неподключённые или устаревшие кандидаты, а не команда на удаление.',
            'routes' => 'Маршруты и admin-view показывают, есть ли у действий рабочие view-файлы.',
            'updates' => 'Центр обновлений требует внимания, когда есть update-runtime/staging/tmp/backup-policy находки. Это не обязательно значит, что обновления сломаны.',
            'logs' => 'Логи показывают последние runtime/update/migration ошибки. Старые записи не всегда означают текущую поломку.',
        ][$tab] ?? 'Вкладка использует новые индексы: здоровье живой CMS, нагрузка, использование возможностей и LTS-готовность.';
    }

    function diag_tab_page(?array $report, string $tab, string $title, string $description, array $options = []): void {
        diag_header($report, $tab, (string)($GLOBALS['diagnosticsMessage'] ?? ''), (string)($GLOBALS['diagnosticsError'] ?? ''));
        diag_tab_summary($report, $tab);
        echo '<div class="diag-mode-note"><strong>' . diag_h($title) . '</strong>' . diag_h($description) . '<br><span>' . diag_h(diag_tab_context_note($tab)) . '</span></div>';
        if (!$report) {
            echo '<div class="diag-empty"><h3>Отчёта ещё нет</h3><p>Запусти диагностику, чтобы увидеть данные этой вкладки.</p><a class="btn btn-primary" href="?page=diagnostics&action=scan">Запустить диагностику</a></div>';
            diag_footer();
            return;
        }
        $rows = diag_tab_findings($report, $tab, $options['severity'] ?? null);
        $liveRows = array_values(array_filter($rows, static fn($f) => diag_is_live_finding((array)$f)));
        $releaseRows = array_values(array_filter($rows, static fn($f) => diag_is_release_finding((array)$f) || in_array((string)($f['section'] ?? ''), diag_release_sections(), true)));
        echo '<div class="diag-split-summary compact">';
        echo '<div class="diag-split-card live"><h3>Влияет на живую CMS</h3><p>Сайт, админка, БД, шаблон, маршруты или runtime.</p><strong>' . count($liveRows) . '</strong></div>';
        echo '<div class="diag-split-card release"><h3>Влияет на LTS-релиз</h3><p>Чистота упаковки, manifest, schema, migrations, update/backup policy.</p><strong>' . count($releaseRows) . '</strong></div>';
        echo '</div>';
        if (!empty($options['extra_html'])) { echo (string)$options['extra_html']; }
        echo '<div class="diag-panel"><h3>' . diag_h($options['list_title'] ?? 'Находки вкладки') . '</h3>';
        if (!empty($options['list_note'])) { echo '<p class="diag-muted">' . diag_h((string)$options['list_note']) . '</p>'; }
        diag_findings_table($rows, ['show_section' => $options['show_section'] ?? true]);
        echo '</div>';
        diag_footer();
    }

    function diag_module_attention_explainer(array $report): void {
        $updateRows = diag_findings($report, 'updates');
        $emailRows = array_values(array_filter(diag_findings($report, 'module_contracts'), static function($f) {
            $hay = mb_strtolower((string)($f['title'] ?? '') . ' ' . (string)($f['message'] ?? '') . ' ' . (string)($f['path'] ?? '') . ' ' . json_encode((array)($f['evidence'] ?? []), JSON_UNESCAPED_UNICODE), 'UTF-8');
            return str_contains($hay, 'email') || str_contains($hay, 'newsletter') || str_contains($hay, 'рассыл') || str_contains($hay, 'подпис');
        }));
        echo '<div class="diag-panel"><h3>Почему некоторые модули помечены как «требуют внимания»</h3><div class="diag-explain-grid">';
        echo '<div class="diag-explain-card"><strong>Центр обновлений</strong><p>Отметка появляется по находкам update-runtime/staging/tmp/backup-policy. Это чаще означает: нужно почистить хвосты обновлений или проверить политику backup, а не то, что Центр обновлений не работает.</p><b>' . count($updateRows) . ' находок</b></div>';
        echo '<div class="diag-explain-card"><strong>Email Center</strong><p>Отметка появляется только по контрактным находкам Email/Newsletter. Если рассылки не используются — это настройка/готовность модуля. Если используешь Email Center — надо проверить таблицы и миграции.</p><b>' . count($emailRows) . ' находок</b></div>';
        echo '</div></div>';
    }

    function diag_score_card(?array $report): void {
        if (!$report) {
            echo '<div class="diag-empty"><h3>Отчёта ещё нет</h3><p>Запусти полную диагностику, чтобы CMS построила карту состояния системы и показала конкретные файлы конфликтов.</p><a class="btn btn-primary" href="?page=diagnostics&action=scan">Запустить диагностику</a></div>';
            return;
        }
        $score = (int)($report['score'] ?? 0); $summary = (array)($report['summary'] ?? []);
        $scoreClass = $score >= 80 ? 'good' : ($score >= 55 ? 'warn' : 'bad');
        echo '<div class="diag-score-grid">';
        echo '<div class="diag-score ' . diag_h($scoreClass) . '"><div class="diag-score-num">' . $score . '</div><div><strong>Индекс здоровья CMS</strong><span>Отчёт: ' . diag_h((string)($report['id'] ?? '')) . '</span><small>Создан: ' . diag_h((string)($report['created_at'] ?? '')) . '</small></div></div>';
        foreach ([['critical','Критично'],['high','Высокий'],['medium','Средний'],['low','Низкий'],['quarantineable','В карантин']] as $item) {
            echo '<div class="diag-mini ' . diag_h($item[0]) . '"><strong>' . (int)($summary[$item[0]] ?? 0) . '</strong><span>' . diag_h($item[1]) . '</span></div>';
        }
        echo '</div>';
    }
    function diag_section_cards(?array $report): void {
        if (!$report) { return; }
        $sections = (array)($report['sections'] ?? []);
        $map = ['release'=>'release','module_contracts'=>'database','environment'=>'overview','migrations'=>'migrations','hotfix'=>'conflicts','dead_code'=>'code','templates'=>'templates','assets'=>'assets','database'=>'database','routes'=>'routes','updates'=>'release','logs'=>'logs'];
        echo '<div class="diag-cards">';
        foreach ($sections as $key => $s) {
            $status = (string)($s['status'] ?? 'ok');
            echo '<a class="diag-card ' . diag_h($status) . '" href="' . diag_h(diag_tab_url($map[$key] ?? 'overview')) . '">';
            echo '<div class="diag-card-icon">' . ($s['icon'] ?? '•') . '</div><div><h3>' . diag_h((string)($s['title'] ?? $key)) . '</h3><p>' . diag_h((string)($s['description'] ?? '')) . '</p><b>' . (int)($s['total'] ?? 0) . ' находок · ' . diag_h(diag_status_label($status)) . '</b></div></a>';
        }
        echo '</div>';
    }
    function diag_findings_table(array $findings, array $options = []): void {
        $selectable = !empty($options['selectable']);
        $showSection = !empty($options['show_section']);
        if (empty($findings)) { echo '<div class="diag-empty small">Проблем по этому разделу не найдено.</div>'; return; }
        $selectableCount = 0;
        foreach ($findings as $f) { if ($selectable && diag_can_select_finding((array)$f)) { $selectableCount++; } }
        if ($selectable && $selectableCount === 0) {
            echo '<div class="diag-note">В этом списке нет элементов, которые можно выбрать для текущего режима. Элементы ядра остаются защищены.</div>';
        }
        echo '<div class="diag-findings">';
        foreach ($findings as $f) {
            $f = (array)$f;
            $sev = (string)($f['severity'] ?? 'medium');
            $path = (string)($f['path'] ?? ''); $line = (int)($f['line'] ?? 0);
            $canSelect = $selectable && diag_can_select_finding($f);
            $superControl = $selectable && diag_super_enabled();
            $coreLocked = $superControl && diag_is_core_protected_finding($f);
            $unsupported = $superControl && !$coreLocked && !$canSelect;
            $tag = $canSelect ? 'label' : 'article';
            echo '<' . $tag . ' class="diag-finding sev-' . diag_h($sev) . ($canSelect ? ' selectable' : '') . ($coreLocked ? ' core-locked' : '') . '">';
            if ($canSelect) {
                echo '<span class="diag-check"><input type="checkbox" name="finding_ids[]" value="' . diag_h((string)($f['id'] ?? '')) . '"><em></em></span>';
            } elseif ($coreLocked) {
                echo '<span class="diag-check diag-lock" title="Защищено ядром">🔒</span>';
            } elseif ($unsupported) {
                echo '<span class="diag-check diag-disabled" title="Нет прямого действия">—</span>';
            }
            echo '<div class="diag-finding-main">';
            echo '<div class="diag-finding-head"><span class="diag-badge ' . diag_h($sev) . '">' . diag_h(diag_severity_label($sev)) . '</span>';
            if ($showSection) { echo '<span class="diag-section-pill">' . diag_h(diag_section_label((string)($f['section'] ?? ''))) . '</span>'; }
            echo diag_context_pills($f);
            if ($canSelect || $coreLocked) { echo '<span class="diag-action-pill' . ($coreLocked ? ' locked' : '') . '">' . diag_h(diag_action_hint($f)) . '</span>'; }
            echo '</div>';
            echo '<h4>' . diag_h((string)($f['title'] ?? '')) . '</h4>';
            echo '<p class="diag-message">' . diag_h((string)($f['message'] ?? '')) . '</p>';
            echo '<div class="diag-finding-meta">';
            echo '<div class="diag-meta-box"><b>Где найдено</b><code>' . ($path !== '' ? diag_h($path) : '—') . '</code>' . ($line > 0 ? '<small>строка ' . $line . '</small>' : '') . '</div>';
            echo '<div class="diag-meta-box recommendation"><b>Рекомендация</b><p>' . diag_h((string)($f['recommendation'] ?? '')) . '</p></div>';
            echo '</div>';
            if (!empty($f['evidence'])) {
                $evidence = json_encode($f['evidence'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
                echo '<details class="diag-evidence"><summary>Доказательства</summary><pre>' . diag_h($evidence) . '</pre></details>';
            }
            echo '</div></' . $tag . '>';
        }
        echo '</div>';
    }
    function diag_report_selector(array $reports, string $current = ''): void {
        echo '<select name="report_id" class="diag-select">';
        foreach ($reports as $r) {
            $id = (string)($r['id'] ?? ''); $sel = $id === $current ? ' selected' : '';
            echo '<option value="' . diag_h($id) . '"' . $sel . '>' . diag_h($id) . ' · score ' . (int)($r['score'] ?? 0) . '</option>';
        }
        echo '</select>';
    }
    function diag_css(): string { return <<<CSS
.diag-ops-dashboard{display:grid;grid-template-columns:minmax(260px,.9fr) minmax(320px,1.6fr);gap:14px;margin-bottom:14px}.diag-donut-card{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:18px;box-shadow:0 8px 20px rgba(15,23,42,.06);text-align:center}.diag-donut{width:190px;height:190px;border-radius:50%;margin:2px auto 14px;background:conic-gradient(#16a34a 0 var(--p1),#2563eb var(--p1) var(--p2),#cbd5e1 var(--p2) var(--p3),#f59e0b var(--p3) 100%);display:grid;place-items:center;box-shadow:inset 0 0 0 1px rgba(15,23,42,.08)}.diag-donut>div{width:120px;height:120px;border-radius:50%;background:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;box-shadow:0 4px 16px rgba(15,23,42,.08)}.diag-donut strong{font-size:34px;line-height:1;color:#0f172a}.diag-donut span{font-weight:900;color:#64748b;letter-spacing:.08em;text-transform:uppercase;font-size:11px}.diag-donut-card h3{margin:4px 0 8px}.diag-donut-card p{margin:0 auto 12px;max-width:360px;color:#64748b}.diag-donut-legend{display:grid;grid-template-columns:1fr 1fr;gap:7px;text-align:left}.diag-donut-legend span{font-size:12px;font-weight:800;color:#334155;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:7px}.diag-donut-legend i{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:6px}.diag-donut-legend i.active{background:#16a34a}.diag-donut-legend i.ready{background:#2563eb}.diag-donut-legend i.idle{background:#cbd5e1}.diag-donut-legend i.attention{background:#f59e0b}.diag-metrics-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.diag-metric{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:16px;box-shadow:0 8px 20px rgba(15,23,42,.05)}.diag-metric b{display:block;font-size:32px;line-height:1;margin-bottom:7px}.diag-metric span{display:block;font-weight:900;color:#0f172a}.diag-metric small{display:block;color:#64748b;margin-top:5px;line-height:1.4}.diag-metric.good{border-color:#bbf7d0;background:#f0fdf4}.diag-metric.warn{border-color:#fde68a;background:#fffbeb}.diag-metric.bad{border-color:#fecdd3;background:#fff7f8}.diag-process-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px}.diag-process{border:1px solid #e2e8f0;background:#f8fafc;border-radius:13px;padding:12px}.diag-process span{display:block;color:#64748b;font-weight:800;font-size:12px}.diag-process strong{display:block;margin-top:6px;font-size:18px;color:#0f172a}.diag-process.attention{background:#fffbeb;border-color:#fde68a}.diag-component-columns{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.diag-component-col{border:1px solid #e2e8f0;border-radius:14px;padding:12px;background:#fff}.diag-component-col h4{margin:0 0 10px;font-size:14px}.diag-component{border:1px solid #e2e8f0;border-radius:11px;padding:10px;margin-bottom:8px;background:#f8fafc}.diag-component b{display:block;font-size:13px;margin-bottom:4px;color:#0f172a}.diag-component span{display:block;color:#64748b;font-size:12px;line-height:1.35}.state-active{border-color:#bbf7d0}.state-ready{border-color:#bfdbfe}.state-idle{border-color:#e2e8f0}.state-attention{border-color:#fde68a;background:#fffbeb}
.diag-wrap{display:block;font-size:13px;line-height:1.45}.diag-wrap *{box-sizing:border-box}.diag-hero{display:flex;justify-content:space-between;gap:16px;align-items:center;margin-bottom:14px;padding:18px;border-radius:16px;background:linear-gradient(135deg,#0f172a,#1e3a8a);color:#fff;box-shadow:0 12px 28px rgba(15,23,42,.16)}.diag-hero h2{margin:3px 0 7px;font-size:25px}.diag-hero p{margin:0;color:#dbeafe;max-width:800px}.diag-kicker{font-size:11px;letter-spacing:.13em;text-transform:uppercase;color:#bfdbfe}.diag-hero-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}.diag-nav{display:grid;grid-template-columns:repeat(13,minmax(0,1fr));gap:5px;margin:0 0 14px}.diag-nav-item{padding:8px 6px;border:1px solid #dbe3ef;border-radius:10px;background:#fff;text-decoration:none;color:#334155;font-weight:700;font-size:12px;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.diag-nav-item.active,.diag-nav-item:hover{background:#0f172a;color:#fff;border-color:#0f172a}.diag-alert{padding:10px 13px;border-radius:12px;margin:10px 0;font-weight:700}.diag-alert.ok{background:#ecfdf5;color:#065f46;border:1px solid #bbf7d0}.diag-alert.bad{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3}.diag-note{background:#f8fafc;border:1px solid #e2e8f0;color:#475569;border-radius:12px;padding:10px 12px;margin:0 0 10px}.diag-score-grid{display:grid;grid-template-columns:2fr repeat(5,1fr);gap:10px;margin-bottom:14px}.diag-score,.diag-mini{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:14px;box-shadow:0 6px 16px rgba(15,23,42,.05)}.diag-score{display:flex;align-items:center;gap:14px}.diag-score-num{width:68px;height:68px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#f1f5f9;color:#0f172a;font-size:25px;font-weight:900}.diag-score.bad .diag-score-num{background:#fee2e2;color:#991b1b}.diag-score.warn .diag-score-num{background:#fef3c7;color:#92400e}.diag-score.good .diag-score-num{background:#dcfce7;color:#166534}.diag-score span,.diag-score small{display:block;color:#64748b;margin-top:3px}.diag-mini strong{display:block;font-size:25px}.diag-mini span{color:#64748b;font-weight:700}.diag-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:12px;margin-bottom:14px}.diag-card{display:flex;gap:12px;padding:14px;border-radius:14px;text-decoration:none;color:#0f172a;background:#fff;border:1px solid #e2e8f0;box-shadow:0 8px 18px rgba(15,23,42,.05);min-width:0}.diag-card.danger{border-color:#fecdd3;background:#fff7f8}.diag-card.warning{border-color:#fde68a;background:#fffbeb}.diag-card-icon{font-size:25px}.diag-card h3{margin:0 0 5px;font-size:16px}.diag-card p{margin:0 0 9px;color:#64748b}.diag-card b{font-size:12px;color:#334155}.diag-panel{background:#fff;border:1px solid #e2e8f0;border-radius:15px;padding:16px;margin-bottom:14px;box-shadow:0 7px 18px rgba(15,23,42,.05);min-width:0}.diag-panel h3{margin:0 0 8px;font-size:18px}.diag-empty{background:#fff;border:1px dashed #cbd5e1;border-radius:15px;padding:24px;text-align:center;color:#475569}.diag-empty.small{padding:16px}.diag-findings{display:grid;gap:10px}.diag-finding{display:grid;grid-template-columns:minmax(0,1fr);gap:10px;width:100%;border:1px solid #e2e8f0;border-left-width:4px;border-radius:14px;padding:13px;background:#fff;box-shadow:0 4px 12px rgba(15,23,42,.04);text-decoration:none;color:#0f172a;min-width:0}.diag-finding.selectable{grid-template-columns:30px minmax(0,1fr);cursor:pointer}.diag-finding.selectable:hover{background:#f8fafc}.diag-finding.sev-critical{border-left-color:#7f1d1d}.diag-finding.sev-high{border-left-color:#dc2626}.diag-finding.sev-medium{border-left-color:#f59e0b}.diag-finding.sev-low{border-left-color:#0ea5e9}.diag-finding-main{min-width:0}.diag-finding-head{display:flex;gap:7px;align-items:center;flex-wrap:wrap;margin-bottom:6px}.diag-finding h4{margin:0 0 5px;font-size:15px;line-height:1.35}.diag-message{margin:0 0 10px;color:#475569;overflow-wrap:anywhere}.diag-finding-meta{display:grid;grid-template-columns:minmax(220px,.9fr) minmax(260px,1.1fr);gap:10px;align-items:stretch}.diag-meta-box{min-width:0;background:#f8fafc;border:1px solid #e2e8f0;border-radius:11px;padding:10px;overflow-wrap:anywhere}.diag-meta-box b{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;margin-bottom:5px}.diag-meta-box code{display:block;white-space:normal;word-break:break-all;color:#334155;background:transparent;font-size:12px;line-height:1.4}.diag-meta-box small{display:block;margin-top:4px;color:#64748b}.diag-meta-box.recommendation p{margin:0;color:#334155;white-space:normal;overflow-wrap:anywhere;word-break:normal;line-height:1.45}.diag-check{display:flex;align-items:flex-start;justify-content:center;padding-top:2px}.diag-check input{width:18px;height:18px;margin:0;accent-color:#2563eb;cursor:pointer}.diag-badge,.diag-section-pill,.diag-action-pill{display:inline-block;padding:4px 8px;border-radius:999px;font-weight:800;font-size:11px}.diag-badge.critical{background:#7f1d1d;color:#fff}.diag-badge.high{background:#fee2e2;color:#991b1b}.diag-badge.medium{background:#fef3c7;color:#92400e}.diag-badge.low{background:#e0f2fe;color:#075985}.diag-badge.info{background:#e2e8f0;color:#334155}.diag-section-pill{background:#eef2ff;color:#3730a3}.diag-action-pill{background:#ecfdf5;color:#047857}.diag-evidence{margin-top:9px}.diag-evidence summary{cursor:pointer;color:#475569;font-weight:700}.diag-evidence pre{margin:8px 0 0;white-space:pre-wrap;overflow-wrap:anywhere;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px;max-height:220px;overflow:auto}.diag-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.diag-select{padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px;background:#fff}.diag-two{display:grid;grid-template-columns:1fr 1fr;gap:14px}.diag-list{display:grid;gap:9px}.diag-item{border:1px solid #e2e8f0;border-radius:12px;padding:11px;background:#fff;min-width:0}.diag-muted{color:#64748b}.diag-code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px;white-space:pre-wrap;overflow-wrap:anywhere}.critical{color:#991b1b}.high{color:#b91c1c}.medium{color:#92400e}.low{color:#075985}.quarantineable{color:#6d28d9}.diag-clean-layout{display:grid;grid-template-columns:minmax(280px,.8fr) minmax(420px,1.2fr);gap:14px;align-items:start}.diag-plan-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:10px 0}.diag-plan-stat{padding:12px;border-radius:12px;border:1px solid #e2e8f0;background:#f8fafc}.diag-plan-stat strong{display:block;font-size:20px}.diag-group-title{display:flex;justify-content:space-between;gap:10px;align-items:center;margin:18px 0 10px}.diag-group-title h4{margin:0}.diag-group-title span{color:#64748b;font-weight:700}.diag-clean-layout .diag-group-title+.diag-muted{display:block;margin:0 0 16px;line-height:1.45}.diag-clean-layout .diag-group-title+.diag-muted+.diag-findings{margin-top:8px}.diag-clean-layout .diag-findings{align-content:start}.diag-submitbar{position:sticky;bottom:0;margin-top:12px;background:rgba(255,255,255,.94);border:1px solid #e2e8f0;border-radius:13px;padding:10px;display:flex;gap:10px;align-items:center;justify-content:space-between;backdrop-filter:blur(6px)}.diag-safe-clean-panel{display:flex;flex-direction:column;min-height:205px}.diag-safe-clean-panel>.diag-muted{margin-bottom:14px}.diag-safe-clean-form{margin-top:auto;display:grid;gap:12px;padding-top:16px;border-top:1px solid #e2e8f0}.diag-safe-clean-controls{align-self:stretch}.diag-confirm-row{display:flex;align-items:flex-start;gap:9px;width:100%;border:1px solid #e2e8f0;border-radius:12px;padding:10px 11px;background:#fff;line-height:1.35}.diag-confirm-row input{flex:0 0 auto;width:16px;height:16px;margin:2px 0 0;accent-color:#2563eb}.diag-confirm-row span{display:block;min-width:0;color:#334155}.diag-form-actions{display:flex;justify-content:flex-start;align-items:center;margin-top:6px}.diag-form-actions .btn{min-height:36px;padding-left:16px;padding-right:16px}.diag-clean-result{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:13px}.diag-clean-result div{min-width:0;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:10px;text-align:center}.diag-clean-result strong{display:block;font-size:18px;color:#0f172a;line-height:1.1}.diag-clean-result span{display:block;margin-top:4px;font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.03em}.diag-clean-layout>.diag-panel,.diag-clean-layout>div{min-width:0}.diag-panel-headline{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}.diag-panel-headline h3{margin-bottom:3px}.diag-report-list{display:grid;gap:9px}.diag-report-row{display:flex;align-items:center;justify-content:space-between;gap:10px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;padding:10px 11px;min-width:0}.diag-report-row:hover{border-color:#bfdbfe;box-shadow:0 8px 20px rgba(15,23,42,.06)}.diag-report-main{display:grid;gap:3px;min-width:0;color:#0f172a;text-decoration:none;flex:1}.diag-report-main strong{font-size:12px;line-height:1.25;overflow-wrap:anywhere}.diag-report-main span{font-size:12px;color:#475569;overflow-wrap:anywhere}.diag-report-main small{font-size:11px;color:#64748b;overflow-wrap:anywhere}.diag-report-actions{display:flex;align-items:center;gap:7px;flex-wrap:wrap;justify-content:flex-end}.diag-inline-delete{margin:0;display:inline-flex}.btn-danger-soft{background:#fff1f2!important;border-color:#fecdd3!important;color:#be123c!important}.btn-danger-soft:hover{background:#ffe4e6!important;color:#9f1239!important}.diag-report-list.wide .diag-report-row{align-items:flex-start}.diag-report-list.wide .diag-report-main strong{font-size:13px}.diag-super-panel{display:flex;justify-content:space-between;gap:14px;align-items:center;background:#fff7ed;border:1px solid #fed7aa;border-radius:14px;padding:12px 14px;margin:0 0 12px;box-shadow:0 7px 18px rgba(15,23,42,.04)}.diag-super-panel.active{background:#fff1f2;border-color:#fecdd3}.diag-super-panel strong{display:block;color:#9a3412;margin-bottom:3px}.diag-super-panel.active strong{color:#9f1239}.diag-super-panel p{margin:0;color:#7c2d12;line-height:1.35}.diag-super-panel.active p{color:#881337}.diag-switch{display:inline-flex;align-items:center;gap:8px;border:1px solid #fed7aa;background:#fff;color:#9a3412;border-radius:999px;padding:8px 12px;font-weight:900;white-space:nowrap;cursor:pointer}.diag-switch span{width:34px;height:20px;border-radius:999px;background:#cbd5e1;position:relative;display:inline-block}.diag-switch span:before{content:'';position:absolute;left:3px;top:3px;width:14px;height:14px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.18)}.diag-switch.on{border-color:#fecdd3;color:#be123c}.diag-switch.on span{background:#e11d48}.diag-switch.on span:before{left:17px}.diag-action-pill.locked{background:#f1f5f9;color:#475569}.diag-finding.core-locked{grid-template-columns:30px minmax(0,1fr);background:#f8fafc;border-left-color:#94a3b8}.diag-lock{font-size:18px;color:#64748b}.diag-disabled{font-weight:900;color:#94a3b8}.diag-super-result{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-top:13px}.diag-super-result div{min-width:0;background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;padding:10px;text-align:center}.diag-super-result strong{display:block;font-size:18px;color:#9a3412}.diag-super-result span{display:block;margin-top:4px;font-size:11px;color:#7c2d12;text-transform:uppercase;letter-spacing:.03em}.btn-super-danger{background:#be123c!important;border-color:#be123c!important;color:#fff!important}.btn-super-danger:hover{background:#9f1239!important;border-color:#9f1239!important}@media(max-width:760px){.diag-super-panel{display:block}.diag-super-panel form{margin-top:10px}.diag-super-result{grid-template-columns:1fr 1fr}}@media(max-width:1180px){.diag-nav{grid-template-columns:repeat(auto-fit,minmax(92px,1fr))}.diag-score-grid{grid-template-columns:1fr 1fr 1fr}.diag-score{grid-column:1/-1}.diag-clean-layout{grid-template-columns:1fr}}@media(max-width:760px){.diag-panel-headline{display:block}.diag-panel-headline .btn{margin-top:10px}.diag-report-row{align-items:flex-start;flex-direction:column}.diag-report-actions{justify-content:flex-start;width:100%}.diag-report-actions .btn,.diag-inline-delete .btn{width:auto}.diag-clean-result{grid-template-columns:1fr}.diag-form-actions .btn{width:100%}.diag-hero{display:block}.diag-hero-actions{justify-content:flex-start;margin-top:12px}.diag-score-grid{grid-template-columns:1fr 1fr}.diag-two{grid-template-columns:1fr}.diag-finding-meta{grid-template-columns:1fr}.diag-nav-item{font-size:11px;padding:7px 5px}.diag-submitbar{position:static;display:block}.diag-submitbar .btn{margin-top:8px;width:100%}}.diag-tab-summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:0 0 14px}.diag-tab-mini{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:13px;box-shadow:0 6px 16px rgba(15,23,42,.05)}.diag-tab-mini b{display:block;font-size:25px;line-height:1}.diag-tab-mini span{display:block;color:#64748b;font-weight:800;margin-top:5px}.diag-tab-mini.good{border-color:#bbf7d0;background:#f0fdf4}.diag-tab-mini.warn{border-color:#fde68a;background:#fffbeb}.diag-tab-mini.bad{border-color:#fecdd3;background:#fff7f8}.diag-explain-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.diag-explain-card{border:1px solid #e2e8f0;border-radius:13px;background:#f8fafc;padding:12px}.diag-explain-card strong{display:block;font-size:15px;color:#0f172a;margin-bottom:5px}.diag-explain-card p{margin:0 0 9px;color:#475569;line-height:1.45}.diag-explain-card b{display:inline-block;border-radius:999px;background:#eef2ff;color:#3730a3;padding:5px 9px;font-size:12px}.diag-split-summary.compact .diag-split-card{padding:12px}.diag-split-summary.compact .diag-split-card h3{font-size:15px}.diag-split-summary.compact .diag-split-card p{font-size:12px}.diag-split-summary.compact .diag-split-card strong{font-size:22px}@media(max-width:760px){.diag-tab-summary{grid-template-columns:1fr 1fr}.diag-explain-grid{grid-template-columns:1fr}}.diag-mode-note{border:1px solid #bfdbfe;background:#eff6ff;color:#1e3a8a;border-radius:14px;padding:12px 14px;margin:0 0 14px}.diag-mode-note strong{display:block;margin-bottom:4px;color:#1e40af}.diag-context-pill{display:inline-block;padding:4px 8px;border-radius:999px;font-weight:800;font-size:11px}.diag-context-pill.site{background:#ecfdf5;color:#047857}.diag-context-pill.release{background:#fff7ed;color:#9a3412}.diag-split-summary{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:0 0 14px}.diag-split-card{border:1px solid #e2e8f0;background:#fff;border-radius:15px;padding:14px;box-shadow:0 7px 18px rgba(15,23,42,.05)}.diag-split-card h3{margin:0 0 6px}.diag-split-card p{margin:0;color:#64748b}.diag-split-card strong{font-size:24px;display:block;margin-top:8px}.diag-split-card.live strong{color:#047857}.diag-split-card.release strong{color:#9a3412}@media(max-width:760px){.diag-split-summary{grid-template-columns:1fr}}
CSS; }
}

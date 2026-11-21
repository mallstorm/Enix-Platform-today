<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;
use Throwable;

/** ACC 3.0 admin sections: overview, agents & providers, quality / sources / checks, budgets, event log, calendar. Read-only except calendar forms. */
final class EditorialDashboard
{
    private const STATES=['preparing'=>'Подготовка','waiting'=>'Ожидает времени выхода','revising'=>'Автоматическая доработка','published'=>'Опубликовано','needs_review'=>'Ручное рассмотрение','missed'=>'Слот пропущен','paused'=>'Приостановлено','cancelled'=>'Отменено'];
    public function __construct(private AiContentRepository $repo) {}
    private function h(mixed $s): string { return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    private function url(string $view,array $extra=[]): string { return '?'.http_build_query(['page'=>'extensions','section'=>'runtime_page','extension'=>'enix_ai_content_center','extension_page'=>'workspace','acc_view'=>$view]+$extra); }
    private function form(string $action): string { return '<input type="hidden" name="csrf_token" value="'.$this->h($_SESSION['csrf_token'] ?? '').'"><input type="hidden" name="acc_action" value="'.$this->h($action).'">'; }
    private function money(float $v): string { $n=rtrim(rtrim(number_format($v,6,'.',''),'0'),'.');return '$'.($n===''?'0':$n); }
    public function render(string $view): string
    {
        try {
            return match($view) { 'overview'=>$this->overview(),'agents'=>$this->agents(),'quality'=>$this->quality(),'budgets'=>$this->budgets(),'log'=>$this->log(),'calendar'=>$this->calendar(),default=>'' };
        } catch (Throwable $e) { return '<div class="aicc-alert error">'.$this->h($e->getMessage()).'</div>'; }
    }
    private function overview(): string
    {
        $svc=$this->repo->editorial();$auto=$this->repo->automation();$channels=$svc->channels();
        $calendar=$auto->ready()?$auto->calendar():[];$events=$auto->ready()?$auto->events():[];
        $unread=count(array_filter($events,static fn($e)=>empty($e['acknowledged_at'])));
        ob_start(); ?>
        <section class="aicc-card" data-editorial-overview="1"><h3>Обзор редакций</h3>
        <p>Редакций: <?= count($channels) ?> · выпусков в календаре: <?= count($calendar) ?> · непрочитанных исключений: <?= $unread ?>. Агенты работают по цепочке «Исследование → План → Черновик → Критика → Фактчекинг → SEO → Утверждение → Публикация»; провал любой проверки публикацию не пропускает.</p></section>
        <?php foreach ($channels as $ch): $id=(int)$ch['id'];$policy=$this->repo->research()->policy($id);$mode=($policy['automation']['mode'] ?? 'moderated');
            $count=[];foreach ($calendar as $row) { if ((int)$row['channel_id']===$id) { $count[$row['status']]=($count[$row['status']] ?? 0)+1; } }
            $ready=count(array_filter($this->repo->research()->candidates($id),static fn($c)=>$c['status']==='ready')); ?>
        <section class="aicc-card"><h4><?= $this->h($ch['name']) ?></h4>
        <p><?= !empty($ch['enabled'])?'Включена':'Пауза' ?> · режим: <?= $mode==='automatic'?'автоматическая публикация':'модерация администратором' ?> · следующий слот (UTC): <?= $this->h($ch['next_run_at'] ?? '—') ?> · тем к подготовке: <?= $ready ?></p>
        <p>Календарь: <?php foreach (self::STATES as $k=>$label) { if (!empty($count[$k])) { echo $this->h($label.': '.$count[$k].'; '); } } if (!$count) { echo 'нет выпусков'; } ?></p>
        <?php if (!empty($ch['last_error'])): ?><div class="aicc-alert error"><?= $this->h($ch['last_error']) ?></div><?php endif; ?></section>
        <?php endforeach; if (!$channels): ?><div class="aicc-empty">Создайте первую редакцию в разделе «Редакции».</div><?php endif;
        return (string)ob_get_clean();
    }
    private function agents(): string
    {
        ob_start(); ?>
        <section class="aicc-card" data-editorial-agents="1"><h3>Агенты и провайдеры</h3><p>Семь логических агентов. Один провайдер и одна модель могут обслуживать несколько агентов; пустое поле означает активный профиль Provider Hub. Ключи хранятся только в Provider Hub. Настройка выполняется в разделе «Банк тем» для каждой редакции; платный провайдер автоматически не подменяется.</p></section>
        <?php foreach ($this->repo->editorial()->channels() as $ch): $policy=$this->repo->research()->policy((int)$ch['id']); ?>
        <section class="aicc-card"><h4><?= $this->h($ch['name']) ?> <a class="aicc-btn" href="<?= $this->h($this->url('topics',['channel_id'=>(int)$ch['id']])) ?>">Настроить</a></h4><div class="aicc-table-wrap"><table><thead><tr><th>Агент</th><th>Стадии</th><th>Провайдер</th><th>Модель</th><th>Лимит в сутки</th></tr></thead><tbody>
        <?php foreach (EditorialAgents::AGENTS as $agent=>[$label,$role,$fallback]):
            $stages=array_keys(array_filter(EditorialAgents::STAGES,static fn($a)=>$a===$agent)); ?>
        <tr><td><strong><?= $this->h($label) ?></strong></td><td><?= $this->h($stages?implode(', ',$stages):($agent==='publisher'?'публикация от назначенного автора':'—')) ?></td>
        <?php if ($role===null): ?><td colspan="3">Детерминированный шаг без AI: публикует только после шлюза доказательств и только в окно календаря.</td>
        <?php else: $provider=(string)($policy['providers'][$role] ?? '') ?: ($fallback?(string)($policy['providers'][$fallback] ?? ''):'');$model=(string)($policy['models'][$role] ?? '') ?: ($fallback?(string)($policy['models'][$fallback] ?? ''):'');$lim=$policy['automation']['agent_day_usd'][$agent] ?? null; ?>
        <td><?= $this->h($provider!==''?ProviderRegistry::title($provider):'Активный профиль Provider Hub') ?></td><td><?= $this->h($model!==''?$model:'модель профиля') ?></td><td><?= $lim!==null?$this->h($this->money((float)$lim)):'без лимита' ?></td><?php endif; ?></tr>
        <?php endforeach; ?></tbody></table></div></section><?php endforeach;
        return (string)ob_get_clean();
    }
    private function quality(): string
    {
        $svc=$this->repo->editorial();$count=0;
        ob_start(); ?>
        <section class="aicc-card" data-editorial-quality="1"><h3>Качество, источники и проверки</h3><p>Показано последнее состояние шлюза доказательств по последним материалам. Источники — недоверенные данные: фрагменты с инструкциями для AI исключаются.</p></section>
        <section class="aicc-card"><div class="aicc-table-wrap"><table><thead><tr><th>Материал</th><th>Шлюз</th><th>Утверждения</th><th>Источники</th></tr></thead><tbody>
        <?php foreach ($svc->items() as $item): if (++$count>25) { break; }
            $project=$this->repo->project((int)$item['project_id']);$report=$this->repo->latestArtifact((int)$item['project_id'],'evidence_report');
            $by=[];foreach ((array)($report['claims'] ?? []) as $c) { $by[$c['verification_status']]=($by[$c['verification_status']] ?? 0)+1; }
            try { $gate=$this->repo->evidence()->gate($item); } catch (Throwable $e) { $gate=['passed'=>false,'blockers'=>[$e->getMessage()]]; } ?>
        <tr><td><?= $this->h($project['name'] ?? 'Проект удалён') ?></td><td><?= $gate['passed']?'Допуск есть':'Допуска нет' ?><?php foreach (array_slice((array)$gate['blockers'],0,4) as $b): ?><small><?= $this->h($b) ?></small><?php endforeach; ?></td>
        <td><?php foreach ($by as $k=>$n) { echo $this->h($k.': '.$n).'<br>'; } if (!$by) { echo '—'; } ?></td>
        <td><?php foreach ((array)($report['sources'] ?? []) as $s): ?><small><?= $this->h(($s['url'] ?? '') ?: ($s['id'] ?? '')) ?> · <?= $this->h(substr((string)($s['checksum'] ?? ''),0,12)) ?><?= !empty($s['injection_flags'])?' · помечен: '.$this->h(implode(',',$s['injection_flags'])):'' ?></small><?php endforeach; ?></td></tr>
        <?php endforeach; ?></tbody></table></div></section>
        <?php $q=array_values(array_filter($this->audit(300),static fn($r)=>$r['action']==='editorial_source_quarantined')); if ($q): ?>
        <section class="aicc-card"><h4>Источники в карантине</h4><?php foreach (array_slice($q,0,20) as $row): $ctx=json_decode((string)$row['context_json'],true) ?: []; ?><p><?= $this->h($row['created_at'].' · '.($ctx['url'] ?? $ctx['id'] ?? '').' · '.implode(', ',(array)($ctx['findings'] ?? []))) ?></p><?php endforeach; ?></section><?php endif;
        return (string)ob_get_clean();
    }
    private function budgets(): string
    {
        ob_start(); ?>
        <section class="aicc-card" data-editorial-budgets="1"><h3>Бюджеты и расход</h3><p>Расход учитывается после ответа провайдера. Если провайдер не вернул число токенов, стоимость неизвестна: в учёте остаётся зарезервированная оценка, и строка помечена «оценка». Лимиты проверяются до запроса.</p></section>
        <?php foreach ($this->repo->editorial()->channels() as $ch): $id=(int)$ch['id'];$a=(array)($this->repo->research()->policy($id)['automation'] ?? []);$ledger=$this->repo->budget()->ledger($id); ?>
        <section class="aicc-card"><h4><?= $this->h($ch['name']) ?></h4>
        <p>Лимиты: сутки <?= $this->h($this->money((float)($a['day_usd'] ?? 0))) ?> / <?= (int)($a['day_requests'] ?? 0) ?> запросов; месяц <?= $this->h($this->money((float)($a['month_usd'] ?? 0))) ?> / <?= (int)($a['month_requests'] ?? 0) ?>; статья: <?= isset($a['article_usd'])?$this->h($this->money((float)$a['article_usd'])):'без лимита' ?>; токены статьи/сутки/месяц: <?= $this->h((string)($a['article_tokens'] ?? '—').' / '.(string)($a['day_tokens'] ?? '—').' / '.(string)($a['month_tokens'] ?? '—')) ?>.</p>
        <?php foreach ($this->repo->budget()->windows($id) as $w): ?><p><?= $this->h($w['window_key']) ?>: запросов <?= (int)$w['request_count'] ?>, учтено <?= $this->h($this->money((float)$w['spent'])) ?>, резерв <?= $this->h($this->money((float)$w['reserved'])) ?></p><?php endforeach; ?>
        <?php if (!$ledger['ready']): ?><p>Расход по агентам и статьям появится после применения миграции 004_ai_editorial_agents.sql.</p><?php else: ?>
        <?php if ($ledger['unknown']): ?><div class="aicc-alert">Запросов с неизвестной стоимостью: <?= (int)$ledger['unknown'] ?> — в учёте использована оценка.</div><?php endif; ?>
        <div class="aicc-table-wrap"><table><thead><tr><th>Агент</th><th>Запросов</th><th>Расход</th><th>Токены</th></tr></thead><tbody>
        <?php foreach ($ledger['agents'] as $agent=>$row): ?><tr><td><?= $this->h(EditorialAgents::label((string)$agent)) ?></td><td><?= (int)$row['requests'] ?></td><td><?= $this->h($this->money($row['amount'])) ?><?= $row['estimated']?' (оценка)':'' ?></td><td><?= (int)$row['tokens'] ?></td></tr><?php endforeach; ?></tbody></table></div>
        <div class="aicc-table-wrap"><table><thead><tr><th>Статья (проект)</th><th>Запросов</th><th>Расход</th><th>Токены</th></tr></thead><tbody>
        <?php foreach (array_slice($ledger['articles'],0,30,true) as $project=>$row): ?><tr><td><?= $project?'#'.(int)$project.' '.$this->h($this->repo->project((int)$project)['name'] ?? ''):'без статьи' ?></td><td><?= (int)$row['requests'] ?></td><td><?= $this->h($this->money($row['amount'])) ?><?= $row['estimated']?' (оценка)':'' ?></td><td><?= (int)$row['tokens'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <?php endforeach;
        return (string)ob_get_clean();
    }
    /** @return array<int,array<string,mixed>> */
    private function audit(int $limit): array { try { return $this->repo->auditLog($limit); } catch (Throwable) { return []; } }
    private function log(): string
    {
        $events=$this->repo->automation()->events();
        ob_start(); ?>
        <section class="aicc-card" data-editorial-log="1"><h3>Журнал событий и ошибок</h3><p>Непрочитанные исключения требуют решения администратора; при настроенных Telegram-уведомлениях они также ставятся в очередь доставки.</p>
        <?php foreach (array_slice($events,0,100) as $e): ?><article><p><strong><?= $this->h($e['created_at']) ?> UTC</strong> · редакция #<?= (int)$e['channel_id'] ?><?= $e['item_id']?' · выпуск #'.(int)$e['item_id']:'' ?> — <?= $this->h($e['message']) ?></p>
        <?php if (empty($e['acknowledged_at'])): ?><form method="post"><?= $this->form('editorial_acknowledge') ?><input type="hidden" name="event_id" value="<?= (int)$e['id'] ?>"><button class="aicc-btn">Прочитано</button></form><?php endif; ?></article><?php endforeach; if (!$events): ?><div class="aicc-empty">Исключений нет.</div><?php endif; ?></section>
        <section class="aicc-card"><h4>Действия системы</h4><?php foreach (array_slice(array_filter($this->audit(300),static fn($r)=>str_starts_with((string)$r['action'],'editorial_')),0,60) as $r): ?><p><?= $this->h($r['created_at'].' · '.$r['action'].' · '.Text::sub((string)$r['context_json'],0,200)) ?></p><?php endforeach; ?></section>
        <?php return (string)ob_get_clean();
    }
    private function calendar(): string
    {
        if (!$this->repo->automation()->ready()) { return '<section class="aicc-card">Для календаря примените миграцию 003_ai_editorial_automation.sql.</section>'; }
        $range=in_array($_GET['range'] ?? 'week',['day','week','month'],true)?(string)($_GET['range'] ?? 'week'):'week';
        $days=$this->repo->automation()->calendarView($range);
        ob_start(); ?>
        <section class="aicc-card" data-editorial-calendar="1"><h3>Календарь редакций</h3><p>Время в UTC. Выпуск можно перенести, приостановить, отменить или подготовить заново; публикация всё равно требует свежего допуска проверок и происходит один раз. <?php foreach (['day'=>'День','week'=>'Неделя','month'=>'Месяц'] as $r=>$label): ?><a class="aicc-btn<?= $range===$r?' active':'' ?>" href="<?= $this->h($this->url('calendar',['range'=>$r])) ?>"><?= $label ?></a> <?php endforeach; ?></p></section>
        <?php foreach ($days as $day): ?><section class="aicc-card"><h4><?= $this->h($day['date']) ?></h4>
        <?php foreach ($day['rows'] as $row): $s=(string)$row['status']; ?><article><p><strong><?= $this->h(substr($row['publish_at'],11,5)) ?></strong> · <?= $this->h($row['channel_name']) ?> · <?= $this->h($row['title']) ?> — <?= $this->h(self::STATES[$s] ?? $s) ?><?php if (!empty($row['last_error'])): ?><small><?= $this->h($row['last_error']) ?></small><?php endif; ?></p>
        <div class="inline-actions">
        <?php if (in_array($s,['preparing','waiting','revising','paused','needs_review'],true)): ?><form method="post"><?= $this->form('editorial_calendar_move') ?><input type="hidden" name="item_id" value="<?= (int)$row['item_id'] ?>"><input type="datetime-local" name="publish_at" required><button class="aicc-btn">Перенести (UTC)</button></form><?php endif; ?>
        <?php if (in_array($s,['preparing','waiting','revising'],true)): ?><form method="post"><?= $this->form('editorial_calendar_pause') ?><input type="hidden" name="item_id" value="<?= (int)$row['item_id'] ?>"><button class="aicc-btn">Приостановить</button></form><?php endif; ?>
        <?php if ($s==='paused'): ?><form method="post"><?= $this->form('editorial_calendar_resume') ?><input type="hidden" name="item_id" value="<?= (int)$row['item_id'] ?>"><button class="aicc-btn">Возобновить</button></form><?php endif; ?>
        <?php if (!in_array($s,['published','cancelled'],true)): ?><form method="post"><?= $this->form('editorial_calendar_cancel') ?><input type="hidden" name="item_id" value="<?= (int)$row['item_id'] ?>"><input name="reason" placeholder="Причина" maxlength="500"><button class="aicc-btn">Отменить</button></form><?php endif; ?>
        <?php if (in_array($s,['cancelled','missed','needs_review','paused'],true)): ?><form method="post"><?= $this->form('editorial_calendar_reprepare') ?><input type="hidden" name="item_id" value="<?= (int)$row['item_id'] ?>"><input type="datetime-local" name="publish_at"><button class="aicc-btn">Подготовить заново</button></form><?php endif; ?>
        </div></article><?php endforeach; ?></section><?php endforeach; if (!$days): ?><div class="aicc-empty">В выбранном периоде выпусков нет.</div><?php endif;
        return (string)ob_get_clean();
    }
}

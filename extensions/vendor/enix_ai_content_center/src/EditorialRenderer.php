<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;

use RuntimeException;
use Throwable;

/** Thin admin UI: author/category identities are resolved and checked server-side. */
final class EditorialRenderer
{
    /** @param null|callable(int):callable $askFactory builds an `ask(prompt,options)` closure for a channel (style preview). */
    public function __construct(private EditorialService $service, private AiContentRepository $repo, private $askFactory=null) {}

    public function handle(string $action, array $input, int $actor): string
    {
        $this->service->assertAdministrator($actor);
        $item=(int)($input['item_id'] ?? 0); $channel=(int)($input['channel_id'] ?? 0);
        $_GET['acc_view']=str_contains($action,'channel') || $action==='editorial_queue_now'?'channels':'review';
        if ($item) { $_GET['item_id']=$item; }
        if (str_starts_with($action,'editorial_calendar_')) {
            $_GET['acc_view']='calendar';$auto=$this->repo->automation();
            return match($action) {
                'editorial_calendar_move'=>(function() use($auto,$item,$input,$actor){ $auto->move($item,(string)($input['publish_at'] ?? ''),$actor);return 'Выпуск перенесён. Публикация требует актуального допуска проверок.'; })(),
                'editorial_calendar_pause'=>(function() use($auto,$item,$actor){ $auto->pause($item,$actor);return 'Выпуск приостановлен.'; })(),
                'editorial_calendar_resume'=>(function() use($auto,$item,$actor){ $auto->resume($item,$actor);return 'Выпуск возобновлён.'; })(),
                'editorial_calendar_cancel'=>(function() use($auto,$item,$input,$actor){ $auto->cancel($item,$actor,(string)($input['reason'] ?? ''));return 'Выпуск отменён.'; })(),
                'editorial_calendar_reprepare'=>(function() use($auto,$item,$input,$actor){ $auto->reprepare($item,$actor,(string)($input['publish_at'] ?? '')?:null);return 'Выпуск поставлен на повторную подготовку.'; })(),
                default=>throw new RuntimeException('Неизвестное действие календаря.'),
            };
        }
        if ($action==='editorial_style_preview') {
            $_GET['acc_view']='topics';$_GET['channel_id']=$channel;
            if (!$this->askFactory) { throw new RuntimeException('Превью стиля недоступно в этом контексте.'); }
            $preview=(new EditorialStylePreview($this->repo))->generate($channel,$actor,($this->askFactory)($channel));
            $_SESSION['acc_style_preview']=['channel_id'=>$channel]+$preview;
            return 'Превью стиля подготовлено. Оно не сохраняется как материал и не публикуется.';
        }
        if ($action==='editorial_acknowledge') { $this->repo->automation()->acknowledge((int)($input['event_id'] ?? 0),$actor);$_GET['acc_view']='log';return 'Уведомление прочитано.'; }
        if (in_array($action,['editorial_save_policy','editorial_discover','editorial_candidate','editorial_reject_candidate','editorial_style_preview'],true)) { $_GET['acc_view']='topics';$_GET['channel_id']=$channel; }
        if ($action==='editorial_save_policy') { $this->repo->research()->savePolicy($input,$actor);return 'Источники и правила сохранены. Для ожидающих статей обновите назначение и проверку.'; }
        if ($action==='editorial_discover') { $id=$this->repo->research()->queueDiscovery($channel,$actor);return 'Поиск тем поставлен в очередь: проект #'.$id.'.'; }
        if ($action==='editorial_candidate') { $id=$this->repo->research()->queueCandidate((int)($input['candidate_id'] ?? 0),$actor);return 'Тема передана на подготовку: проект #'.$id.'.'; }
        if ($action==='editorial_reject_candidate') { $this->repo->research()->rejectCandidate((int)($input['candidate_id'] ?? 0),(string)($input['reason'] ?? ''),$actor);return 'Тема отклонена.'; }
        if ($action==='editorial_verify') { $this->repo->evidence()->queue($item,$actor);return 'Проверка финальной версии поставлена в очередь.'; }

        if ($action==='editorial_save_setup') {
            $_GET['acc_view']='channels';
            if ($channel) { $_GET['channel_id']=$channel; }
            $_GET['channel_id']=$this->service->saveSetup($input,$actor);
            return 'Редакция сохранена: автор, источники, расписание и режим выпуска.';
        }
        if ($action==='editorial_save_channel') {
            $_GET['channel_id']=$this->service->saveChannel($input,$actor);
            return 'Редакция сохранена. Режим выпуска и источники настраиваются в разделе «Банк тем». Ожидающие материалы после изменения правил проверяются заново.';
        }
        if ($action==='editorial_toggle_channel') {
            $this->service->setEnabled($channel,!empty($input['enabled']),$actor); return 'Расписание подготовки обновлено.';
        }
        if ($action==='editorial_queue_now') {
            $id=$this->service->queueNow($channel,(string)($input['request_key'] ?? ''),$actor);
            return 'Материал #'.$id.' поставлен в очередь. Для фоновой подготовки должен работать cron AI Content Center.';
        }
        if ($action==='editorial_save_article') {
            $this->service->saveArticle($item,(string)($input['content_hash'] ?? ''),(string)($input['article_html'] ?? ''),$actor);
            return 'Текст сохранён новой версией. Проверьте результат и одобрите его заново.';
        }
        if ($action==='editorial_review') {
            $this->service->review($item,(string)($input['content_hash'] ?? ''),(string)($input['decision'] ?? ''),(string)($input['review_note'] ?? ''),$actor);
            return 'Решение сохранено. Одобрение относится только к этой версии статьи.';
        }
        if ($action==='editorial_publish' || $action==='editorial_cms_draft') {
            $id=$this->service->publish($item,$actor,$action==='editorial_publish',(string)($input['content_hash'] ?? ''));
            return ($action==='editorial_publish'?'Опубликован материал CMS #':'Создан черновик CMS #').$id.' от назначенного автора.';
        }
        if ($action==='editorial_rebind') { $this->service->rebind($item,$actor); return 'Назначение обновлено. Проверьте автора, категорию и текст перед новым одобрением.'; }
        if ($action==='editorial_revision') { $this->service->requestRevision($item,$actor); return 'Материал поставлен на доработку с вашими замечаниями.'; }
        throw new RuntimeException('Неизвестное редакционное действие.');
    }

    public function render(string $view, int $actor): string
    {
        try {
            $this->service->assertAdministrator($actor);
            if (!$this->service->ready()) { return '<section class="aicc-card"><h3>Подготовка редакций</h3><p>Примените миграцию 001_ai_editorial_channels.sql. Существующие проекты сохраняются.</p><a class="aicc-btn" href="?page=migrations">База данных и миграции</a></section>'; }
            return match($view) { 'channels'=>$this->channels(),'topics'=>$this->topics(),'calendar'=>(new EditorialDashboard($this->repo))->render('calendar'),'overview','agents','quality','budgets','log'=>(new EditorialDashboard($this->repo))->render($view),default=>$this->review() };
        } catch (Throwable $e) { return '<div class="aicc-alert error">'.$this->h($e->getMessage()).'</div>'; }
    }

    private function calendar(): string
    {
        if (!$this->repo->automation()->ready()) { return '<section class="aicc-card">Для календаря примените миграцию 003_ai_editorial_automation.sql.</section>'; }
        $events=$this->repo->automation()->events();$calendar=$this->repo->automation()->calendar();
        $states=['preparing'=>'Подготовка','waiting'=>'Ожидает времени выхода','revising'=>'Автоматическая доработка','published'=>'Опубликовано','needs_review'=>'Ручное рассмотрение','missed'=>'Слот пропущен'];
        ob_start(); ?>
        <section class="aicc-card" data-editorial-calendar="1"><h3>Календарь редакций</h3><p>Время показано в UTC. Расписание редакции настраивается в её часовом поясе. Выключение расписания останавливает автоматическую публикацию ожидающих выпусков. Старые пропущенные слоты не публикуются пачкой.</p><div class="aicc-table-wrap"><table><thead><tr><th>Материал</th><th>Выход UTC</th><th>Состояние</th><th>Контроль</th></tr></thead><tbody><?php foreach ($calendar as $row): $item=$this->service->item((int)$row['item_id']);$project=$item?$this->repo->project((int)$item['project_id']):null; ?><tr><td><a href="<?= $this->url('review',['item_id'=>(int)$row['item_id']]) ?>"><?= $this->h($project['name'] ?? 'Материал удалён') ?></a></td><td><?= $this->h($row['publish_at']) ?></td><td><?= $this->h($states[$row['status']] ?? $row['status']) ?></td><td>Доработок: <?= (int)$row['revision_attempts'] ?><p><?= $this->h($row['last_error'] ?? '') ?></p></td></tr><?php endforeach; ?></tbody></table></div></section>
        <section class="aicc-card"><h3>Уведомления об исключениях</h3><p>Непрочитанных: <?= count(array_filter($events,static fn($event)=>empty($event['acknowledged_at']))) ?>. При настроенных штатных Telegram-уведомлениях исключение также ставится в очередь доставки.</p><?php foreach ($events as $event): ?><article><strong><?= $this->h($event['created_at'].' UTC · редакция #'.$event['channel_id']) ?></strong><p><?= $this->h($event['message']) ?></p><?php if (empty($event['acknowledged_at'])): ?><form method="post"><?= $this->form('editorial_acknowledge') ?><input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>"><button class="aicc-btn">Прочитано</button></form><?php endif; ?></article><?php endforeach; ?></section>
        <section class="aicc-card"><h3>Расход и резервы</h3><?php foreach ($this->service->channels() as $channel): ?><h4><?= $this->h($channel['name']) ?></h4><?php foreach ($this->repo->budget()->windows((int)$channel['id']) as $window): ?><p><?= $this->h($window['window_key']) ?>: запросов <?= (int)$window['request_count'] ?>, учтено <?= $this->h((string)$window['spent']) ?> USD, зарезервировано <?= $this->h((string)$window['reserved']) ?> USD</p><?php endforeach; ?><?php endforeach; ?></section>
        <?php return (string)ob_get_clean();
    }

    private function topics(): string
    {
        if (!$this->repo->research()->ready()) { return '<section class="aicc-card">Для банка тем примените миграцию 002_ai_editorial_research.sql.</section>'; }
        $channels=$this->service->channels();$id=(int)($_GET['channel_id'] ?? ($channels[0]['id'] ?? 0));$channel=$this->service->channel($id);
        ob_start(); ?>
        <section class="aicc-card" data-editorial-topics="1"><h3>Банк тем и разрешённые источники</h3><p>Исследователь предлагает темы на основе документации, RSS/Atom, журналов изменений и выбранных документов. Повторы и неподтверждённые кандидаты отклоняются с причиной. Для каждой редакции выбирается публикация с модерацией либо автоматический выпуск по календарю.</p>
        <?php foreach ($channels as $row): ?><a class="aicc-btn" href="<?= $this->url('topics',['channel_id'=>(int)$row['id']]) ?>"><?= $this->h($row['name']) ?></a><?php endforeach; ?></section>
        <?php if ($channel): $policy=$this->repo->research()->policy($id); ?>
        <section class="aicc-card"><h3><?= $this->h($channel['name']) ?> — источники и правила</h3><form method="post"><?= $this->form('editorial_save_policy') ?><input type="hidden" name="channel_id" value="<?= $id ?>"><input type="hidden" name="version_no" value="<?= (int)$channel['version_no'] ?>">
         <?= $this->policyFields($policy) ?><button class="aicc-btn primary">Сохранить правила и источники</button></form>
        <?php if ($policy): ?><form method="post"><?= $this->form('editorial_style_preview') ?><input type="hidden" name="channel_id" value="<?= $id ?>"><button class="aicc-btn">Превью стиля автора</button></form><?php $pv=$_SESSION['acc_style_preview'] ?? null; if (is_array($pv) && (int)($pv['channel_id'] ?? 0)===$id): ?><blockquote data-style-preview="1"><?= $this->h($pv['text'] ?? '') ?><small>Превью не сохраняется как материал.</small></blockquote><?php endif; ?><form method="post"><?= $this->form('editorial_discover') ?><input type="hidden" name="channel_id" value="<?= $id ?>"><button class="aicc-btn">Исследовать новые темы</button></form><?php endif; ?></section>
        <section class="aicc-card"><h3>Предложенные темы</h3><div class="aicc-table-wrap"><table><thead><tr><th>Тема</th><th>Статус и причина</th><th>Действие</th></tr></thead><tbody>
        <?php foreach ($this->repo->research()->candidates($id) as $candidate): ?><tr><td><?= $this->h($candidate['topic']) ?><small><?= $this->h(EditorialService::FORMATS[$candidate['format']] ?? $candidate['format']) ?></small></td><td><?= $this->h(['ready'=>'К подготовке','queued'=>'В работе','rejected'=>'Отклонена'][$candidate['status']] ?? $candidate['status']) ?><p><?= $this->h($candidate['reason']) ?></p><?php foreach (json_decode($candidate['evidence_json'],true) ?: [] as $source): ?><small><?= $this->h($source['url'] ?: $source['title']) ?></small><?php endforeach; ?></td><td><?php if ($candidate['status']==='ready'): ?><form method="post"><?= $this->form('editorial_candidate') ?><input type="hidden" name="channel_id" value="<?= $id ?>"><input type="hidden" name="candidate_id" value="<?= (int)$candidate['id'] ?>"><button class="aicc-btn">Подготовить материал</button></form><form method="post"><?= $this->form('editorial_reject_candidate') ?><input type="hidden" name="channel_id" value="<?= $id ?>"><input type="hidden" name="candidate_id" value="<?= (int)$candidate['id'] ?>"><input name="reason" placeholder="Причина отклонения" required><button class="aicc-btn">Отклонить</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section>
        <?php endif; return (string)ob_get_clean();
    }

    /** Shared fields keep the master form and the topic-bank policy editor in sync. */
    private function policyFields(array $policy): string
    {
        ob_start(); ?>
        <label>Разрешённые HTTPS страницы или ленты, один URL на строку<textarea name="source_urls" rows="5"><?= $this->h(implode("\n",$policy['source_urls'] ?? [])) ?></textarea></label><p>До восьми точных адресов; переходы на другие страницы не выполняются. Укажите конкретную страницу документации, release notes или RSS/Atom. Ошибка источника останавливает исследование.</p>
        <label>Редакционные ограничения<textarea name="editorial_rules" rows="4"><?= $this->h($policy['rules'] ?? '') ?></textarea></label><p>Материалы проверяются полностью после доработок. Одобрение требует актуального отчёта без блокирующих замечаний.</p>
        <?php foreach ($this->repo->knowledge(200) as $doc): if (($doc['status'] ?? '')!=='ready') { continue; } ?><label class="check"><input type="checkbox" name="knowledge_ids[]" value="<?= (int)$doc['id'] ?>" <?= in_array((int)$doc['id'],$policy['knowledge_ids'] ?? [],true)?'checked':'' ?>><?= $this->h($doc['title']) ?></label><?php endforeach; ?>
        <?php $auto=$policy['automation'] ?? []; ?><h4>Режим выпуска</h4><label>Публикация<select name="publication_mode"><option value="moderated" <?= ($auto['mode'] ?? 'moderated')==='moderated'?'selected':'' ?>>С модерацией администратора</option><option value="automatic" <?= ($auto['mode'] ?? '')==='automatic'?'selected':'' ?>>Автоматически после программных проверок</option></select></label><label class="check"><input type="checkbox" name="confirm_automatic" value="1">Разрешаю автоматическую публикацию от назначенного аккаунта</label><p>Разрешение подтверждается при каждом сохранении автоматического режима. Публикуются только календарные материалы; ручная кнопка подготовки сама публикацию не включает.</p>
        <details class="aicc-card"><summary>Расширенные настройки: модели, бюджет и профиль автора</summary>
         <?php foreach (['lead_minutes'=>['Начать подготовку за, минут',120,10,1440],'lateness_minutes'=>['Допустимая задержка выпуска, минут',360,10,1440],'max_revisions'=>['Автоматических доработок',2,0,3],'day_requests'=>['AI-запросов в сутки UTC',80,1,1000],'month_requests'=>['AI-запросов в месяц UTC',1500,1,30000]] as $key=>$field): ?><label><?= $field[0] ?><input type="number" name="<?= $key ?>" value="<?= (int)($auto[$key] ?? $field[1]) ?>" min="<?= $field[2] ?>" max="<?= $field[3] ?>"></label><?php endforeach; ?>
        <?php foreach (['day_usd'=>['Расчётный бюджет в сутки, USD',2],'month_usd'=>['Расчётный бюджет в месяц, USD',30],'input_price'=>['Верхняя ставка входных токенов всех выбранных моделей, USD / миллион',0],'output_price'=>['Верхняя ставка выходных токенов всех выбранных моделей, USD / миллион',0]] as $key=>$field): ?><label><?= $field[0] ?><input type="number" step="0.00000001" min="0" max="100000" name="<?= $key ?>" value="<?= $this->h((string)($auto[$key] ?? $field[1])) ?>"></label><?php endforeach; ?><p>Лимит резервируется перед запросом. Стоимость рассчитывается по указанным вами верхним ставкам; при нулевых ставках действует лимит числа запросов. Резерв сбойного запроса сохраняется. В автомате дополнительные внутренние попытки и продолжения AI-запроса отключены.</p>
        <h4>Агенты: провайдер, модель и лимит</h4><p>Пустой провайдер или модель — активный профиль Provider Hub. Платный провайдер автоматически не подменяется. Фактчекер по умолчанию использует настройки критика, SEO-редактор — архитектора.</p>
        <?php foreach (EditorialAgents::AGENTS as $agent=>[$label,$role,$fallback]): if ($role===null) { continue; } $agentLimit=$policy['automation']['agent_day_usd'][$agent] ?? ''; ?><fieldset><legend><?= $this->h($label) ?></legend><label>Провайдер<select name="<?= $role ?>_provider"><option value="">Активный профиль Provider Hub</option><?php foreach (ProviderRegistry::all() as $provider=>$def): ?><option value="<?= $this->h($provider) ?>" <?= ($policy['providers'][$role] ?? '')===$provider?'selected':'' ?>><?= $this->h($def['title']) ?></option><?php endforeach; ?></select></label><label>Модель (необязательно)<input name="<?= $role ?>_model" maxlength="190" value="<?= $this->h($policy['models'][$role] ?? '') ?>"></label><label>Лимит в сутки UTC, USD (пусто — без лимита)<input type="number" step="0.01" min="0" name="<?= $role ?>_day_usd" value="<?= $this->h((string)$agentLimit) ?>"></label></fieldset><?php endforeach; ?>
        <h4>Дополнительные лимиты</h4><?php foreach (['article_usd'=>'Бюджет одной статьи, USD','article_tokens'=>'Токены одной статьи','day_tokens'=>'Токены в сутки UTC','month_tokens'=>'Токены в месяц UTC'] as $key=>$label): ?><label><?= $this->h($label) ?> (пусто — без лимита)<input type="number" step="any" min="0" name="<?= $key ?>" value="<?= $this->h((string)($auto[$key] ?? '')) ?>"></label><?php endforeach; ?><p>Лимиты токенов проверяются по верхней оценке до запроса и уточняются по данным провайдера; если провайдер не вернул токены, остаётся оценка.</p>
        <h4>Профиль автора</h4><?php $profile=$policy['author_profile'] ?? []; foreach (['persona'=>'Образ и позиция','tone'=>'Тон','structure'=>'Структура материалов','vocabulary'=>'Лексика и обороты','avoid'=>'Чего избегать'] as $key=>$label): ?><label><?= $this->h($label) ?><textarea name="profile_<?= $key ?>" rows="2" maxlength="1000"><?= $this->h($profile[$key] ?? '') ?></textarea></label><?php endforeach; ?><p>Профиль не даёт автору вымышленной биографии и не заменяет проверку фактов.</p>
         </details>
         <?php return (string)ob_get_clean();
    }

    private function channels(): string
    {
        $channels=$this->service->channels(); $categories=$this->map($this->service->categories()); $authors=$this->map($this->service->authors());
        $edit=$this->service->channel((int)($_GET['channel_id'] ?? 0));
        $defaults=['id'=>0,'version_no'=>0,'name'=>'','category_id'=>0,'author_user_id'=>0,'direction'=>'','voice'=>'Профессионально, понятно, с практическими примерами.','audience'=>'Читатели сайта','formats_json'=>'["article"]','topics_json'=>'[]','length_target'=>1200,'research_enabled'=>1,'cadence'=>'weekly','weekdays_json'=>'[1,3,5]','run_time'=>'10:00','timezone'=>'Europe/Moscow','enabled'=>0];
        $unified=$this->repo->research()->ready(); $policy=$unified && $edit?$this->repo->research()->policy((int)$edit['id']):[];
        $c=$edit ?: $defaults; $formats=json_decode($c['formats_json'],true) ?: []; $days=json_decode($c['weekdays_json'],true) ?: [];
        ob_start(); ?>
        <section class="aicc-card" data-editorial-channels="1"><div class="aicc-head"><div><h3>Редакции категорий</h3><p>Одна категория — назначенный аккаунт автора. Материалы готовятся по очереди или из банка тем; режим публикации задаётся в правилах редакции.</p></div><a class="aicc-btn" href="<?= $this->url('channels') ?>">Новая редакция</a></div>
        <?php if (!$channels): ?><div class="aicc-empty">Создайте первую редакцию ниже.</div><?php else: ?><div class="aicc-table-wrap"><table><thead><tr><th>Редакция / категория</th><th>Автор</th><th>Подготовка</th><th>Темы</th><th>Действия</th></tr></thead><tbody>
        <?php foreach ($channels as $row): ?><tr><td><strong><?= $this->h($row['name']) ?></strong><small><?= $this->h((string)($categories[$row['category_id']]['name'] ?? 'Категория отключена или удалена')) ?></small><?php if (!empty($row['last_error'])): ?><div class="aicc-alert error"><?= $this->h($row['last_error']) ?></div><?php endif; ?></td>
        <td><?= $this->h((string)($authors[$row['author_user_id']]['name'] ?? 'Автор недоступен')) ?><small>Аккаунт #<?= (int)$row['author_user_id'] ?></small></td>
        <td><?= !empty($row['enabled'])?'Включена':'Пауза' ?><small><?= $this->h($row['run_time'].' · '.$row['timezone']) ?></small><small><?= $this->h($this->localTime($row)) ?></small></td>
        <td><?= (int)$row['topic_cursor'] ?> / <?= count(json_decode($row['topics_json'],true) ?: []) ?> использовано</td><td>
        <a class="aicc-btn" href="<?= $this->url('channels',['channel_id'=>(int)$row['id']]) ?>">Настроить</a>
        <form method="post"><?= $this->form('editorial_queue_now') ?><input type="hidden" name="channel_id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="request_key" value="<?= bin2hex(random_bytes(16)) ?>"><button class="aicc-btn">Подготовить следующую</button></form>
        <form method="post"><?= $this->form('editorial_toggle_channel') ?><input type="hidden" name="channel_id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="enabled" value="<?= empty($row['enabled'])?1:0 ?>"><button class="aicc-btn"><?= empty($row['enabled'])?'Включить расписание':'Пауза' ?></button></form>
        </td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <form method="post" class="aicc-grid-form"><?= $this->form($unified?'editorial_save_setup':'editorial_save_channel') ?><input type="hidden" name="channel_id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="version_no" value="<?= (int)$c['version_no'] ?>">
        <section class="aicc-card"><h3><?= $edit?'Настройка редакции':'Мастер новой редакции' ?></h3><label>Название<input name="name" required maxlength="255" value="<?= $this->h($c['name']) ?>"></label>
        <label>Категория<select name="category_id" required><option value="">Выберите категорию</option><?php foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>" <?= (int)$cat['id']===(int)$c['category_id']?'selected':'' ?>><?= $this->h($cat['name']) ?></option><?php endforeach; ?></select></label>
        <label>Аккаунт автора<select name="author_user_id" required><option value="">Выберите созданный аккаунт</option><?php foreach ($authors as $author): ?><option value="<?= (int)$author['id'] ?>" <?= (int)$author['id']===(int)$c['author_user_id']?'selected':'' ?>><?= $this->h($author['name'].' (@'.$author['username'].')') ?></option><?php endforeach; ?></select></label><p>Одобрение администратором не меняет публичного автора. Создать аккаунт можно в разделе «Пользователи».</p></section>
        <section class="aicc-card"><h3>О чём и как писать</h3><label>Направление<textarea name="direction" required rows="3"><?= $this->h($c['direction']) ?></textarea></label><label>Аудитория<input name="audience" value="<?= $this->h($c['audience']) ?>"></label><label>Голос автора<textarea name="voice" rows="3"><?= $this->h($c['voice']) ?></textarea></label>
        <?php foreach (EditorialService::FORMATS as $key=>$label): ?><label class="check"><input type="checkbox" name="formats[]" value="<?= $this->h($key) ?>" <?= in_array($key,$formats,true)?'checked':'' ?>><?= $this->h($label) ?></label><?php endforeach; ?><label>Целевой объём, слов<input type="number" name="length_target" min="150" max="12000" value="<?= (int)$c['length_target'] ?>"></label><label class="check"><input type="checkbox" name="research_enabled" value="1" <?= !empty($c['research_enabled'])?'checked':'' ?>>Исследование через настроенного провайдера</label></section>
        <section class="aicc-card"><h3>Очередь тем</h3><label>Одна тема на строку<textarea name="topics" <?= $unified?'':'required' ?> rows="6"><?= $this->h(implode("\n",json_decode($c['topics_json'],true) ?: [])) ?></textarea></label><p>Темы используются по порядку, форматы чередуются. После исчерпания списка расписание приостанавливается. Добавление тем в конец сохраняет текущую позицию. Если меняете уже использованные строки, очередь начинается с первой строки. В автоматическом режиме можно оставить список пустым: редакция будет искать подходящие темы в заданных источниках. С модерацией нужен хотя бы один пункт.</p></section>
         <?php if ($unified): ?><section class="aicc-card"><h3>Источники и выпуск</h3><?= $this->policyFields($policy) ?></section>
         <?php else: ?><section class="aicc-card">Чтобы добавить источники и режим выпуска на этом экране, примените миграцию 002 AI Content Center.</section><?php endif; ?>
         <section class="aicc-card"><h3>Расписание</h3><label>Период<select name="cadence"><option value="weekly" <?= $c['cadence']==='weekly'?'selected':'' ?>>Выбранные дни недели</option><option value="daily" <?= $c['cadence']==='daily'?'selected':'' ?>>Ежедневно</option></select></label>
        <?php foreach ([1=>'Пн',2=>'Вт',3=>'Ср',4=>'Чт',5=>'Пт',6=>'Сб',7=>'Вс'] as $n=>$label): ?><label class="check"><input type="checkbox" name="weekdays[]" value="<?= $n ?>" <?= in_array($n,$days,true)?'checked':'' ?>><?= $label ?></label><?php endforeach; ?>
        <label>Время подготовки<input type="time" name="run_time" required value="<?= $this->h($c['run_time']) ?>"></label><label>Часовой пояс<input name="timezone" required value="<?= $this->h($c['timezone']) ?>"></label><label class="check"><input type="checkbox" name="enabled" value="1" <?= !empty($c['enabled'])?'checked':'' ?>>Включить расписание</label><p>В это время материал ставится на подготовку. В режиме с модерацией публикацию подтверждаете вы. В автоматическом режиме это время выхода материала, подготовка начинается заранее. Для расписания требуется действующий cron AI Content Center.</p><button class="aicc-btn primary">Сохранить редакцию</button></section>
        </form>
        <?php return (string)ob_get_clean();
    }

    private function review(): string
    {
        $items=$this->service->items(); $selected=$this->service->item((int)($_GET['item_id'] ?? 0));
        $authors=$this->map($this->service->authors()); $categories=$this->map($this->service->categories());
        ob_start(); ?>
        <section class="aicc-card" data-editorial-review="1"><h3>Модерация редакционных материалов</h3><p>Проверьте текст, источники и замечания в карточке проекта. Одобрение сохраняется для конкретной версии; публикация выполняется отдельным действием.</p>
        <?php if (!$items): ?><div class="aicc-empty">Материалов редакций пока нет.</div><?php else: ?><div class="aicc-table-wrap"><table><thead><tr><th>Материал</th><th>Автор / категория</th><th>Статус</th><th></th></tr></thead><tbody><?php foreach ($items as $row): $p=$this->repo->project((int)$row['project_id']); ?><tr>
        <td><?= $this->h((string)($p['name'] ?? 'Проект удалён')) ?><small><?= $this->h(EditorialService::FORMATS[$row['format']] ?? $row['format']) ?></small><?php if (!empty($p['last_error'])): ?><small><?= $this->h($p['last_error']) ?></small><?php endif; ?></td>
        <td><?= $this->h((string)($authors[$row['author_user_id']]['name'] ?? 'Автор недоступен')) ?><small><?= $this->h((string)($categories[$row['category_id']]['name'] ?? 'Категория недоступна')) ?></small></td><td><?= $this->h($this->status($row['status'])) ?></td><td><a class="aicc-btn" href="<?= $this->url('review',['item_id'=>(int)$row['id']]) ?>">Рассмотреть</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <?php if ($selected): $project=$this->repo->project((int)$selected['project_id']); ?>
        <section class="aicc-card"><div class="aicc-head"><div><h3><?= $this->h((string)($project['name'] ?? 'Материал')) ?></h3><p><?= $this->h((string)($authors[$selected['author_user_id']]['name'] ?? 'Автор недоступен')) ?> · <?= $this->h((string)($categories[$selected['category_id']]['name'] ?? 'Категория недоступна')) ?></p></div><a class="aicc-btn" href="<?= $this->url('project',['project_id'=>(int)$selected['project_id']]) ?>">Источники, проверки и версии</a></div>
        <?php if (!empty($selected['review_note'])): ?><div class="aicc-alert"><?= $this->h($selected['review_note']) ?></div><?php endif; ?>
        <?php try { $snap=$this->service->snapshot($selected); ?>
        <?php $gate=$this->repo->evidence()->gate($selected);$report=$this->repo->latestArtifact((int)$selected['project_id'],'evidence_report'); ?>
        <section class="aicc-card" data-editorial-evidence="1"><h3>Проверка финальной версии</h3><p><?= $gate['passed']?'Программные условия допуска выполнены.':'Допуск не получен: '.$this->h(implode('; ',$gate['blockers'])) ?></p><p>Оригинальность проверяется по архиву сайта и выбранным источникам; глобальная уникальность в интернете не подтверждается.</p>
        <?php if (empty($selected['post_id'])): ?><form method="post"><?= $this->itemForm('editorial_verify',$selected,$snap) ?><button class="aicc-btn">Перепроверить финальную версию</button></form><?php endif; ?>
        <?php if (is_array($report)): ?><details><summary>Утверждения и доказательства: <?= count($report['claims'] ?? []) ?></summary><?php foreach (($report['claims'] ?? []) as $claim): ?><article><strong><?= $this->h($claim['claim']) ?></strong><p><?= $this->h($claim['verification_status'].' · '.$claim['risk']) ?></p><blockquote><?= $this->h($claim['quote']) ?></blockquote><?php foreach (($claim['evidence'] ?? []) as $proof): ?><blockquote><?= $this->h($proof['quote']) ?></blockquote><p><?= $this->h($proof['source_id'].' · '.$proof['retrieved_at'].' · '.$proof['url']) ?></p><?php endforeach; ?></article><?php endforeach; ?></details><?php endif; ?></section>
        <h2><?= $this->h($snap['title']) ?></h2><p><?= $this->h($snap['meta_description']) ?></p>
        <div class="article-preview"><?= $snap['full_content'] ?></div>
        <?php if (empty($selected['post_id'])): ?>
        <details><summary>Редактировать HTML статьи</summary><form method="post"><?= $this->itemForm('editorial_save_article',$selected,$snap) ?><label>Текст<textarea name="article_html" rows="16"><?= $this->h($snap['full_content']) ?></textarea></label><button class="aicc-btn">Сохранить новую версию</button></form></details>
        <form method="post"><?= $this->itemForm('editorial_review',$selected,$snap) ?><label>Решение<select name="decision"><option value="approved">Одобрить эту версию</option><option value="changes_requested">На доработку</option><option value="rejected">Отклонить</option></select></label><label>Замечания<textarea name="review_note" rows="3"></textarea></label><button class="aicc-btn primary">Сохранить решение</button></form>
        <form method="post"><?= $this->itemForm('editorial_rebind',$selected,$snap) ?><button class="aicc-btn">Обновить назначение из редакции</button></form>
        <?php if ($selected['status']==='changes_requested'): ?><form method="post"><?= $this->itemForm('editorial_revision',$selected,$snap) ?><button class="aicc-btn">Запустить доработку с замечаниями</button></form><?php endif; ?>
        <?php endif; ?>
        <?php if (in_array($selected['status'],['approved','cms_draft'],true)): ?><div class="inline-actions"><form method="post"><?= $this->itemForm('editorial_publish',$selected,$snap) ?><button class="aicc-btn primary">Опубликовать от назначенного автора</button></form><?php if (empty($selected['post_id'])): ?><form method="post"><?= $this->itemForm('editorial_cms_draft',$selected,$snap) ?><button class="aicc-btn">Создать черновик CMS</button></form><?php endif; ?></div><?php endif; ?>
        <?php } catch (Throwable $e) { ?><div class="aicc-empty"><?= $this->h($e->getMessage()) ?></div><?php } ?>
        <?php if (!empty($selected['post_id'])): ?><a class="aicc-btn" href="?page=posts&amp;action=edit&amp;id=<?= (int)$selected['post_id'] ?>">Открыть публикацию CMS #<?= (int)$selected['post_id'] ?></a><?php endif; ?>
        <details><summary>История решений</summary><?php foreach ($this->service->reviews((int)$selected['id']) as $record): ?><p><?= $this->h($record['created_at'].' UTC · '.$record['decision'].' · администратор #'.$record['actor_id'].': '.$record['note']) ?></p><?php endforeach; ?></details></section>
        <?php endif; ?>
        <?php return (string)ob_get_clean();
    }

    private function itemForm(string $action, array $item, array $snap): string { return $this->form($action).'<input type="hidden" name="item_id" value="'.(int)$item['id'].'"><input type="hidden" name="content_hash" value="'.$this->h($snap['hash']).'">'; }
    private function form(string $action): string { return '<input type="hidden" name="csrf_token" value="'.$this->h((string)($_SESSION['csrf_token'] ?? '')).'"><input type="hidden" name="acc_action" value="'.$this->h($action).'">'; }
    private function map(array $rows): array { $map=[]; foreach ($rows as $row) { $map[(int)$row['id']]=$row; } return $map; }
    private function h(string $s): string { return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    private function status(string $s): string { return ['generating'=>'Генерация / очередь','needs_review'=>'На проверке','approved'=>'Одобрено','changes_requested'=>'На доработку','rejected'=>'Отклонено','published'=>'Опубликовано','cms_draft'=>'Черновик CMS','deleted'=>'Проект удалён'][$s] ?? $s; }
    private function url(string $view, array $extra=[]): string { return '?'.http_build_query(['page'=>'extensions','section'=>'runtime_page','extension'=>'enix_ai_content_center','extension_page'=>'workspace','acc_view'=>$view]+$extra); }
    private function localTime(array $row): string
    {
        if (empty($row['next_run_at'])) { return 'Следующий запуск не назначен'; }
        try { return 'Ближайший: '.(new \DateTimeImmutable($row['next_run_at'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($row['timezone']))->format('d.m.Y H:i'); }
        catch (Throwable $e) { return 'Проверьте расписание'; }
    }
}

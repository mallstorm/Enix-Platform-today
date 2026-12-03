<?php
namespace EnixExtension\AiContentCenter;

use RuntimeException;
use Throwable;

final class AdminRenderer
{
    private string $message='';
    private string $error='';

    public function __construct(
        private string $rootDir,
        private AiContentRepository $repo,
        private AiContentSecretVault $vault
    ) {}

    public function render(): string
    {
        $this->handle();
        if ($this->repo->tablesReady()) { $this->repo->synchronizeActiveQueueStatuses(); }
        $view=$this->safe((string)($_GET['acc_view'] ?? 'dashboard'));
        if (!in_array($view,['dashboard','new','project','queue','schedules','knowledge','settings','prompts','channels','topics','calendar','review','overview','agents','quality','budgets','log'],true)) { $view='dashboard'; }
        ob_start();
        ?>
        <div class="aicc" data-ai-content-center="1">
            <style><?= $this->css() ?></style>
            <section class="aicc-hero">
                <div><span class="aicc-kicker">ENIX · PROVIDER HUB · редакционный конвейер</span><h2>AI Content Center</h2><p>Исследует тему, проектирует статью, пишет по разделам, проверяет утверждения, критикует и дорабатывает материал до управляемого черновика.</p></div>
                <div class="aicc-hero-actions"><a class="aicc-btn primary" href="<?= $this->h($this->url('new')) ?>">＋ Новый материал</a><a class="aicc-btn" href="<?= $this->h($this->url('queue')) ?>">Очередь</a></div>
            </section>
            <?php if ($this->message!==''): ?><div class="aicc-alert ok"><?= $this->h($this->message) ?></div><?php endif; ?>
            <?php if ($this->error!==''): ?><div class="aicc-alert error"><?= $this->h($this->error) ?></div><?php endif; ?>
            <nav class="aicc-tabs">
                <?php if ((int)($_SESSION['admin_user']['group_id'] ?? 999)===1): ?><?= $this->tab('overview','Обзор редакций') ?><?= $this->tab('channels','Редакции') ?><?= $this->tab('topics','Банк тем') ?><?= $this->tab('calendar','Календарь') ?><?= $this->tab('agents','Агенты и провайдеры') ?><?= $this->tab('quality','Качество и источники') ?><?= $this->tab('budgets','Бюджеты') ?><?= $this->tab('log','Журнал') ?><?= $this->tab('review','Модерация') ?><?php endif; ?>
                <?= $this->tab('dashboard','Обзор') ?><?= $this->tab('new','Создать') ?><?= $this->tab('queue','Очередь') ?><?= $this->tab('schedules','Автопилот') ?><?= $this->tab('knowledge','База знаний') ?><?= $this->tab('prompts','Методика') ?><?= $this->tab('settings','AI-провайдеры') ?>
            </nav>
            <?php if (!$this->repo->tablesReady()): ?>
                <section class="aicc-card danger"><h3>Требуется восстановление схемы базы данных</h3><p>Основные таблицы AI Content Center входят в install/schema.sql. Проверьте установку и состояние базы в диагностике; историческая миграция 129 больше не поставляется.</p><a class="aicc-btn primary" href="?page=migrations">Открыть миграции</a></section>
            <?php else: ?>
                <?php if (!$this->repo->productionTablesReady()): ?>
                    <section class="aicc-card danger"><h3>Проверьте схему очереди</h3><p>Таблицы heartbeat, этапов и управления входят в каноническую схему. Историческая миграция 130 больше не поставляется.</p><a class="aicc-btn primary" href="?page=migrations">Открыть миграции</a></section>
                <?php endif; ?>
                <?= match($view) {
                    'channels','topics','calendar','review','overview','agents','quality','budgets','log'=>$this->editorialRenderer()->render($view,$this->userId()),
                    'new'=>$this->renderNew(), 'project'=>$this->renderProject(), 'queue'=>$this->renderQueue(), 'schedules'=>$this->renderSchedules(),
                    'knowledge'=>$this->renderKnowledge(), 'settings'=>$this->renderSettings(), 'prompts'=>$this->renderPrompts(),
                    default=>$this->renderDashboard(),
                } ?>
            <?php endif; ?>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    private function editorialRenderer(): EditorialRenderer
    {
        $askFactory=function(int $channel): callable {
            $settings=$this->vault->load();$policy=$this->repo->research()->policy($channel);
            $automatic=($policy['automation']['mode'] ?? '')==='automatic';
            $client=new EditorialRoleClient($settings,(array)($policy['providers'] ?? []),null,$automatic?$this->repo->budget():null,$channel,(array)($policy['automation'] ?? []),null,(array)($policy['models'] ?? []),0);
            return static fn(string $prompt,array $options): array => $client->interact($prompt,$options);
        };
        return new EditorialRenderer($this->repo->editorial(),$this->repo,$askFactory);
    }
    private function handle(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='POST' || isset($_POST['extension_action'])) { return; }
        $action=$this->safe((string)($_POST['acc_action'] ?? ''));
        if ($action==='') { return; }
        try {
            $this->requireAuthenticated();
            $this->requireCsrf();
            if (str_starts_with($action,'editorial_')) {
                $this->message=$this->editorialRenderer()->handle($action,$_POST,$this->userId());
                return;
            }
            if (!empty($_POST['project_id']) && $this->repo->editorial()->itemForProject((int)$_POST['project_id'])) {
                $this->repo->editorial()->assertAdministrator($this->userId());
            }
            if (!empty($_POST['job_id'])) {
                $job=$this->repo->job((int)$_POST['job_id']);
                if ($job && $this->repo->editorial()->itemForProject((int)$job['project_id'])) { $this->repo->editorial()->assertAdministrator($this->userId()); }
            }
            if (!$this->repo->tablesReady() && !in_array($action,['save_settings','save_and_test','test_api','refresh_provider_models','refresh_openrouter_models'],true)) { throw new RuntimeException('Сначала примените миграцию AI Content Center.'); }
            if (in_array($action,['refresh_provider_models','refresh_openrouter_models'],true)) {
                $this->requireAdmin();
                if ($action==='refresh_openrouter_models') { $_POST['provider']='openrouter'; }
                $settings=$this->saveProviderSettings();
                $provider=ProviderRegistry::normalize((string)($settings['provider'] ?? 'openrouter'));
                if (trim((string)($settings['api_key'] ?? ''))==='') { throw new RuntimeException('Сначала сохраните API key провайдера '.ProviderRegistry::title($provider).'.'); }
                $client=AiProviderFactory::create($settings);
                $catalog=$client->listAvailableModelCatalog();
                $this->saveProviderModelCatalog($provider,$catalog);
                $free=count(array_filter($catalog,static fn(array $m): bool=>!empty($m['free'])));
                $this->message='Каталог '.ProviderRegistry::title($provider).' обновлён: моделей — '.count($catalog).($free>0?', бесплатных — '.$free:'').'.';
                $_GET['acc_view']='settings';
            } elseif ($action==='save_settings') {
                $this->requireAdmin();
                $settings=$this->saveProviderSettings();
                if (trim((string)($settings['api_key'] ?? ''))==='') {
                    throw new RuntimeException('Настройки сохранены, но ключ активного провайдера не задан.');
                }
                $this->message='Настройки сохранены. Активный провайдер: '.AiProviderFactory::title($settings).'; ключ: '.(string)$settings['api_key_mask'].'.';
            } elseif ($action==='save_and_test') {
                $this->requireAdmin();
                $settings=$this->saveProviderSettings();
                if (trim((string)($settings['api_key'] ?? ''))==='') {
                    throw new RuntimeException('Ключ активного провайдера не получен. Вставьте ключ и повторите проверку.');
                }
                $client=AiProviderFactory::create($settings);
                $result=$client->testConnection();
                [$settings,$modelUpdated]=$this->persistResolvedModel($settings,$result);
                $this->message='Ключ сохранён, '.$client->providerTitle().' отвечает. Модель: '.($result['model'] ?: ($settings['test_model'] ?? $settings['planner_model'])).', токенов: '.(int)($result['usage']['total_tokens'] ?? 0).'.'.($modelUpdated?' Профили моделей обновлены автоматически.':'');
            } elseif ($action==='test_api') {
                $this->requireAdmin();
                $settings=$this->saveProviderSettings(false);
                $client=AiProviderFactory::create($settings);
                $result=$client->testConnection();
                [$settings,$modelUpdated]=$this->persistResolvedModel($settings,$result);
                $this->message=$client->providerTitle().' отвечает. Модель: '.($result['model'] ?: ($settings['test_model'] ?? $settings['planner_model'])).', токенов: '.(int)($result['usage']['total_tokens'] ?? 0).'.'.($modelUpdated?' Профили моделей обновлены автоматически.':'');
            } elseif ($action==='create_project') {
                $topic=trim((string)($_POST['topic'] ?? ''));
                if (Text::len($topic)<4) { throw new RuntimeException('Укажите полноценную тему статьи.'); }
                $id=$this->repo->createProject($_POST,$this->userId());
                $this->repo->enqueue($id,'pipeline',$this->userId());
                $this->repo->audit('project_created',['user_id'=>$this->userId(),'project_id'=>$id]);
                $this->message='Проект создан и поставлен в очередь. ID: '.$id.'. Для автоматической генерации должен работать cron/worker; либо нажмите «Запустить этот проект сейчас».';
                $_GET['acc_view']='project'; $_GET['project_id']=$id;
            } elseif ($action==='enqueue') {
                $id=(int)($_POST['project_id'] ?? 0); if (!$this->repo->project($id)) throw new RuntimeException('Проект не найден.');
                $this->repo->enqueue($id,'pipeline',$this->userId());
                $this->repo->updateProject($id,['status'=>'queued','current_stage'=>'queued','last_error'=>null]);
                $this->repo->audit('project_enqueued',['user_id'=>$this->userId(),'project_id'=>$id]);
                $this->message='Новый запуск добавлен в очередь.';
            } elseif ($action==='run_project_now') {
                $id=(int)($_POST['project_id'] ?? 0);
                if (!$this->repo->project($id)) { throw new RuntimeException('Проект не найден.'); }
                $this->repo->enqueue($id,'pipeline',$this->userId());
                $this->repo->prioritizePendingProject($id);
                $worker=new AiContentWorker($this->repo,$this->vault);
                $result=$worker->runOne();
                if (empty($result['ok'])) { throw new RuntimeException((string)($result['error'] ?? 'Ошибка worker.')); }
                $this->message=!empty($result['processed'])?'Проект обработан. Откройте его карточку для просмотра результата.':'Очередь пуста.';
                $_GET['acc_view']='project'; $_GET['project_id']=$id;
            } elseif ($action==='run_one') {
                $worker=new AiContentWorker($this->repo,$this->vault);
                $result=$worker->runOne();
                if (empty($result['ok'])) { throw new RuntimeException((string)($result['error'] ?? 'Ошибка worker.')); }
                $this->message=!empty($result['cancelled'])?'Задание остановлено на контрольной точке.':(!empty($result['processed'])?'Задание выполнено.':'Очередь пуста.');
            } elseif ($action==='stop_project') {
                $id=(int)($_POST['project_id'] ?? 0);
                $result=$this->repo->requestStop($id,$this->userId());
                $this->message=!empty($result['running'])?'Запрос остановки принят. Текущий сетевой вызов завершится, после чего конвейер остановится.':'Проект остановлен; ожидающие задания отменены.';
                $_GET['acc_view']='project'; $_GET['project_id']=$id;
            } elseif ($action==='resume_from_stage') {
                $id=(int)($_POST['project_id'] ?? 0); $stage=$this->safe((string)($_POST['resume_stage'] ?? 'claims'));
                $this->repo->resumeProjectFromStage($id,$stage,$this->userId());
                $this->repo->prioritizePendingProject($id);
                $this->message='Проект поставлен в очередь с контрольной точки: '.$stage.'. Ранние готовые этапы будут переиспользованы.';
                $_GET['acc_view']='project'; $_GET['project_id']=$id;
            } elseif ($action==='skip_stage') {
                $id=(int)($_POST['project_id'] ?? 0); $stage=$this->safe((string)($_POST['skip_stage'] ?? ''));
                $this->repo->requestSkipStage($id,$stage,$this->userId());
                $latest=$this->repo->latestJobForProject($id);
                if (!$latest || !in_array((string)($latest['status'] ?? ''),['pending','running'],true)) { $this->repo->enqueue($id,'pipeline',$this->userId()); }
                $this->message='Этап «'.$stage.'» будет пропущен при ближайшем проходе конвейера.';
                $_GET['acc_view']='project'; $_GET['project_id']=$id;
            } elseif ($action==='retry_job') {
                $jobId=(int)($_POST['job_id'] ?? 0); $stage=$this->safe((string)($_POST['resume_stage'] ?? ''));
                $this->repo->requeueJob($jobId,$this->userId(),$stage);
                $this->message='Задание возвращено из архива ошибок в активную очередь.';
                $_GET['acc_view']='queue';
            } elseif ($action==='recover_stale') {
                $this->requireAdmin();
                $settings=$this->vault->load();
                $result=$this->repo->recoverStaleJobs((int)($settings['worker_stale_timeout_seconds'] ?? 900));
                $this->message='Проверка зависших заданий завершена: возвращено в очередь — '.(int)$result['requeued'].', в dead-letter — '.(int)$result['dead_letter'].'.';
                $_GET['acc_view']='queue';
            } elseif ($action==='delete_project') {
                $id=(int)($_POST['project_id'] ?? 0);
                if ($id<=0 || (int)($_POST['confirm_project_id'] ?? 0)!==$id) { throw new RuntimeException('Некорректное подтверждение удаления проекта.'); }
                $project=$this->repo->project($id);
                if (!$project) { throw new RuntimeException('Проект не найден.'); }
                $isAdmin=(int)($_SESSION['admin_user']['group_id'] ?? 999)<=1;
                if (!$isAdmin && (int)($project['created_by'] ?? 0)!==$this->userId()) {
                    throw new RuntimeException('Удалять чужие проекты может только администратор.');
                }
                $result=$this->repo->deleteProject($id,$this->userId());
                $postId=(int)($result['post_id'] ?? 0);
                $this->message='Проект #'.$id.' удалён вместе с очередью, версиями, источниками, утверждениями и статистикой.'.($postId>0?' Связанная публикация CMS #'.$postId.' сохранена.':'');
                $_GET['acc_view']='dashboard'; unset($_GET['project_id']);
            } elseif ($action==='publish_draft') {
                $id=(int)($_POST['project_id'] ?? 0);
                $postId=$this->repo->publishDraft($id,$this->userId(),(int)($_POST['category_id'] ?? 0) ?: null);
                $this->repo->audit('cms_draft_created',['user_id'=>$this->userId(),'project_id'=>$id,'post_id'=>$postId]);
                $this->message='Создан нативный черновик CMS #'.$postId.'.';
            } elseif ($action==='save_prompt') {
                $this->requireAdmin();
                $this->repo->savePromptVersion((string)($_POST['prompt_key'] ?? ''),(string)($_POST['prompt_title'] ?? ''),(string)($_POST['system_prompt'] ?? ''),$this->userId());
                $this->repo->audit('prompt_version_saved',['user_id'=>$this->userId(),'prompt_key'=>(string)($_POST['prompt_key'] ?? '')]);
                $this->message='Новая версия редакционной инструкции сохранена и активирована.';
            } elseif ($action==='create_schedule') {
                $this->repo->createSchedule($_POST,$this->userId());
                $this->repo->audit('schedule_created',['user_id'=>$this->userId()]);
                $this->message='Расписание автопилота создано.';
            } elseif ($action==='toggle_schedule') {
                $this->repo->toggleSchedule((int)($_POST['schedule_id'] ?? 0));
                $this->message='Состояние расписания изменено.';
            } elseif ($action==='upload_knowledge') {
                $this->repo->saveKnowledge((array)($_FILES['knowledge_file'] ?? []),$this->userId());
                $this->repo->audit('knowledge_uploaded',['user_id'=>$this->userId()]);
                $this->message='Документ добавлен в локальную базу знаний.';
            }
        } catch (Throwable $e) { $this->error=$e->getMessage(); }
    }

    private function renderDashboard(): string
    {
        $s=$this->repo->stats(); $projects=$this->repo->listProjects();
        ob_start(); ?>
        <section class="aicc-stats">
            <?= $this->stat('Проекты',(string)$s['projects'],'Всего редакционных задач') ?>
            <?= $this->stat('В работе',(string)$s['running'],'Активный конвейер') ?>
            <?= $this->stat('Готовы',(string)$s['ready'],'Прошли порог качества') ?>
            <?= $this->stat('На проверке',(string)$s['review'],'Есть риски или замечания') ?>
            <?= $this->stat('Остановлены',(string)$s['stopped'],'Можно возобновить с контрольной точки') ?>
            <?= $this->stat('Dead-letter',(string)$s['dead_letter'],'Исчерпали попытки и ждут решения') ?>
            <?= $this->stat('Токены',number_format((int)$s['tokens'],0,',',' '),'Учтённые вызовы AI-провайдера') ?>
        </section>
        <?php if ((int)$s['jobs']>0): ?><section class="aicc-card danger"><div class="aicc-head"><div><h3>В очереди <?= (int)$s['jobs'] ?> заданий</h3><p>Если статусы долго остаются <code>queued</code>, фоновый worker не запущен. Можно обработать одно задание прямо сейчас или настроить cron.</p></div><div class="inline-actions"><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="run_one"><button class="aicc-btn primary">Запустить ближайший проект</button></form><a class="aicc-btn" href="<?= $this->h($this->url('queue')) ?>">Открыть очередь</a></div></div></section><?php endif; ?>
        <section class="aicc-card"><div class="aicc-head"><div><h3>Редакционные проекты</h3><p>Статус, этап, оценка и связь с публикацией CMS.</p></div></div>
            <?php if (!$projects): ?><div class="aicc-empty">Проектов ещё нет. Создайте первый материал.</div><?php else: ?>
            <div class="aicc-table-wrap"><table><thead><tr><th>ID</th><th>Материал</th><th>Режим</th><th>Этап</th><th>Качество</th><th>Статус</th><th></th></tr></thead><tbody>
            <?php foreach($projects as $p): ?>
                <tr>
                    <td>#<?= (int)$p['id'] ?></td>
                    <td><strong><?= $this->h((string)$p['name']) ?></strong><small><?= $this->h(Text::sub((string)$p['topic'],0,100)) ?></small></td>
                    <td><?= $this->h((string)$p['mode']) ?></td>
                    <td><?= $this->h((string)$p['current_stage']) ?></td>
                    <td><span class="score"><?= (int)$p['quality_score'] ?></span></td>
                    <td><?= $this->status((string)$p['status']) ?></td>
                    <td><div class="inline-actions">
                        <a class="aicc-link" href="<?= $this->h($this->url('project',['project_id'=>(int)$p['id']])) ?>">Открыть →</a>
                        <?php if (in_array((string)$p['status'],['draft','queued','failed','stopped'],true)): ?><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="run_project_now"><input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>"><button class="aicc-link" type="submit">Запустить сейчас</button></form><?php endif; ?>
                        <?php if ((string)$p['status']!=='running'): ?><form method="post" onsubmit="return confirm('Удалить проект #<?= (int)$p['id'] ?> и все его версии, задания, источники и статистику? Связанная публикация CMS, если она создана, останется на сайте.')"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="delete_project"><input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="confirm_project_id" value="<?= (int)$p['id'] ?>"><button class="aicc-link danger" type="submit">Удалить</button></form><?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
        </section><?php return (string)ob_get_clean();
    }

    private function renderNew(): string
    {
        $posts=$this->repo->recentPosts(100);
        ob_start(); ?>
        <form method="post" class="aicc-grid-form">
            <?= $this->csrf() ?><input type="hidden" name="acc_action" value="create_project">
            <section class="aicc-card span2"><h3>Новый контент-проект</h3><p>После сохранения проект попадёт в очередь. По умолчанию создаётся только черновик — публикация выполняется отдельно.</p></section>
            <section class="aicc-card"><h4>Задача</h4>
                <label>Название проекта<input name="name" maxlength="255" placeholder="Например: Руководство по выбору роутера"></label>
                <label>Тема статьи<textarea name="topic" required rows="4" placeholder="Раскройте тему и обязательные аспекты"></textarea></label>
                <div class="cols"><label>Режим<select name="mode"><option value="architect">Архитектор</option><option value="one_click">Один клик</option><option value="assistant">Помощник</option><option value="cluster">Контент-кластер</option><option value="update">Обновление существующей</option><option value="localize">Локализация</option><option value="audit">Редакционный аудит</option></select></label><label>Язык<input name="language" value="ru-RU"></label></div>
                <label>Исходная публикация для обновления, аудита или локализации<select name="source_post_id"><option value="0">Не выбрана</option><?php foreach($posts as $post): ?><option value="<?= (int)$post['id'] ?>">#<?= (int)$post['id'] ?> · <?= $this->h(Text::sub((string)$post['title'],0,90)) ?></option><?php endforeach; ?></select></label>
            </section>
            <section class="aicc-card"><h4>Редакционная рамка</h4>
                <label>Целевая аудитория<textarea name="target_audience" rows="3">Широкая аудитория, которой нужен понятный и практический ответ</textarea></label>
                <label>Цель статьи<input name="article_goal" value="Экспертно и полно ответить на вопрос читателя"></label>
                <label>Стиль<input name="tone" value="Профессиональный, понятный, уверенный без рекламной воды"></label>
                <label>Целевой объём, слов<input type="number" min="700" max="12000" name="length_target" value="1800"></label>
            </section>
            <section class="aicc-card"><h4>SEO и исследование</h4>
                <label>Основной ключ<input name="main_keyword"></label>
                <label>Дополнительные ключи<textarea name="extra_keywords" rows="3" placeholder="Через запятую"></textarea></label>
                <label class="check"><input type="checkbox" name="research_enabled" value="1" checked> Использовать веб-поиск активного провайдера для исследования</label>
                <p class="muted">Наличие grounding не означает автоматическую истинность: утверждения отдельно извлекаются и маркируются по риску.</p>
            </section>
            <section class="aicc-card action-card"><button class="aicc-btn primary big">Создать и поставить в очередь</button></section>
        </form><?php return (string)ob_get_clean();
    }

    private function renderProject(): string
    {
        $id=(int)($_GET['project_id'] ?? 0); $p=$this->repo->project($id);
        if (!$p) return '<section class="aicc-card danger"><h3>Проект не найден</h3></section>';
        $artifacts=$this->repo->artifacts($id); $sources=$this->repo->sources($id); $claims=$this->repo->claims($id);
        $stageRuns=$this->repo->stageRuns($id); $runtime=$this->repo->jobRuntime($id); $control=$this->repo->projectControl($id);
        $latest=[]; foreach($artifacts as $a) $latest[(string)$a['artifact_type']]=$a;
        $article=$latest['final_article']['content'] ?? $latest['revised_article']['content'] ?? $latest['draft_article']['content'] ?? '';
        $quality=$latest['quality']['content'] ?? []; $critique=$latest['critique']['content'] ?? []; $seo=$latest['seo']['content'] ?? [];
        ob_start(); ?>
        <section class="aicc-project-head aicc-card"><div><span class="aicc-kicker">Проект #<?= $id ?></span><h3><?= $this->h((string)$p['name']) ?></h3><p><?= $this->h((string)$p['topic']) ?></p></div><div class="project-score"><b><?= (int)$p['quality_score'] ?></b><span>качество</span></div></section>
        <section class="aicc-stats compact"><?= $this->stat('Статус',strip_tags($this->status((string)$p['status'])),'') ?><?= $this->stat('Этап',(string)$p['current_stage'],'') ?><?= $this->stat('Версий',(string)count($artifacts),'Артефакты конвейера') ?><?= $this->stat('Источников',(string)count($sources),'Получены через grounding') ?><?= $this->stat('Утверждений',(string)count($claims),'Извлечены для проверки') ?></section>
        <?php if (!empty($p['last_error'])): ?><div class="aicc-alert error"><?= $this->h((string)$p['last_error']) ?></div><?php endif; ?>
        <?php if ($runtime): ?><section class="aicc-card live-runtime"><div class="aicc-head"><div><h3>Worker активен</h3><p><?= $this->h((string)($runtime['message'] ?? 'Выполняется')) ?></p></div><div><b><?= (int)($runtime['progress_percent'] ?? 0) ?>%</b><small><?= $this->h((string)($runtime['stage'] ?? 'starting')) ?></small></div></div><div class="progress-track"><i style="width:<?= max(1,min(100,(int)($runtime['progress_percent'] ?? 0))) ?>%"></i></div><small>Heartbeat: <?= $this->h((string)($runtime['heartbeat_at'] ?? '')) ?> · worker <?= $this->h((string)($runtime['worker_id'] ?? '')) ?></small></section><?php endif; ?>
        <section class="aicc-card"><div class="aicc-head"><div><h3>Управление</h3><p>Повторный запуск создаёт новые версии, старые артефакты сохраняются.</p></div><div class="inline-actions">
            <?php if (!in_array((string)$p['status'],['running','queued'],true)): ?><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="enqueue"><input type="hidden" name="project_id" value="<?= $id ?>"><button class="aicc-btn">Поставить повторно</button></form><?php endif; ?>
            <?php if (!in_array((string)$p['status'],['running'],true)): ?><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="run_project_now"><input type="hidden" name="project_id" value="<?= $id ?>"><button class="aicc-btn primary">Запустить этот проект сейчас</button></form><?php endif; ?>
            <?php if (in_array((string)$p['status'],['running','queued'],true)): ?><form method="post" onsubmit="return confirm('Остановить генерацию проекта? Уже сохранённые этапы останутся доступными.')"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="stop_project"><input type="hidden" name="project_id" value="<?= $id ?>"><button class="aicc-btn danger">Остановить</button></form><?php endif; ?>
            <form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="run_one"><button class="aicc-btn">Обработать ближайшее задание</button></form>
            <?php if (is_string($article) && trim($article)!==''): ?><form method="post" onsubmit="return confirm('Создать черновик в разделе Публикации?')"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="publish_draft"><input type="hidden" name="project_id" value="<?= $id ?>"><button class="aicc-btn primary">Создать черновик CMS</button></form><?php endif; ?>
            <?php if (!empty($p['post_id'])): ?><a class="aicc-btn" href="?page=posts&action=edit&id=<?= (int)$p['post_id'] ?>">Открыть публикацию #<?= (int)$p['post_id'] ?></a><?php endif; ?>
            <?php if ((string)$p['status']!=='running'): ?><form method="post" onsubmit="return confirm('Удалить проект #<?= $id ?> и все его служебные данные? Связанная публикация CMS, если она создана, останется без изменений.')"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="delete_project"><input type="hidden" name="project_id" value="<?= $id ?>"><input type="hidden" name="confirm_project_id" value="<?= $id ?>"><button class="aicc-btn danger" type="submit">Удалить проект</button></form><?php else: ?><span class="muted">Удаление станет доступно после завершения текущего задания.</span><?php endif; ?>
        </div></div></section>
        <?php if ($this->repo->productionTablesReady()): ?><div class="aicc-two control-grid"><section class="aicc-card"><h3>Возобновление с контрольной точки</h3><p>Готовые этапы до выбранной точки переиспользуются. Начиная с выбранного этапа создаются новые версии.</p><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="resume_from_stage"><input type="hidden" name="project_id" value="<?= $id ?>"><label>Начать заново с этапа<select name="resume_stage"><option value="research">Исследование</option><option value="brief">Контент-бриф</option><option value="outline">Структура</option><option value="writing">Написание статьи</option><option value="claims" selected>Утверждения и последующие проверки</option></select></label><button class="aicc-btn primary" <?= (string)$p['status']==='running'?'disabled':'' ?>>Поставить на возобновление</button></form></section><section class="aicc-card"><h3>Пропуск необязательного этапа</h3><p>Разрешён только для исследования, фактчекинга и циклов доработки. Основные этапы структуры и написания пропустить нельзя.</p><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="skip_stage"><input type="hidden" name="project_id" value="<?= $id ?>"><label>Этап<select name="skip_stage"><option value="research">Исследование</option><option value="factcheck">Фактчекинг</option><option value="revision">Цикл доработки</option></select></label><button class="aicc-btn">Пропустить при следующем проходе</button></form><?php if (!empty($control['skip_stage'])): ?><p class="muted">Ожидает пропуска: <code><?= $this->h((string)$control['skip_stage']) ?></code></p><?php endif; ?></section></div><?php endif; ?>
        <div class="aicc-two">
            <section class="aicc-card"><h3>Итоговая статья</h3><?php if (!is_string($article)||trim($article)===''): ?><div class="aicc-empty">Статья ещё не сгенерирована.</div><?php else: ?><div class="article-preview"><?= $this->safeArticle($article) ?></div><details><summary>Исходный HTML</summary><textarea rows="14" readonly><?= $this->h($article) ?></textarea></details><?php endif; ?></section>
            <div>
                <section class="aicc-card"><h3>Оценка качества</h3><?= $this->jsonCards(is_array($quality)?$quality:[]) ?></section>
                <section class="aicc-card"><h3>SEO-пакет</h3><?= $this->jsonCards(is_array($seo)?$seo:[]) ?></section>
                <section class="aicc-card"><h3>Критика</h3><?= $this->jsonCards(is_array($critique)?$critique:[]) ?></section>
            </div>
        </div>
        <section class="aicc-card"><h3>Источники</h3><?php if(!$sources): ?><div class="aicc-empty">Grounding-источники не сохранены.</div><?php else: ?><ol class="sources"><?php foreach($sources as $s): ?><li><a target="_blank" rel="noopener noreferrer" href="<?= $this->h((string)$s['url']) ?>"><?= $this->h((string)($s['title'] ?: $s['domain'])) ?></a><small><?= $this->h((string)$s['domain']) ?> · получен <?= $this->h((string)$s['retrieved_at']) ?></small></li><?php endforeach; ?></ol><?php endif; ?></section>
        <section class="aicc-card"><h3>Утверждения и риск</h3><?php if(!$claims): ?><div class="aicc-empty">Утверждения ещё не извлечены.</div><?php else: ?><div class="aicc-table-wrap"><table><thead><tr><th>Утверждение</th><th>Тип</th><th>Риск</th><th>Статус</th></tr></thead><tbody><?php foreach($claims as $c): ?><tr><td><?= $this->h((string)$c['claim_text']) ?><small><?= $this->h((string)$c['notes']) ?></small></td><td><?= $this->h((string)$c['claim_type']) ?></td><td><?= $this->h((string)$c['risk_level']) ?></td><td><?= $this->h((string)$c['verification_status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <?php if ($stageRuns): ?><section class="aicc-card"><h3>Журнал выполнения этапов</h3><div class="aicc-table-wrap"><table><thead><tr><th>Этап</th><th>Запуск</th><th>Статус</th><th>Прогресс</th><th>Провайдер / модель</th><th>Сообщение</th><th>Начало</th><th>Завершение</th></tr></thead><tbody><?php foreach($stageRuns as $r): ?><tr><td><strong><?= $this->h((string)$r['stage']) ?></strong><?php if(!empty($r['error_code'])): ?><small><?= $this->h((string)$r['error_code']) ?></small><?php endif; ?></td><td>#<?= (int)$r['run_no'] ?></td><td><?= $this->status((string)$r['status']) ?></td><td><?= (int)$r['progress_percent'] ?>%</td><td><?= $this->h((string)$r['provider']) ?><small><?= $this->h((string)$r['model']) ?></small></td><td><?= $this->h((string)($r['error_message'] ?: $r['message'])) ?></td><td><?= $this->h((string)$r['started_at']) ?></td><td><?= $this->h((string)($r['finished_at'] ?? '')) ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
        <section class="aicc-card"><h3>История артефактов</h3><div class="aicc-table-wrap"><table><thead><tr><th>Этап</th><th>Версия</th><th>Модель</th><th>Токены</th><th>Дата</th></tr></thead><tbody><?php foreach(array_reverse($artifacts) as $a): ?><tr><td><?= $this->h((string)$a['artifact_type']) ?></td><td>v<?= (int)$a['version_no'] ?></td><td><?= $this->h((string)$a['model']) ?></td><td><?= (int)$a['total_tokens'] ?></td><td><?= $this->h((string)$a['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
        <?php return (string)ob_get_clean();
    }

    private function renderQueue(): string
    {
        $jobs=$this->repo->jobs(); ob_start(); ?>
        <section class="aicc-card"><div class="aicc-head"><div><h3>Очередь генерации и dead-letter</h3><p>Heartbeat защищает от навечно зависшего <code>running</code>. После исчерпания попыток задание попадает в dead-letter и не запускается само.</p></div><div class="inline-actions"><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="run_one"><button class="aicc-btn primary">Выполнить одно задание</button></form><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="recover_stale"><button class="aicc-btn">Проверить зависшие</button></form></div></div>
        <div class="codebox">php <?= $this->h($this->rootDir) ?>/cron/ai-content-center-worker.php</div>
        <?php $has429=false; foreach($jobs as $row){ if(str_contains((string)($row['last_error'] ?? ''),'HTTP 429')){$has429=true;break;} } ?>
        <?php if($has429): ?><div class="aicc-alert"><strong>OpenRouter не отключён.</strong> HTTP 429 означает лимит модели, upstream-провайдера или аккаунта. Worker учитывает Retry-After и повторяет задание позже.</div><?php endif; ?>
        <div class="aicc-table-wrap"><table><thead><tr><th>ID</th><th>Проект</th><th>Статус</th><th>Попытки</th><th>Контрольная точка</th><th>Ошибка</th><th>Следующая попытка</th><th>Действия</th></tr></thead><tbody><?php foreach($jobs as $j): $payload=$this->repo->jobPayload($j); ?><tr><td>#<?= (int)$j['id'] ?></td><td><a class="aicc-link" href="<?= $this->h($this->url('project',['project_id'=>(int)$j['project_id']])) ?>">#<?= (int)$j['project_id'] ?></a><small><?= $this->h((string)$j['job_type']) ?></small></td><td><?= $this->status((string)$j['status']) ?></td><td><?= (int)$j['attempts'] ?>/<?= (int)$j['max_attempts'] ?></td><td><?= $this->h((string)($payload['resume_from_stage'] ?? 'автоматически')) ?></td><td><?= $this->h(Text::sub((string)$j['last_error'],0,320)) ?></td><td><?= $this->h((string)($j['available_at'] ?? '')) ?></td><td><div class="inline-actions"><?php if(in_array((string)$j['status'],['dead_letter','failed','cancelled'],true)): ?><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="retry_job"><input type="hidden" name="job_id" value="<?= (int)$j['id'] ?>"><button class="aicc-link">Вернуть в очередь</button></form><?php endif; ?><?php if(in_array((string)$j['status'],['pending','running'],true)): ?><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="stop_project"><input type="hidden" name="project_id" value="<?= (int)$j['project_id'] ?>"><button class="aicc-link danger">Остановить</button></form><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div></section>
        <?php return (string)ob_get_clean();
    }

    private function renderSchedules(): string
    {
        $rows=$this->repo->schedules(); ob_start(); ?>
        <div class="aicc-two">
            <section class="aicc-card"><h3>Новый автопилот</h3><p>В установленное время создаётся новый проект и ставится в очередь. Автопилот не публикует материал автоматически — результат остаётся черновиком до отдельного действия редактора.</p>
                <form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="create_schedule">
                    <label>Название<input name="name" value="Еженедельная экспертная статья"></label>
                    <label>Тема или редакционный шаблон<textarea name="topic" rows="4" required placeholder="Например: каждую неделю готовить практическую статью о безопасности веб-сайтов"></textarea></label>
                    <div class="cols"><label>Период<select name="cadence"><option value="daily">Ежедневно</option><option value="weekly" selected>Еженедельно</option><option value="monthly">Ежемесячно</option></select></label><label>Время<input type="time" name="run_time" value="09:00"></label></div>
                    <label>Часовой пояс<input name="timezone" value="Europe/Vienna"></label>
                    <div class="cols"><label>День недели, 1–7<input type="number" min="1" max="7" name="weekday" value="1"></label><label>День месяца, 1–28<input type="number" min="1" max="28" name="monthday" value="1"></label></div>
                    <div class="cols"><label>Язык<input name="language" value="ru-RU"></label><label>Объём, слов<input type="number" min="700" max="12000" name="length_target" value="1800"></label></div>
                    <label>Аудитория<input name="target_audience" value="Читатели сайта"></label><label>Цель<input name="article_goal" value="Полезная экспертная статья"></label><label>Стиль<input name="tone" value="Профессиональный и понятный"></label>
                    <label class="check"><input type="checkbox" name="research_enabled" value="1" checked> Исследование через веб-поиск активного провайдера</label><label class="check"><input type="checkbox" name="enabled" value="1" checked> Включить сразу</label>
                    <button class="aicc-btn primary">Создать расписание</button>
                </form>
            </section>
            <section class="aicc-card"><h3>Как запускается</h3><div class="codebox">php <?= $this->h($this->rootDir) ?>/cron/ai-content-center-worker.php</div><p>Один вызов worker сначала материализует просроченные расписания, затем обрабатывает одну задачу очереди. Для активного автопилота запускайте worker по cron регулярно.</p></section>
        </div>
        <section class="aicc-card"><h3>Расписания</h3><?php if(!$rows): ?><div class="aicc-empty">Расписаний пока нет.</div><?php else: ?><div class="aicc-table-wrap"><table><thead><tr><th>ID</th><th>Название</th><th>Период</th><th>Следующий запуск</th><th>Последний</th><th>Статус</th><th></th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td>#<?= (int)$r['id'] ?></td><td><?= $this->h((string)$r['name']) ?></td><td><?= $this->h((string)$r['cadence']) ?> · <?= $this->h((string)$r['run_time']) ?></td><td><?= $this->h((string)$r['next_run_at']) ?></td><td><?= $this->h((string)$r['last_run_at']) ?></td><td><?= !empty($r['enabled'])?$this->status('enabled'):$this->status('disabled') ?></td><td><form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="toggle_schedule"><input type="hidden" name="schedule_id" value="<?= (int)$r['id'] ?>"><button class="aicc-btn"><?= !empty($r['enabled'])?'Пауза':'Включить' ?></button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <?php return (string)ob_get_clean();
    }

    private function renderKnowledge(): string
    {
        $docs=$this->repo->knowledge(); ob_start(); ?>
        <div class="aicc-two"><section class="aicc-card"><h3>Добавить документ</h3><p>Локальный RAG-слой выбирает релевантные документы по теме. Внешний текст всегда считается недоверенными данными.</p><form method="post" enctype="multipart/form-data"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="upload_knowledge"><label>TXT, MD, HTML, CSV или JSON до 5 МБ<input type="file" name="knowledge_file" required accept=".txt,.md,.html,.htm,.csv,.json"></label><button class="aicc-btn primary">Загрузить и индексировать</button></form></section>
        <section class="aicc-card"><h3>Защита от prompt injection</h3><p>Содержимое документов не становится системной инструкцией. Модель получает его как ограниченный справочный контекст, а административные действия доступны только серверному коду.</p></section></div>
        <section class="aicc-card"><h3>Документы</h3><div class="aicc-table-wrap"><table><thead><tr><th>ID</th><th>Название</th><th>Файл</th><th>Статус</th><th>Контрольная сумма</th><th>Дата</th></tr></thead><tbody><?php foreach($docs as $d): ?><tr><td>#<?= (int)$d['id'] ?></td><td><?= $this->h((string)$d['title']) ?></td><td><?= $this->h((string)$d['filename']) ?></td><td><?= $this->status((string)$d['status']) ?></td><td><code><?= $this->h(substr((string)$d['checksum'],0,16)) ?>…</code></td><td><?= $this->h((string)$d['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
        <?php return (string)ob_get_clean();
    }

    private function renderSettings(): string
    {
        $s=$this->vault->load();$diag=$this->vault->diagnostics();$provider=ProviderRegistry::normalize((string)($s['provider']??'openrouter'));
        $providers=ProviderRegistry::all();ob_start(); ?>
        <section class="aicc-card"><div class="aicc-head"><div><h3>Provider Hub</h3><p>Независимые зашифрованные профили для бесплатных и платных API. Ключ, модели и URL каждого провайдера сохраняются отдельно.</p></div><span class="status s-ready"><?= $this->h(ProviderRegistry::title($provider)) ?></span></div>
            <div class="aicc-provider-grid"><?php foreach($providers as $id=>$def): ?><div class="provider-chip <?= $id===$provider?'active':'' ?>"><b><?= $this->h((string)$def['title']) ?></b><small><?= $this->h((string)($s[$id.'_api_key_source']??'missing')) ?></small></div><?php endforeach; ?></div>
        </section>
        <div class="aicc-two"><section class="aicc-card"><h3>Подключение и модели</h3><form method="post" id="aicc-provider-form"><?= $this->csrf() ?>
            <label>Активный провайдер<select name="provider" id="aicc-provider-selector"><?php foreach($providers as $id=>$def): ?><option value="<?= $this->h($id) ?>" <?= $id===$provider?'selected':'' ?>><?= $this->h((string)$def['title']) ?><?= !empty($def['featured'])?' — рекомендуемый':'' ?></option><?php endforeach; ?></select></label>
            <?php if(!empty($s['vault_error'])): ?><div class="aicc-alert error">Vault: <?= $this->h((string)$s['vault_error']) ?></div><?php endif; ?>
            <?php foreach($providers as $id=>$def): $catalogEnvelope=$this->loadProviderModelCatalog($id);$catalog=(array)$catalogEnvelope['models'];$updated=(string)$catalogEnvelope['updated_at']; ?>
            <div class="aicc-provider-panel" data-provider-panel="<?= $this->h($id) ?>" style="<?= $id===$provider?'':'display:none' ?>">
                <h4><?= $this->h((string)$def['title']) ?></h4><p class="muted"><?= $this->h((string)$def['description']) ?></p>
                <label>API key<input type="password" name="<?= $this->h($id) ?>_api_key" autocomplete="new-password" placeholder="Оставьте пустым, чтобы не менять сохранённый ключ"></label>
                <p class="muted">Текущий: <code><?= $this->h((string)($s[$id.'_api_key_mask']??'не настроен')) ?></code>; источник: <?= $this->h((string)($s[$id.'_api_key_source']??'missing')) ?>.</p>
                <label>API base<input name="<?= $this->h($id) ?>_api_base" value="<?= $this->h((string)($s[$id.'_api_base']??$def['api_base']??'')) ?>"></label>
                <?php if(!empty($def['requires_account_id'])): ?><label>Account ID<input name="<?= $this->h($id) ?>_account_id" value="<?= $this->h((string)($s[$id.'_account_id']??'')) ?>"></label><?php endif; ?>
                <?php if($id==='custom'): ?><div class="cols"><label>Название профиля<input name="custom_title" value="<?= $this->h((string)$s['custom_title']) ?>"></label><label>Заголовок авторизации<input name="custom_auth_header" value="<?= $this->h((string)$s['custom_auth_header']) ?>"></label></div><div class="cols"><label>Префикс ключа<input name="custom_auth_prefix" value="<?= $this->h((string)$s['custom_auth_prefix']) ?>"></label><label>Доп. заголовки JSON<input name="custom_headers_json" value="<?= $this->h((string)$s['custom_headers_json']) ?>" placeholder='{"X-Tenant":"..."}'></label></div><div class="cols"><label>Chat path<input name="custom_chat_path" value="<?= $this->h((string)$s['custom_chat_path']) ?>"></label><label>Models path<input name="custom_models_path" value="<?= $this->h((string)$s['custom_models_path']) ?>"></label></div><?php endif; ?>
                <div class="aicc-model-catalog-head"><div><strong>Каталог моделей</strong><p class="muted"><?= $updated!==''?'Обновлён '.$this->h($updated):'Ещё не загружен' ?>.</p></div><span class="status"><?= count($catalog) ?> моделей</span></div>
                <div class="aicc-role-grid">
                    <?= $this->providerRoleModelField($id.'_planner_model','Архитектор',(string)($s[$id.'_planner_model']??''),$catalog,$id.'_architect_enabled',!empty($s[$id.'_architect_enabled']),'Исследование, бриф, структура и SEO.') ?>
                    <?= $this->providerRoleModelField($id.'_writer_model','Автор',(string)($s[$id.'_writer_model']??''),$catalog,$id.'_writer_enabled',!empty($s[$id.'_writer_enabled']),'Написание и редакционная переработка материала.') ?>
                    <?= $this->providerRoleModelField($id.'_critic_model','Критик',(string)($s[$id.'_critic_model']??''),$catalog,$id.'_critic_enabled',!empty($s[$id.'_critic_enabled']),'Утверждения, фактчекинг, критика и оценка качества.') ?>
                </div>
                <div class="cols"><?= $this->providerModelField($id.'_fallback_model','Резервная модель',(string)($s[$id.'_fallback_model']??''),$catalog,true) ?><div class="aicc-role-note"><strong>Как работают роли</strong><p>Можно оставить только Автора: статья будет написана напрямую по теме без исследования, брифа, структуры, критики и SEO, после чего попадёт на модерацию.</p></div></div>
                <div class="inline-actions"><button class="aicc-btn" type="submit" name="acc_action" value="refresh_provider_models">↻ Сохранить профиль и загрузить модели</button></div>
                <?php if($id==='openrouter'): ?><div class="cols"><label>URL сайта для атрибуции<input name="openrouter_site_url" value="<?= $this->h((string)$s['openrouter_site_url']) ?>"></label><label>Название приложения<input name="openrouter_app_title" value="<?= $this->h((string)$s['openrouter_app_title']) ?>"></label></div><input type="hidden" name="openrouter_auto_fallback_enabled" value="0"><label class="check"><input type="checkbox" name="openrouter_auto_fallback_enabled" value="1" <?= !empty($s['openrouter_auto_fallback_enabled'])?'checked':'' ?>> Автоматический fallback бесплатных моделей</label><div class="cols"><label>Моделей в fallback (макс. 3)<input type="number" min="2" max="3" name="openrouter_fallback_models_limit" value="<?= (int)$s['openrouter_fallback_models_limit'] ?>"><small class="muted">OpenRouter принимает не более трёх моделей в одном запросе.</small></label><label>Ожидание Retry-After, сек.<input type="number" min="0" max="15" name="openrouter_inline_retry_cap_seconds" value="<?= (int)$s['openrouter_inline_retry_cap_seconds'] ?>"></label></div><input type="hidden" name="openrouter_web_search_enabled" value="0"><label class="check"><input type="checkbox" name="openrouter_web_search_enabled" value="1" <?= !empty($s['openrouter_web_search_enabled'])?'checked':'' ?>> Веб-поиск OpenRouter</label><label>Результатов веб-поиска<input type="number" min="1" max="10" name="openrouter_web_max_results" value="<?= (int)$s['openrouter_web_max_results'] ?>"></label><?php endif; ?>
                <?php if($id==='gemini'): ?><input type="hidden" name="gemini_grounding_enabled" value="0"><label class="check"><input type="checkbox" name="gemini_grounding_enabled" value="1" <?= !empty($s['gemini_grounding_enabled'])?'checked':'' ?>> Google Search grounding</label><?php endif; ?>
            </div><?php endforeach; ?>
            <hr><h4>Общие параметры конвейера</h4>
            <div class="cols"><label>Лимит архитектора<input type="number" min="256" max="65536" step="128" name="planner_max_output_tokens" value="<?= (int)$s['planner_max_output_tokens'] ?>"></label><label>Лимит автора<input type="number" min="256" max="65536" step="128" name="writer_max_output_tokens" value="<?= (int)$s['writer_max_output_tokens'] ?>"></label></div>
            <div class="cols"><label>Лимит критика<input type="number" min="256" max="65536" step="128" name="critic_max_output_tokens" value="<?= (int)$s['critic_max_output_tokens'] ?>"></label><label>Автопродолжений<input type="number" min="0" max="5" name="max_continuations" value="<?= (int)$s['max_continuations'] ?>"></label></div>
            <label>Контекст хвоста, символов<input type="number" min="1000" max="16000" step="500" name="continuation_tail_chars" value="<?= (int)$s['continuation_tail_chars'] ?>"></label>
            <div class="cols"><label>Циклов доработки<input type="number" min="0" max="3" name="max_revision_cycles" value="<?= (int)$s['max_revision_cycles'] ?>"></label><label>Порог качества<input type="number" min="50" max="100" name="quality_threshold" value="<?= (int)$s['quality_threshold'] ?>"></label></div>
            <div class="cols"><label>Тайм-аут, сек.<input type="number" min="20" max="300" name="request_timeout" value="<?= (int)$s['request_timeout'] ?>"></label><label>HTTP-попыток<input type="number" min="1" max="5" name="max_attempts" value="<?= (int)$s['max_attempts'] ?>"></label></div>
            <label>Считать worker зависшим через, сек.<input type="number" min="120" max="86400" name="worker_stale_timeout_seconds" value="<?= (int)$s['worker_stale_timeout_seconds'] ?>"><small>Рекомендуется 900 секунд. Значение должно быть больше максимального времени одного AI-запроса.</small></label>
            <div class="cols"><label>Месячный бюджет<input type="number" min="0" step="0.01" name="monthly_budget" value="<?= $this->h((string)$s['monthly_budget']) ?>"></label><label>Цена входа / 1M<input type="number" min="0" step="0.000001" name="input_price_per_million" value="<?= $this->h((string)$s['input_price_per_million']) ?>"></label></div><label>Цена выхода / 1M<input type="number" min="0" step="0.000001" name="output_price_per_million" value="<?= $this->h((string)$s['output_price_per_million']) ?>"></label>
            <label>Голос бренда<textarea name="brand_voice" rows="4"><?= $this->h((string)$s['brand_voice']) ?></textarea></label><label>Запрещённые формулировки<textarea name="forbidden_phrases" rows="3"><?= $this->h((string)$s['forbidden_phrases']) ?></textarea></label>
            <div class="inline-actions"><button class="aicc-btn" type="submit" name="acc_action" value="save_settings">Сохранить</button><button class="aicc-btn primary" type="submit" name="acc_action" value="save_and_test">Сохранить и проверить активный</button></div>
        </form></section><section class="aicc-card"><h3>Провайдеры на все случаи</h3><p>Можно держать несколько ключей одновременно и переключать активный профиль без потери настроек.</p><dl class="jsoncards"><?php foreach($providers as$id=>$def): ?><div><dt><?= $this->h((string)$def['title']) ?></dt><dd><?= $this->h((string)$def['description']) ?><br><small>Ключ: <?= $this->h((string)($s[$id.'_api_key_mask']??'не настроен')) ?></small></dd></div><?php endforeach; ?></dl><hr><h4>Vault</h4><p>Криптография: <?= $this->h((string)$diag['crypto']) ?>. Каталог доступен для записи: <?= !empty($diag['data_dir_writable'])?'да':'нет' ?>.</p></section></div>
        <script>(function(){var sel=document.getElementById('aicc-provider-selector');if(!sel)return;function sync(){document.querySelectorAll('[data-provider-panel]').forEach(function(p){p.style.display=p.getAttribute('data-provider-panel')===sel.value?'block':'none';});}sel.addEventListener('change',sync);sync();})();</script>
        <?php return(string)ob_get_clean();
    }

    private function renderPrompts(): string
    {
        $prompts=$this->repo->prompts(); ob_start(); ?>
        <section class="aicc-card"><h3>Версионируемые редакционные инструкции</h3><p>Базовые контракты и JSON Schema остаются в коде, а здесь можно безопасно добавлять проектные инструкции к каждому этапу. Каждое сохранение создаёт новую версию; прошлые записи не перезаписываются.</p></section>
        <div class="prompt-grid">
        <?php foreach($prompts as $prompt): ?>
            <section class="aicc-card"><div class="aicc-head"><div><span class="aicc-kicker"><?= $this->h((string)$prompt['prompt_key']) ?> · v<?= (int)$prompt['version_no'] ?></span><h3><?= $this->h((string)$prompt['title']) ?></h3></div></div>
                <form method="post"><?= $this->csrf() ?><input type="hidden" name="acc_action" value="save_prompt"><input type="hidden" name="prompt_key" value="<?= $this->h((string)$prompt['prompt_key']) ?>">
                    <label>Название<input name="prompt_title" value="<?= $this->h((string)$prompt['title']) ?>"></label>
                    <label>Дополнительная системная инструкция<textarea name="system_prompt" rows="7" placeholder="Например: всегда объясняй технические термины при первом использовании"><?= $this->h((string)$prompt['system_prompt']) ?></textarea></label>
                    <button class="aicc-btn">Сохранить новой версией</button>
                </form>
            </section>
        <?php endforeach; ?>
        </div>
        <section class="aicc-card"><h3>Неизменяемые гарантии</h3><div class="method-grid">
            <?= $this->method('1','Источники','Запрещено выдумывать URL, цитаты, даты и статистику.') ?>
            <?= $this->method('2','Структура','Служебные результаты валидируются JSON Schema.') ?>
            <?= $this->method('3','Роли','Архитектор, автор и критик включаются независимо и используют отдельные модели.') ?>
            <?= $this->method('4','Версии','Черновики, критика, ревизии, SEO и оценка сохраняются отдельно.') ?>
        </div></section>
        <?php return (string)ob_get_clean();
    }

    /** @param array<int,array<string,mixed>> $catalog */
    private function providerRoleModelField(string$modelName,string$label,string$current,array$catalog,string$enabledName,bool$enabled,string$description):string
    {
        return '<div class="aicc-role-card"><input type="hidden" name="'.$this->h($enabledName).'" value="0"><label class="check role-toggle"><input type="checkbox" name="'.$this->h($enabledName).'" value="1"'.($enabled?' checked':'').'> Использовать роль «'.$this->h($label).'»</label><p class="muted">'.$this->h($description).'</p>'.$this->providerModelField($modelName,'Модель: '.$label,$current,$catalog).'</div>';
    }

    /** @param array<int,array<string,mixed>> $catalog */
    private function providerModelField(string$name,string$label,string$current,array$catalog,bool$allowEmpty=false):string
    {
        $current=trim($current);if(!$catalog)return'<label>'.$this->h($label).'<input name="'.$this->h($name).'" value="'.$this->h($current).'" placeholder="ID модели"></label>';
        $known=[];$free=[];$paid=[];$other=[];foreach($catalog as$m){if(!is_array($m))continue;$id=trim((string)($m['id']??''));if($id==='')continue;$known[$id]=true;if(!empty($m['free']))$free[]=$m;elseif(($m['billing']??'')==='paid')$paid[]=$m;else$other[]=$m;}
        $html='<label>'.$this->h($label).'<select name="'.$this->h($name).'">';if($allowEmpty)$html.='<option value="">Не использовать</option>';if($current!==''&&!isset($known[$current]))$html.='<option selected value="'.$this->h($current).'">Текущая: '.$this->h($current).'</option>';
        $html.=$this->providerModelOptions('Бесплатные',$free,$current).$this->providerModelOptions('Платные',$paid,$current).$this->providerModelOptions('Доступные по тарифу аккаунта',$other,$current);return$html.'</select></label>';
    }
    private function providerModelOptions(string$group,array$models,string$current):string
    {
        if(!$models)return'';$html='<optgroup label="'.$this->h($group).'">';foreach($models as$m){$id=(string)$m['id'];$meta=[];$ctx=(int)($m['context_length']??0);if($ctx>0)$meta[]=$this->compactTokens($ctx).' ctx';if(!empty($m['supports_structured']))$meta[]='JSON';if(!empty($m['supports_tools']))$meta[]='Tools';$in=(float)($m['prompt_per_million']??0);$out=(float)($m['completion_per_million']??0);if($in>0||$out>0)$meta[]='$'.$this->price($in).'/$'.$this->price($out).' за 1M';$caption=(string)($m['name']??$id).($meta?' — '.implode(' · ',$meta):'').' ['.$id.']';$html.='<option value="'.$this->h($id).'"'.($id===$current?' selected':'').'>'.$this->h($caption).'</option>'; }return$html.'</optgroup>';
    }
    private function compactTokens(int$tokens):string{if($tokens>=1000000)return rtrim(rtrim(number_format($tokens/1000000,1,'.',''),'0'),'.').'M';if($tokens>=1000)return rtrim(rtrim(number_format($tokens/1000,1,'.',''),'0'),'.').'K';return(string)$tokens;}
    private function price(float$value):string{if($value<=0)return'0';if($value<0.01)return rtrim(rtrim(number_format($value,4,'.',''),'0'),'.');return rtrim(rtrim(number_format($value,2,'.',''),'0'),'.');}
    private function saveProviderModelCatalog(string$provider,array$models):void{$provider=ProviderRegistry::normalize($provider);$dir=rtrim($this->rootDir,'/\\').'/data/extensions/enix_ai_content_center';if(!is_dir($dir)&&!@mkdir($dir,0750,true)&&!is_dir($dir))throw new RuntimeException('Не удалось создать каталог кеша моделей.');$file=$dir.'/'.$provider.'_models.json';$json=json_encode(['updated_at'=>date('c'),'models'=>array_values($models)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);$tmp=$file.'.tmp.'.bin2hex(random_bytes(4));if(@file_put_contents($tmp,$json,LOCK_EX)===false||!@rename($tmp,$file)){@unlink($tmp);throw new RuntimeException('Не удалось сохранить каталог моделей.');}@chmod($file,0600);}
    private function loadProviderModelCatalog(string$provider):array{$provider=ProviderRegistry::normalize($provider);$file=rtrim($this->rootDir,'/\\').'/data/extensions/enix_ai_content_center/'.$provider.'_models.json';if(!is_file($file))return['updated_at'=>'','models'=>[]];$d=json_decode((string)@file_get_contents($file),true);return is_array($d)&&is_array($d['models']??null)?['updated_at'=>(string)($d['updated_at']??''),'models'=>array_values($d['models'])]:['updated_at'=>'','models'=>[]];}
    private function saveProviderSettings(bool$savePostedKeys=true):array
    {
        $current=$this->vault->load();
        $provider=ProviderRegistry::normalize((string)($_POST['provider']??$current['provider']??'openrouter'));
        $roleKeys=[$provider.'_architect_enabled',$provider.'_writer_enabled',$provider.'_critic_enabled'];
        $hasPostedRoles=false;$enabledRoles=0;
        foreach($roleKeys as$key){if(array_key_exists($key,$_POST)){$hasPostedRoles=true;if(!empty($_POST[$key]))$enabledRoles++;}}
        if($hasPostedRoles&&$enabledRoles===0)throw new RuntimeException('Включите хотя бы одну роль: Архитектор, Автор или Критик.');
        $keys=[];
        if($savePostedKeys){foreach(ProviderRegistry::ids()as$id)$keys[$id.'_api_key']=trim((string)($_POST[$id.'_api_key']??''));}
        elseif(trim((string)($_POST['api_key']??''))!==''){$keys[$provider.'_api_key']=trim((string)$_POST['api_key']);}
        return$this->vault->save($_POST,$keys);
    }

    private function persistResolvedModel(array $settings,array $result): array
    {
        if ((string)($result['provider'] ?? $settings['provider'] ?? '')!=='gemini') { return [$settings,false]; }
        $actual=trim((string)($result['model'] ?? ''));
        $requested=trim((string)($result['requested_model'] ?? ''));
        if ($actual==='' || empty($result['auto_model_switch'])) { return [$settings,false]; }
        $legacy=['gemini-2.5-flash','gemini-2.5-flash-preview-09-2025','gemini-2.5-flash-preview-05-20','gemini-2.0-flash','gemini-2.0-flash-001'];
        $changed=false;
        foreach (['gemini_planner_model','gemini_writer_model','gemini_critic_model'] as $key) {
            $current=trim((string)($settings[$key] ?? ''));
            if ($current===$requested || in_array($current,$legacy,true)) { $settings[$key]=$actual; $changed=true; }
        }
        $fallback=trim((string)($settings['gemini_fallback_model'] ?? ''));
        if (in_array($fallback,['gemini-2.5-flash-lite','gemini-2.5-flash-lite-preview-09-2025','gemini-2.0-flash-lite','gemini-2.0-flash-lite-001'],true)) {
            $settings['gemini_fallback_model']='gemini-3.5-flash-lite'; $changed=true;
        }
        if (!$changed) { return [$settings,false]; }
        return [$this->vault->save($settings),true];
    }

    private function tab(string $view,string $title): string
    {
        $active=(($_GET['acc_view'] ?? 'dashboard')===$view)?' active':'';
        return '<a class="'.$active.'" href="'.$this->h($this->url($view)).'">'.$this->h($title).'</a>';
    }
    private function stat(string $title,string $value,string $caption): string { return '<article><span>'.$this->h($title).'</span><b>'.$this->h($value).'</b><small>'.$this->h($caption).'</small></article>'; }
    private function method(string $n,string $title,string $text): string { return '<article><b>'.$n.'</b><div><h4>'.$this->h($title).'</h4><p>'.$this->h($text).'</p></div></article>'; }
    private function status(string $status): string { return '<span class="status s-'.$this->safe($status).'">'.$this->h($status).'</span>'; }
    private function csrf(): string { return '<input type="hidden" name="csrf_token" value="'.$this->h((string)($_SESSION['csrf_token'] ?? '')).'">'; }
    private function userId(): int { return max(1,(int)($_SESSION['admin_user']['id'] ?? $_SESSION['user_id'] ?? 1)); }
    private function requireAuthenticated(): void
    {
        if (empty($_SESSION['admin_user']) || (int)($_SESSION['admin_user']['id'] ?? 0) < 1) {
            throw new RuntimeException('Требуется авторизация в панели управления.');
        }
    }
    private function requireCsrf(): void
    {
        $expected=(string)($_SESSION['csrf_token'] ?? '');
        $actual=(string)($_POST['csrf_token'] ?? '');
        if ($expected==='' || $actual==='' || !hash_equals($expected,$actual)) {
            throw new RuntimeException('Сессия формы устарела. Обновите страницу и повторите действие.');
        }
    }
    private function requireAdmin(): void { if ((int)($_SESSION['admin_user']['group_id'] ?? 999)>1) throw new RuntimeException('Настройки API доступны только администратору.'); }
    private function url(string $view,array $extra=[]): string { return '?'.http_build_query(array_merge(['page'=>'extensions','section'=>'runtime_page','extension'=>'enix_ai_content_center','extension_page'=>'workspace','acc_view'=>$view],$extra)); }
    private function safe(string $v): string { return preg_replace('/[^a-z0-9_-]/i','',strtolower($v)) ?: ''; }
    private function h(string $v): string { return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    private function safeArticle(string $html): string
    {
        $html=preg_replace('#<(script|style|iframe|object|embed|form)[^>]*>.*?</\1>#is','',$html) ?? $html;
        $html=preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i','',$html) ?? $html;
        return strip_tags($html,'<h2><h3><h4><p><ul><ol><li><strong><em><blockquote><table><thead><tbody><tr><th><td><a><code><pre><br><hr>');
    }
    private function jsonCards(array $data): string
    {
        if (!$data) return '<div class="aicc-empty">Данных пока нет.</div>';
        $out='<dl class="jsoncards">';
        foreach($data as $k=>$v) {
            if (is_array($v)) { $shown=json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT); }
            elseif (is_bool($v)) { $shown=$v?'да':'нет'; } else { $shown=(string)$v; }
            $out.='<div><dt>'.$this->h((string)$k).'</dt><dd>'.nl2br($this->h((string)$shown)).'</dd></div>';
        }
        return $out.'</dl>';
    }

    private function css(): string
    {
        return <<<'CSS'
.aicc{--ink:#172033;--muted:#69738a;--line:#e3e7ef;--bg:#f5f7fb;--accent:#6657ed;color:var(--ink)}
.aicc *{box-sizing:border-box}.aicc-hero{display:flex;justify-content:space-between;gap:24px;padding:28px;border-radius:20px;background:linear-gradient(135deg,#201c4c,#6657ed);color:#fff;margin-bottom:18px}.aicc-hero h2{font-size:32px;margin:6px 0}.aicc-hero p{max-width:820px;margin:0;color:#e3e0ff}.aicc-kicker{text-transform:uppercase;letter-spacing:.12em;font-size:11px;font-weight:800;opacity:.75}.aicc-hero-actions,.inline-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.inline-actions form{margin:0}.aicc-btn{display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--line);background:#fff;color:var(--ink);padding:10px 14px;border-radius:10px;text-decoration:none;font-weight:700;cursor:pointer}.aicc-btn.primary{background:var(--accent);border-color:var(--accent);color:#fff}.aicc-btn.danger{background:#fff1f1;border-color:#ffc8c8;color:#a52727}.aicc-hero .aicc-btn{border-color:#ffffff38;background:#ffffff16;color:#fff}.aicc-hero .aicc-btn.primary{background:#fff;color:#312875}.aicc-btn.big{padding:14px 22px}.aicc-alert{padding:13px 16px;border-radius:12px;margin:12px 0}.aicc-alert.ok{background:#e9fbf1;color:#17643a}.aicc-alert.error,.aicc-card.danger{background:#fff0f0;color:#9c2525;border-color:#ffcaca}.aicc-tabs{display:flex;gap:6px;overflow:auto;margin:0 0 16px}.aicc-tabs a{white-space:nowrap;text-decoration:none;color:var(--muted);padding:10px 13px;border-radius:9px;font-weight:700}.aicc-tabs a.active{background:#eceafe;color:#4f42d6}.aicc-card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:20px;margin-bottom:16px;box-shadow:0 4px 18px #28334f0a}.aicc-card h3,.aicc-card h4{margin-top:0}.aicc-card p{color:var(--muted)}.aicc-head{display:flex;justify-content:space-between;gap:18px;align-items:flex-start}.aicc-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:16px}.aicc-stats.compact{grid-template-columns:repeat(5,minmax(0,1fr))}.aicc-stats article{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px}.aicc-stats span,.aicc-stats small{display:block;color:var(--muted);font-size:12px}.aicc-stats b{display:block;font-size:25px;margin:5px 0}.aicc-table-wrap{overflow:auto}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:12px;border-bottom:1px solid var(--line);vertical-align:top}th{font-size:12px;text-transform:uppercase;color:var(--muted)}td small{display:block;color:var(--muted);margin-top:5px}.aicc-link{font-weight:700;color:var(--accent);text-decoration:none;border:0;background:transparent;padding:0;cursor:pointer}.aicc-link.danger{color:#b42318}.status{display:inline-block;padding:5px 8px;border-radius:999px;background:#edf0f5;font-size:12px;font-weight:800}.s-ready,.s-completed,.s-cms_draft,.s-ready{background:#dff8e9;color:#17643a}.s-failed,.s-error,.s-dead_letter{background:#ffe1e1;color:#942929}.s-cancelled,.s-stopped,.s-interrupted,.s-skipped{background:#e8edf5;color:#445168}.s-running,.s-queued,.s-pending{background:#fff2cf;color:#795600}.s-needs_review{background:#ffe7d5;color:#8d4312}.score{font-weight:900}.progress-track{height:9px;background:#e9ecf3;border-radius:999px;overflow:hidden;margin:12px 0}.progress-track i{display:block;height:100%;background:var(--accent);border-radius:999px}.live-runtime b{font-size:24px}.live-runtime small{display:block;color:var(--muted)}.aicc button:disabled{opacity:.5;cursor:not-allowed}.aicc-grid-form{display:grid;grid-template-columns:1fr 1fr;gap:16px}.span2,.action-card{grid-column:1/-1}.aicc label{display:block;font-size:13px;font-weight:700;margin:12px 0}.aicc input,.aicc select,.aicc textarea{width:100%;margin-top:6px;padding:11px;border:1px solid var(--line);border-radius:9px;background:#fff;color:var(--ink)}.aicc textarea{resize:vertical}.aicc .check{display:flex;align-items:center;gap:8px;font-weight:600}.aicc .check input{width:auto;margin:0}.cols{display:grid;grid-template-columns:1fr 1fr;gap:12px}.muted{color:var(--muted);font-size:12px}.aicc-role-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:12px 0}.aicc-role-card{border:1px solid var(--line);border-radius:12px;padding:12px;background:#fafbfe}.aicc-role-card .role-toggle{margin:0 0 5px}.aicc-role-card>p{margin:0 0 8px;min-height:32px}.aicc-role-card label:last-child{margin-bottom:0}.aicc-role-note{border:1px dashed var(--line);border-radius:12px;padding:12px;margin:12px 0}.aicc-role-note p{margin:5px 0 0}.aicc-provider-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:14px}.provider-chip{border:1px solid var(--line);border-radius:10px;padding:9px;background:#fff}.provider-chip.active{border-color:var(--accent);background:#f0eeff}.provider-chip b,.provider-chip small{display:block}.provider-chip small{color:var(--muted);margin-top:3px}.aicc-provider-panel{border-top:1px solid var(--line);margin-top:14px;padding-top:14px}.aicc-model-catalog-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin:10px 0 8px}.aicc-model-catalog-head p{margin:3px 0 0}.aicc optgroup{font-weight:800}.aicc option{font-weight:400}.aicc-two{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(320px,1fr);gap:16px}.aicc-project-head{display:flex;justify-content:space-between;align-items:center}.project-score{width:100px;height:100px;border-radius:50%;background:#eceafe;display:flex;flex-direction:column;align-items:center;justify-content:center}.project-score b{font-size:32px;color:#4d42ce}.project-score span{font-size:11px}.article-preview{font-size:16px;line-height:1.7}.article-preview h2{margin-top:28px}.article-preview table{border:1px solid var(--line)}details{margin-top:16px}details summary{cursor:pointer;font-weight:700}.jsoncards{margin:0}.jsoncards>div{padding:10px 0;border-bottom:1px solid var(--line)}.jsoncards dt{font-size:11px;text-transform:uppercase;color:var(--muted);font-weight:800}.jsoncards dd{margin:5px 0 0;white-space:normal;overflow-wrap:anywhere}.sources li{margin-bottom:12px}.sources a{font-weight:700}.sources small{display:block;color:var(--muted)}.codebox{background:#172033;color:#dce3f2;padding:13px;border-radius:9px;font-family:monospace;overflow:auto;margin:12px 0}.aicc-empty{padding:22px;text-align:center;color:var(--muted);background:var(--bg);border-radius:12px}.prompt-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.method-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.method-grid article{display:flex;gap:13px;padding:14px;background:var(--bg);border-radius:12px}.method-grid article>b{display:flex;min-width:34px;height:34px;border-radius:50%;background:var(--accent);color:#fff;align-items:center;justify-content:center}.method-grid h4,.method-grid p{margin:0}.method-grid p{font-size:13px;margin-top:4px}hr{border:0;border-top:1px solid var(--line);margin:20px 0}
@media(max-width:980px){.aicc-role-grid{grid-template-columns:1fr}.aicc-stats,.aicc-stats.compact{grid-template-columns:repeat(2,1fr)}.aicc-grid-form,.aicc-two{grid-template-columns:1fr}.span2,.action-card{grid-column:auto}.aicc-hero,.aicc-head,.aicc-project-head{flex-direction:column}.method-grid,.prompt-grid{grid-template-columns:1fr}}
@media(max-width:560px){.aicc-provider-grid{grid-template-columns:1fr}.aicc-stats,.aicc-stats.compact,.cols{grid-template-columns:1fr}.aicc-hero{padding:20px}.aicc-card{padding:15px}}
CSS;
    }
}

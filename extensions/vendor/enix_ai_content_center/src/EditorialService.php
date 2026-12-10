<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;

use DateTimeImmutable;
use DateTimeZone;
use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/** Editorial assignment, scheduling, moderation and publication. */
final class EditorialService
{
    public const FORMATS = ['article'=>'Практическая статья', 'error_review'=>'Разбор ошибки', 'observation'=>'Наблюдение', 'opinion'=>'Аналитическая колонка'];

    public function __construct(private DatabaseInterface $db, private AiContentRepository $repo) {}

    public function ready(): bool
    {
        try { return (int)($this->db->findOne('ai_content_editorial_state', ['id'=>1])['schema_version'] ?? 0) === 1; }
        catch (Throwable $e) { return false; }
    }

    public function assertAdministrator(int $actor): void
    {
        $user = $this->db->findOne('users', ['id'=>$actor]);
        if (!$user || (int)($user['group_id'] ?? 999) !== 1 || ($user['status'] ?? '') !== 'active') {
            throw new RuntimeException('Редакции и модерация доступны только активному администратору.');
        }
    }

    public function categories(): array { return $this->db->findAll('categories', ['status'=>'active'], ['order'=>'name ASC']); }
    public function authors(): array { return $this->db->findAll('users', ['status'=>'active'], ['order'=>'name ASC']); }
    public function channels(): array { return $this->ready() ? $this->db->findAll('ai_content_channels', [], ['order'=>'id DESC']) : []; }
    public function channel(int $id): ?array { return $this->ready() ? $this->db->findOne('ai_content_channels', ['id'=>$id]) : null; }
    public function itemForProject(int $id): ?array { return $this->ready() ? $this->db->findOne('ai_content_editorial_items', ['project_id'=>$id]) : null; }
    public function items(): array { return $this->ready() ? $this->db->findAll('ai_content_editorial_items', [], ['order'=>'id DESC','limit'=>200]) : []; }
    public function item(int $id): ?array { return $this->ready() ? $this->db->findOne('ai_content_editorial_items',['id'=>$id]) : null; }
    public function reviews(int $id): array { return $this->db->findAll('ai_content_editorial_reviews', ['item_id'=>$id], ['order'=>'id DESC']); }

    /** Save the assignment and release policy together, or leave both unchanged. */
    public function saveSetup(array $input, int $actor): int
    {
        $this->assertAdministrator($actor);
        $research = $this->repo->research();
        if (!$research->ready()) { throw new RuntimeException('Примените миграцию 002_ai_editorial_research.sql.'); }
        $mode = (string)($input['publication_mode'] ?? 'moderated');
        if ($mode === 'automatic' && (!$this->repo->automation()->ready() || !$this->repo->budget()->ledgerReady())) {
            throw new RuntimeException('Для автоматического выпуска примените миграции 003 и 004 AI Content Center.');
        }
        return $this->transaction(function () use ($input, $actor, $mode, $research): int {
            $id = $this->saveChannel($input, $actor, $mode === 'automatic');
            $input['channel_id'] = $id;
            $input['version_no'] = (int)$this->channel($id)['version_no'];
            $research->savePolicy($input, $actor);
            return $id;
        });
    }

    public function saveChannel(array $input, int $actor, bool $allowDiscoveryOnly = false): int
    {
        $this->assertAdministrator($actor);
        return $this->transaction(function () use ($input, $actor, $allowDiscoveryOnly): int {
            $id = (int)($input['channel_id'] ?? 0);
            $old = $id ? $this->channel($id) : null;
            if ($id && !$old) { throw new RuntimeException('Редакция не найдена.'); }
            if ($old && (int)($input['version_no'] ?? 0) !== (int)$old['version_no']) { throw new RuntimeException('Редакция уже изменена. Обновите страницу.'); }
            $category = (int)($input['category_id'] ?? 0);
            $author = (int)($input['author_user_id'] ?? 0);
            $this->assertAssignment($category, $author);
            $other = $this->db->findOne('ai_content_channels', ['category_id'=>$category]);
            if ($other && (int)$other['id'] !== $id) { throw new RuntimeException('У этой категории уже есть редакция.'); }
            $name = trim((string)($input['name'] ?? ''));
            $direction = trim((string)($input['direction'] ?? ''));
            $topics = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', (string)($input['topics'] ?? '')) ?: []), static fn(string $v): bool=>$v!=='')));
            if ($name === '' || Text::len($name)>255 || $direction === '' || (!$topics && !$allowDiscoveryOnly) || count($topics)>200) { throw new RuntimeException($allowDiscoveryOnly ? 'Укажите название, направление и не более 200 тем.' : 'Укажите название, направление и от 1 до 200 тем, по одной на строку.'); }
            foreach ($topics as $topic) { if (Text::len($topic)<4 || Text::len($topic)>1000) { throw new RuntimeException('Длина каждой темы: 4–1000 символов.'); } }
            $formats = array_values(array_intersect(array_keys(self::FORMATS), (array)($input['formats'] ?? [])));
            if (!$formats) { throw new RuntimeException('Выберите хотя бы один формат.'); }
            $timezone = (string)($input['timezone'] ?? 'Europe/Moscow');
            if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) { throw new RuntimeException('Неизвестный часовой пояс.'); }
            $time = (string)($input['run_time'] ?? '');
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) { throw new RuntimeException('Укажите время в формате ЧЧ:ММ.'); }
            $cadence = (string)($input['cadence'] ?? 'weekly');
            if (!in_array($cadence, ['daily','weekly'], true)) { throw new RuntimeException('Выберите ежедневную подготовку или дни недели.'); }
            $days = array_values(array_unique(array_filter(array_map('intval', (array)($input['weekdays'] ?? [])), static fn(int $n): bool=>$n>=1 && $n<=7)));
            sort($days);
            if ($cadence==='weekly' && !$days) { throw new RuntimeException('Выберите дни недели.'); }
            $topicsJson = $this->json($topics);
            $cursor=(int)($old['topic_cursor'] ?? 0);
            $keepCursor=$old && count($topics)>=$cursor
                && array_slice($topics,0,$cursor)===array_slice($this->decode($old['topics_json']),0,$cursor);
            $data = [
                'name'=>$name,'category_id'=>$category,'author_user_id'=>$author,'direction'=>Text::sub($direction,0,8000),
                'voice'=>Text::sub(trim((string)($input['voice'] ?? 'Профессионально и понятно')),0,8000),
                'audience'=>Text::sub(trim((string)($input['audience'] ?? 'Читатели сайта')),0,2000),
                'formats_json'=>$this->json($formats),'topics_json'=>$topicsJson,
                'topic_cursor'=>$keepCursor?$cursor:0,
                'length_target'=>max(150,min(12000,(int)($input['length_target'] ?? 1200))),
                'research_enabled'=>!empty($input['research_enabled'])?1:0,'cadence'=>$cadence,'weekdays_json'=>$this->json($days),
                'run_time'=>$time,'timezone'=>$timezone,'enabled'=>!empty($input['enabled'])?1:0,
                'version_no'=>(int)($old['version_no'] ?? 0)+1,'last_error'=>null,'updated_at'=>$this->now(),
            ];
            $data['next_run_at']=$data['enabled'] ? $this->nextRun($data, time()) : null;
            if ($old) { $this->db->update('ai_content_channels',$data,['id'=>$id]); }
            else { $id=$this->db->insert('ai_content_channels',$data+['created_by'=>$actor,'created_at'=>$this->now()]); }
            $this->repo->audit('editorial_channel_saved',['user_id'=>$actor,'channel_id'=>$id,'author_user_id'=>$author,'category_id'=>$category]);
            return $id;
        });
    }

    /** All due times are UTC; cron only queues generation, never publishes. */
    public function materializeDueChannels(?int $now=null): int
    {
        if (!$this->ready()) { return 0; }
        $now ??= time(); $created=0;
        foreach ($this->db->findAll('ai_content_channels',['enabled'=>1],['order'=>'next_run_at ASC','limit'=>100]) as $candidate) {
            if ($this->repo->automation()->automatic((int)$candidate['id'])) { continue; }
            if (empty($candidate['next_run_at']) || (string)$candidate['next_run_at']>gmdate('Y-m-d H:i:s',$now)) { continue; }
            try {
                $created += $this->transaction(function () use ($candidate,$now): int {
                    $channel=$this->channel((int)$candidate['id']);
                    if (!$channel || empty($channel['enabled']) || empty($channel['next_run_at']) || $channel['next_run_at']>gmdate('Y-m-d H:i:s',$now)) { return 0; }
                    $this->assertAssignment((int)$channel['category_id'],(int)$channel['author_user_id']);
                    $this->createItem($channel,'schedule:'.$channel['next_run_at'],(string)$channel['next_run_at']);
                    $this->db->update('ai_content_channels',['next_run_at'=>$this->nextRun($channel,$now),'last_error'=>null,'updated_at'=>$this->now()],['id'=>(int)$channel['id']]);
                    return 1;
                });
            } catch (Throwable $e) {
                // Keep the assignment and all projects; an administrator can repair and resume.
                $this->transaction(function () use ($candidate,$e): void {
                    $this->db->update('ai_content_channels',['enabled'=>0,'last_error'=>Text::sub($e->getMessage(),0,2000),'updated_at'=>$this->now()],['id'=>(int)$candidate['id']]);
                });
            }
        }
        return $created;
    }

    public function queueNow(int $channelId, string $requestKey, int $actor): int
    {
        $this->assertAdministrator($actor);
        if (!preg_match('/^[a-f0-9]{32}$/', $requestKey)) { throw new RuntimeException('Обновите форму запуска.'); }
        return $this->transaction(function () use ($channelId,$requestKey): int {
            $channel=$this->channel($channelId);
            if (!$channel) { throw new RuntimeException('Редакция не найдена.'); }
            return $this->createItem($channel,'manual:'.$requestKey,null);
        });
    }

    public function setEnabled(int $id, bool $enabled, int $actor): void
    {
        $this->assertAdministrator($actor);
        $this->transaction(function () use ($id,$enabled): void {
            $channel=$this->channel($id);
            if (!$channel) { throw new RuntimeException('Редакция не найдена.'); }
            $this->assertAssignment((int)$channel['category_id'],(int)$channel['author_user_id']);
            if ($enabled && !$this->repo->automation()->automatic($id) && (int)$channel['topic_cursor']>=count($this->decode($channel['topics_json']))) { throw new RuntimeException('Добавьте новые темы перед включением.'); }
            $this->db->update('ai_content_channels',['enabled'=>$enabled?1:0,'next_run_at'=>$enabled?$this->nextRun($channel,time()):null,'last_error'=>null,'updated_at'=>$this->now()],['id'=>$id]);
        });
    }

    public function markGenerated(int $projectId): void
    {
        if (!$this->itemForProject($projectId)) { return; }
        $this->transaction(function () use ($projectId): void {
            $this->repo->assertNotStopped($projectId);
            $item=$this->itemForProject($projectId);
            if (!$item || !empty($item['post_id'])) { return; }
            $this->db->update('ai_content_editorial_items',$this->clearApproval()+['status'=>'needs_review','updated_at'=>$this->now()],['id'=>(int)$item['id']]);
        });
    }

    /** Preview and approval use exactly the same sanitized body and metadata. */
    public function snapshot(array $item): array
    {
        $project=$this->repo->project((int)$item['project_id']);
        if (!$project) { throw new RuntimeException('Проект удалён.'); }
        $article=$this->repo->latestArtifact((int)$project['id'],'final_article') ?? $this->repo->latestArtifact((int)$project['id'],'revised_article') ?? $this->repo->latestArtifact((int)$project['id'],'draft_article');
        if (!is_string($article) || trim(strip_tags($article))==='') { throw new RuntimeException('Готовый текст ещё не создан.'); }
        $seo=$this->repo->latestArtifact((int)$project['id'],'seo'); $seo=is_array($seo)?$seo:[];
        $body=EditorialArticle::sanitize($article);
        if (trim(strip_tags($body))==='') { throw new RuntimeException('После проверки разметки текст пуст.'); }
        $data=[
            'project_id'=>(int)$project['id'],'category_id'=>(int)$item['category_id'],'author_user_id'=>(int)$item['author_user_id'],
            'channel_version'=>(int)$item['channel_version'],'title'=>Text::sub(trim((string)($seo['h1'] ?? $seo['title'] ?? $project['name'])),0,500),
            'full_content'=>$body,'meta_title'=>Text::sub((string)($seo['title'] ?? $project['name']),0,255),
            'meta_description'=>Text::sub((string)($seo['description'] ?? ''),0,1000),
            'meta_keywords'=>Text::sub(implode(', ',array_map('strval',(array)($seo['keywords'] ?? []))),0,500),
        ];
        return $data+['hash'=>hash('sha256',$this->json($data))];
    }

    public function saveArticle(int $itemId, string $expectedHash, string $html, int $actor): void
    {
        $this->assertAdministrator($actor);
        $this->transaction(function () use ($itemId,$expectedHash,$html,$actor): void {
            $item=$this->editableItem($itemId);
            $this->assertHash($this->snapshot($item),$expectedHash);
            $html=EditorialArticle::sanitize($html);
            if (trim(strip_tags($html))==='' || strlen($html)>200000) { throw new RuntimeException('Текст пуст или превышает 200 КБ.'); }
            $this->repo->addArtifact((int)$item['project_id'],'final_article',$html,['model'=>'human-editor']);
            $this->db->update('ai_content_editorial_items',$this->clearApproval()+['status'=>'needs_review','updated_at'=>$this->now()],['id'=>$itemId]);
            $this->record($itemId,$actor,'edited',$this->snapshot($item)['hash'],'Ручная редактура; прежнее одобрение отменено.');
        });
    }

    public function review(int $itemId, string $expectedHash, string $decision, string $note, int $actor): void
    {
        $this->assertAdministrator($actor);
        if (!in_array($decision,['approved','rejected','changes_requested'],true)) { throw new RuntimeException('Неизвестное решение.'); }
        $this->transaction(function () use ($itemId,$expectedHash,$decision,$note,$actor): void {
            $item=$this->editableItem($itemId);
            $snapshot=$this->snapshot($item); $this->assertHash($snapshot,$expectedHash);
            $this->assertCurrentAssignment($item);
            if ($decision!=='approved' && trim($note)==='') { throw new RuntimeException('Укажите причину или замечания к доработке.'); }
            $data=$this->clearApproval()+['status'=>$decision,'reviewed_by'=>$actor,'review_note'=>Text::sub($note,0,8000),'updated_at'=>$this->now()];
            $data['reviewed_by']=$actor;
            if ($decision==='approved') { $this->requireEvidence($item); $data['approved_hash']=$snapshot['hash']; $data['approved_payload_json']=$this->json($snapshot); }
            $this->db->update('ai_content_editorial_items',$data,['id'=>$itemId]);
            $this->record($itemId,$actor,$decision,$snapshot['hash'],$note);
        });
    }

    public function rebind(int $itemId, int $actor): void
    {
        $this->assertAdministrator($actor);
        $this->transaction(function () use ($itemId,$actor): void {
            $item=$this->editableItem($itemId);
            $channel=$this->channel((int)$item['channel_id']);
            if (!$channel) { throw new RuntimeException('Редакция удалена.'); }
            $this->assertAssignment((int)$channel['category_id'],(int)$channel['author_user_id']);
            $project=$this->repo->project((int)$item['project_id']);
            $input=(array)($project['input'] ?? []);
            $author=$this->db->findOne('users',['id'=>(int)$channel['author_user_id']]);
            $input['editorial_profile']=['author_name'=>(string)$author['name'],'direction'=>$channel['direction'],'voice'=>$channel['voice']];
            $this->repo->updateProject((int)$item['project_id'],['input_json'=>$this->json($input),'tone'=>$channel['voice'],'target_audience'=>$channel['audience']]);
            $this->db->update('ai_content_editorial_items',$this->clearApproval()+[
                'category_id'=>(int)$channel['category_id'],'author_user_id'=>(int)$channel['author_user_id'],'channel_version'=>(int)$channel['version_no'],
                'status'=>'needs_review','updated_at'=>$this->now(),
            ],['id'=>$itemId]);
            $this->record($itemId,$actor,'assignment_updated','','Назначение обновлено; требуется повторное одобрение.');
        });
    }

    /** One CMS draft or post per item, independent of retries and moderator identity. */
    public function publish(int $itemId, int $actor, bool $public=true, string $expectedHash=''): int
    {
        $this->assertAdministrator($actor);
        return $this->commitPublication($itemId,$actor,$public,$expectedHash,false);
    }
    public function publishAutomatic(int $itemId): int { return $this->commitPublication($itemId,0,true,'',true); }
    private function commitPublication(int $itemId,int $actor,bool $public,string $expectedHash,bool $automatic): int
    {
        $postId=$this->transaction(function () use ($itemId,$actor,$public,$expectedHash,$automatic): int {
            $item=$this->db->findOne('ai_content_editorial_items',['id'=>$itemId]);
            if (!$item) { throw new RuntimeException('Материал не найден.'); }
            if (!empty($item['post_id'])) {
                $post=$this->db->findOne('posts',['id'=>(int)$item['post_id']]);
                if (!$post) { throw new RuntimeException('Связанная публикация удалена. Автоматическое повторное создание запрещено.'); }
                if ($item['status']==='published' || !$public) { return (int)$post['id']; }
            }
            $this->assertIdle((int)$item['project_id']); $this->assertCurrentAssignment($item);
            $snapshot=$this->snapshot($item);
            if ($expectedHash!=='') { $this->assertHash($snapshot,$expectedHash); }
            if ($automatic) {
                $channel=$this->channel((int)$item['channel_id']);
                $calendar=$this->db->findOne('ai_content_editorial_calendar',['item_id'=>$itemId]);
                $policy=$this->repo->research()->policy((int)$item['channel_id']);
                if (!$channel || empty($channel['enabled']) || ($policy['automation']['mode'] ?? '')!=='automatic' || !$calendar || !in_array($calendar['status'],['preparing','waiting','revising'],true) || $calendar['publish_at']>gmdate('Y-m-d H:i:s') || strtotime($calendar['publish_at'].' UTC')<time()-(int)$policy['automation']['lateness_minutes']*60) { throw new RuntimeException('Нет действующего разрешённого календарного слота.'); }
                if (!empty($item['reviewed_by']) && in_array($item['status'],['rejected','changes_requested'],true)) { throw new RuntimeException('Материал остановлен модератором.'); }
                $gate=$this->repo->evidence()->gate($item);
                if (!$gate['passed']) { throw new RuntimeException(implode('; ',$gate['blockers'])); }
                $item['status']='approved';$item['approved_hash']=$snapshot['hash'];
                $this->db->update('ai_content_editorial_items',['status'=>'approved','approved_hash'=>$snapshot['hash'],'approved_payload_json'=>$this->json($snapshot),'reviewed_by'=>null],['id'=>$itemId]);
                $this->record($itemId,0,'automatic_admitted',$snapshot['hash'],'Программный допуск финальной версии; ручного одобрения не было.');
            }
            if (!in_array($item['status'],['approved','cms_draft'],true) || empty($item['approved_hash'])) { throw new RuntimeException('Сначала одобрите текущую версию материала.'); }
            $this->assertHash($snapshot,(string)$item['approved_hash']);
            $this->requireEvidence($item);
            $project=$this->repo->project((int)$item['project_id']);
            if (!empty($item['post_id'])) {
                // An editor may have changed the CMS draft directly: never silently overwrite it.
                foreach (['title','full_content','meta_title','meta_description','meta_keywords','category_id'] as $key) {
                    if ((string)($post[$key] ?? '')!==(string)$snapshot[$key]) { throw new RuntimeException('Черновик CMS изменён отдельно. Завершите его публикацию в редакторе CMS.'); }
                }
                if ((int)$post['user_id']!==$snapshot['author_user_id'] || $post['status']!=='draft') { throw new RuntimeException('Автор или статус черновика CMS изменён.'); }
                $postId=(int)$post['id'];
            } else {
                $slug='ai-'.(int)$item['project_id']; $base=$slug; $n=2;
                while ($this->db->findOne('posts',['slug'=>$slug])) { $slug=$base.'-'.$n++; }
                $now=date('Y-m-d H:i:s');
                $postId=$this->db->insert('posts',[
                    'category_id'=>$snapshot['category_id'],'user_id'=>$snapshot['author_user_id'],'title'=>$snapshot['title'],'slug'=>$slug,
                    'full_content'=>$snapshot['full_content'],'short_content'=>Text::sub($snapshot['meta_description']!==''?$snapshot['meta_description']:strip_tags($snapshot['full_content']),0,1000),
                    'meta_title'=>$snapshot['meta_title'],'meta_description'=>$snapshot['meta_description'],'meta_keywords'=>$snapshot['meta_keywords'],
                    'content_type'=>'post','show_on_home'=>1,'image'=>null,'gallery'=>null,'views'=>0,'rating'=>0,'votes_count'=>0,'comments_count'=>0,
                    'status'=>'draft','allow_comments'=>1,'is_fixed'=>0,'is_featured'=>0,'published_at'=>null,'created_at'=>$now,'updated_at'=>$now,
                ]);
            }
            if ($public) { $this->db->update('posts',['status'=>'published','published_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')],['id'=>$postId]); }
            $count=0;
            foreach ($this->db->findAll('posts',['category_id'=>$snapshot['category_id'],'status'=>'published']) as $entry) {
                if (($entry['content_type'] ?? 'post')==='post') { $count++; }
            }
            $this->db->update('categories',['posts_count'=>$count],['id'=>$snapshot['category_id']]);
            $this->db->update('ai_content_editorial_items',['post_id'=>$postId,'status'=>$public?'published':'cms_draft','updated_at'=>$this->now()],['id'=>$itemId]);
            $this->repo->updateProject((int)$item['project_id'],['post_id'=>$postId,'status'=>$public?'published':'cms_draft','current_stage'=>$public?'published':'published_as_draft']);
            if ($this->repo->automation()->ready() && $this->db->findOne('ai_content_editorial_calendar',['item_id'=>$itemId])) {
                $this->db->update('ai_content_editorial_calendar',['status'=>$public?'published':'needs_review','post_id'=>$postId,'last_error'=>null,'updated_at'=>$this->now()],['item_id'=>$itemId]);
            }
            $this->record($itemId,$actor,$public?'published':'cms_draft',$snapshot['hash'],'CMS #'.$postId.'; author #'.$snapshot['author_user_id']);
            return $postId;
        });
        if ($public) { $this->refreshFrontend($postId); }
        return $postId;
    }

    public function requestRevision(int $itemId, int $actor): void
    {
        $this->assertAdministrator($actor);
        $this->transaction(function () use ($itemId,$actor): void {
            $item=$this->editableItem($itemId); $this->assertCurrentAssignment($item);
            if ($item['status']!=='changes_requested' || empty($item['review_note'])) { throw new RuntimeException('Сначала оставьте замечания и отправьте материал на доработку.'); }
            $project=$this->repo->project((int)$item['project_id']);
            $input=(array)($project['input'] ?? []); $input['editorial_revision_notes']=$item['review_note'];
            $this->repo->updateProject((int)$item['project_id'],['input_json'=>$this->json($input)]);
            $this->repo->enqueue((int)$item['project_id'],'pipeline',$actor,['resume_from_stage'=>'writing']);
            $this->db->update('ai_content_editorial_items',$this->clearApproval()+['status'=>'generating','updated_at'=>$this->now()],['id'=>$itemId]);
        });
    }

    public function nextRun(array $channel, int $after): string
    {
        $tz=new DateTimeZone((string)$channel['timezone']);
        $base=(new DateTimeImmutable('@'.$after))->setTimezone($tz);
        [$h,$m]=array_map('intval',explode(':',(string)$channel['run_time']));
        $days=$this->decode((string)$channel['weekdays_json']);
        for ($offset=0;$offset<=8;$offset++) {
            $day=$base->modify('+'.$offset.' days'); $next=$day->setTime($h,$m);
            // Nonexistent DST wall times are skipped; a repeated hour produces one slot per date.
            if ($next->format('H:i')!==$channel['run_time']) { continue; }
            if ($next->getTimestamp()>$after && ($channel['cadence']==='daily' || in_array((int)$next->format('N'),$days,true))) {
                return $next->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
        }
        throw new RuntimeException('Не удалось вычислить следующее время подготовки.');
    }

    private function createItem(array $channel, string $key, ?string $scheduled, ?array $candidate=null): int
    {
        $existing=$this->db->findOne('ai_content_editorial_items',['channel_id'=>(int)$channel['id'],'slot_key'=>$key]);
        if ($existing) { return (int)$existing['project_id']; }
        $this->assertAssignment((int)$channel['category_id'],(int)$channel['author_user_id']);
        $topics=$this->decode((string)$channel['topics_json']); $cursor=(int)$channel['topic_cursor'];
        if (!$candidate && !isset($topics[$cursor])) { throw new RuntimeException('Темы закончились. Добавьте новый список тем и сохраните редакцию.'); }
        $formats=$this->decode((string)$channel['formats_json']); $format=(string)($formats[$cursor%max(1,count($formats))] ?? 'article');
        $topic=$candidate['topic'] ?? $topics[$cursor];
        $format=$candidate['format'] ?? $format;
        $author=$this->db->findOne('users',['id'=>(int)$channel['author_user_id']]);
        $project=$this->repo->createProject([
            'name'=>$topic,'topic'=>$topic,'mode'=>'architect','language'=>'ru-RU',
            'target_audience'=>$channel['audience'],'tone'=>$channel['voice'],'article_goal'=>self::FORMATS[$format],
            'length_target'=>(int)$channel['length_target'],'research_enabled'=>(int)$channel['research_enabled'],
            'editorial_channel_id'=>(int)$channel['id'],'editorial_format'=>$format,
            'editorial_profile'=>['author_name'=>(string)$author['name'],'direction'=>$channel['direction'],'voice'=>$channel['voice']]
                +(($style=(array)($this->repo->research()->policy((int)$channel['id'])['author_profile'] ?? []))?['style'=>$style]:[]),
            'editorial_update_of'=>$candidate?EditorialResearch::updateOf($candidate):0,
        ],(int)$channel['created_by']);
        $this->db->insert('ai_content_editorial_items',[
            'channel_id'=>(int)$channel['id'],'project_id'=>$project,'slot_key'=>$key,'scheduled_at'=>$scheduled,
            'category_id'=>(int)$channel['category_id'],'author_user_id'=>(int)$channel['author_user_id'],'channel_version'=>(int)$channel['version_no'],
            'format'=>$format,'status'=>'generating','post_id'=>null,'reviewed_by'=>null,'review_note'=>null,
            'approved_hash'=>null,'approved_payload_json'=>null,'created_at'=>$this->now(),'updated_at'=>$this->now(),
        ]);
        $this->repo->enqueue($project,'pipeline',(int)$channel['created_by']);
        if (!$candidate) { $this->db->update('ai_content_channels',['topic_cursor'=>$cursor+1,'last_error'=>null,'updated_at'=>$this->now()],['id'=>(int)$channel['id']]); }
        return $project;
    }

    /** Internal: caller holds the editorial mutex. */
    public function createCandidateItem(array $channel,array $candidate): int { return $this->createItem($channel,'candidate:'.$candidate['id'],null,$candidate); }

    public function createScheduledItem(array $channel,string $slot,?array $candidate=null): int { return $this->createItem($channel,'schedule:'.$slot,$slot,$candidate); }
    public function assertAutomationAssignment(array $channel): void { $this->assertAssignment((int)$channel['category_id'],(int)$channel['author_user_id']); }
    public function automaticRevision(int $itemId,string $note): void
    {
        $this->transaction(function() use($itemId,$note):void {
            $item=$this->editableItem($itemId);$this->assertCurrentAssignment($item);
            if (!$this->repo->automation()->automatic((int)$item['channel_id'])) { throw new RuntimeException('Автомат выключен.'); }
            $project=$this->repo->project((int)$item['project_id']);$input=$project['input'];$input['editorial_revision_notes']=$note;
            $this->repo->updateProject((int)$item['project_id'],['input_json'=>$this->json($input)]);
            $this->repo->enqueue((int)$item['project_id'],'pipeline',0,['resume_from_stage'=>'writing']);
            $this->db->update('ai_content_editorial_items',$this->clearApproval()+['status'=>'generating','review_note'=>Text::sub($note,0,8000),'updated_at'=>$this->now()],['id'=>$itemId]);
            $this->record($itemId,0,'automatic_revision','',$note);
        });
    }

    private function editableItem(int $id): array
    {
        $item=$this->db->findOne('ai_content_editorial_items',['id'=>$id]);
        if (!$item) { throw new RuntimeException('Материал не найден.'); }
        if (!empty($item['post_id'])) { throw new RuntimeException('Материал уже передан в CMS. Редактируйте сохранённую публикацию.'); }
        $this->assertIdle((int)$item['project_id']);
        return $item;
    }

    private function assertIdle(int $id): void
    {
        foreach (['pending','running'] as $status) {
            if ($this->db->count('ai_content_jobs',['project_id'=>$id,'status'=>$status])) { throw new RuntimeException('Дождитесь завершения генерации или остановите задание.'); }
        }
        $project=$this->repo->project($id);
        if (!$project || in_array($project['status'],['running','queued'],true)) { throw new RuntimeException('Материал ещё обрабатывается.'); }
    }

    private function assertAssignment(int $category, int $author): void
    {
        $cat=$this->db->findOne('categories',['id'=>$category]); $user=$this->db->findOne('users',['id'=>$author]);
        if (!$cat || ($cat['status'] ?? '')!=='active') { throw new RuntimeException('Категория отсутствует или отключена.'); }
        if (!$user || ($user['status'] ?? '')!=='active') { throw new RuntimeException('Назначенный автор отсутствует или заблокирован.'); }
    }

    private function assertCurrentAssignment(array $item): void
    {
        $channel=$this->channel((int)$item['channel_id']);
        if (!$channel || (int)$channel['version_no']!==(int)$item['channel_version'] || (int)$channel['author_user_id']!==(int)$item['author_user_id'] || (int)$channel['category_id']!==(int)$item['category_id']) {
            throw new RuntimeException('Настройки редакции изменились. Обновите назначение материала и одобрите его заново.');
        }
        $this->assertAssignment((int)$item['category_id'],(int)$item['author_user_id']);
    }

    private function assertHash(array $snapshot, string $hash): void
    {
        if ($hash==='' || !hash_equals($snapshot['hash'],$hash)) { throw new RuntimeException('Версия статьи изменилась. Обновите страницу и проверьте текст заново.'); }
    }

    /** A small DB mutex serializes editorial writes on MySQL and the SQLite row-store. No network calls inside. */
    public function synchronized(callable $callback): mixed { return $this->transaction($callback); }

    private static array $mutexDepth=[];

    private function transaction(callable $callback): mixed
    {
        $key=spl_object_id($this->db);
        if (!empty(self::$mutexDepth[$key])) { return $callback(); }
        if (!$this->ready()) { throw new RuntimeException('Примените миграцию 001_ai_editorial_channels.sql в разделе «База данных и миграции».'); }
        if (!$this->db->beginTransaction()) { throw new RuntimeException('Не удалось начать редакционную операцию.'); }
        try {
            // Lock before the first consistent read; MySQL REPEATABLE READ must
            // not retain a preliminary snapshot while waiting for the lock.
            // SQLite BEGIN IMMEDIATE already holds the corresponding write lock.
            $this->db->query('UPDATE {ai_content_editorial_state} SET revision = revision + 1 WHERE id = 1');
            $state=$this->db->findOne('ai_content_editorial_state',['id'=>1]);
            if (!$state || (int)$state['schema_version']!==1) { throw new RuntimeException('Редакционная схема недоступна.'); }
            self::$mutexDepth[$key]=1;
            $result=$callback();
            if (!$this->db->commit()) { throw new RuntimeException('Не удалось сохранить редакционную операцию.'); }
            return $result;
        } catch (Throwable $e) { $this->db->rollback(); throw $e; }
        finally { unset(self::$mutexDepth[$key]); }
    }

    private function requireEvidence(array $item): void
    {
        if (!$this->repo->research()->policy((int)$item['channel_id'])) { return; }
        $gate=$this->repo->evidence()->gate($item);
        if (!$gate['passed']) { throw new RuntimeException('Проверка финальной версии не пройдена: '.implode('; ',$gate['blockers'])); }
    }

    private function record(int $item, int $actor, string $decision, string $hash, string $note): void
    {
        $this->db->insert('ai_content_editorial_reviews',['item_id'=>$item,'actor_id'=>$actor,'decision'=>$decision,'content_hash'=>$hash,'note'=>Text::sub($note,0,8000),'created_at'=>$this->now()]);
    }

    private function refreshFrontend(int $postId): void
    {
        $root=defined('ROOT_DIR')?ROOT_DIR:dirname(__DIR__,4);
        $cache=$root.'/cache/data';
        if (is_dir($cache)) {
            $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($cache,\FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) { if ($file->isFile() && str_ends_with($file->getFilename(),'.cache')) { @unlink($file->getPathname()); } }
        }
        foreach (glob($root.'/cache/templates/*.html') ?: [] as $file) { @unlink($file); }
        try {
            $config=(array)($GLOBALS['config'] ?? []);
            $service=$root.'/admin/services/CloudflareAutoPurgeService.php';
            if ($config && is_file($service)) {
                require_once $service;
                \CloudflareAutoPurgeService::contentChanged($config,(array)$this->db->findOne('posts',['id'=>$postId]),null,'ai_editorial_publish');
            }
        } catch (Throwable $e) { $this->repo->audit('editorial_cache_refresh_error',['post_id'=>$postId,'error'=>Text::sub($e->getMessage(),0,500)]); }
    }
    private function clearApproval(): array { return ['approved_hash'=>null,'approved_payload_json'=>null,'reviewed_by'=>null]; }
    private function now(): string { return gmdate('Y-m-d H:i:s'); }
    private function json(mixed $v): string { return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); }
    private function decode(string $v): array { $data=json_decode($v,true); return is_array($data)?$data:[]; }
}

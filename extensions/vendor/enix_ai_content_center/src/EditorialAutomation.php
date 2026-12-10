<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;
use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/** Coordinator only: never calls AI or fetches sources while holding the DB mutex. */
final class EditorialAutomation
{
    public function __construct(private DatabaseInterface $db,private AiContentRepository $repo) {}
    public function ready(): bool
    {
        try { return (bool)$this->db->findOne('ai_content_editorial_state',['id'=>3]); } catch (Throwable) { return false; }
    }
    public function automatic(int $channel): bool { return ($this->repo->research()->policy($channel)['automation']['mode'] ?? '')==='automatic'; }
    public function calendar(): array { return $this->ready()?$this->db->findAll('ai_content_editorial_calendar',[],['order'=>'publish_at DESC','limit'=>200]):[]; }
    public function events(): array { return $this->ready()?$this->db->findAll('ai_content_editorial_events',[],['order'=>'id DESC','limit'=>200]):[]; }
    public function event(int $channel,int $item,string $kind,string $message): void
    {
        if (!$this->ready()) { return; }
        $this->repo->editorial()->synchronized(function() use($channel,$item,$kind,$message):void {
            $key=hash('sha256',$channel.':'.$item.':'.$kind.':'.$message);
            if ($this->db->findOne('ai_content_editorial_events',['event_key'=>$key])) { return; }
            $this->db->insert('ai_content_editorial_events',['channel_id'=>$channel,'item_id'=>$item,'event_key'=>$key,'message'=>Text::sub($message,0,8000),'created_at'=>gmdate('Y-m-d H:i:s'),'acknowledged_at'=>null]);
            try {
                $config=(array)($GLOBALS['config'] ?? []);
                $notifier=new \Enix\Services\TelegramNotificationService($this->db,$config);
                if ($notifier->isEnabled()) { $notifier->enqueue('ai_editorial_exception','AI Content Center: требуется внимание',$message,['channel_id'=>$channel,'item_id'=>$item]); }
            } catch (Throwable $e) { $this->repo->audit('editorial_notification_error',['error'=>$e->getMessage(),'channel_id'=>$channel]); }
            $this->repo->audit('editorial_exception',['channel_id'=>$channel,'item_id'=>$item,'kind'=>$kind,'message'=>$message]);
        });
    }
    public function acknowledge(int $id,int $actor): void
    {
        $this->repo->editorial()->assertAdministrator($actor);
        $this->db->update('ai_content_editorial_events',['acknowledged_at'=>gmdate('Y-m-d H:i:s')],['id'=>$id]);
    }
    public function plan(?int $now=null): int
    {
        if (!$this->ready()) { return 0; } $now ??= time();$created=0;
        foreach ($this->repo->editorial()->channels() as $candidate) {
            $id=(int)$candidate['id'];if (!$this->automatic($id) || empty($candidate['enabled'])) { continue; }
            try {
                $created+=$this->repo->editorial()->synchronized(function() use($id,$now):int {
                    $service=$this->repo->editorial();$channel=$service->channel($id);$policy=$this->repo->research()->policy($id);$auto=$policy['automation'];
                    if (!$this->automatic($id) || empty($channel['enabled']) || empty($channel['next_run_at'])) { return 0; }
                    $service->assertAutomationAssignment($channel);
                    $slot=strtotime($channel['next_run_at'].' UTC');
                    if ($slot>$now+(int)$auto['lead_minutes']*60) { return 0; }
                    if ($slot<$now-(int)$auto['lateness_minutes']*60) {
                        $this->event($id,0,'missed:'.$channel['next_run_at'],'Пропущен слот '.$channel['next_run_at'].' UTC: время допуска истекло.');
                        $this->db->update('ai_content_channels',['next_run_at'=>$service->nextRun($channel,$now)],['id'=>$id]);return 0;
                    }
                    foreach ($this->db->findAll('ai_content_editorial_calendar',['channel_id'=>$id]) as $row) {
                        if (in_array($row['status'],['preparing','waiting','revising'],true)) { return 0; }
                    }
                    $topics=json_decode($channel['topics_json'],true) ?: [];$cursor=(int)$channel['topic_cursor'];$topic=$topics[$cursor] ?? null;$chosen=null;
                    if ($topic===null) {
                        foreach (array_reverse($this->repo->research()->candidates($id)) as $candidate) {
                            if ($candidate['status']==='ready' && (int)$candidate['channel_version']===(int)$channel['version_no']) { $chosen=$candidate;$topic=$candidate['topic'];break; }
                        }
                    }
                    if ($topic===null) {
                        // One discovery per slot; terminal failure becomes an exception, not an infinite restart loop.
                        foreach ($this->repo->listProjects(200) as $project) {
                            $input=$project['input'] ?? json_decode($project['input_json'] ?? '{}',true);
                            if ((int)($input['discovery_channel_id'] ?? 0)!==$id || ($input['discovery_slot'] ?? '')!==$channel['next_run_at'] || (int)($input['channel_version'] ?? 0)!==(int)$channel['version_no']) { continue; }
                            if (in_array($project['status'],['needs_review','completed'],true) && ($project['current_stage'] ?? '')==='completed') {
                                $result=$this->repo->latestArtifact((int)$project['id'],'topic_discovery_response');
                                if (is_array($result) && is_array($result['topics'] ?? null)) {
                                    $this->event($id,0,'no_topic:'.$channel['next_run_at'],'Подходящих тем нет. Выпуск пропущен, расписание сохранено.');
                                    $this->db->update('ai_content_channels',['next_run_at'=>$service->nextRun($channel,max($now,$slot)),'last_error'=>null],['id'=>$id]);
                                    return 0;
                                }
                            }
                            if (in_array($project['status'],['failed','needs_review','completed'],true)) { throw new RuntimeException('Исследование тем завершилось ошибкой; требуется ручная проверка очереди.'); }
                        }
                        $this->repo->research()->queueDiscovery($id,(int)$channel['created_by'],$channel['next_run_at']);return 0;
                    }
                    $repeat=$this->repo->research()->originality()->topicDuplicate($topic);
                    $update=$chosen?EditorialResearch::updateOf($chosen):0;
                    if ($repeat!=='' && !$update) { throw new RuntimeException($repeat); }
                    $dup=(new EditorialDedupe($this->db,$this->repo))->check($topic,$id,['exclude_candidate'=>(int)($chosen['id'] ?? 0),'update_of'=>$update,'hook'=>$chosen?EditorialResearch::updateHook($chosen):'']);
                    if ($dup['verdict']==='duplicate') { throw new RuntimeException($dup['reason']); }
                    $project=$service->createScheduledItem($channel,$channel['next_run_at'],$chosen);
                    $item=$service->itemForProject($project);
                    if ($this->db->findOne('ai_content_editorial_calendar',['item_id'=>(int)$item['id']])) { $this->db->update('ai_content_channels',['next_run_at'=>$service->nextRun($channel,max($now,$slot))],['id'=>$id]);return 0; }
                    if ($chosen) {
                        $this->db->update('ai_content_topic_candidates',['status'=>'queued','project_id'=>$project,'updated_at'=>gmdate('Y-m-d H:i:s')],['id'=>(int)$chosen['id']]);
                        $this->repo->addArtifact($project,'research_evidence',['sources'=>json_decode($chosen['evidence_json'],true)]);
                    }
                    $this->db->insert('ai_content_editorial_calendar',['item_id'=>(int)$item['id'],'channel_id'=>$id,'publish_at'=>$channel['next_run_at'],'status'=>'preparing','revision_attempts'=>0,'next_attempt_at'=>null,'last_error'=>null,'post_id'=>null,'updated_at'=>gmdate('Y-m-d H:i:s')]);
                    $this->db->update('ai_content_channels',['next_run_at'=>$service->nextRun($channel,max($now,$slot)),'last_error'=>null],['id'=>$id]);
                    return 1;
                });
            } catch (Throwable $e) {
                $this->repo->editorial()->synchronized(function() use($id,$e):void { $this->db->update('ai_content_channels',['enabled'=>0,'last_error'=>Text::sub($e->getMessage(),0,2000)],['id'=>$id]);$this->event($id,0,'planning',$e->getMessage()); });
            }
        }
        return $created;
    }
    public function process(?int $now=null): int
    {
        if (!$this->ready()) { return 0; } $now ??= time();$published=0;
        foreach ($this->calendar() as $candidate) {
            if (!in_array($candidate['status'],['preparing','waiting','revising'],true)) { continue; }
            $id=(int)$candidate['item_id'];
            try {
                $decision=$this->repo->editorial()->synchronized(function() use($id,$now):int {
                    $row=$this->db->findOne('ai_content_editorial_calendar',['item_id'=>$id]);
                    if (!$row || !in_array($row['status'],['preparing','waiting','revising'],true)) { return 0; }
                    $service=$this->repo->editorial();$item=$service->item($id);$channel=$service->channel((int)$row['channel_id']);
                    if (!$item || !$channel) { throw new RuntimeException('Материал или редакция удалены.'); }
                    if ($item['status']==='published') { $this->setCalendar($id,['status'=>'published','post_id'=>(int)$item['post_id']]);return 0; }
                    if (!$this->automatic((int)$row['channel_id']) || empty($channel['enabled'])) { $this->manual($row,'Автоматическая публикация выключена или редакция на паузе.');return 0; }
                    $auto=$this->repo->research()->policy((int)$channel['id'])['automation'];
                    if (strtotime($row['publish_at'].' UTC')<$now-(int)$auto['lateness_minutes']*60) { $this->setCalendar($id,['status'=>'missed']);$this->event((int)$channel['id'],$id,'late','Срок публикации истёк; накопленные материалы автоматически не выгружаются.');return 0; }
                    if ((int)$item['channel_version']!==(int)$channel['version_no']) { $this->manual($row,'Изменены правила, автор или категория; обновите назначение и проверьте материал.');return 0; }
                    $service->assertAutomationAssignment($channel);
                    if (!empty($item['reviewed_by']) && in_array($item['status'],['rejected','changes_requested'],true)) { $this->manual($row,'Материал остановлен модератором.');return 0; }
                    $project=$this->repo->project((int)$item['project_id']);
                    if ($this->db->count('ai_content_jobs',['project_id'=>(int)$item['project_id'],'status'=>'pending']) || $this->db->count('ai_content_jobs',['project_id'=>(int)$item['project_id'],'status'=>'running'])) { return 0; }
                    if (!$project || in_array($project['status'],['failed','stopped'],true) || !empty($this->repo->projectControl((int)$item['project_id'])['cancel_requested'])) { $this->manual($row,'Подготовка завершилась ошибкой или остановлена; требуется ручное рассмотрение.');return 0; }
                    $gate=$this->repo->evidence()->gate($item);
                    if ($gate['passed']) {
                        if ($row['publish_at']>gmdate('Y-m-d H:i:s',$now)) { $this->setCalendar($id,['status'=>'waiting','last_error'=>null]);return 0; }
                        return 2;
                    }
                    $report=$this->repo->latestArtifact((int)$item['project_id'],'evidence_report');
                    if (is_array($report) && !empty($report['passed'])) {
                        // A good but stale report is refreshed; it is never treated as permission to publish.
                        if ((int)$row['revision_attempts']>=(int)$auto['max_revisions']) { $this->manual($row,implode('; ',$gate['blockers']));return 0; }
                        $this->setCalendar($id,['status'=>'revising','revision_attempts'=>(int)$row['revision_attempts']+1,'last_error'=>implode('; ',$gate['blockers'])]);
                        $this->repo->enqueue((int)$item['project_id'],'editorial_verify',0);return 0;
                    }
                    if ((int)$row['revision_attempts']<(int)$auto['max_revisions']) {
                        $note='Автоматический контроль: '.implode('; ',$gate['blockers']);
                        $service->automaticRevision($id,$note);
                        $this->setCalendar($id,['status'=>'revising','revision_attempts'=>(int)$row['revision_attempts']+1,'last_error'=>$note]);return 0;
                    }
                    $this->manual($row,implode('; ',$gate['blockers']));return 0;
                });
                if ($decision===2) { $this->repo->editorial()->publishAutomatic($id);$published++; }
            } catch (Throwable $e) { $this->repo->editorial()->synchronized(function() use($candidate,$e):void { $this->manual($candidate,$e->getMessage()); }); }
        }
        return $published;
    }
    private function manual(array $row,string $reason): void
    {
        $item=$this->repo->editorial()->item((int)$row['item_id']);
        if ($item && $item['status']==='published') { $this->setCalendar((int)$row['item_id'],['status'=>'published','post_id'=>(int)$item['post_id']]);return; }
        $this->setCalendar((int)$row['item_id'],['status'=>'needs_review','last_error'=>Text::sub($reason,0,8000)]);
        $this->event((int)$row['channel_id'],(int)$row['item_id'],'needs_review',$reason);
    }
    private function setCalendar(int $item,array $data): void { $this->db->update('ai_content_editorial_calendar',$data+['updated_at'=>gmdate('Y-m-d H:i:s')],['item_id'=>$item]); }
    // ---- ACC 3.0 calendar control. Every action is administrator-only, serialized, and idempotent.
    private const MOVABLE=['preparing','waiting','revising','paused','needs_review'];
    private function calendarRow(int $item): array
    {
        $row=$this->db->findOne('ai_content_editorial_calendar',['item_id'=>$item]);
        if (!$row) { throw new RuntimeException('Выпуск не найден в календаре.'); }
        return $row;
    }
    public static function parseSlot(string $value,?int $now=null): string
    {
        $now ??= time();
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',trim($value),new \DateTimeZone('UTC')) ?: \DateTimeImmutable::createFromFormat('!Y-m-d H:i',trim($value),new \DateTimeZone('UTC'));
        if (!$date) { throw new RuntimeException('Укажите дату и время выхода в UTC.'); }
        $t=$date->getTimestamp();
        if ($t<=$now) { throw new RuntimeException('Время выхода должно быть в будущем.'); }
        if ($t>$now+90*86400) { throw new RuntimeException('Выпуск можно перенести не дальше, чем на 90 дней.'); }
        return $date->format('Y-m-d H:i:s');
    }
    /** Manual move of one release. Publication still requires the evidence gate and the lateness window of the new time. */
    public function move(int $itemId,string $publishAt,int $actor,?int $now=null): void
    {
        $this->repo->editorial()->assertAdministrator($actor);
        $slot=self::parseSlot($publishAt,$now);
        $this->repo->editorial()->synchronized(function() use($itemId,$slot,$actor):void {
            $row=$this->calendarRow($itemId);
            if (!in_array($row['status'],self::MOVABLE,true)) { throw new RuntimeException('Выпуск в статусе «'.$row['status'].'» перенести нельзя; используйте повторную подготовку.'); }
            $this->setCalendar($itemId,['publish_at'=>$slot,'status'=>$row['status']==='waiting'?'preparing':$row['status'],'last_error'=>null]);
            $this->db->update('ai_content_editorial_items',['scheduled_at'=>$slot],['id'=>$itemId]);
            $this->repo->audit('editorial_calendar_move',['item_id'=>$itemId,'publish_at'=>$slot,'user_id'=>$actor]);
        });
    }
    public function pause(int $itemId,int $actor): void
    {
        $this->repo->editorial()->assertAdministrator($actor);
        $this->repo->editorial()->synchronized(function() use($itemId,$actor):void {
            $row=$this->calendarRow($itemId);
            if ($row['status']==='paused') { return; }
            if (!in_array($row['status'],['preparing','waiting','revising'],true)) { throw new RuntimeException('Приостановить можно только выпуск в подготовке или ожидании.'); }
            $this->setCalendar($itemId,['status'=>'paused','last_error'=>'Приостановлено администратором.']);
            $this->repo->audit('editorial_calendar_pause',['item_id'=>$itemId,'user_id'=>$actor]);
        });
    }
    public function resume(int $itemId,int $actor,?int $now=null): void
    {
        $this->repo->editorial()->assertAdministrator($actor);
        $this->repo->editorial()->synchronized(function() use($itemId,$actor,$now):void {
            $row=$this->calendarRow($itemId);
            if ($row['status']!=='paused') { return; }
            $late=$this->repo->research()->policy((int)$row['channel_id'])['automation']['lateness_minutes'] ?? 360;
            if (strtotime($row['publish_at'].' UTC')<($now ?? time())-(int)$late*60) { $this->setCalendar($itemId,['status'=>'missed']);throw new RuntimeException('Время выхода уже прошло; перенесите выпуск или подготовьте заново.'); }
            $this->setCalendar($itemId,['status'=>'preparing','last_error'=>null]);
            $this->repo->audit('editorial_calendar_resume',['item_id'=>$itemId,'user_id'=>$actor]);
        });
    }
    public function cancel(int $itemId,int $actor,string $reason=''): void
    {
        $this->repo->editorial()->assertAdministrator($actor);
        $this->repo->editorial()->synchronized(function() use($itemId,$actor,$reason):void {
            $row=$this->calendarRow($itemId);$item=$this->repo->editorial()->item($itemId);
            if ($row['status']==='cancelled' || $row['status']==='published' || ($item && $item['status']==='published')) { return; }
            $this->setCalendar($itemId,['status'=>'cancelled','last_error'=>Text::sub(trim($reason)?:'Отменено администратором.',0,2000)]);
            if ($item) { try { $this->repo->requestStop((int)$item['project_id'],$actor); } catch (\Throwable $e) { $this->repo->audit('editorial_calendar_cancel_stop_failed',['item_id'=>$itemId,'error'=>$e->getMessage()]); } }
            $this->repo->audit('editorial_calendar_cancel',['item_id'=>$itemId,'user_id'=>$actor]);
        });
    }
    /** Cancelled / missed / stopped release gets a fresh attempt budget. It never creates a second CMS post for the same item. */
    public function reprepare(int $itemId,int $actor,?string $publishAt=null,?int $now=null): void
    {
        $this->repo->editorial()->assertAdministrator($actor);
        $slot=$publishAt!==null && $publishAt!==''?self::parseSlot($publishAt,$now):null;
        $this->repo->editorial()->synchronized(function() use($itemId,$actor,$slot,$now):void {
            $row=$this->calendarRow($itemId);$item=$this->repo->editorial()->item($itemId);
            if (!$item) { throw new RuntimeException('Материал не найден.'); }
            if ($row['status']==='published' || $item['status']==='published' || !empty($item['post_id'])) { throw new RuntimeException('Материал уже опубликован; повторная подготовка запрещена.'); }
            if (!in_array($row['status'],['cancelled','missed','needs_review','paused'],true)) { throw new RuntimeException('Повторная подготовка доступна для отменённых, пропущенных, остановленных и приостановленных выпусков.'); }
            $late=$this->repo->research()->policy((int)$row['channel_id'])['automation']['lateness_minutes'] ?? 360;
            $publish=$slot ?? $row['publish_at'];
            if (strtotime($publish.' UTC')<($now ?? time())-(int)$late*60) { throw new RuntimeException('Укажите новое время выхода: прежнее уже вне допустимого окна.'); }
            $projectId=(int)$item['project_id'];$this->repo->clearProjectControl($projectId);
            $this->setCalendar($itemId,['status'=>'revising','publish_at'=>$publish,'revision_attempts'=>0,'last_error'=>null]);
            $this->db->update('ai_content_editorial_items',['scheduled_at'=>$publish],['id'=>$itemId]);
            $this->repo->updateProject($projectId,['status'=>'needs_review','current_stage'=>'completed','last_error'=>null]);
            $this->repo->enqueue($projectId,$this->repo->latestArtifact($projectId,'final_article')?'editorial_verify':'pipeline',$actor);
            $this->repo->audit('editorial_calendar_reprepare',['item_id'=>$itemId,'publish_at'=>$publish,'user_id'=>$actor]);
        });
    }
    /** @return array<int,array{date:string,rows:array}> releases grouped by UTC date for day / week / month views. */
    public function calendarView(string $range='week',?int $now=null): array
    {
        $now ??= time();$days=['day'=>1,'week'=>7,'month'=>31][$range] ?? 7;
        $from=gmdate('Y-m-d 00:00:00',$now-86400);$to=gmdate('Y-m-d 23:59:59',$now+$days*86400);
        $names=[];foreach ($this->repo->editorial()->channels() as $channel) { $names[(int)$channel['id']]=(string)$channel['name']; }
        $out=[];
        foreach ($this->calendar() as $row) {
            if ($row['publish_at']<$from || $row['publish_at']>$to) { continue; }
            $item=$this->repo->editorial()->item((int)$row['item_id']);$project=$item?$this->repo->project((int)$item['project_id']):null;
            $row['channel_name']=$names[(int)$row['channel_id']] ?? ('#'.$row['channel_id']);$row['title']=(string)($project['name'] ?? 'Материал удалён');
            $out[substr($row['publish_at'],0,10)][]=$row;
        }
        ksort($out);$result=[];
        foreach ($out as $date=>$rows) { usort($rows,static fn($a,$b)=>strcmp($a['publish_at'],$b['publish_at']));$result[]=['date'=>$date,'rows'=>$rows]; }
        return $result;
    }
    public function assertRunnable(int $project): void
    {
        if (!$this->ready()) { return; }
        $item=$this->repo->editorial()->itemForProject($project);
        if (!$item) {
            $data=$this->repo->project($project);$input=$data['input'] ?? [];
            if (!empty($input['discovery_slot'])) {
                $channel=$this->repo->editorial()->channel((int)$input['discovery_channel_id']);
                if (!$channel || empty($channel['enabled']) || !$this->automatic((int)$channel['id']) || (int)$channel['version_no']!==(int)$input['channel_version']) { throw new AiPipelineControlException('cancelled','Автоматическое исследование остановлено: редакция на паузе или правила изменены.'); }
            }
            return;
        }
        $row=$this->db->findOne('ai_content_editorial_calendar',['item_id'=>(int)$item['id']]);
        if (!$row) { return; }
        $channel=$this->repo->editorial()->channel((int)$item['channel_id']);
        if (!$channel || empty($channel['enabled']) || !$this->automatic((int)$channel['id']) || (int)$item['channel_version']!==(int)$channel['version_no'] || in_array($row['status'],['missed','needs_review','published','paused','cancelled'],true)) {
            throw new AiPipelineControlException('cancelled','Календарный выпуск остановлен: пауза, изменение правил или ручное решение.');
        }
    }
}

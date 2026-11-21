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
                            if ((int)($input['discovery_channel_id'] ?? 0)===$id && ($input['discovery_slot'] ?? '')===$channel['next_run_at'] && in_array($project['status'],['failed','needs_review','completed'],true)) { throw new RuntimeException('Исследование тем завершилось ошибкой; требуется ручная проверка очереди.'); }
                        }
                        $this->repo->research()->queueDiscovery($id,(int)$channel['created_by'],$channel['next_run_at']);return 0;
                    }
                    $repeat=$this->repo->research()->originality()->topicDuplicate($topic);
                    if ($repeat!=='') { throw new RuntimeException($repeat); }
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
        if (!$channel || empty($channel['enabled']) || !$this->automatic((int)$channel['id']) || (int)$item['channel_version']!==(int)$channel['version_no'] || in_array($row['status'],['missed','needs_review','published'],true)) {
            throw new AiPipelineControlException('cancelled','Календарный выпуск остановлен: пауза, изменение правил или ручное решение.');
        }
    }
}

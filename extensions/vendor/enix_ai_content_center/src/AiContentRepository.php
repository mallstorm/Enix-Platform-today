<?php
namespace EnixExtension\AiContentCenter;

use Enix\Database\DatabaseInterface;
use RuntimeException;

final class AiContentRepository
{
    private ?array $ownedJob=null;

    public function __construct(private DatabaseInterface $db) {}

    public function editorial(): EditorialService { return new EditorialService($this->db, $this); }

    public function research(): EditorialResearch { return new EditorialResearch($this->db,$this); }
    public function evidence(): EditorialEvidence { return new EditorialEvidence($this); }

    public function forgetJobContext(): void { $this->ownedJob=null; }
    private function assertLease(int $projectId): void
    {
        if (!$this->ownedJob || (int)$this->ownedJob['project_id']!==$projectId) { return; }
        $job=$this->db->findOne('ai_content_jobs',['id'=>(int)$this->ownedJob['id']]);
        if (!$job || $job['status']!=='running' || empty($job['lock_token']) || !hash_equals((string)$this->ownedJob['lock_token'],(string)$job['lock_token'])) {
            throw new AiPipelineControlException('lease_lost','Задание передано другому worker; устаревший результат отклонён.');
        }
    }
    private function queueMutex(callable $callback): mixed { return $this->editorial()->ready()?$this->editorial()->synchronized($callback):$callback(); }
    private function guarded(callable $callback,int $projectId): mixed
    {
        if (!$this->ownedJob || (int)$this->ownedJob['project_id']!==$projectId) { return $callback(); }
        return $this->queueMutex(function() use($callback,$projectId) { $this->assertLease($projectId);return $callback(); });
    }
    public function updateProject(int $id, array $data): void
    { $this->guarded(fn()=>$this->rawUpdateProject($id,$data),$id); }

    public function addArtifact(int $projectId, string $type, mixed $content, array $meta=[]): int
    { return $this->guarded(fn()=>$this->rawAddArtifact($projectId,$type,$content,$meta),$projectId); }

    public function saveSources(int $projectId, int $artifactId, array $sources): void
    { $this->guarded(fn()=>$this->rawSaveSources($projectId,$artifactId,$sources),$projectId); }

    public function saveClaims(int $projectId, int $artifactId, array $claims): void
    { $this->guarded(fn()=>$this->rawSaveClaims($projectId,$artifactId,$claims),$projectId); }

    public function heartbeatJob(int $jobId, string $stage='', int $progress=0, string $message=''): void
    { $this->guarded(fn()=>$this->rawHeartbeatJob($jobId,$stage,$progress,$message),(int)($this->ownedJob['project_id'] ?? 0)); }

    public function startStageRun(int $projectId, int $jobId, string $stage, string $provider='', string $model='', int $progress=0, string $message=''): int
    { return $this->guarded(fn()=>$this->rawStartStageRun($projectId,$jobId,$stage,$provider,$model,$progress,$message),$projectId); }

    public function claimNextJob(): ?array
    { $this->ownedJob=null; return $this->queueMutex(fn()=>$this->rawClaimNextJob()); }

    public function recoverStaleJobs(int $timeoutSeconds=900): array
    { return $this->queueMutex(function() use($timeoutSeconds) { $prior=$this->ownedJob;$this->ownedJob=null;try { return $this->rawRecoverStaleJobs($timeoutSeconds); } finally { $this->ownedJob=$prior; } }); }

    public function completeJob(int $id, array $result=[]): void
    { $this->guarded(function() use ($id,$result): void { $this->ownedJob=null; $this->rawCompleteJob($id,$result); },(int)($this->ownedJob['project_id'] ?? 0)); }

    public function failJob(array $job, string $error, int $retryAfterSeconds=0): void
    { $this->guarded(function() use ($job,$error,$retryAfterSeconds): void { $this->ownedJob=null; $this->rawFailJob($job,$error,$retryAfterSeconds); },(int)$job['project_id']); }

    public function cancelJob(array $job, string $message='Остановлено пользователем.'): void
    { $this->guarded(function() use ($job,$message): void { $this->ownedJob=null; $this->rawCancelJob($job,$message); },(int)$job['project_id']); }

    public function automation(): EditorialAutomation { return new EditorialAutomation($this->db,$this); }
    public function budget(): EditorialBudget { return new EditorialBudget($this->db,$this); }

    public function tablesReady(): bool
    {
        try { $this->db->count('ai_content_projects'); return true; }
        catch (\Throwable $e) { return false; }
    }

    public function productionTablesReady(): bool
    {
        try {
            $this->db->count('ai_content_project_controls');
            $this->db->count('ai_content_job_runtime');
            $this->db->count('ai_content_stage_runs');
            return true;
        } catch (\Throwable $e) { return false; }
    }

    public function synchronizeActiveQueueStatuses(): int
    {
        if (!$this->tablesReady()) { return 0; }
        $changed=0;
        foreach (['pending'=>'queued','running'=>'running'] as $jobStatus=>$projectStatus) {
            $jobs=$this->db->findAll('ai_content_jobs',['status'=>$jobStatus],['order'=>'id ASC','limit'=>500]);
            foreach ($jobs as $job) {
                $project=$this->db->findOne('ai_content_projects',['id'=>(int)($job['project_id'] ?? 0)]);
                if (!$project) { continue; }
                $current=(string)($project['status'] ?? '');
                $allowed=$jobStatus==='running' ? ['draft','queued','failed','stopped','running'] : ['draft','queued','failed','stopped'];
                if (!in_array($current,$allowed,true)) { continue; }
                $stage=$jobStatus==='running'?'starting':'queued';
                if ($current===$projectStatus && (string)($project['current_stage'] ?? '')===$stage) { continue; }
                $this->updateProject((int)$project['id'],['status'=>$projectStatus,'current_stage'=>$stage]);
                $changed++;
            }
        }
        return $changed;
    }

    public function stats(): array
    {
        if (!$this->tablesReady()) { return ['projects'=>0,'running'=>0,'review'=>0,'ready'=>0,'jobs'=>0,'dead_letter'=>0,'stopped'=>0,'tokens'=>0]; }
        $usage=$this->db->findAll('ai_content_usage', [], ['order'=>'id DESC','limit'=>5000]);
        $tokens=0;
        foreach ($usage as $row) { $tokens += (int)($row['total_tokens'] ?? 0); }
        return [
            'projects'=>$this->db->count('ai_content_projects'),
            'running'=>$this->db->count('ai_content_projects',['status'=>'running']),
            'review'=>$this->db->count('ai_content_projects',['status'=>'needs_review']),
            'ready'=>$this->db->count('ai_content_projects',['status'=>'ready']),
            'jobs'=>$this->db->count('ai_content_jobs',['status'=>'pending']),
            'dead_letter'=>$this->db->count('ai_content_jobs',['status'=>'dead_letter']),
            'stopped'=>$this->db->count('ai_content_projects',['status'=>'stopped']),
            'tokens'=>$tokens,
        ];
    }

    public function createProject(array $data, int $userId): int
    {
        $now=date('Y-m-d H:i:s');
        return $this->db->insert('ai_content_projects',[
            'name'=>Text::sub(trim((string)($data['name'] ?? $data['topic'] ?? 'Новая статья')),0,255),
            'topic'=>trim((string)($data['topic'] ?? '')),
            'mode'=>$this->enum((string)($data['mode'] ?? 'architect'), ['assistant','architect','one_click','autopilot','cluster','update','localize','audit'], 'architect'),
            'language'=>Text::sub(trim((string)($data['language'] ?? 'ru-RU')),0,16),
            'target_audience'=>trim((string)($data['target_audience'] ?? 'Широкая аудитория')),
            'article_goal'=>trim((string)($data['article_goal'] ?? 'Информационная статья')),
            'tone'=>trim((string)($data['tone'] ?? 'Профессиональный и понятный')),
            'length_target'=>max(!empty($data['editorial_channel_id'])?150:700,min(12000,(int)($data['length_target'] ?? 1800))),
            'main_keyword'=>Text::sub(trim((string)($data['main_keyword'] ?? '')),0,255),
            'extra_keywords'=>trim((string)($data['extra_keywords'] ?? '')),
            'research_enabled'=>!empty($data['research_enabled']) ? 1 : 0,
            'status'=>'draft','current_stage'=>'created','quality_score'=>0,'post_id'=>null,
            'input_json'=>$this->json($data),'last_error'=>null,'created_by'=>$userId,'created_at'=>$now,'updated_at'=>$now,
        ]);
    }

    public function project(int $id): ?array
    {
        $row=$this->db->findOne('ai_content_projects',['id'=>$id]);
        if ($row) { $row['input']=$this->decode((string)($row['input_json'] ?? '')); }
        return $row;
    }

    public function listProjects(int $limit=60): array
    {
        return $this->tablesReady() ? $this->db->findAll('ai_content_projects',[],['order'=>'id DESC','limit'=>max(1,min(200,$limit))]) : [];
    }

    private function rawUpdateProject(int $id, array $data): void
    {
        $data['updated_at']=date('Y-m-d H:i:s');
        $this->db->update('ai_content_projects',$data,['id'=>$id]);
    }

    private function rawAddArtifact(int $projectId, string $type, mixed $content, array $meta=[]): int
    {
        $rows=$this->db->findAll('ai_content_artifacts',['project_id'=>$projectId,'artifact_type'=>$type],['order'=>'version_no DESC','limit'=>1]);
        $version=(int)($rows[0]['version_no'] ?? 0)+1;
        $isArray=is_array($content);
        $id=$this->db->insert('ai_content_artifacts',[
            'project_id'=>$projectId,'artifact_type'=>$type,'version_no'=>$version,
            'content_text'=>$isArray ? '' : (string)$content,
            'content_json'=>$isArray ? $this->json($content) : null,
            'model'=>(string)($meta['model'] ?? ''),'interaction_id'=>(string)($meta['interaction_id'] ?? ''),
            'input_tokens'=>(int)($meta['usage']['input_tokens'] ?? 0),'output_tokens'=>(int)($meta['usage']['output_tokens'] ?? 0),
            'total_tokens'=>(int)($meta['usage']['total_tokens'] ?? 0),'duration_ms'=>(int)($meta['duration_ms'] ?? 0),
            'created_at'=>date('Y-m-d H:i:s'),
        ]);
        $this->addUsage($projectId,$id,$type,$meta,'success');
        return $id;
    }

    public function artifacts(int $projectId): array
    {
        $rows=$this->db->findAll('ai_content_artifacts',['project_id'=>$projectId],['order'=>'id ASC']);
        foreach ($rows as &$row) {
            $row['content']=trim((string)($row['content_json'] ?? ''))!=='' ? $this->decode((string)$row['content_json']) : (string)($row['content_text'] ?? '');
        }
        unset($row);
        return $rows;
    }

    public function latestArtifact(int $projectId, string $type): mixed
    {
        $rows=$this->db->findAll('ai_content_artifacts',['project_id'=>$projectId,'artifact_type'=>$type],['order'=>'version_no DESC','limit'=>1]);
        if (!$rows) { return null; }
        $row=$rows[0];
        return trim((string)($row['content_json'] ?? ''))!=='' ? $this->decode((string)$row['content_json']) : (string)($row['content_text'] ?? '');
    }

    public function addUsage(int $projectId, ?int $artifactId, string $stage, array $meta, string $status, string $errorCode=''): void
    {
        $usage=(array)($meta['usage'] ?? []);
        $this->db->insert('ai_content_usage',[
            'project_id'=>$projectId,'artifact_id'=>$artifactId,'stage'=>$stage,'model'=>(string)($meta['model'] ?? ''),
            'input_tokens'=>(int)($usage['input_tokens'] ?? 0),'output_tokens'=>(int)($usage['output_tokens'] ?? 0),
            'total_tokens'=>(int)($usage['total_tokens'] ?? 0),'request_count'=>max(1,(int)($meta['request_count'] ?? 1)),
            'status'=>$status,'duration_ms'=>(int)($meta['duration_ms'] ?? 0),'error_code'=>$errorCode,'created_at'=>date('Y-m-d H:i:s'),
            'estimated_cost'=>(float)($meta['estimated_cost'] ?? 0),
        ]);
    }

    public function enqueue(int $projectId, string $type='pipeline', int $userId=0, array $payload=[]): int
    {
        if (!$this->project($projectId)) { throw new RuntimeException('Проект не найден.'); }
        $editorial=$this->editorial()->itemForProject($projectId);
        if ($editorial && !empty($editorial['post_id'])) { throw new RuntimeException('Материал уже передан в CMS. Редактируйте публикацию отдельно.'); }
        foreach (['running','pending'] as $activeStatus) {
            $existing=$this->db->findOne('ai_content_jobs',['project_id'=>$projectId,'job_type'=>$type,'status'=>$activeStatus]);
            if ($existing) {
                $this->updateProject($projectId,[
                    'status'=>$activeStatus==='running'?'running':'queued',
                    'current_stage'=>$activeStatus==='running'?'starting':'queued',
                    'last_error'=>null,
                ]);
                return (int)$existing['id'];
            }
        }
        $id=$this->db->insert('ai_content_jobs',[
            'project_id'=>$projectId,'job_type'=>$type,'status'=>'pending','priority'=>100,'attempts'=>0,'max_attempts'=>3,
            'available_at'=>date('Y-m-d H:i:s'),'started_at'=>null,'finished_at'=>null,'payload_json'=>$this->json($payload),
            'result_json'=>null,'last_error'=>null,'lock_token'=>null,'created_by'=>$userId,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s'),
        ]);
        $this->updateProject($projectId,['status'=>'queued','current_stage'=>'queued','last_error'=>null]);
        if ($editorial) {
            $this->db->update('ai_content_editorial_items',['status'=>'generating','approved_hash'=>null,'approved_payload_json'=>null,'reviewed_by'=>null,'updated_at'=>gmdate('Y-m-d H:i:s')],['id'=>(int)$editorial['id']]);
        }
        return $id;
    }

    public function prioritizePendingProject(int $projectId): void
    {
        $rows=$this->db->findAll('ai_content_jobs',['project_id'=>$projectId,'status'=>'pending'],['order'=>'id ASC','limit'=>20]);
        foreach ($rows as $row) {
            $this->db->update('ai_content_jobs',['priority'=>1000,'available_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')],['id'=>(int)$row['id'],'status'=>'pending']);
        }
        if ($rows) { $this->updateProject($projectId,['status'=>'queued','current_stage'=>'queued','last_error'=>null]); }
    }

    public function jobs(int $limit=80): array
    {
        return $this->tablesReady() ? $this->db->findAll('ai_content_jobs',[],['order'=>'id DESC','limit'=>max(1,min(200,$limit))]) : [];
    }

    public function job(int $id): ?array { return $this->db->findOne('ai_content_jobs',['id'=>$id]); }

    public function latestJobForProject(int $projectId): ?array
    {
        $rows=$this->db->findAll('ai_content_jobs',['project_id'=>$projectId],['order'=>'id DESC','limit'=>1]);
        return $rows[0] ?? null;
    }

    public function resumeProjectFromStage(int $projectId, string $stage, int $userId=0): int
    {
        $allowed=['research','brief','outline','writing','claims'];
        $stage=preg_replace('/_\d+$/','',$stage) ?: $stage;
        if (!in_array($stage,$allowed,true)) { throw new RuntimeException('Недопустимая контрольная точка возобновления.'); }
        if (!$this->project($projectId)) { throw new RuntimeException('Проект не найден.'); }
        $running=$this->db->findOne('ai_content_jobs',['project_id'=>$projectId,'status'=>'running']);
        if ($running) { throw new RuntimeException('Сначала остановите или дождитесь завершения работающего задания.'); }
        $pending=$this->db->findOne('ai_content_jobs',['project_id'=>$projectId,'status'=>'pending']);
        if ($pending) {
            $payload=$this->jobPayload($pending); $payload['resume_from_stage']=$stage;
            $this->clearProjectControl($projectId);
            $this->db->update('ai_content_jobs',[
                'payload_json'=>$this->json($payload),'priority'=>1000,'available_at'=>date('Y-m-d H:i:s'),'last_error'=>null,'updated_at'=>date('Y-m-d H:i:s'),
            ],['id'=>(int)$pending['id'],'status'=>'pending']);
            $this->updateProject($projectId,['status'=>'queued','current_stage'=>'queued','last_error'=>null]);
            return (int)$pending['id'];
        }
        $latest=$this->latestJobForProject($projectId);
        if ($latest && in_array((string)($latest['status'] ?? ''),['failed','dead_letter','cancelled','completed'],true)) {
            return $this->requeueJob((int)$latest['id'],$userId,$stage);
        }
        $this->clearProjectControl($projectId);
        return $this->enqueue($projectId,'pipeline',$userId,['resume_from_stage'=>$stage]);
    }

    private function rawClaimNextJob(): ?array
    {
        $rows=$this->db->findAll('ai_content_jobs',['status'=>'pending'],['order'=>'priority DESC, id ASC']);
        foreach ($rows as $row) {
            if (!empty($row['available_at']) && strtotime((string)$row['available_at'])>time()) { continue; }
            $token=bin2hex(random_bytes(12));
            $updated=$this->db->update('ai_content_jobs',[
                'status'=>'running','lock_token'=>$token,'started_at'=>date('Y-m-d H:i:s'),
                'attempts'=>(int)($row['attempts'] ?? 0)+1,'updated_at'=>date('Y-m-d H:i:s')
            ],['id'=>(int)$row['id'],'status'=>'pending']);
            if ($updated>0) {
                $row['lock_token']=$token; $row['status']='running';
                $this->updateProject((int)$row['project_id'],['status'=>'running','current_stage'=>'starting','last_error'=>null]);
                return $row;
            }
        }
        return null;
    }

    private function rawCompleteJob(int $id, array $result=[]): void
    {
        $now=date('Y-m-d H:i:s');
        $this->db->update('ai_content_jobs',['status'=>'completed','result_json'=>$this->json($result),'finished_at'=>$now,'lock_token'=>null,'updated_at'=>$now],['id'=>$id]);
        $this->completeActiveStageRuns($id,'completed',['result'=>$result]);
        if ($this->productionTablesReady()) { $this->db->delete('ai_content_job_runtime',['job_id'=>$id]); }
    }

    private function rawFailJob(array $job, string $error, int $retryAfterSeconds=0): void
    {
        $current=$this->db->findOne('ai_content_jobs',['id'=>(int)$job['id']]) ?: $job;
        $attempts=max((int)($current['attempts'] ?? 0),(int)($job['attempts'] ?? 0)+1);
        $max=max(1,(int)($current['max_attempts'] ?? $job['max_attempts'] ?? 3));
        $terminal=$attempts >= $max;
        $status=$terminal ? 'dead_letter' : 'pending';
        $baseDelay=(2 ** max(0,$attempts-1))*60;
        $delay=min(21600,max($baseDelay,max(0,$retryAfterSeconds)));
        $shortError=Text::sub($error,0,4000); $now=date('Y-m-d H:i:s');
        $this->db->update('ai_content_jobs',[
            'status'=>$status,'attempts'=>$attempts,'last_error'=>$shortError,'lock_token'=>null,
            'available_at'=>date('Y-m-d H:i:s',time()+$delay),'finished_at'=>$terminal?$now:null,'updated_at'=>$now
        ],['id'=>(int)$job['id']]);
        $this->failActiveStageRuns((int)$job['id'],$shortError,$terminal?'max_attempts_exhausted':'retry_scheduled',$terminal?'dead_letter':'interrupted');
        if ($this->productionTablesReady()) { $this->db->delete('ai_content_job_runtime',['job_id'=>(int)$job['id']]); }
        $this->updateProject((int)$job['project_id'],[
            'status'=>$terminal?'failed':'queued',
            'current_stage'=>$terminal?'dead_letter':'retry_scheduled',
            'last_error'=>$shortError,
        ]);
    }

    public function jobPayload(array $job): array
    {
        return $this->decode((string)($job['payload_json'] ?? ''));
    }

    public function projectControl(int $projectId): array
    {
        if (!$this->productionTablesReady()) { return ['project_id'=>$projectId,'cancel_requested'=>0,'skip_stage'=>'']; }
        $row=$this->db->findOne('ai_content_project_controls',['project_id'=>$projectId]);
        return $row ?: ['project_id'=>$projectId,'cancel_requested'=>0,'skip_stage'=>''];
    }

    public function clearProjectControl(int $projectId): void
    {
        if (!$this->productionTablesReady()) { return; }
        $now=date('Y-m-d H:i:s');
        $row=$this->db->findOne('ai_content_project_controls',['project_id'=>$projectId]);
        if ($row) {
            $this->db->update('ai_content_project_controls',[
                'cancel_requested'=>0,'skip_stage'=>null,'requested_by'=>0,'requested_at'=>null,'updated_at'=>$now,
            ],['project_id'=>$projectId]);
        } else {
            $this->db->insert('ai_content_project_controls',[
                'project_id'=>$projectId,'cancel_requested'=>0,'skip_stage'=>null,'requested_by'=>0,'requested_at'=>null,'updated_at'=>$now,
            ]);
        }
    }

    public function requestStop(int $projectId, int $userId=0): array
    {
        $project=$this->project($projectId);
        if (!$project) { throw new RuntimeException('Проект не найден.'); }
        if (!$this->productionTablesReady()) { throw new RuntimeException('Примените миграцию 130_ai_content_pipeline_control.php.'); }
        $now=date('Y-m-d H:i:s');
        $row=$this->db->findOne('ai_content_project_controls',['project_id'=>$projectId]);
        $data=['cancel_requested'=>1,'skip_stage'=>null,'requested_by'=>$userId,'requested_at'=>$now,'updated_at'=>$now];
        if ($row) { $this->db->update('ai_content_project_controls',$data,['project_id'=>$projectId]); }
        else { $data['project_id']=$projectId; $this->db->insert('ai_content_project_controls',$data); }

        $pending=$this->db->findAll('ai_content_jobs',['project_id'=>$projectId,'status'=>'pending'],['order'=>'id ASC','limit'=>100]);
        foreach ($pending as $job) {
            $this->db->update('ai_content_jobs',[
                'status'=>'cancelled','last_error'=>'Остановлено пользователем до запуска.','finished_at'=>$now,'lock_token'=>null,'updated_at'=>$now,
            ],['id'=>(int)$job['id'],'status'=>'pending']);
        }
        $running=$this->db->count('ai_content_jobs',['project_id'=>$projectId,'status'=>'running']);
        $this->updateProject($projectId,[
            'status'=>$running>0?'running':'stopped',
            'current_stage'=>$running>0?'stopping_requested':'stopped',
            'last_error'=>$running>0?'Запрошена остановка. Worker завершит текущий сетевой запрос и остановится на ближайшей контрольной точке.':'Остановлено пользователем.',
        ]);
        $this->audit('project_stop_requested',['user_id'=>$userId,'project_id'=>$projectId,'running_jobs'=>$running,'cancelled_pending'=>count($pending)]);
        return ['running'=>$running,'cancelled_pending'=>count($pending)];
    }

    public function requestSkipStage(int $projectId, string $stage, int $userId=0): void
    {
        $allowed=['research','factcheck','revision'];
        $stage=preg_replace('/_\d+$/','',$stage) ?: $stage;
        if (!in_array($stage,$allowed,true)) { throw new RuntimeException('Пропуск разрешён только для исследования, фактчекинга или цикла доработки.'); }
        if ($this->db->count('ai_content_jobs',['project_id'=>$projectId,'status'=>'running'])>0) { throw new RuntimeException('Нельзя менять пропуск во время активного AI-запроса. Сначала остановите проект.'); }
        if (!$this->productionTablesReady()) { throw new RuntimeException('Примените миграцию 130_ai_content_pipeline_control.php.'); }
        $this->clearProjectControl($projectId);
        $now=date('Y-m-d H:i:s');
        $this->db->update('ai_content_project_controls',[
            'skip_stage'=>$stage,'requested_by'=>$userId,'requested_at'=>$now,'updated_at'=>$now,
        ],['project_id'=>$projectId]);
        $this->audit('stage_skip_requested',['user_id'=>$userId,'project_id'=>$projectId,'stage'=>$stage]);
    }

    public function consumeStageSkip(int $projectId, string $stage): bool
    {
        if (!$this->productionTablesReady()) { return false; }
        $stage=preg_replace('/_\d+$/','',$stage) ?: $stage;
        $row=$this->db->findOne('ai_content_project_controls',['project_id'=>$projectId]);
        if (!$row || (string)($row['skip_stage'] ?? '')!==$stage) { return false; }
        $this->db->update('ai_content_project_controls',['skip_stage'=>null,'updated_at'=>date('Y-m-d H:i:s')],['project_id'=>$projectId]);
        $this->audit('stage_skipped',['project_id'=>$projectId,'stage'=>$stage]);
        return true;
    }

    public function assertNotStopped(int $projectId): void
    {
        $this->assertLease($projectId);
        if (!$this->productionTablesReady()) { return; }
        $row=$this->db->findOne('ai_content_project_controls',['project_id'=>$projectId]);
        if ($row && !empty($row['cancel_requested'])) {
            throw new AiPipelineControlException('cancelled','Генерация остановлена пользователем. Сохранённые этапы и версии не удалены.');
        }
    }

    public function bindJobRuntime(array $job): void { $this->queueMutex(fn()=>$this->rawBindJobRuntime($job)); }

    private function rawBindJobRuntime(array $job): void
    {
        $current=$this->db->findOne('ai_content_jobs',['id'=>(int)$job['id']]);
        if (!$current || $current['status']!=='running' || empty($job['lock_token']) || $current['lock_token']!==$job['lock_token']) { throw new AiPipelineControlException('lease_lost','Задание передано другому worker.'); }
        $this->ownedJob=$job;
        if (!$this->productionTablesReady()) { return; }
        $now=date('Y-m-d H:i:s');
        $jobId=(int)$job['id'];
        $this->db->delete('ai_content_job_runtime',['job_id'=>$jobId]);
        $this->db->insert('ai_content_job_runtime',[
            'job_id'=>$jobId,'project_id'=>(int)$job['project_id'],'lock_token'=>(string)($job['lock_token'] ?? ''),
            'worker_id'=>(function_exists('gethostname')?(string)gethostname():'worker').':'.(function_exists('getmypid')?(string)getmypid():'0'),
            'stage'=>'starting','progress_percent'=>1,'message'=>'Worker получил задание','heartbeat_at'=>$now,'started_at'=>$now,'updated_at'=>$now,
        ]);
    }

    private function rawHeartbeatJob(int $jobId, string $stage='', int $progress=0, string $message=''): void
    {
        if (!$this->productionTablesReady() || $jobId<=0) { return; }
        $now=date('Y-m-d H:i:s');
        $data=['heartbeat_at'=>$now,'updated_at'=>$now];
        if ($stage!=='') { $data['stage']=Text::sub($stage,0,64); }
        if ($progress>0) { $data['progress_percent']=max(0,min(100,$progress)); }
        if ($message!=='') { $data['message']=Text::sub($message,0,1000); }
        $this->db->update('ai_content_job_runtime',$data,['job_id'=>$jobId]);
        $runs=$this->db->findAll('ai_content_stage_runs',['job_id'=>$jobId,'status'=>'running'],['order'=>'id DESC','limit'=>1]);
        if ($runs) {
            $runData=['heartbeat_at'=>$now,'updated_at'=>$now];
            if ($progress>0) { $runData['progress_percent']=max(0,min(100,$progress)); }
            if ($message!=='') { $runData['message']=Text::sub($message,0,1000); }
            $this->db->update('ai_content_stage_runs',$runData,['id'=>(int)$runs[0]['id']]);
        }
    }

    private function rawStartStageRun(int $projectId, int $jobId, string $stage, string $provider='', string $model='', int $progress=0, string $message=''): int
    {
        if (!$this->productionTablesReady() || $jobId<=0) { return 0; }
        $now=date('Y-m-d H:i:s');
        $running=$this->db->findAll('ai_content_stage_runs',['job_id'=>$jobId,'status'=>'running'],['order'=>'id DESC','limit'=>20]);
        foreach ($running as $row) {
            $this->db->update('ai_content_stage_runs',['status'=>'completed','progress_percent'=>100,'finished_at'=>$now,'heartbeat_at'=>$now,'updated_at'=>$now],['id'=>(int)$row['id']]);
        }
        $same=$this->db->findAll('ai_content_stage_runs',['project_id'=>$projectId,'stage'=>$stage],['order'=>'run_no DESC','limit'=>1]);
        $runNo=(int)($same[0]['run_no'] ?? 0)+1;
        $id=$this->db->insert('ai_content_stage_runs',[
            'project_id'=>$projectId,'job_id'=>$jobId>0?$jobId:null,'stage'=>Text::sub($stage,0,64),'run_no'=>$runNo,
            'status'=>'running','progress_percent'=>max(0,min(100,$progress)),'message'=>Text::sub($message,0,1000),
            'provider'=>Text::sub($provider,0,64),'model'=>Text::sub($model,0,191),'started_at'=>$now,'heartbeat_at'=>$now,
            'finished_at'=>null,'error_code'=>null,'error_message'=>null,'meta_json'=>null,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $this->heartbeatJob($jobId,$stage,$progress,$message);
        return $id;
    }

    public function completeActiveStageRuns(int $jobId, string $status='completed', array $meta=[]): void
    {
        if (!$this->productionTablesReady() || $jobId<=0) { return; }
        $now=date('Y-m-d H:i:s');
        $rows=$this->db->findAll('ai_content_stage_runs',['job_id'=>$jobId,'status'=>'running'],['order'=>'id DESC','limit'=>20]);
        foreach ($rows as $row) {
            $this->db->update('ai_content_stage_runs',[
                'status'=>$status,'progress_percent'=>$status==='completed'?100:(int)($row['progress_percent'] ?? 0),
                'finished_at'=>$now,'heartbeat_at'=>$now,'meta_json'=>$this->json($meta),'updated_at'=>$now,
            ],['id'=>(int)$row['id']]);
        }
    }

    public function failActiveStageRuns(int $jobId, string $error, string $errorCode='pipeline_error', string $status='failed'): void
    {
        if (!$this->productionTablesReady() || $jobId<=0) { return; }
        $now=date('Y-m-d H:i:s');
        $rows=$this->db->findAll('ai_content_stage_runs',['job_id'=>$jobId,'status'=>'running'],['order'=>'id DESC','limit'=>20]);
        foreach ($rows as $row) {
            $this->db->update('ai_content_stage_runs',[
                'status'=>$status,'finished_at'=>$now,'heartbeat_at'=>$now,'error_code'=>Text::sub($errorCode,0,120),
                'error_message'=>Text::sub($error,0,4000),'updated_at'=>$now,
            ],['id'=>(int)$row['id']]);
        }
    }

    public function stageRuns(int $projectId, int $limit=200): array
    {
        if (!$this->productionTablesReady()) { return []; }
        return $this->db->findAll('ai_content_stage_runs',['project_id'=>$projectId],['order'=>'id DESC','limit'=>max(1,min(500,$limit))]);
    }

    public function jobRuntime(int $projectId): ?array
    {
        if (!$this->productionTablesReady()) { return null; }
        $rows=$this->db->findAll('ai_content_job_runtime',['project_id'=>$projectId],['order'=>'job_id DESC','limit'=>1]);
        return $rows[0] ?? null;
    }

    private function rawRecoverStaleJobs(int $timeoutSeconds=900): array
    {
        if (!$this->productionTablesReady()) { return ['requeued'=>0,'dead_letter'=>0]; }
        $timeout=max(120,min(86400,$timeoutSeconds));
        $cutoff=time()-$timeout; $requeued=0; $dead=0; $now=date('Y-m-d H:i:s');
        $jobs=$this->db->findAll('ai_content_jobs',['status'=>'running'],['order'=>'id ASC','limit'=>200]);
        foreach ($jobs as $job) {
            $runtime=$this->db->findOne('ai_content_job_runtime',['job_id'=>(int)$job['id']]);
            $heartbeat=(string)($runtime['heartbeat_at'] ?? $job['updated_at'] ?? $job['started_at'] ?? '');
            $ts=$heartbeat!=='' ? strtotime($heartbeat) : false;
            if ($ts!==false && $ts>$cutoff) { continue; }
            $attempts=(int)($job['attempts'] ?? 0); $max=max(1,(int)($job['max_attempts'] ?? 3));
            $terminal=$attempts>=$max; $status=$terminal?'dead_letter':'pending';
            $error='Worker не обновлял heartbeat более '.$timeout.' секунд. Задание восстановлено автоматикой.';
            $this->db->update('ai_content_jobs',[
                'status'=>$status,'lock_token'=>null,'last_error'=>$error,'available_at'=>$terminal?($job['available_at']??$now):$now,
                'finished_at'=>$terminal?$now:null,'updated_at'=>$now,
            ],['id'=>(int)$job['id'],'status'=>'running']);
            $this->failActiveStageRuns((int)$job['id'],$error,'worker_timeout',$terminal?'dead_letter':'interrupted');
            $this->db->delete('ai_content_job_runtime',['job_id'=>(int)$job['id']]);
            $this->updateProject((int)$job['project_id'],[
                'status'=>$terminal?'failed':'queued','current_stage'=>$terminal?'dead_letter':'recovery_scheduled','last_error'=>$error,
            ]);
            if ($terminal) { $dead++; } else { $requeued++; }
            $this->audit('stale_job_recovered',['project_id'=>(int)$job['project_id'],'job_id'=>(int)$job['id'],'terminal'=>$terminal,'timeout_seconds'=>$timeout]);
        }
        return ['requeued'=>$requeued,'dead_letter'=>$dead];
    }

    public function requeueJob(int $jobId, int $userId=0, string $resumeFromStage=''): int
    {
        $this->ownedJob=null;
        $job=$this->db->findOne('ai_content_jobs',['id'=>$jobId]);
        if (!$job) { throw new RuntimeException('Задание не найдено.'); }
        if ((string)($job['status'] ?? '')==='running') { throw new RuntimeException('Работающее задание нельзя перезапустить до остановки или завершения.'); }
        $payload=$this->jobPayload($job);
        if ($resumeFromStage!=='') { $payload['resume_from_stage']=$resumeFromStage; }
        $now=date('Y-m-d H:i:s');
        $this->clearProjectControl((int)$job['project_id']);
        $this->db->update('ai_content_jobs',[
            'status'=>'pending','priority'=>1000,'attempts'=>0,'available_at'=>$now,'started_at'=>null,'finished_at'=>null,
            'payload_json'=>$this->json($payload),'result_json'=>null,'last_error'=>null,'lock_token'=>null,'updated_at'=>$now,
        ],['id'=>$jobId]);
        $this->updateProject((int)$job['project_id'],['status'=>'queued','current_stage'=>'queued','last_error'=>null]);
        $this->audit('job_requeued',['user_id'=>$userId,'project_id'=>(int)$job['project_id'],'job_id'=>$jobId,'resume_from_stage'=>$resumeFromStage]);
        return $jobId;
    }

    private function rawCancelJob(array $job, string $message='Остановлено пользователем.'): void
    {
        $now=date('Y-m-d H:i:s');
        $this->db->update('ai_content_jobs',[
            'status'=>'cancelled','last_error'=>Text::sub($message,0,4000),'lock_token'=>null,'finished_at'=>$now,'updated_at'=>$now,
        ],['id'=>(int)$job['id']]);
        $this->failActiveStageRuns((int)$job['id'],$message,'cancelled','cancelled');
        if ($this->productionTablesReady()) { $this->db->delete('ai_content_job_runtime',['job_id'=>(int)$job['id']]); }
        $this->updateProject((int)$job['project_id'],['status'=>'stopped','current_stage'=>'stopped','last_error'=>$message]);
    }

    public function deleteProject(int $projectId, int $userId=0): array
    {
        $project=$this->project($projectId);
        if (!$project) { throw new RuntimeException('Проект не найден.'); }
        if ($this->db->count('ai_content_jobs',['project_id'=>$projectId,'status'=>'running'])>0) {
            throw new RuntimeException('Нельзя удалить проект, пока его обрабатывает worker. Дождитесь завершения текущего задания.');
        }

        $started=false;
        try {
            $started=$this->db->beginTransaction();
            $deleted=[];
            if ($this->productionTablesReady()) {
                $deleted['job_runtime']=$this->db->delete('ai_content_job_runtime',['project_id'=>$projectId]);
                $deleted['stage_runs']=$this->db->delete('ai_content_stage_runs',['project_id'=>$projectId]);
                $deleted['project_controls']=$this->db->delete('ai_content_project_controls',['project_id'=>$projectId]);
            }
            $deleted += [
                'claims'=>$this->db->delete('ai_content_claims',['project_id'=>$projectId]),
                'sources'=>$this->db->delete('ai_content_sources',['project_id'=>$projectId]),
                'usage'=>$this->db->delete('ai_content_usage',['project_id'=>$projectId]),
                'artifacts'=>$this->db->delete('ai_content_artifacts',['project_id'=>$projectId]),
                'jobs'=>$this->db->delete('ai_content_jobs',['project_id'=>$projectId]),
                'audit_logs'=>$this->db->delete('ai_content_audit_logs',['project_id'=>$projectId]),
            ];
            $deleted['projects']=$this->db->delete('ai_content_projects',['id'=>$projectId]);
            if ($this->editorial()->ready()) {
                $this->db->update('ai_content_editorial_items',['status'=>'deleted','approved_hash'=>null,'approved_payload_json'=>null,'updated_at'=>gmdate('Y-m-d H:i:s')],['project_id'=>$projectId]);
            }
            if ((int)$deleted['projects']!==1) { throw new RuntimeException('Не удалось удалить проект из базы данных.'); }
            if ($started && !$this->db->commit()) { throw new RuntimeException('Не удалось подтвердить удаление проекта.'); }
        } catch (\Throwable $e) {
            if ($started) { try { $this->db->rollback(); } catch (\Throwable $ignored) {} }
            throw $e;
        }

        $result=[
            'project_id'=>$projectId,
            'name'=>(string)($project['name'] ?? ''),
            'post_id'=>(int)($project['post_id'] ?? 0),
            'deleted'=>$deleted,
        ];
        $this->audit('project_deleted',[
            'user_id'=>$userId,
            'deleted_project_id'=>$projectId,
            'project_name'=>(string)($project['name'] ?? ''),
            'preserved_post_id'=>(int)($project['post_id'] ?? 0) ?: null,
            'deleted_rows'=>$deleted,
        ]);
        return $result;
    }

    private function rawSaveSources(int $projectId, int $artifactId, array $sources): void
    {
        foreach ($sources as $source) {
            $url=trim((string)($source['url'] ?? ''));
            if ($url==='' || !preg_match('#^https?://#i',$url)) { continue; }
            $this->db->insert('ai_content_sources',[
                'project_id'=>$projectId,'artifact_id'=>$artifactId,'title'=>Text::sub((string)($source['title'] ?? ''),0,500),
                'url'=>Text::sub($url,0,2000),'domain'=>Text::sub((string)(parse_url($url,PHP_URL_HOST) ?: ''),0,255),
                'published_at'=>null,'retrieved_at'=>date('Y-m-d H:i:s'),'snippet'=>Text::sub((string)($source['snippet'] ?? ''),0,4000),
                'status'=>'retrieved','created_at'=>date('Y-m-d H:i:s')
            ]);
        }
    }

    public function sources(int $projectId): array
    {
        return $this->db->findAll('ai_content_sources',['project_id'=>$projectId],['order'=>'id ASC']);
    }

    private function rawSaveClaims(int $projectId, int $artifactId, array $claims): void
    {
        foreach ($claims as $claim) {
            $this->db->insert('ai_content_claims',[
                'project_id'=>$projectId,'artifact_id'=>$artifactId,'claim_text'=>Text::sub((string)($claim['claim'] ?? ''),0,4000),
                'claim_type'=>Text::sub((string)($claim['type'] ?? 'general'),0,64),'risk_level'=>Text::sub((string)($claim['risk'] ?? 'medium'),0,32),
                'verification_status'=>Text::sub((string)($claim['verification_status'] ?? 'unverified'),0,64),'source_id'=>null,
                'notes'=>Text::sub(json_encode(['notes'=>$claim['notes'] ?? '', 'quote'=>$claim['quote'] ?? '', 'evidence'=>$claim['evidence'] ?? []],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),0,4000),'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')
            ]);
        }
    }

    public function claims(int $projectId): array
    {
        return $this->db->findAll('ai_content_claims',['project_id'=>$projectId],['order'=>'id ASC']);
    }

    public function saveKnowledge(array $file, int $userId): int
    {
        $name=basename((string)($file['name'] ?? '')); $tmp=(string)($file['tmp_name'] ?? ''); $size=(int)($file['size'] ?? 0);
        if ($name==='' || $tmp==='' || !is_file($tmp)) { throw new RuntimeException('Файл базы знаний не получен.'); }
        if ($size<=0 || $size>5*1024*1024) { throw new RuntimeException('Размер файла должен быть от 1 байта до 5 МБ.'); }
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        if (!in_array($ext,['txt','md','html','htm','csv','json'],true)) { throw new RuntimeException('Разрешены TXT, MD, HTML, CSV и JSON.'); }
        $raw=(string)file_get_contents($tmp);
        if (in_array($ext,['html','htm'],true)) { $raw=html_entity_decode(strip_tags($raw),ENT_QUOTES|ENT_HTML5,'UTF-8'); }
        $raw=trim(preg_replace('/\s+/u',' ',$raw) ?? $raw);
        $storageDir=(defined('ROOT_DIR')?ROOT_DIR:dirname(__DIR__,5)).'/data/extensions/enix_ai_content_center/knowledge';
        if (!is_dir($storageDir)) { @mkdir($storageDir,0750,true); }
        $safe=date('Ymd_His').'_'.bin2hex(random_bytes(5)).'.'.$ext;
        if (@file_put_contents($storageDir.'/'.$safe,$raw,LOCK_EX)===false) { throw new RuntimeException('Не удалось сохранить документ.'); }
        return $this->db->insert('ai_content_knowledge_documents',[
            'title'=>Text::sub(pathinfo($name,PATHINFO_FILENAME),0,255),'filename'=>Text::sub($name,0,255),'mime_type'=>Text::sub((string)($file['type'] ?? 'text/plain'),0,120),
            'storage_path'=>'data/extensions/enix_ai_content_center/knowledge/'.$safe,'checksum'=>hash('sha256',$raw),'extracted_text'=>$raw,
            'status'=>'ready','created_by'=>$userId,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')
        ]);
    }

    public function knowledge(int $limit=50): array
    {
        return $this->tablesReady() ? $this->db->findAll('ai_content_knowledge_documents',[],['order'=>'id DESC','limit'=>$limit]) : [];
    }

    public function knowledgeContext(string $query, int $maxChars=14000): string
    {
        $docs=$this->knowledge(80); $terms=preg_split('/[^\pL\pN]+/u',Text::lower($query)) ?: [];
        $scored=[];
        foreach ($docs as $doc) {
            $text=(string)($doc['extracted_text'] ?? ''); $hay=Text::lower((string)($doc['title'] ?? '').' '.$text); $score=0;
            foreach ($terms as $term) { if (Text::len($term)>=4) { $score+=substr_count($hay,$term); } }
            if ($score>0 || count($docs)<=5) { $scored[]=['score'=>$score,'doc'=>$doc]; }
        }
        usort($scored,static fn($a,$b)=>$b['score']<=>$a['score']);
        $out='';
        foreach (array_slice($scored,0,5) as $item) {
            $doc=$item['doc']; $chunk="\n[Документ: ".($doc['title'] ?? '')."]\n".Text::sub((string)($doc['extracted_text'] ?? ''),0,5000)."\n";
            if (Text::len($out.$chunk)>$maxChars) { break; } $out.=$chunk;
        }
        return trim($out);
    }

    public function publishDraft(int $projectId, int $userId, ?int $categoryId=null): int
    {
        $item=$this->editorial()->itemForProject($projectId);
        if ($item) { return $this->editorial()->publish((int)$item['id'],$userId,false); }
        $project=$this->project($projectId); if (!$project) { throw new RuntimeException('Проект не найден.'); }
        // Serialize repeated legacy draft requests on the real project row.
        $this->db->beginTransaction();
        try {
            $this->db->query('UPDATE {ai_content_projects} SET id = id WHERE id = ?',[$projectId]);
            $project=$this->project($projectId);
            if (!$project) { throw new RuntimeException('Проект не найден.'); }
            if (!empty($project['post_id'])) {
                if (!$this->db->findOne('posts',['id'=>(int)$project['post_id']])) { throw new RuntimeException('Связанный черновик удалён.'); }
                $this->db->commit(); return (int)$project['post_id'];
            }
            foreach (['pending','running'] as $status) {
                if ($this->db->count('ai_content_jobs',['project_id'=>$projectId,'status'=>$status])) { throw new RuntimeException('Дождитесь завершения генерации.'); }
            }
        $article=$this->latestArtifact($projectId,'final_article') ?? $this->latestArtifact($projectId,'revised_article') ?? $this->latestArtifact($projectId,'draft_article');
        if (!is_string($article) || trim($article)==='') { throw new RuntimeException('Финальный текст статьи ещё не создан.'); }
        $seo=$this->latestArtifact($projectId,'seo'); $seo=is_array($seo)?$seo:[];
        if (!$categoryId) {
            $cats=$this->db->findAll('categories',['status'=>'active'],['order'=>'sort_order ASC, id ASC','limit'=>1]);
            $categoryId=(int)($cats[0]['id'] ?? 0);
        }
        if ($categoryId<=0) { throw new RuntimeException('Не найдена активная категория публикаций.'); }
        $title=trim((string)($seo['h1'] ?? $seo['title'] ?? $project['name'] ?? $project['topic']));
        $slug=$this->slug((string)($seo['slug'] ?? $title));
        $base=$slug; $i=2;
        while ($this->db->findOne('posts',['slug'=>$slug])) { $slug=$base.'-'.$i++; }
        $now=date('Y-m-d H:i:s');
        $postId=$this->db->insert('posts',[
            'category_id'=>$categoryId,'user_id'=>max(1,$userId),'title'=>Text::sub($title,0,500),'slug'=>Text::sub($slug,0,500),
            'content_type'=>'post','show_on_home'=>1,'short_content'=>Text::sub((string)($seo['description'] ?? strip_tags($article)),0,1000),
            'full_content'=>$article,'image'=>null,'gallery'=>null,'views'=>0,'rating'=>0,'votes_count'=>0,'comments_count'=>0,
            'meta_title'=>Text::sub((string)($seo['title'] ?? $title),0,255),'meta_description'=>Text::sub((string)($seo['description'] ?? ''),0,1000),
            'meta_keywords'=>Text::sub(implode(', ',(array)($seo['keywords'] ?? [])),0,500),'status'=>'draft','allow_comments'=>1,
            'is_fixed'=>0,'is_featured'=>0,'published_at'=>null,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $this->updateProject($projectId,['post_id'=>$postId,'status'=>'cms_draft','current_stage'=>'published_as_draft']);
        $this->db->commit();
        return $postId;
        } catch (\Throwable $e) { $this->db->rollback(); throw $e; }
    }


    public function monthlyCost(): float
    {
        $month=date('Y-m'); $rows=$this->db->findAll('ai_content_usage',[],['order'=>'id DESC','limit'=>20000]); $sum=0.0;
        foreach ($rows as $row) {
            if (str_starts_with((string)($row['created_at'] ?? ''),$month)) { $sum+=(float)($row['estimated_cost'] ?? 0); }
        }
        return $sum;
    }

    public function sourcePost(int $postId): ?array
    {
        return $postId>0 ? $this->db->findOne('posts',['id'=>$postId]) : null;
    }

    public function recentPosts(int $limit=80): array
    {
        return $this->db->findAll('posts',[],['order'=>'id DESC','limit'=>max(1,min(200,$limit))]);
    }

    public function internalLinkContext(string $query, int $excludePostId=0, int $limit=8): string
    {
        $terms=preg_split('/[^\pL\pN]+/u',Text::lower($query)) ?: []; $scored=[];
        foreach ($this->recentPosts(200) as $post) {
            if ((int)($post['id'] ?? 0)===$excludePostId || (string)($post['status'] ?? '')!=='published') { continue; }
            $hay=Text::lower((string)($post['title'] ?? '').' '.strip_tags((string)($post['short_content'] ?? ''))); $score=0;
            foreach ($terms as $term) { if (Text::len($term)>=4) { $score+=substr_count($hay,$term); } }
            if ($score>0) { $scored[]=['score'=>$score,'post'=>$post]; }
        }
        usort($scored,static fn($a,$b)=>$b['score']<=>$a['score']); $lines=[];
        foreach (array_slice($scored,0,$limit) as $item) {
            $post=$item['post']; $lines[]='- #'.(int)$post['id'].' | '.(string)$post['title'].' | /'.ltrim((string)$post['slug'],'/');
        }
        return implode("\n",$lines);
    }

    public function createSchedule(array $data, int $userId): int
    {
        $cadence=$this->enum((string)($data['cadence'] ?? 'weekly'),['daily','weekly','monthly'],'weekly');
        $time=preg_match('/^\d{2}:\d{2}$/',(string)($data['run_time'] ?? ''))?(string)$data['run_time']:'09:00';
        $defaults=[
            'name'=>(string)($data['name'] ?? 'Автопилот'),'topic'=>(string)($data['topic'] ?? ''),'mode'=>(string)($data['mode'] ?? 'autopilot'),
            'language'=>(string)($data['language'] ?? 'ru-RU'),'target_audience'=>(string)($data['target_audience'] ?? 'Широкая аудитория'),
            'article_goal'=>(string)($data['article_goal'] ?? 'Информационная статья'),'tone'=>(string)($data['tone'] ?? 'Профессиональный и понятный'),
            'length_target'=>(int)($data['length_target'] ?? 1800),'main_keyword'=>(string)($data['main_keyword'] ?? ''),
            'extra_keywords'=>(string)($data['extra_keywords'] ?? ''),'research_enabled'=>!empty($data['research_enabled'])?1:0,
        ];
        if (trim($defaults['topic'])==='') { throw new RuntimeException('Для расписания требуется тема или шаблон темы.'); }
        $timezone=(string)($data['timezone'] ?? 'Europe/Vienna');
        $next=$this->nextSchedule($cadence,$time,(int)($data['weekday'] ?? 1),(int)($data['monthday'] ?? 1),time()-60,$timezone);
        return $this->db->insert('ai_content_schedules',[
            'name'=>Text::sub((string)($data['name'] ?? 'Автопилот'),0,255),'cadence'=>$cadence,'run_time'=>$time,
            'weekday'=>max(1,min(7,(int)($data['weekday'] ?? 1))),'monthday'=>max(1,min(28,(int)($data['monthday'] ?? 1))),
            'timezone'=>Text::sub($timezone,0,64),'defaults_json'=>$this->json($defaults),
            'enabled'=>!empty($data['enabled'])?1:0,'last_run_at'=>null,'next_run_at'=>$next,'created_by'=>$userId,
            'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')
        ]);
    }

    public function schedules(): array
    {
        return $this->db->findAll('ai_content_schedules',[],['order'=>'id DESC','limit'=>100]);
    }

    public function materializeDueSchedules(): int
    {
        $rows=$this->db->findAll('ai_content_schedules',['enabled'=>1],['order'=>'next_run_at ASC','limit'=>50]); $created=0;
        foreach ($rows as $row) {
            if (empty($row['next_run_at']) || strtotime((string)$row['next_run_at'])>time()) { continue; }
            $defaults=$this->decode((string)($row['defaults_json'] ?? '')); $defaults['mode']=$defaults['mode'] ?? 'autopilot';
            $projectId=$this->createProject($defaults,(int)($row['created_by'] ?? 1));
            $this->enqueue($projectId,'pipeline',(int)($row['created_by'] ?? 1),['schedule_id'=>(int)$row['id']]);
            $next=$this->nextSchedule((string)$row['cadence'],(string)$row['run_time'],(int)$row['weekday'],(int)$row['monthday'],time()+60,(string)($row['timezone'] ?? 'Europe/Vienna'));
            $this->db->update('ai_content_schedules',['last_run_at'=>date('Y-m-d H:i:s'),'next_run_at'=>$next,'updated_at'=>date('Y-m-d H:i:s')],['id'=>(int)$row['id']]);
            $created++;
        }
        return $created;
    }

    public function toggleSchedule(int $id): void
    {
        $row=$this->db->findOne('ai_content_schedules',['id'=>$id]); if (!$row) throw new RuntimeException('Расписание не найдено.');
        $this->db->update('ai_content_schedules',['enabled'=>empty($row['enabled'])?1:0,'updated_at'=>date('Y-m-d H:i:s')],['id'=>$id]);
    }


    public function ensurePromptCatalog(): void
    {
        $catalog=[
            'research'=>'Исследователь','brief'=>'Контент-бриф','cluster_plan'=>'Контент-кластер','outline'=>'Архитектор структуры',
            'writing'=>'Автор статьи','claims'=>'Извлечение утверждений','factcheck'=>'Фактчекер','critique'=>'Редактор-критик',
            'revision'=>'Редактор-доработчик','seo'=>'SEO-аудитор','quality'=>'Финальный контролёр'
        ];
        foreach ($catalog as $key=>$title) {
            try {
                if ($this->db->findOne('ai_content_prompt_versions',['prompt_key'=>$key,'active'=>1])) { continue; }
                $this->db->insert('ai_content_prompt_versions',[
                    'prompt_key'=>$key,'version_no'=>1,'title'=>$title,'system_prompt'=>'','user_template'=>null,'schema_json'=>null,
                    'active'=>1,'created_by'=>0,'created_at'=>date('Y-m-d H:i:s')
                ]);
            } catch (\Throwable $e) { return; }
        }
    }

    public function prompts(): array
    {
        $this->ensurePromptCatalog();
        return $this->db->findAll('ai_content_prompt_versions',['active'=>1],['order'=>'prompt_key ASC','limit'=>100]);
    }

    public function promptInstruction(string $key): string
    {
        $key=preg_replace('/_\d+$/','',$key) ?: $key;
        $row=$this->db->findOne('ai_content_prompt_versions',['prompt_key'=>$key,'active'=>1]);
        return trim((string)($row['system_prompt'] ?? ''));
    }

    public function savePromptVersion(string $key,string $title,string $systemPrompt,int $userId): int
    {
        $key=preg_replace('/[^a-z0-9_-]/','',strtolower($key)) ?: '';
        if ($key==='') { throw new RuntimeException('Некорректный ключ промпта.'); }
        $rows=$this->db->findAll('ai_content_prompt_versions',['prompt_key'=>$key],['order'=>'version_no DESC','limit'=>1]);
        $version=(int)($rows[0]['version_no'] ?? 0)+1;
        $this->db->update('ai_content_prompt_versions',['active'=>0],['prompt_key'=>$key]);
        return $this->db->insert('ai_content_prompt_versions',[
            'prompt_key'=>$key,'version_no'=>$version,'title'=>Text::sub($title,0,255),'system_prompt'=>$systemPrompt,
            'user_template'=>null,'schema_json'=>null,'active'=>1,'created_by'=>$userId,'created_at'=>date('Y-m-d H:i:s')
        ]);
    }

    public function promptHistory(string $key,int $limit=20): array
    {
        return $this->db->findAll('ai_content_prompt_versions',['prompt_key'=>$key],['order'=>'version_no DESC','limit'=>$limit]);
    }

    public function auditLog(int $limit=100): array { return $this->db->findAll('ai_content_audit_logs',[],['order'=>'id DESC','limit'=>max(1,min(500,$limit))]); }
    public function audit(string $action,array $context=[]): void
    {
        try { $this->db->insert('ai_content_audit_logs',[
            'action'=>Text::sub($action,0,120),'user_id'=>(int)($context['user_id'] ?? 0),'project_id'=>(int)($context['project_id'] ?? 0) ?: null,
            'context_json'=>$this->json($context),'created_at'=>date('Y-m-d H:i:s')
        ]); } catch (\Throwable $e) { /* audit must not block editorial work */ }
    }

    private function nextSchedule(string $cadence,string $time,int $weekday,int $monthday,int $after,string $timezone='Europe/Vienna'): string
    {
        try { $tz=new \DateTimeZone($timezone); } catch (\Throwable $e) { $tz=new \DateTimeZone('Europe/Vienna'); }
        $base=(new \DateTimeImmutable('@'.$after))->setTimezone($tz); [$h,$m]=array_map('intval',explode(':',$time)+[0,0]);
        if ($cadence==='daily') { $next=$base->setTime($h,$m); if ($next->getTimestamp()<=$after) $next=$next->modify('+1 day'); }
        elseif ($cadence==='monthly') { $next=$base->setDate((int)$base->format('Y'),(int)$base->format('m'),max(1,min(28,$monthday)))->setTime($h,$m); if ($next->getTimestamp()<=$after) $next=$next->modify('first day of next month')->setDate((int)$next->format('Y'),(int)$next->format('m'),max(1,min(28,$monthday))); }
        else { $weekday=max(1,min(7,$weekday)); $delta=($weekday-(int)$base->format('N')+7)%7; $next=$base->modify('+'.$delta.' days')->setTime($h,$m); if ($next->getTimestamp()<=$after) $next=$next->modify('+7 days'); }
        return $next->format('Y-m-d H:i:s');
    }

    private function json(mixed $data): string
    {
        $json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        return is_string($json)?$json:'{}';
    }
    private function decode(string $json): array { $v=json_decode($json,true); return is_array($v)?$v:[]; }
    private function enum(string $value,array $allowed,string $default): string { return in_array($value,$allowed,true)?$value:$default; }
    private function slug(string $value): string
    {
        $value=trim(Text::lower($value));
        if (function_exists('transliterator_transliterate')) { $value=(string)transliterator_transliterate('Any-Latin; Latin-ASCII',$value); }
        elseif (function_exists('iconv')) { $tmp=@iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$value); if (is_string($tmp)) $value=$tmp; }
        $value=preg_replace('/[^a-z0-9]+/i','-',$value) ?? '';
        return trim($value,'-') ?: 'ai-article-'.date('Ymd-His');
    }
}

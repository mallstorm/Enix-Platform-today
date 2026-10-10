<?php
declare(strict_types=1);
$root=dirname(__DIR__);
define('ROOT_DIR',$root); define('DATA_DIR',$root.'/data'); define('CORE_DIR',$root.'/core'); define('CACHE_DIR',$root.'/cache'); define('UPLOADS_DIR',$root.'/uploads');
require_once CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root.'/extensions/vendor/enix_ai_content_center/src/EnixAiContentCenterExtension.php';

function pc_assert(bool $ok,string $message): void { if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);} fwrite(STDOUT,"OK: $message\n"); }

final class PipelineControlMemoryDb implements \Enix\Database\DatabaseInterface
{
    public array $tables=[]; private array $seq=[];
    public function connect(): bool{return true;} public function close(): void{} public function query(string $sql,array $params=[]): mixed{return true;}
    public function findOne(string $table,array $conditions=[]): ?array{$rows=$this->findAll($table,$conditions,['limit'=>1]);return $rows[0]??null;}
    public function findAll(string $table,array $conditions=[],array $options=[]): array{
        $rows=array_values(array_filter($this->tables[$table]??[],static function(array $row)use($conditions):bool{foreach($conditions as $k=>$v){if(is_array($v)){if(!in_array($row[$k]??null,$v,true))return false;}elseif(($row[$k]??null)!=$v)return false;}return true;}));
        if(!empty($options['order'])){$spec=array_map('trim',explode(',',(string)$options['order']));usort($rows,static function(array$a,array$b)use($spec):int{foreach($spec as$part){$bits=preg_split('/\s+/',trim($part));$k=$bits[0]??'id';$desc=strtoupper($bits[1]??'ASC')==='DESC';$cmp=($a[$k]??null)<=>($b[$k]??null);if($cmp!==0)return$desc?-$cmp:$cmp;}return 0;});}
        $offset=(int)($options['offset']??0);if(!empty($options['limit']))$rows=array_slice($rows,$offset,(int)$options['limit']);return$rows;
    }
    public function insert(string $table,array $data): int{$id=(int)($data['id']??(($this->seq[$table]??0)+1));$this->seq[$table]=max($this->seq[$table]??0,$id);$data['id']=$id;$this->tables[$table][]=$data;return$id;}
    public function update(string $table,array $data,array $conditions): int{$n=0;foreach($this->tables[$table]??[]as$i=>$row){$ok=true;foreach($conditions as$k=>$v){if(($row[$k]??null)!=$v){$ok=false;break;}}if($ok){$this->tables[$table][$i]=array_replace($row,$data);$n++;}}return$n;}
    public function delete(string $table,array $conditions): int{$before=count($this->tables[$table]??[]);$this->tables[$table]=array_values(array_filter($this->tables[$table]??[],static function(array$row)use($conditions):bool{foreach($conditions as$k=>$v){if(($row[$k]??null)!=$v)return true;}return false;}));return$before-count($this->tables[$table]);}
    public function count(string $table,array $conditions=[]): int{return count($this->findAll($table,$conditions));} public function beginTransaction(): bool{return true;} public function commit(): bool{return true;} public function rollback(): bool{return true;}
    public function escape($value): string{return(string)$value;} public function lastInsertId(): int{return 0;} public function getType(): string{return'memory';}
}

$db=new PipelineControlMemoryDb();
foreach(['ai_content_projects','ai_content_artifacts','ai_content_jobs','ai_content_usage','ai_content_sources','ai_content_claims','ai_content_knowledge_documents','ai_content_schedules','ai_content_prompt_versions','ai_content_audit_logs','ai_content_project_controls','ai_content_job_runtime','ai_content_stage_runs']as$t)$db->tables[$t]=[];
$repo=new \EnixExtension\AiContentCenter\AiContentRepository($db);
pc_assert($repo->productionTablesReady(),'production control tables detected');
$projectId=$repo->createProject(['topic'=>'Production pipeline test'],1);
$jobId=$repo->enqueue($projectId,'pipeline',1);
$job=$repo->claimNextJob();
pc_assert((int)($job['id']??0)===$jobId,'pending job claimed');
$repo->bindJobRuntime($job);
$repo->startStageRun($projectId,$jobId,'writing','groq','model-x',34,'writing started');
$repo->heartbeatJob($jobId,'writing',51,'section 2 ready');
$runtime=$repo->jobRuntime($projectId);
pc_assert(($runtime['stage']??'')==='writing'&&(int)($runtime['progress_percent']??0)===51,'runtime heartbeat stores stage and progress');
pc_assert(count($repo->stageRuns($projectId))===1&&($repo->stageRuns($projectId)[0]['status']??'')==='running','stage run log created');

$stop=$repo->requestStop($projectId,1);
pc_assert((int)$stop['running']===1,'running project receives cooperative stop request');
$stopped=false;try{$repo->assertNotStopped($projectId);}catch(\EnixExtension\AiContentCenter\AiPipelineControlException$e){$stopped=$e->controlAction==='cancelled';}
pc_assert($stopped,'pipeline observes cooperative stop flag');
$repo->cancelJob($job,'stopped test');
pc_assert(($db->findOne('ai_content_jobs',['id'=>$jobId])['status']??'')==='cancelled','running job becomes cancelled');
pc_assert(($repo->project($projectId)['status']??'')==='stopped','project becomes stopped without deleting artifacts');

$repo->resumeProjectFromStage($projectId,'claims',1);
$queued=$db->findOne('ai_content_jobs',['id'=>$jobId]);
pc_assert(($queued['status']??'')==='pending'&&($repo->jobPayload($queued)['resume_from_stage']??'')==='claims','cancelled job resumes from selected checkpoint');
pc_assert(empty($repo->projectControl($projectId)['cancel_requested']),'resume clears stop request');

$job=$repo->claimNextJob();$repo->bindJobRuntime($job);$repo->startStageRun($projectId,$jobId,'claims','mistral','model-y',76,'claims');
$db->update('ai_content_job_runtime',['heartbeat_at'=>'2000-01-01 00:00:00'],['job_id'=>$jobId]);
$db->update('ai_content_jobs',['updated_at'=>'2000-01-01 00:00:00','attempts'=>1],['id'=>$jobId]);
$recovered=$repo->recoverStaleJobs(120);
pc_assert((int)$recovered['requeued']===1&&($db->findOne('ai_content_jobs',['id'=>$jobId])['status']??'')==='pending','stale worker is requeued before max attempts');
pc_assert(($repo->stageRuns($projectId)[0]['status']??'')==='interrupted','stale active stage marked interrupted');

$job=$repo->claimNextJob();$repo->bindJobRuntime($job);$repo->startStageRun($projectId,$jobId,'claims','mistral','model-y',76,'claims again');
$db->update('ai_content_job_runtime',['heartbeat_at'=>'2000-01-01 00:00:00'],['job_id'=>$jobId]);
$db->update('ai_content_jobs',['updated_at'=>'2000-01-01 00:00:00','attempts'=>3,'max_attempts'=>3],['id'=>$jobId]);
$dead=$repo->recoverStaleJobs(120);
pc_assert((int)$dead['dead_letter']===1&&($db->findOne('ai_content_jobs',['id'=>$jobId])['status']??'')==='dead_letter','exhausted stale job enters dead-letter');
$repo->requeueJob($jobId,1,'writing');
pc_assert(($db->findOne('ai_content_jobs',['id'=>$jobId])['status']??'')==='pending'&&(int)($db->findOne('ai_content_jobs',['id'=>$jobId])['attempts']??-1)===0,'dead-letter job can be manually requeued');

// Stop pending job so skip configuration can be tested without an active run.
$repo->requestStop($projectId,1);
$repo->requestSkipStage($projectId,'factcheck',1);
pc_assert($repo->consumeStageSkip($projectId,'factcheck'),'optional stage skip is consumed once');
pc_assert(!$repo->consumeStageSkip($projectId,'factcheck'),'stage skip is one-shot');

$admin=(string)file_get_contents($root.'/extensions/vendor/enix_ai_content_center/src/AdminRenderer.php');
pc_assert(str_contains($admin,'Возобновление с контрольной точки')&&str_contains($admin,'Журнал выполнения этапов'),'production controls visible in project UI');
pc_assert(str_contains($admin,'dead-letter')&&str_contains($admin,'Проверить зависшие'),'dead-letter and stale recovery visible in queue UI');
$migration=(string)file_get_contents($root.'/data/migrations/130_ai_content_pipeline_control.php');
pc_assert(str_contains($migration,'ai_content_stage_runs')&&str_contains($migration,'ai_content_job_runtime'),'migration creates observability tables');

echo "AI Content Center production pipeline control smoke passed.\n";

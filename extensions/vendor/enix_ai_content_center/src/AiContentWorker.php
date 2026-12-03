<?php
namespace EnixExtension\AiContentCenter;

final class AiContentWorker
{
    public function __construct(private AiContentRepository $repo, private AiContentSecretVault $vault, private $clientFactory=null, private $sourceReader=null) {}

    public function runOne(?callable $progress=null): array
    {
        $this->repo->forgetJobContext();
        $settings=$this->vault->load();
        $recovery=$this->repo->recoverStaleJobs((int)($settings['worker_stale_timeout_seconds'] ?? 900));
        $published=$this->repo->automation()->process();
        $scheduled=$this->repo->automation()->plan();
        $scheduled+=$this->repo->materializeDueSchedules();
        $scheduled+=$this->repo->editorial()->materializeDueChannels();
        $job=$this->repo->claimNextJob();
        if (!$job) {
            return [
                'ok'=>true,'processed'=>false,'published'=>$published,'scheduled_created'=>$scheduled,'recovery'=>$recovery,
                'message'=>'Очередь пуста.',
            ];
        }

        $jobId=(int)$job['id'];
        $projectId=(int)$job['project_id'];
        $payload=$this->repo->jobPayload($job);
        $resumeFrom=trim((string)($payload['resume_from_stage'] ?? ''));
        $resume=(int)($job['attempts'] ?? 0)>0 || $resumeFrom!=='';
        $wrappedProgress=function(string $stage,int $percent,string $message='') use ($jobId,$progress): void {
            $this->repo->heartbeatJob($jobId,$stage,$percent,$message);
            if ($progress) { $progress($stage,$percent,$message); }
        };

        try {
            $this->repo->bindJobRuntime($job);
            $this->repo->assertNotStopped($projectId);
            $this->repo->automation()->assertRunnable($projectId);
            $project=$this->repo->project($projectId);
            $item=$this->repo->editorial()->itemForProject($projectId);
            $channel=(int)($item['channel_id'] ?? $project['input']['discovery_channel_id'] ?? 0);
            $policy=$this->repo->research()->policy($channel);
            $automatic=($policy['automation']['mode'] ?? '')==='automatic';
                $pipelineSettings=$settings;
                foreach (['planner'=>'architect_enabled','writer'=>'writer_enabled','critic'=>'critic_enabled'] as $role=>$enabledKey) {
                    if (!empty($policy['providers'][$role])) {
                        $runtime=ProviderRegistry::runtime($settings,$policy['providers'][$role]);
                        $pipelineSettings[$enabledKey]=$runtime[$enabledKey];
                        $pipelineSettings[$role.'_model']=$runtime[$role.'_model'];
                    }
                    if (!empty($policy['models'][$role])) { $pipelineSettings[$role.'_model']=(string)$policy['models'][$role]; }
                }

            if ($automatic && (empty($pipelineSettings['writer_enabled']) || empty($pipelineSettings['critic_enabled']))) { throw new \RuntimeException('Для автоматического выпуска включите автора и проверяющего в выбранных профилях.'); }
            $client=new EditorialRoleClient($settings,(array)($policy['providers'] ?? []),$this->clientFactory,$automatic?$this->repo->budget():null,$channel,(array)($policy['automation'] ?? []),function() use($projectId):void { $this->repo->assertNotStopped($projectId);$this->repo->automation()->assertRunnable($projectId); },(array)($policy['models'] ?? []),$projectId);
            $ask=function(string $prompt,array $options) use($client,$settings,$projectId,$jobId):array {
                $this->repo->assertNotStopped($projectId);
                $budget=(float)($settings['monthly_budget'] ?? 0);
                if ($budget>0 && $this->repo->monthlyCost()>=$budget) { throw new \RuntimeException('Месячный бюджет AI Content Center исчерпан.'); }
                $this->repo->heartbeatJob($jobId,'editorial_research',50,'Проверка источников и финальной версии');
                $options+=['model'=>$settings[in_array($options['_role'] ?? '',['research','planner'],true)?'planner_model':'critic_model'],'max_output_tokens'=>8000];
                $result=$client->interact($prompt,$options);
                $this->repo->assertNotStopped($projectId);return $result;
            };
            if ($job['job_type']==='editorial_discovery') {
                $result=$this->repo->research()->discover($projectId,$ask,$this->sourceReader);
            } elseif ($job['job_type']==='editorial_verify') {
                $result=$this->repo->evidence()->verify($projectId,$ask,$this->sourceReader);
                $this->repo->editorial()->markGenerated($projectId);
                $this->repo->updateProject($projectId,['status'=>'needs_review','current_stage'=>'completed']);
            } else {
                $pipeline=new ArticlePipeline($this->repo,$client,$pipelineSettings,$this->sourceReader);
                $result=$pipeline->run($projectId,$wrappedProgress,$resume,$resumeFrom,$jobId);
                $this->repo->editorial()->markGenerated($projectId);
            }
            $this->repo->completeJob($jobId,$result);
            $published+=$this->repo->automation()->process();
            return [
                'ok'=>true,'processed'=>true,'published'=>$published,'scheduled_created'=>$scheduled,'recovery'=>$recovery,
                'job_id'=>$jobId,'result'=>$result,
            ];
        } catch (AiPipelineControlException $e) {
            if ($e->controlAction==='lease_lost') { $this->repo->forgetJobContext();return ['ok'=>true,'processed'=>true,'lease_lost'=>true,'job_id'=>$jobId]; }
            $this->repo->cancelJob($job,$e->getMessage());
            return [
                'ok'=>true,'processed'=>true,'cancelled'=>true,'job_id'=>$jobId,
                'message'=>$e->getMessage(),'recovery'=>$recovery,
            ];
        } catch (\Throwable $e) {
            $retryAfter=0;
            if ($e instanceof AiProviderApiException) {
                $retryAfter=$e->retryAfterSeconds>0 ? $e->retryAfterSeconds : ((int)$e->getCode()===429 ? 300 : 0);
            }
            try { $this->repo->failJob($job,$e->getMessage(),$retryAfter); }
            catch (AiPipelineControlException $lease) { if ($lease->controlAction!=='lease_lost') { throw $lease; }$this->repo->forgetJobContext();return ['ok'=>true,'processed'=>true,'lease_lost'=>true,'job_id'=>$jobId]; }
            if ($this->repo->automation()->ready()) {
                $item=$this->repo->editorial()->itemForProject($projectId);
                $this->repo->automation()->event((int)($item['channel_id'] ?? $project['input']['discovery_channel_id'] ?? 0),(int)($item['id'] ?? 0),'worker_failure',$e->getMessage());
                $this->repo->automation()->process();
            }
            return [
                'ok'=>false,'processed'=>true,'job_id'=>$jobId,'error'=>$e->getMessage(),
                'retry_after_seconds'=>$retryAfter,'recovery'=>$recovery,
            ];
        }
    }
}

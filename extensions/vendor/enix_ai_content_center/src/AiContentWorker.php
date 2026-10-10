<?php
namespace EnixExtension\AiContentCenter;

final class AiContentWorker
{
    public function __construct(private AiContentRepository $repo, private AiContentSecretVault $vault) {}

    public function runOne(?callable $progress=null): array
    {
        $settings=$this->vault->load();
        $recovery=$this->repo->recoverStaleJobs((int)($settings['worker_stale_timeout_seconds'] ?? 900));
        $scheduled=$this->repo->materializeDueSchedules();
        $job=$this->repo->claimNextJob();
        if (!$job) {
            return [
                'ok'=>true,'processed'=>false,'scheduled_created'=>$scheduled,'recovery'=>$recovery,
                'message'=>'Очередь пуста.',
            ];
        }

        $jobId=(int)$job['id'];
        $projectId=(int)$job['project_id'];
        $this->repo->bindJobRuntime($job);
        $payload=$this->repo->jobPayload($job);
        $resumeFrom=trim((string)($payload['resume_from_stage'] ?? ''));
        $resume=(int)($job['attempts'] ?? 0)>0 || $resumeFrom!=='';
        $wrappedProgress=function(string $stage,int $percent,string $message='') use ($jobId,$progress): void {
            $this->repo->heartbeatJob($jobId,$stage,$percent,$message);
            if ($progress) { $progress($stage,$percent,$message); }
        };

        try {
            $this->repo->assertNotStopped($projectId);
            $client=AiProviderFactory::create($settings);
            $pipeline=new ArticlePipeline($this->repo,$client,$settings);
            $result=$pipeline->run($projectId,$wrappedProgress,$resume,$resumeFrom,$jobId);
            $this->repo->completeJob($jobId,$result);
            return [
                'ok'=>true,'processed'=>true,'scheduled_created'=>$scheduled,'recovery'=>$recovery,
                'job_id'=>$jobId,'result'=>$result,
            ];
        } catch (AiPipelineControlException $e) {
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
            $this->repo->failJob($job,$e->getMessage(),$retryAfter);
            return [
                'ok'=>false,'processed'=>true,'job_id'=>$jobId,'error'=>$e->getMessage(),
                'retry_after_seconds'=>$retryAfter,'recovery'=>$recovery,
            ];
        }
    }
}

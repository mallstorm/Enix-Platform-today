<?php
declare(strict_types=1);
$root=dirname(__DIR__);
define('ROOT_DIR',$root); define('DATA_DIR',$root.'/data'); define('CORE_DIR',$root.'/core'); define('CACHE_DIR',$root.'/cache'); define('UPLOADS_DIR',$root.'/uploads');
require_once CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root.'/extensions/vendor/enix_ai_content_center/src/EnixAiContentCenterExtension.php';

function p_assert(bool $ok,string $message): void { if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);} fwrite(STDOUT,"OK: $message\n"); }

final class AccMemoryDb implements \Enix\Database\DatabaseInterface
{
    public array $tables=[]; private array $seq=[];
    public function connect(): bool{return true;} public function close(): void{} public function query(string $sql,array $params=[]): mixed{return true;}
    public function findOne(string $table,array $conditions=[]): ?array { $all=$this->findAll($table,$conditions,['limit'=>1]); return $all[0]??null; }
    public function findAll(string $table,array $conditions=[],array $options=[]): array {
        $rows=array_values(array_filter($this->tables[$table]??[],function($row)use($conditions){foreach($conditions as $k=>$v){if(is_array($v)){if(!in_array($row[$k]??null,$v,true))return false;}elseif(($row[$k]??null)!=$v)return false;}return true;}));
        if(!empty($options['order'])){
            $spec=array_map('trim',explode(',',(string)$options['order']));
            usort($rows,function($a,$b)use($spec){foreach($spec as $part){$bits=preg_split('/\s+/',trim($part));$k=$bits[0]??'id';$desc=strtoupper($bits[1]??'ASC')==='DESC';$cmp=($a[$k]??null)<=>($b[$k]??null);if($cmp!==0)return $desc?-$cmp:$cmp;}return 0;});
        }
        $offset=(int)($options['offset']??0); if(!empty($options['limit']))$rows=array_slice($rows,$offset,(int)$options['limit']);
        return $rows;
    }
    public function insert(string $table,array $data): int { $id=(int)($data['id']??(($this->seq[$table]??0)+1));$this->seq[$table]=max($this->seq[$table]??0,$id);$data['id']=$id;$this->tables[$table][]=$data;return $id; }
    public function update(string $table,array $data,array $conditions): int {$n=0;if(!isset($this->tables[$table]))return 0;foreach($this->tables[$table] as $i=>$row){$match=true;foreach($conditions as $k=>$v){if(($row[$k]??null)!=$v){$match=false;break;}}if($match){$this->tables[$table][$i]=array_replace($row,$data);$n++;}}return $n;}
    public function delete(string $table,array $conditions): int{$before=count($this->tables[$table]??[]);$this->tables[$table]=array_values(array_filter($this->tables[$table]??[],function($row)use($conditions){foreach($conditions as $k=>$v)if(($row[$k]??null)!=$v)return true;return false;}));return $before-count($this->tables[$table]);}
    public function count(string $table,array $conditions=[]): int{return count($this->findAll($table,$conditions));} public function beginTransaction(): bool{return true;} public function commit(): bool{return true;} public function rollback(): bool{return true;}
    public function escape($value): string{return (string)$value;} public function lastInsertId(): int{return 0;} public function getType(): string{return 'memory';}
}

$db=new AccMemoryDb();
foreach(['ai_content_projects','ai_content_artifacts','ai_content_jobs','ai_content_usage','ai_content_sources','ai_content_claims','ai_content_knowledge_documents','ai_content_schedules','ai_content_prompt_versions','ai_content_audit_logs','posts','categories'] as $t)$db->tables[$t]=[];
$db->insert('categories',['id'=>1,'name'=>'Блог','slug'=>'blog','status'=>'active','sort_order'=>0]);
$db->insert('posts',['id'=>1,'title'=>'Существующая статья о CMS','slug'=>'existing-cms','status'=>'published','short_content'=>'CMS и управление контентом','full_content'=>'<p>Справочный материал.</p>']);
$repo=new \EnixExtension\AiContentCenter\AiContentRepository($db);
$projectId=$repo->createProject([
    'name'=>'Тест статьи','topic'=>'Как выбрать CMS для корпоративного блога','mode'=>'architect','language'=>'ru-RU',
    'target_audience'=>'Владельцы сайтов','article_goal'=>'Практическое руководство','tone'=>'Профессиональный',
    'length_target'=>1200,'main_keyword'=>'выбор CMS','extra_keywords'=>'CMS для блога','research_enabled'=>1
],1);

$transport=function(string $method,string $url,?array $payload,array $headers): array {
    $schema=$payload['response_format']['schema']??null; $text='';
    if(is_array($schema)){
        $props=$schema['properties']??[];
        if(isset($props['working_title'])) $data=['working_title'=>'Как выбрать CMS','goal'=>'Помочь выбрать','audience'=>'Владельцы сайтов','search_intent'=>'Информационный','reader_problem'=>'Неясны критерии','key_answer'=>'Сравнивать по задачам','unique_value'=>'Практический чек-лист','main_points'=>['Архитектура','Безопасность'],'mandatory_questions'=>['Какие критерии?'],'required_facts'=>['Проверить поддержку'],'risks'=>['Версии меняются'],'cta'=>'Составить список требований','recommended_words'=>1200];
        elseif(isset($props['sections'])) $data=['title'=>'Как выбрать CMS','lead_purpose'=>'Обозначить проблему','sections'=>[['heading'=>'Критерии выбора','purpose'=>'Дать критерии','key_points'=>['Безопасность','Расширяемость'],'target_words'=>500,'format'=>'guide','needs_sources'=>true],['heading'=>'Проверка перед запуском','purpose'=>'Дать чек-лист','key_points'=>['Тесты','Резервирование'],'target_words'=>400,'format'=>'checklist','needs_sources'=>false],['heading'=>'Итоговое решение','purpose'=>'Свести выбор','key_points'=>['Матрица'],'target_words'=>250,'format'=>'summary','needs_sources'=>false]],'conclusion_purpose'=>'Подвести итог','faq_questions'=>['Что важнее?']];
        elseif(isset($props['claims'])) $data=['claims'=>[['claim'=>'CMS должна поддерживать резервное копирование','type'=>'technical','risk'=>'medium','verification_status'=>'unverified','notes'=>'Требует проверки']]];
        elseif(isset($props['verdicts'])) $data=['verdicts'=>[['claim_index'=>0,'status'=>'verified','corrected_formulation'=>'CMS должна иметь проверяемую процедуру резервного копирования','notes'=>'Подтверждено документацией','source_urls'=>['https://example.com/source']]]];
        elseif(isset($props['issues'])) $data=['summary'=>'Материал последовательный','strengths'=>['Практичность'],'issues'=>[],'missing_topics'=>[],'blocking'=>false];
        elseif(isset($props['h1'])) $data=['h1'=>'Как выбрать CMS для корпоративного блога','title'=>'Как выбрать CMS: практическое руководство','description'=>'Критерии выбора CMS для корпоративного блога: архитектура, безопасность, резервирование и проверка перед запуском.','slug'=>'kak-vybrat-cms','keywords'=>['выбор CMS','CMS для блога'],'faq'=>[['question'=>'Что проверить сначала?','answer'=>'Требования и безопасность.']],'internal_link_ideas'=>['Существующая статья о CMS'],'warnings'=>[]];
        elseif(isset($props['overall'])) $data=['overall'=>91,'task_fit'=>93,'completeness'=>90,'logic'=>92,'factual_reliability'=>88,'structure'=>92,'readability'=>91,'brand_style'=>90,'usefulness'=>94,'seo'=>90,'critical_blockers'=>[],'verdict'=>'ready','explanation'=>'Материал соответствует задаче.'];
        elseif(isset($props['ok'])) $data=['ok'=>true,'message'=>'ok'];
        else $data=[];
        $text=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } elseif(!empty($payload['tools'])) {
        $text='Проверенная редакционная справка со ссылкой https://example.com/source. Данные следует перепроверять при обновлении.';
    } else {
        $text='<p>Практический текст без неподтверждённых обещаний.</p>';
    }
    return ['status'=>200,'body'=>json_encode([
        'id'=>'mock-'.bin2hex(random_bytes(3)),'model'=>'gemini-mock','usage'=>['input_tokens'=>100,'output_tokens'=>50,'total_tokens'=>150],
        'steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>$text],['type'=>'annotation','url'=>'https://example.com/source','title'=>'Example source']]]]
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];
};
$settings=['api_key'=>'mock','api_base'=>'https://example.invalid/v1beta','planner_model'=>'gemini-mock','writer_model'=>'gemini-mock','critic_model'=>'gemini-mock','fallback_model'=>'','grounding_enabled'=>true,'max_revision_cycles'=>1,'quality_threshold'=>82,'max_attempts'=>1,'request_timeout'=>20,'monthly_budget'=>0,'input_price_per_million'=>1,'output_price_per_million'=>2,'brand_voice'=>'Точный','forbidden_phrases'=>''];
$client=new \EnixExtension\AiContentCenter\GeminiInteractionsClient($settings,$transport);
$result=(new \EnixExtension\AiContentCenter\ArticlePipeline($repo,$client,$settings))->run($projectId);
// 2.2.0 contract: a draft never becomes ready without verified evidence; without configured
// sources it must stop in needs_review with explicit blockers.
p_assert(($result['status']??'')==='needs_review' && !empty($result['blockers']),'pipeline stops in needs_review without verified evidence');
p_assert((int)($result['quality_score']??0)===91,'quality score persisted');
p_assert(is_string($repo->latestArtifact($projectId,'final_article')),'final article artifact created');
p_assert(count($repo->sources($projectId))>=1,'grounding sources persisted');
// In 2.2.0 claims are persisted only by the final-snapshot evidence verification (editorial_verify),
// not by the draft pipeline, so a draft alone must never carry a 'verified' claim.
p_assert($repo->claims($projectId)===[] && !empty($result['blockers']),'draft alone carries no verified claims and reports blockers');
p_assert($repo->monthlyCost()>0,'token cost estimation stored');
$postId=$repo->publishDraft($projectId,1,1);
p_assert($postId>0 && ($db->findOne('posts',['id'=>$postId])['status']??'')==='draft','native CMS draft created');

// Autopilot schedule materialization.
$scheduleId=$repo->createSchedule(['name'=>'Daily','topic'=>'Ежедневная тема','cadence'=>'daily','run_time'=>'00:00','timezone'=>'Europe/Vienna','enabled'=>1,'research_enabled'=>1],1);
$db->update('ai_content_schedules',['next_run_at'=>'2000-01-01 00:00:00'],['id'=>$scheduleId]);
$created=$repo->materializeDueSchedules();
p_assert($created===1,'due autopilot schedule creates a project');
p_assert($db->count('ai_content_jobs',['status'=>'pending'])>=1,'scheduled project enters queue');

fwrite(STDOUT,"AI Content Center pipeline smoke passed.\n");

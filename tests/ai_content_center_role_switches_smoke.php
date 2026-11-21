<?php
declare(strict_types=1);
$root=dirname(__DIR__);
define('ROOT_DIR',$root); define('DATA_DIR',$root.'/data'); define('CORE_DIR',$root.'/core'); define('CACHE_DIR',$root.'/cache'); define('UPLOADS_DIR',$root.'/uploads');
require_once CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root.'/extensions/vendor/enix_ai_content_center/src/EnixAiContentCenterExtension.php';

function rs_assert(bool $ok,string $message): void { if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);} fwrite(STDOUT,"OK: $message\n"); }

final class RoleMemoryDb implements \Enix\Database\DatabaseInterface
{
    public array $tables=[]; private array $seq=[];
    public function connect(): bool{return true;} public function close(): void{} public function query(string $sql,array $params=[]): mixed{return true;}
    public function findOne(string $table,array $conditions=[]): ?array{$all=$this->findAll($table,$conditions,['limit'=>1]);return$all[0]??null;}
    public function findAll(string $table,array $conditions=[],array $options=[]): array{
        $rows=array_values(array_filter($this->tables[$table]??[],function(array$row)use($conditions):bool{foreach($conditions as$k=>$v){if(is_array($v)){if(!in_array($row[$k]??null,$v,true))return false;}elseif(($row[$k]??null)!=$v)return false;}return true;}));
        if(!empty($options['order'])){$spec=array_map('trim',explode(',',(string)$options['order']));usort($rows,function($a,$b)use($spec){foreach($spec as$part){$bits=preg_split('/\s+/',trim($part));$k=$bits[0]??'id';$desc=strtoupper($bits[1]??'ASC')==='DESC';$cmp=($a[$k]??null)<=>($b[$k]??null);if($cmp!==0)return$desc?-$cmp:$cmp;}return 0;});}
        $offset=(int)($options['offset']??0);if(!empty($options['limit']))$rows=array_slice($rows,$offset,(int)$options['limit']);return$rows;
    }
    public function insert(string$table,array$data): int{$id=(int)($data['id']??(($this->seq[$table]??0)+1));$this->seq[$table]=max($this->seq[$table]??0,$id);$data['id']=$id;$this->tables[$table][]=$data;return$id;}
    public function update(string$table,array$data,array$conditions): int{$n=0;foreach($this->tables[$table]??[]as$i=>$row){$ok=true;foreach($conditions as$k=>$v)if(($row[$k]??null)!=$v){$ok=false;break;}if($ok){$this->tables[$table][$i]=array_replace($row,$data);$n++;}}return$n;}
    public function delete(string$table,array$conditions): int{$before=count($this->tables[$table]??[]);$this->tables[$table]=array_values(array_filter($this->tables[$table]??[],function($row)use($conditions){foreach($conditions as$k=>$v)if(($row[$k]??null)!=$v)return true;return false;}));return$before-count($this->tables[$table]);}
    public function count(string$table,array$conditions=[]): int{return count($this->findAll($table,$conditions));} public function beginTransaction(): bool{return true;} public function commit(): bool{return true;} public function rollback(): bool{return true;}
    public function escape($value): string{return(string)$value;} public function lastInsertId(): int{return 0;} public function getType(): string{return'memory';}
}

final class RoleFakeClient implements \EnixExtension\AiContentCenter\AiProviderClientInterface
{
    public array $calls=[];
    public function providerId(): string{return'fake';} public function providerTitle(): string{return'Fake';}
    public function testConnection(): array{return$this->interact('OK');}
    public function listAvailableTextModels(): array{return['architect-model','writer-model','critic-model'];}
    public function listAvailableModelCatalog(): array{return[];}
    public function interact(string$input,array$options=[]): array{
        $this->calls[]=['input'=>$input,'options'=>$options];
        $schema=$options['schema']??null;$json=null;$text='<h2>Как выбрать роутер</h2><p>Готовый материал написан напрямую автором.</p>';
        if(is_array($schema)){
            $props=$schema['properties']??[];
            if(isset($props['working_title']))$json=['working_title'=>'Архитектура','goal'=>'Подготовить материал','audience'=>'Читатель','search_intent'=>'Информационный','reader_problem'=>'Выбор','key_answer'=>'Сравнить требования','unique_value'=>'Практика','main_points'=>['Критерии'],'mandatory_questions'=>['Что выбрать?'],'required_facts'=>[],'risks'=>[],'cta'=>'Проверить требования','recommended_words'=>1000];
            elseif(isset($props['sections']))$json=['title'=>'План','lead_purpose'=>'Введение','sections'=>[['heading'=>'Критерии','purpose'=>'Объяснить','key_points'=>['Стандарт Wi-Fi'],'target_words'=>600,'format'=>'guide','needs_sources'=>false]],'conclusion_purpose'=>'Итог','faq_questions'=>[]];
            else $json=[];
            $text=json_encode($json,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }
        return['provider'=>'fake','text'=>$text,'json'=>$json,'model'=>(string)($options['model']??'writer-model'),'usage'=>['input_tokens'=>10,'output_tokens'=>20,'total_tokens'=>30],'duration_ms'=>1,'sources'=>[]];
    }
}

$adminSource=(string)file_get_contents($root.'/extensions/vendor/enix_ai_content_center/src/AdminRenderer.php');
rs_assert(str_contains($adminSource,'providerRoleModelField'),'role checkboxes are rendered beside model selectors');
rs_assert(str_contains($adminSource,"'Архитектор'"),'planner label is renamed to Architect');
rs_assert(!str_contains($adminSource,"'Планировщик'"),'old Planner UI label is removed');

// Vault: each provider keeps independent role switches; active aliases must match current provider.
$tmp=sys_get_temp_dir().'/aicc-role-switches-'.bin2hex(random_bytes(4));mkdir($tmp,0770,true);
$vault=new \EnixExtension\AiContentCenter\AiContentSecretVault($tmp);
$saved=$vault->save([
    'provider'=>'openrouter','openrouter_architect_enabled'=>0,'openrouter_writer_enabled'=>1,'openrouter_critic_enabled'=>0,
    'openrouter_planner_model'=>'architect-model','openrouter_writer_model'=>'writer-model','openrouter_critic_model'=>'critic-model'
],[]);
rs_assert($saved['architect_enabled']===false,'architect role can be disabled');
rs_assert($saved['writer_enabled']===true,'writer role can remain enabled');
rs_assert($saved['critic_enabled']===false,'critic role can be disabled');
rs_assert($saved['test_model']==='writer-model','connection test uses first enabled role model');

$db=new RoleMemoryDb();
foreach(['ai_content_projects','ai_content_artifacts','ai_content_jobs','ai_content_usage','ai_content_sources','ai_content_claims','ai_content_knowledge_documents','ai_content_schedules','ai_content_prompt_versions','ai_content_audit_logs','posts','categories']as$t)$db->tables[$t]=[];
$db->insert('categories',['id'=>1,'name'=>'Блог','slug'=>'blog','status'=>'active','sort_order'=>0]);
$repo=new \EnixExtension\AiContentCenter\AiContentRepository($db);
$projectId=$repo->createProject(['name'=>'Только автор','topic'=>'Как приобрести роутер в 2026 году','mode'=>'architect','language'=>'ru-RU','target_audience'=>'Покупатели','article_goal'=>'Практическое изложение','tone'=>'Профессиональный','length_target'=>1200,'main_keyword'=>'купить роутер','extra_keywords'=>'Wi-Fi роутер','research_enabled'=>1],1);
$client=new RoleFakeClient();
$settings=array_replace($saved,['grounding_enabled'=>true,'max_revision_cycles'=>2,'quality_threshold'=>82,'monthly_budget'=>0,'input_price_per_million'=>0,'output_price_per_million'=>0]);
$result=(new \EnixExtension\AiContentCenter\ArticlePipeline($repo,$client,$settings))->run($projectId);
rs_assert(($result['status']??'')==='needs_review','author-only result goes to moderation');
rs_assert(count($client->calls)===1,'author-only mode makes one author request');
rs_assert(($client->calls[0]['options']['model']??'')==='writer-model','only writer model participates');
rs_assert(!str_contains($client->calls[0]['input'],'БРИФ:'),'author-only prompt has no brief');
rs_assert(!str_contains($client->calls[0]['input'],'СТРУКТУРА:'),'author-only prompt has no outline');
rs_assert($repo->latestArtifact($projectId,'brief')===null,'brief artifact is not created');
rs_assert($repo->latestArtifact($projectId,'outline')===null,'outline artifact is not created');
rs_assert($repo->latestArtifact($projectId,'critique')===null,'critique artifact is not created');
rs_assert($repo->latestArtifact($projectId,'seo')===null,'SEO artifact is not created');
rs_assert(is_string($repo->latestArtifact($projectId,'direct_author_article')),'direct author artifact is created');
rs_assert(is_string($repo->latestArtifact($projectId,'final_article')),'final article is available for moderation');
$project=$repo->project($projectId);
rs_assert(($project['status']??'')==='needs_review'&&(int)($project['quality_score']??-1)===0,'project remains unscored until moderation');
$postId=$repo->publishDraft($projectId,1,1);
rs_assert($postId>0&&($db->findOne('posts',['id'=>$postId])['status']??'')==='draft','author-only material can become CMS draft');

// Architect-only mode produces brief/outline package but does not invoke Author or Critic.
$project2=$repo->createProject(['name'=>'Только архитектор','topic'=>'Архитектура статьи о роутерах','mode'=>'architect','language'=>'ru-RU','target_audience'=>'Редактор','article_goal'=>'План','tone'=>'Профессиональный','length_target'=>1000,'main_keyword'=>'роутеры','extra_keywords'=>'','research_enabled'=>0],1);
$client2=new RoleFakeClient();
$settings2=array_replace($settings,['architect_enabled'=>true,'writer_enabled'=>false,'critic_enabled'=>false]);
$result2=(new \EnixExtension\AiContentCenter\ArticlePipeline($repo,$client2,$settings2))->run($project2);
rs_assert(($result2['status']??'')==='needs_review','architect-only package goes to moderation');
rs_assert(count($client2->calls)===2,'architect-only mode runs brief and outline only');
rs_assert(is_array($repo->latestArtifact($project2,'brief'))&&is_array($repo->latestArtifact($project2,'outline')),'architect artifacts created');
rs_assert($repo->latestArtifact($project2,'final_article')===null,'architect-only mode creates no final article');

fwrite(STDOUT,"AI Content Center role switches smoke passed.\n");

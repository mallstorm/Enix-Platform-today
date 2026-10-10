<?php
declare(strict_types=1);
$root=dirname(__DIR__);
define('ROOT_DIR',$root); define('DATA_DIR',$root.'/data'); define('CORE_DIR',$root.'/core'); define('CACHE_DIR',$root.'/cache'); define('UPLOADS_DIR',$root.'/uploads');
require_once CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root.'/extensions/vendor/enix_ai_content_center/src/EnixAiContentCenterExtension.php';

function d_assert(bool $ok,string $message): void { if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);} fwrite(STDOUT,"OK: $message\n"); }

final class DeleteMemoryDb implements \Enix\Database\DatabaseInterface
{
    public array $tables=[]; private array $seq=[]; private ?array $snapshot=null;
    public function connect(): bool{return true;} public function close(): void{} public function query(string $sql,array $params=[]): mixed{return true;}
    public function findOne(string $table,array $conditions=[]): ?array{$rows=$this->findAll($table,$conditions,['limit'=>1]);return $rows[0]??null;}
    public function findAll(string $table,array $conditions=[],array $options=[]): array{
        $rows=array_values(array_filter($this->tables[$table]??[],static function(array $row)use($conditions):bool{foreach($conditions as $k=>$v){if(($row[$k]??null)!=$v)return false;}return true;}));
        if(!empty($options['order'])){$spec=array_map('trim',explode(',',(string)$options['order']));usort($rows,static function($a,$b)use($spec){foreach($spec as $part){$bits=preg_split('/\s+/',trim($part));$k=$bits[0]??'id';$desc=strtoupper($bits[1]??'ASC')==='DESC';$cmp=($a[$k]??null)<=>($b[$k]??null);if($cmp!==0)return $desc?-$cmp:$cmp;}return 0;});}
        if(!empty($options['limit']))$rows=array_slice($rows,(int)($options['offset']??0),(int)$options['limit']);return $rows;
    }
    public function insert(string $table,array $data): int{$id=(int)($data['id']??(($this->seq[$table]??0)+1));$this->seq[$table]=max($this->seq[$table]??0,$id);$data['id']=$id;$this->tables[$table][]=$data;return $id;}
    public function update(string $table,array $data,array $conditions): int{$n=0;foreach($this->tables[$table]??[] as $i=>$row){$ok=true;foreach($conditions as $k=>$v){if(($row[$k]??null)!=$v){$ok=false;break;}}if($ok){$this->tables[$table][$i]=array_replace($row,$data);$n++;}}return $n;}
    public function delete(string $table,array $conditions): int{$before=count($this->tables[$table]??[]);$this->tables[$table]=array_values(array_filter($this->tables[$table]??[],static function(array $row)use($conditions):bool{foreach($conditions as $k=>$v){if(($row[$k]??null)!=$v)return true;}return false;}));return $before-count($this->tables[$table]);}
    public function count(string $table,array $conditions=[]): int{return count($this->findAll($table,$conditions));}
    public function beginTransaction(): bool{$this->snapshot=$this->tables;return true;} public function commit(): bool{$this->snapshot=null;return true;} public function rollback(): bool{if($this->snapshot!==null)$this->tables=$this->snapshot;$this->snapshot=null;return true;}
    public function escape($value): string{return (string)$value;} public function lastInsertId(): int{return 0;} public function getType(): string{return 'memory';}
}

$tables=['ai_content_projects','ai_content_jobs','ai_content_artifacts','ai_content_usage','ai_content_sources','ai_content_claims','ai_content_audit_logs','posts'];
$db=new DeleteMemoryDb(); foreach($tables as $t)$db->tables[$t]=[];
$repo=new \EnixExtension\AiContentCenter\AiContentRepository($db);
$id=$repo->createProject(['topic'=>'Удаляемый тестовый проект'],7);
$repo->updateProject($id,['post_id'=>77]);
$db->insert('posts',['id'=>77,'title'=>'CMS draft']);
$artifactId=$repo->addArtifact($id,'draft_article','<p>Текст</p>',['model'=>'test','usage'=>['total_tokens'=>42]]);
$repo->saveSources($id,$artifactId,[['url'=>'https://example.com/source','title'=>'Source']]);
$repo->saveClaims($id,$artifactId,[['claim'=>'Факт','type'=>'general','risk'=>'low']]);
$repo->enqueue($id,'pipeline',7);
$repo->audit('before_delete',['user_id'=>7,'project_id'=>$id]);

$result=$repo->deleteProject($id,7);
d_assert((int)($result['post_id']??0)===77,'delete result reports preserved CMS post');
d_assert($repo->project($id)===null,'project row is deleted');
foreach(['ai_content_jobs','ai_content_artifacts','ai_content_usage','ai_content_sources','ai_content_claims'] as $table){d_assert($db->count($table,['project_id'=>$id])===0,$table.' rows are deleted');}
d_assert($db->findOne('posts',['id'=>77])!==null,'linked CMS post is preserved');
$deleteAudit=$db->findOne('ai_content_audit_logs',['action'=>'project_deleted']);
d_assert($deleteAudit!==null && empty($deleteAudit['project_id']),'global deletion audit remains without dangling project relation');
$context=json_decode((string)($deleteAudit['context_json']??''),true);
d_assert((int)($context['deleted_project_id']??0)===$id,'deletion audit stores deleted project id');

$runningId=$repo->createProject(['topic'=>'Проект в обработке'],7);
$db->insert('ai_content_jobs',['project_id'=>$runningId,'job_type'=>'pipeline','status'=>'running']);
$blocked=false;
try{$repo->deleteProject($runningId,7);}catch(RuntimeException $e){$blocked=str_contains($e->getMessage(),'worker');}
d_assert($blocked,'running project deletion is blocked');
d_assert($repo->project($runningId)!==null,'running project remains intact after blocked deletion');

$admin=(string)file_get_contents($root.'/extensions/vendor/enix_ai_content_center/src/AdminRenderer.php');
d_assert(str_contains($admin,"acc_action\" value=\"delete_project")&&str_contains($admin,'Удалить проект'),'delete controls are present in admin UI');
d_assert(str_contains($admin,'Связанная публикация CMS')&&str_contains($admin,'останется'),'confirmation explains that CMS publication is preserved');
d_assert(str_contains($admin,'confirm_project_id'),'server receives explicit project deletion confirmation');

echo "AI Content Center project deletion smoke passed.\n";

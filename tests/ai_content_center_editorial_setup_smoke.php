<?php
declare(strict_types=1);

define('ROOT_DIR',dirname(__DIR__));
define('CORE_DIR',ROOT_DIR.'/core');
define('DATA_DIR',sys_get_temp_dir().'/enix_acc_wizard_'.bin2hex(random_bytes(6)));
require CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
require ROOT_DIR.'/extensions/vendor/enix_ai_content_center/src/EnixAiContentCenterExtension.php';

use Enix\Database\SQLiteDatabase;
use EnixExtension\AiContentCenter as A;

if (!SQLiteDatabase::isSupported()) { echo "SKIP: PDO SQLite unavailable\n"; exit; }
mkdir(DATA_DIR,0700,true);
$db=new SQLiteDatabase(['prefix'=>'enix_','failover_sqlite_path'=>DATA_DIR.'/test.sqlite','failover_encrypt_storage'=>false]);
function check(bool $success,string $why): void { if (!$success) { throw new RuntimeException($why); } }
try {
    $db->connect();
    foreach (['ai_content_projects','ai_content_jobs','ai_content_artifacts','ai_content_editorial_policies','ai_content_topic_candidates','ai_content_editorial_calendar','ai_content_editorial_events','ai_content_editorial_budget_windows','ai_content_editorial_budget_reservations','ai_content_editorial_spend','ai_content_channels','ai_content_audit_logs','ai_content_knowledge_documents','ai_content_project_controls','ai_content_job_runtime','ai_content_stage_runs','posts'] as $table) { $db->replaceTable($table,[]); }
    $db->replaceTable('ai_content_editorial_state',array_map(static fn($id)=>['id'=>$id,'schema_version'=>1,'revision'=>0],range(1,4)));
    $db->replaceTable('users',[
        ['id'=>1,'name'=>'Admin','username'=>'admin','status'=>'active','group_id'=>1],
        ['id'=>2,'name'=>'Редактор','username'=>'writer','status'=>'active','group_id'=>3],
    ]);
    $db->replaceTable('categories',[['id'=>1,'name'=>'Enix','status'=>'active'],['id'=>2,'name'=>'Другие новости','status'=>'active']]);
    $repo=new A\AiContentRepository($db);
    $vault=new A\AiContentSecretVault(ROOT_DIR);
    $_SESSION=['admin_user'=>['id'=>1,'group_id'=>1],'csrf_token'=>'local-smoke-token'];
    $_SERVER['REQUEST_METHOD']='GET';
    $_GET=['acc_view'=>'channels'];
    $render=static fn()=>(new A\AdminRenderer(ROOT_DIR,$repo,$vault))->render();
    $page=$render();
    preg_match('~<form[^>]*class="aicc-grid-form"[^>]*>(.*?)</form>~s',$page,$match);
    foreach (['editorial_save_setup','author_user_id','category_id','topics','source_urls','publication_mode','run_time','confirm_automatic','writer_provider','csrf_token'] as $control) {
        check(str_contains($match[1] ?? '',$control),'Control missing from the master form: '.$control);
    }
    $posted=['acc_action'=>'editorial_save_setup','csrf_token'=>$_SESSION['csrf_token'],'channel_id'=>0,'version_no'=>0,
        'name'=>'Редакция Enix','category_id'=>1,'author_user_id'=>2,'direction'=>'Обновления Enix Platform',
        'topics'=>'Настройка резервного копирования','source_urls'=>'https://docs.example.com/releases',
        'formats'=>['article'],'run_time'=>'10:00','timezone'=>'Europe/Moscow','cadence'=>'weekly','weekdays'=>[2,5],
        'enabled'=>1,'writer_provider'=>'openai','writer_model'=>'fixture-model','day_requests'=>20];
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=array_replace($posted,['csrf_token'=>'']);
    $render();
    check($db->count('ai_content_channels')===0,'Invalid form token was accepted');
    $_POST=array_replace($posted,['source_urls'=>'']);
    $render();
    check($db->count('ai_content_channels')===0,'Invalid sources left an orphan editorial');
    $_POST=array_replace($posted,['publication_mode'=>'automatic','topics'=>'']);
    $render();
    check($db->count('ai_content_channels')===0,'Automatic mode saved without consent');
    $_POST=$posted;
    $page=$render();
    $row=$db->findOne('ai_content_channels',['category_id'=>1]);
    $id=(int)($row['id'] ?? 0);
    check($id!==0 && str_contains($page,'Редакция сохранена') && (int)$row['author_user_id']===2,'Admin form did not save author and category: '.(preg_match('~<div class="aicc-alert error">([^<]+)~',$page,$error) ? $error[1] : 'no error'));
    $policy=$repo->research()->policy($id);
    check($policy['automation']['mode']==='moderated' && $policy['models']['writer']==='fixture-model'
        && $policy['source_urls']===['https://docs.example.com/releases'],'Policy did not save alongside assignment');
    check(json_decode($row['weekdays_json'],true)===[2,5] && $row['run_time']==='10:00'
        && (new DateTimeImmutable($row['next_run_at'],new DateTimeZone('UTC')))->format('H:i')==='07:00','Schedule was not stored in UTC');
    $_POST=array_replace($posted,['channel_id'=>$id,'version_no'=>$row['version_no'],'name'=>'Не сохранять','source_urls'=>'']);
    $render();
    check($repo->editorial()->channel($id)===$row && $repo->research()->policy($id)===$policy,'Invalid edit changed a saved editorial');
    $_POST=array_replace($posted,['channel_id'=>$id,'version_no'=>1,'name'=>'Просроченная форма']);
    $render();
    check($repo->editorial()->channel($id)===$row,'Stale form was accepted');

    $_POST=array_replace($posted,['category_id'=>2,'publication_mode'=>'automatic','confirm_automatic'=>1,'topics'=>'']);
    $render();
    $auto=$db->findOne('ai_content_channels',['category_id'=>2]);
    check(is_array($auto) && (int)$auto['enabled']===1 && json_decode($auto['topics_json'],true)===[],'Source-based schedule was not created');
    $autoId=(int)$auto['id'];
    $now=time(); $slot=gmdate('Y-m-d H:i:s',$now+600);
    $db->update('ai_content_channels',['next_run_at'=>$slot],['id'=>$autoId]);
    check($repo->automation()->plan($now)===0,'A post should not be created before a topic is found');
    $project=$db->findOne('ai_content_projects');
    check(is_array($project),'Discovery job was not created for the calendar slot');
    $pid=(int)$project['id'];
    // Simulate a successful search where the provider returns no supported topics.
    $repo->addArtifact($pid,'topic_discovery_response',['topics'=>[]]);
    $repo->updateProject($pid,['status'=>'needs_review','current_stage'=>'completed']);
    $repo->automation()->plan($now);
    $after=$repo->editorial()->channel($autoId);
    check((int)$after['enabled']===1 && $after['next_run_at']>$slot,'An empty discovery disabled the schedule instead of skipping one slot');
    check($db->count('posts')===0 && $db->count('ai_content_editorial_events',['channel_id'=>$autoId,'message'=>'Подходящих тем нет. Выпуск пропущен, расписание сохранено.'])===1,'An empty slot did not produce exactly one skip event');
    echo "OK: unified form, atomic rollback, consent, UTC schedule and skip without publication on SQLite\n";
} finally {
    $db->close();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DATA_DIR, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) { $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()); }
    rmdir(DATA_DIR);
}

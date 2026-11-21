<?php
/** Enix Platform 2.1.0 functional smoke: writer, dedupe, rollback and re-import. */
define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
$dir = sys_get_temp_dir() . '/enix_import_regression_' . bin2hex(random_bytes(4));
mkdir($dir, 0755, true);
$db = new \Enix\Database\FileDatabase(['data_dir'=>$dir,'prefix'=>'enix_','file_encryption_enabled'=>false,'format'=>'json']);
$package = [
 'warnings'=>[],
 'categories'=>[['source_id'=>'c-child','parent_source_id'=>'c-parent','name'=>'Дочерняя'],['source_id'=>'c-parent','name'=>'Родительская']],
 'users'=>[['source_id'=>'u1','name'=>'Автор','username'=>'author','email'=>'author@example.test']],
 'tags'=>[['source_id'=>'t1','name'=>'Тест']],
 'pages'=>[['source_id'=>'pg1','title'=>'О нас','slug'=>'about','content'=>'Страница','status'=>'published']],
 'posts'=>[['source_id'=>'p1','category_source_id'=>'c-child','user_source_id'=>'u1','title'=>'Новость','slug'=>'news','content'=>'Материал','status'=>'published','tag_source_ids'=>['t1'],'old_url'=>'/old-news']],
 'comments'=>[['source_id'=>'cm-child','post_source_id'=>'p1','parent_source_id'=>'cm-parent','user_source_id'=>'u1','content'=>'Ответ','status'=>'approved'],['source_id'=>'cm-parent','post_source_id'=>'p1','user_source_id'=>'u1','content'=>'Комментарий','status'=>'approved']],
 'products'=>[['source_id'=>'pr1','title'=>'Товар','category'=>'Категория магазина','price'=>'12.50','image'=>'/uploads/product.png','status'=>'published']],
 'forum_sections'=>[['source_id'=>'fs-child','parent_source_id'=>'fs-parent','type'=>'forum','name'=>'Подраздел'],['source_id'=>'fs-parent','type'=>'category','name'=>'Раздел']],
 'forum_topics'=>[['source_id'=>'ft1','section_source_id'=>'fs-child','user_source_id'=>'u1','title'=>'Тема']],
 'forum_posts'=>[['source_id'=>'fp-child','topic_source_id'=>'ft1','reply_to_source_id'=>'fp-parent','user_source_id'=>'u1','content'=>'Ответ форума'],['source_id'=>'fp-parent','topic_source_id'=>'ft1','user_source_id'=>'u1','content'=>'Сообщение']],
 'redirects'=>[['source_id'=>'r1','from_url'=>'/legacy','to_url'=>'/new']],
];
$writer = new \Enix\Import\ImportWriter($db, ROOT_DIR);
$preview=$writer->preview($package);
assertSame(1, (int)($preview['summary']['products']??0), 'preview products');
$r1=$writer->import('test','Тест',$package,[]);
foreach(['categories'=>2,'users'=>1,'tags'=>1,'pages'=>1,'posts'=>1,'comments'=>2,'marketplace_products'=>1,'marketplace_product_images'=>1,'forum_sections'=>2,'forum_topics'=>1,'forum_posts'=>2] as$t=>$expected) assertSame($expected,$db->count($t),$t);
$child=$db->findOne('categories',['name'=>'Дочерняя']);$parent=$db->findOne('categories',['name'=>'Родительская']);assertSame((int)$parent['id'],(int)$child['parent_id'],'category parent');
$fsChild=$db->findOne('forum_sections',['name'=>'Подраздел']);$fsParent=$db->findOne('forum_sections',['name'=>'Раздел']);assertSame((int)$fsParent['id'],(int)$fsChild['parent_id'],'forum parent');
$cmChild=$db->findOne('comments',['content'=>'Ответ']);$cmParent=$db->findOne('comments',['content'=>'Комментарий']);assertSame((int)$cmParent['id'],(int)$cmChild['parent_id'],'comment parent second pass');
$fpChild=$db->findOne('forum_posts',['content'=>'Ответ форума']);$fpParent=$db->findOne('forum_posts',['content'=>'Сообщение']);assertSame((int)$fpParent['id'],(int)$fpChild['reply_to_id'],'forum reply second pass');
$topic=$db->findOne('forum_topics',['title'=>'Тема']);assertSame(1,(int)$topic['replies_count'],'forum replies count');assertSame((int)$fpParent['id'],(int)$topic['last_post_id'],'forum last post');
$section=$db->findOne('forum_sections',['name'=>'Подраздел']);assertSame(1,(int)$section['topics_count'],'section topics count');assertSame(2,(int)$section['posts_count'],'section posts count');
$r2=$writer->import('test','Тест',$package,[]);if((int)($r2['stats']['skipped']??0)<13)fail('dedupe');
$state=new \Enix\Import\ImportStateService($db);$rb=$state->rollbackRun((int)$r1['run_id']);if((int)($rb['deleted']??0)<10)fail('rollback count');
assertSame(0,$db->count('posts'),'posts after rollback');assertSame(0,$db->count('marketplace_products'),'products after rollback');assertSame(0,$db->count('marketplace_product_images'),'product images after rollback');assertSame(0,$db->count('forum_topics'),'topics after rollback');
$r3=$writer->import('test','Тест',$package,[]);assertSame(1,(int)($r3['stats']['posts']??0),'re-import posts');
$db->close();rrmdir($dir);echo "OK import_hub_regression_smoke\n";
function assertSame($e,$a,$m){if($e!==$a)fail($m.": expected ".var_export($e,true).", actual ".var_export($a,true));}
function fail($m){fwrite(STDERR,"FAIL: $m\n");exit(1);}function rrmdir($d){if(!is_dir($d))return;foreach(scandir($d)as$f){if($f==='.'||$f==='..')continue;$p="$d/$f";is_dir($p)?rrmdir($p):unlink($p);}rmdir($d);}

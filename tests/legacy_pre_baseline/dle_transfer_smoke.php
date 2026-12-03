<?php
/** Enix Platform 2.1.0 DLE smoke: real field names, CP1251, multicategories, xfields, media manifest and rollback. */
define('ROOT_DIR', dirname(__DIR__)); define('CORE_DIR', ROOT_DIR . '/core'); define('DATA_DIR', ROOT_DIR . '/data');
require CORE_DIR . '/Autoloader.php'; \Enix\Core\Autoloader::register();
$tmp = sys_get_temp_dir() . '/enix_dle_regression_' . bin2hex(random_bytes(4)); mkdir($tmp, 0755, true);
$sql = <<<'SQL'
SET NAMES cp1251;
CREATE TABLE `custom_category` (`id` int, `parentid` int, `name` varchar(255), `alt_name` varchar(255), `descr` text);
INSERT INTO `custom_category` VALUES (1,0,'Новости','news','Новости сайта'),(2,0,'Технологии','tech','Технологии');
CREATE TABLE `custom_users` (`user_id` int, `name` varchar(255), `fullname` varchar(255), `email` varchar(255), `reg_date` datetime, `info` text, `foto` varchar(255));
INSERT INTO `custom_users` VALUES (7,'admin','Администратор','admin@example.test','2020-01-01 10:00:00','Описание','avatars/admin.jpg');
CREATE TABLE `custom_tags` (`id` int, `news_id` int, `tag` varchar(255));
INSERT INTO `custom_tags` VALUES (1,10,'cms');
CREATE TABLE `custom_post` (`id` int, `category` varchar(255), `autor` varchar(255), `title` varchar(255), `alt_name` varchar(255), `short_story` text, `full_story` text, `approve` int, `date` datetime, `news_read` int, `tags` text, `metatitle` varchar(255), `descr` text, `keywords` text, `allow_comm` int, `fixed` int, `xfields` text);
INSERT INTO `custom_post` VALUES (10,'1,2','admin','Первая новость','first','Кратко','<p>Текст</p><img src="uploads/posts/inline.jpg">',1,'2020-01-02 10:00:00',12,'cms, dle','SEO','Описание','ключ',1,1,'price|100||source|DLE||custom_asset|news_assets/banners/special.png||remote_asset|https://cdn.example.test/remote.jpg');
CREATE TABLE `custom_comments` (`id` int, `post_id` int, `user_id` int, `parent` int, `autor` varchar(255), `email` varchar(255), `text` text, `ip` varchar(64), `approve` int, `date` datetime);
INSERT INTO `custom_comments` VALUES (16,10,0,15,'Гость','guest@example.test','Ответ','127.0.0.2',1,'2020-01-03 11:00:00'),(15,10,7,0,'admin','admin@example.test','Комментарий','127.0.0.1',1,'2020-01-03 10:00:00');
CREATE TABLE `custom_static` (`id` int, `name` varchar(255), `descr` varchar(255), `template` text, `date` datetime, `xfields` text);
INSERT INTO `custom_static` VALUES (3,'about','О нас','Страница','2020-01-04 10:00:00','theme|dark');
CREATE TABLE `custom_images` (`id` int, `images` text, `news_id` int, `author` varchar(255), `date` datetime);
INSERT INTO `custom_images` VALUES (1,'uploads/posts/a.jpg|||uploads/posts/b.jpg',10,'admin','2020-01-02 10:00:00');
CREATE TABLE `custom_files` (`id` int, `news_id` int, `name` varchar(255), `onserver` varchar(255), `author` varchar(255), `date` datetime, `dcount` int, `size` int);
INSERT INTO `custom_files` VALUES (2,10,'manual.pdf','uploads/files/manual.pdf','admin','2020-01-02 10:00:00',3,1200);
CREATE TABLE `custom_static_files` (`id` int, `static_id` int, `name` varchar(255), `onserver` varchar(255), `author` varchar(255), `date` datetime, `dcount` int, `size` int);
INSERT INTO `custom_static_files` VALUES (3,3,'about.pdf','uploads/files/about.pdf','admin','2020-01-04 10:00:00',1,500);
SQL;
$encoded = function_exists('iconv') ? iconv('UTF-8', 'Windows-1251//TRANSLIT', $sql) : $sql;
file_put_contents($tmp . '/dle.sql', $encoded);
$source = new \Enix\Import\SqlDumpSource(['file'=>$tmp.'/dle.sql','original_name'=>'dle.sql','prefix'=>'dle_']);
// prefix is updated lazily by exists()/rows()
assertSame(true, $source->exists('post'), 'post exists');
assertSame('custom_', $source->prefix(), 'custom prefix');
if (function_exists('iconv')) assertSame('Windows-1251', $source->detectedEncoding(), 'cp1251 detection');
$pack=(new \Enix\Import\Adapters\DleDbAdapter())->extract(['file'=>$tmp.'/dle.sql','original_name'=>'dle.sql','prefix'=>'dle_'], ['media_manifest'=>true]);
assertSame('Первая новость',(string)$pack['posts'][0]['title'],'cp1251 converted title');
assertSame(['1','2'],$pack['posts'][0]['category_source_ids'],'multi categories');
assertSame('100',(string)$pack['posts'][0]['extra_fields']['price'],'xfields parsed');
assertSame('Гость',(string)$pack['comments'][0]['author_name'],'comment autor');
assertSame('guest@example.test',(string)$pack['comments'][0]['author_email'],'comment email');
assertSame('admin',(string)$pack['comments'][1]['user_source_id'],'registered comment user');
assertSame(4,count($pack['media_manifest']),'media manifest rows');
$dirs=array_column($pack['copy_directories'],'source_directory'); sort($dirs);
assertSame(['avatars/','news_assets/banners/','uploads/'],$dirs,'copy directories report');
assertSame(true,str_contains(implode("
",$pack['warnings']),'uploads/'),'warning names uploads directory');
assertSame(['https://cdn.example.test/remote.jpg'],(array)$pack['metadata']['external_media_references'],'external media reference separated');
$dbDir=$tmp.'/db'; mkdir($dbDir,0755,true);
$db=new \Enix\Database\FileDatabase(['data_dir'=>$dbDir,'prefix'=>'enix_','file_encryption_enabled'=>false,'format'=>'json']);
$writer=new \Enix\Import\ImportWriter($db, ROOT_DIR);
$preview=$writer->preview($pack); assertSame(2,(int)$preview['summary']['post_category_links'],'preview category links'); assertSame(5,(int)$preview['summary']['entity_extra_fields'],'preview xfields'); assertSame(3,(int)$preview['summary']['copy_directories'],'preview copy directories'); assertSame(4,(int)$preview['summary']['media_manifest'],'preview manifest');
$result=$writer->import('dle','DLE',$pack,['media_manifest'=>true]);
assertSame(1,$db->count('posts'),'post imported'); assertSame(2,$db->count('post_category_links'),'multi category links imported');
assertSame(5,$db->count('import_entity_extra_fields'),'post and page xfields imported'); assertSame(3,$db->count('import_copy_directories'),'copy directories imported'); assertSame(4,$db->count('import_media_manifest'),'manifest imported');
$post=$db->findOne('posts',['title'=>'Первая новость']); assertSame(true,str_contains((string)$post['gallery'],'uploads/posts/a.jpg'),'gallery path preserved');
$guest=$db->findOne('comments',['author_email'=>'guest@example.test']); $parent=$db->findOne('comments',['author_email'=>'admin@example.test']); assertSame((int)$parent['id'],(int)$guest['parent_id'],'comment parent restored');
$state=new \Enix\Import\ImportStateService($db); $runs=$state->listRuns(); assertSame(3,count((array)$runs[0]['copy_directories']),'history preserves copy directories'); $state->rollbackRun((int)$result['run_id']);
assertSame(0,$db->count('posts'),'posts rollback'); assertSame(0,$db->count('post_category_links'),'category links rollback'); assertSame(0,$db->count('import_entity_extra_fields'),'xfields rollback'); assertSame(0,$db->count('import_copy_directories'),'copy directories rollback'); assertSame(0,$db->count('import_media_manifest'),'manifest rollback');
$controller=file_get_contents(ROOT_DIR.'/core/Controllers/CategoryController.php'); assertSame(true,str_contains((string)$controller,"findAll('post_category_links'"),'category controller uses secondary links');
$migration=file_get_contents(ROOT_DIR.'/data/migrations/012_dle_transfer_hardening.sql'); assertSame(true,str_contains((string)$migration,'import_media_manifest'),'2.1.0 migration exists');
$migration50=file_get_contents(ROOT_DIR.'/data/migrations/013_dle_copy_directories_report.sql'); assertSame(true,str_contains((string)$migration50,'import_copy_directories'),'2.1.0 migration exists');
$db->close(); rrmdir($tmp); echo "OK dle_transfer_regression_smoke\n";
function assertSame($e,$a,$m){if($e!==$a){fwrite(STDERR,"FAIL $m expected=".var_export($e,true)." actual=".var_export($a,true)."\n");exit(1);}}
function rrmdir($d){if(!is_dir($d))return;foreach(scandir($d)as$f){if($f==='.'||$f==='..')continue;$p="$d/$f";is_dir($p)?rrmdir($p):unlink($p);}rmdir($d);}

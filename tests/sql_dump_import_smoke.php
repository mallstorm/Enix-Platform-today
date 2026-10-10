<?php
/** Enix Platform 2.1.0 SQL dump smoke: dump-first extraction, auto-detection, gzip/zip and CMS adapters. */
define('ROOT_DIR', dirname(__DIR__)); define('CORE_DIR', ROOT_DIR . '/core'); define('DATA_DIR', ROOT_DIR . '/data');
require CORE_DIR . '/Autoloader.php'; \Enix\Core\Autoloader::register();
$dir = sys_get_temp_dir() . '/enix_sql_dump_regression_' . bin2hex(random_bytes(4)); mkdir($dir, 0755, true);
$dle = <<<'SQL'
-- dangerous commands must remain inert data
DROP TABLE IF EXISTS `enix_posts`;
CREATE TABLE `custom_category` (`id` int, `parentid` int, `name` varchar(255), `alt_name` varchar(255), `descr` text);
INSERT INTO `custom_category` VALUES (1,0,'Новости','news','Раздел');
CREATE TABLE `custom_users` (`user_id` int, `name` varchar(255), `fullname` varchar(255), `email` varchar(255), `reg_date` datetime);
INSERT INTO `custom_users` VALUES (7,'admin','Администратор','admin@example.test','2020-01-01 10:00:00');
CREATE TABLE `custom_post` (`id` int, `category` int, `autor` varchar(255), `title` varchar(255), `alt_name` varchar(255), `short_story` text, `full_story` text, `approve` int, `date` datetime, `news_read` int, `tags` text, `metatitle` varchar(255), `descr` text, `keywords` text);
INSERT INTO `custom_post` VALUES (10,1,'admin','Первая новость','first','Кратко','Полный текст',1,'2020-01-02 10:00:00',12,'тест, cms','SEO','Описание','ключ');
CREATE TABLE `custom_comments` (`id` int, `post_id` int, `name` varchar(255), `mail` varchar(255), `text` text, `ip` varchar(64), `approve` int, `date` datetime);
INSERT INTO `custom_comments` VALUES (15,10,'Гость','guest@example.test','Комментарий','127.0.0.1',1,'2020-01-03 10:00:00');
CREATE TABLE `custom_static` (`id` int, `name` varchar(255), `descr` varchar(255), `template` text, `date` datetime);
INSERT INTO `custom_static` VALUES (3,'about','О нас','Страница','2020-01-04 10:00:00');
SQL;
file_put_contents($dir . '/dle.sql', $dle);
$source = new \Enix\Import\SqlDumpSource(['file'=>$dir.'/dle.sql','original_name'=>'backup.sql','prefix'=>'dle_']);
assertSame(true, $source->exists('post'), 'custom prefix auto fallback');
assertSame('custom_', $source->prefix(), 'custom prefix detected');
assertSame('Первая новость', (string)$source->rows('post', 10)[0]['title'], 'dle SQL row parsed');
$auto=(new \Enix\Import\Adapters\SqlDumpAutoAdapter())->extract(['file'=>$dir.'/dle.sql','original_name'=>'backup.sql']);
assertSame('dle', (string)($auto['metadata']['detected_adapter']??''), 'DLE auto adapter');
assertSame(1,count($auto['posts']),'DLE posts'); assertSame(1,count($auto['comments']),'DLE comments'); assertSame(1,count($auto['pages']),'DLE pages');
if(function_exists('gzencode')){file_put_contents($dir.'/dle.sql.gz',gzencode($dle,9));$gz=new \Enix\Import\SqlDumpSource(['file'=>$dir.'/dle.sql.gz','original_name'=>'dle.sql.gz']);assertSame(1,count($gz->rows('post',10)),'gzip SQL');}
if(class_exists(\PharData::class)){$zip=$dir.'/dle.zip';$phar=new \PharData($zip);$phar['backup.sql']=$dle;unset($phar);$zs=new \Enix\Import\SqlDumpSource(['file'=>$zip,'original_name'=>'dle.zip']);assertSame(1,count($zs->rows('post',10)),'zip SQL');}
$wp=<<<'SQL'
CREATE TABLE `wp_terms` (`term_id` int, `name` varchar(255), `slug` varchar(255)); INSERT INTO `wp_terms` VALUES (1,'Новости','news'),(2,'Тег','tag');
CREATE TABLE `wp_term_taxonomy` (`term_taxonomy_id` int, `term_id` int, `taxonomy` varchar(64), `description` text, `parent` int); INSERT INTO `wp_term_taxonomy` VALUES (11,1,'category','',0),(12,2,'post_tag','',0);
CREATE TABLE `wp_term_relationships` (`object_id` int, `term_taxonomy_id` int); INSERT INTO `wp_term_relationships` VALUES (100,11),(100,12),(200,11);
CREATE TABLE `wp_users` (`ID` int, `user_login` varchar(255), `user_email` varchar(255), `user_url` varchar(255), `user_registered` datetime, `display_name` varchar(255)); INSERT INTO `wp_users` VALUES (5,'author','author@example.test','','2020-01-01 00:00:00','Автор');
CREATE TABLE `wp_posts` (`ID` int, `post_author` int, `post_date` datetime, `post_content` text, `post_title` varchar(255), `post_excerpt` text, `post_status` varchar(32), `post_name` varchar(255), `post_modified` datetime, `post_parent` int, `guid` varchar(255), `post_type` varchar(32)); INSERT INTO `wp_posts` VALUES (100,5,'2020-01-01 00:00:00','Текст','Запись','Кратко','publish','post','2020-01-02 00:00:00',0,'https://old.test/?p=100','post'),(101,5,'2020-01-01 00:00:00','О нас','Страница','','publish','about','2020-01-02 00:00:00',0,'https://old.test/about','page'),(150,5,'2020-01-01 00:00:00','','Фото','','inherit','photo','2020-01-02 00:00:00',0,'https://old.test/photo.jpg','attachment'),(200,5,'2020-01-01 00:00:00','Описание товара','Товар','Кратко','publish','product','2020-01-02 00:00:00',0,'https://old.test/product','product');
CREATE TABLE `wp_postmeta` (`meta_id` int, `post_id` int, `meta_key` varchar(255), `meta_value` text); INSERT INTO `wp_postmeta` VALUES (1,100,'_thumbnail_id','150'),(2,200,'_price','19.90'),(3,200,'_sku','SKU-1'),(4,200,'_thumbnail_id','150');
CREATE TABLE `wp_comments` (`comment_ID` int, `comment_post_ID` int, `comment_author` varchar(255), `comment_author_email` varchar(255), `comment_author_IP` varchar(64), `comment_date` datetime, `comment_content` text, `comment_approved` varchar(16), `comment_parent` int, `user_id` int); INSERT INTO `wp_comments` VALUES (1,100,'Читатель','reader@example.test','127.0.0.1','2020-01-03 00:00:00','Спасибо','1',0,0);
CREATE TABLE `wp_woocommerce_attribute_taxonomies` (`attribute_id` int); INSERT INTO `wp_woocommerce_attribute_taxonomies` VALUES (1);
SQL;
file_put_contents($dir.'/wp.sql',$wp);
$wpPack=(new \Enix\Import\Adapters\WordPressSqlAdapter())->extract(['file'=>$dir.'/wp.sql','original_name'=>'wp.sql','prefix'=>'wp_']);
assertSame(1,count($wpPack['posts']),'wordpress SQL posts'); assertSame(1,count($wpPack['pages']),'wordpress SQL pages'); assertSame(1,count($wpPack['comments']),'wordpress SQL comments'); assertSame('https://old.test/photo.jpg',(string)$wpPack['posts'][0]['image'],'wordpress thumbnail');
$woo=(new \Enix\Import\Adapters\WooCommerceSqlAdapter())->extract(['file'=>$dir.'/wp.sql','original_name'=>'wp.sql','prefix'=>'wp_']);assertSame(1,count($woo['products']),'woo SQL product');assertSame('19.90',(string)$woo['products'][0]['price'],'woo SQL price');
$wooAuto=(new \Enix\Import\Adapters\SqlDumpAutoAdapter())->extract(['file'=>$dir.'/wp.sql','original_name'=>'wp.sql']);assertSame('woocommerce_sql',(string)$wooAuto['metadata']['detected_adapter'],'woo auto SQL');
$drupal=<<<'SQL'
CREATE TABLE `users_field_data` (`uid` int, `name` varchar(255), `mail` varchar(255), `created` int); INSERT INTO `users_field_data` VALUES (1,'drupal','d@example.test',1600000000);
CREATE TABLE `taxonomy_term_field_data` (`tid` int, `name` varchar(255)); INSERT INTO `taxonomy_term_field_data` VALUES (2,'Новости');
CREATE TABLE `node_field_data` (`nid` int, `uid` int, `type` varchar(32), `title` varchar(255), `status` int, `created` int, `changed` int); INSERT INTO `node_field_data` VALUES (10,1,'article','Drupal статья',1,1600000000,1600000100),(11,1,'page','Drupal страница',1,1600000000,1600000100);
CREATE TABLE `node__body` (`entity_id` int, `body_value` text); INSERT INTO `node__body` VALUES (10,'Текст Drupal'),(11,'Страница Drupal');
SQL;
file_put_contents($dir.'/drupal.sql',$drupal);$dr=(new \Enix\Import\Adapters\DrupalSqlAdapter())->extract(['file'=>$dir.'/drupal.sql','original_name'=>'drupal.sql']);assertSame(1,count($dr['posts']),'Drupal SQL posts');assertSame(1,count($dr['pages']),'Drupal SQL pages');
rrmdir($dir);echo "OK sql_dump_import_regression_smoke\n";
function assertSame($e,$a,$m){if($e!==$a){fwrite(STDERR,"FAIL $m expected=".var_export($e,true)." actual=".var_export($a,true)."\n");exit(1);}}
function rrmdir($d){if(!is_dir($d))return;foreach(scandir($d)as$f){if($f==='.'||$f==='..')continue;$p="$d/$f";is_dir($p)?rrmdir($p):unlink($p);}rmdir($d);}

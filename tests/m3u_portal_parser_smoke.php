<?php
define('ROOT_DIR',dirname(__DIR__));define('CORE_DIR',ROOT_DIR.'/core');require_once CORE_DIR.'/Autoloader.php';\Enix\Core\Autoloader::register();
final class M3uFakeDb implements \Enix\Database\DatabaseInterface{public function connect():bool{return true;}public function close():void{}public function query(string $sql,array $params=[]):mixed{return [];}public function findOne(string $table,array $conditions=[]):?array{return null;}public function findAll(string $table,array $conditions=[],array $options=[]):array{return [];}public function insert(string $table,array $data):int{return 1;}public function update(string $table,array $data,array $conditions):int{return 1;}public function delete(string $table,array $conditions):int{return 1;}public function count(string $table,array $conditions=[]):int{return 0;}public function beginTransaction():bool{return true;}public function commit():bool{return true;}public function rollback():bool{return true;}public function escape($value):string{return (string)$value;}public function lastInsertId():int{return 1;}public function getType():string{return 'mysql';}}
$assert=static function(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}};
$service=new \Enix\Services\M3uPortalService(new M3uFakeDb(),['m3u_allow_private_targets'=>true]);
$sample="#EXTM3U\n#EXTINF:-1 tvg-id=\"news-1\" tvg-name=\"News One\" group-title=\"Новости\" tvg-language=\"ru\" tvg-logo=\"https://example.test/news.png\",News One HD\nhttps://example.test/live/news.m3u8\n#EXTINF:-1 radio=\"true\",Radio Test\nhttps://example.test/radio.mp3\n";
$rows=$service->parseM3u($sample);$assert(count($rows)===2,'parse channel count');$assert(($rows[0]['title']??'')==='News One HD','EXTINF title');$assert(($rows[0]['tvg_id']??'')==='news-1','tvg-id');$assert(($rows[0]['logo_url']??'')==='https://example.test/news.png','tvg-logo');$assert(($rows[0]['group_title']??'')==='Новости','group title');$assert(!empty($rows[1]['is_radio']),'radio flag');

$relative="#EXTM3U
#EXTINF:-1,Relative Film
video/film01.m3u8?token=abc
#EXTINF:-1,Inline Film
play: https://cdn.example.test/vod/movie.mp4|User-Agent=IPTV
";
$relRows=$service->parseM3u($relative,'https://smart-iptv.ru/vsefilms.m3u');
$assert(count($relRows)===2,'relative and inline URL parsing');
$assert(($relRows[0]['stream_url']??'')==='https://smart-iptv.ru/video/film01.m3u8?token=abc','relative URL resolved from source');
$assert(($relRows[1]['stream_url']??'')==='https://cdn.example.test/vod/movie.mp4','pipe options trimmed from URL');
$gzRows=$service->parseM3u(gzencode($sample));
$assert(count($gzRows)===2,'gzip-compressed M3U body parsing');
$strict=new \Enix\Services\M3uPortalService(new M3uFakeDb(),[]);$ref=new ReflectionClass($strict);$method=$ref->getMethod('assertPublicHttpUrl');$method->setAccessible(true);$blocked=false;try{$method->invoke($strict,'http://127.0.0.1/private.m3u','test');}catch(Throwable $e){$blocked=true;}$assert($blocked,'loopback blocked');
echo "M3U PORTAL 2.1.0 PARSER: PASS\n";

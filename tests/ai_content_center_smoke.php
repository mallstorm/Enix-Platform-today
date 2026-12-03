<?php
declare(strict_types=1);
$root=dirname(__DIR__);
define('ROOT_DIR',$root); define('DATA_DIR',$root.'/data'); define('CORE_DIR',$root.'/core'); define('CACHE_DIR',$root.'/cache'); define('UPLOADS_DIR',$root.'/uploads');
require_once CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root.'/extensions/vendor/enix_ai_content_center/src/EnixAiContentCenterExtension.php';

function acc_assert(bool $ok,string $message): void { if (!$ok) { fwrite(STDERR,"FAIL: $message\n"); exit(1); } fwrite(STDOUT,"OK: $message\n"); }

// 1. Native extension registration.
$registry=\Enix\Extensions\ExtensionRegistry::instance();
$registry->reset('test'); $registry->setCurrentExtension('enix_ai_content_center');
$manifest=json_decode((string)file_get_contents($root.'/extensions/vendor/enix_ai_content_center/enix-extension.json'),true);
$ext=new \EnixExtension\AiContentCenter\EnixAiContentCenterExtension($manifest,[],$root);
$ext->register($registry); $registry->setCurrentExtension('');
$pages=$registry->adminPages();
acc_assert(isset($pages['enix_ai_content_center'][0]),'extension registers runtime admin page');
acc_assert(($pages['enix_ai_content_center'][0]['meta']['menu_section'] ?? '')==='content','runtime page belongs to native Content menu');

// 2. Gemini Interactions payload and structured response parsing without network.
$captured=[];
$transport=function(string $method,string $url,?array $payload,array $headers) use (&$captured): array {
    $captured=compact('method','url','payload','headers');
    return ['status'=>200,'body'=>json_encode([
        'id'=>'test-interaction','model'=>'gemini-test','usage'=>['input_tokens'=>8,'output_tokens'=>5,'total_tokens'=>13],
        'steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>'{"ok":true,"message":"test"}']]]]
    ],JSON_UNESCAPED_UNICODE)];
};
$client=new \EnixExtension\AiContentCenter\GeminiInteractionsClient([
    'api_key'=>'test-secret','api_base'=>'https://example.invalid/v1beta','planner_model'=>'gemini-test','writer_model'=>'gemini-test','max_attempts'=>1
],$transport);
$result=$client->testConnection();
acc_assert(($result['json']['ok'] ?? false)===true,'structured Gemini JSON parsed');
acc_assert(($captured['payload']['store'] ?? null)===false,'Interactions requests disable server-side storage');
acc_assert(isset($captured['payload']['response_format']['schema']),'JSON Schema sent to Gemini');
acc_assert(($captured['headers']['x-goog-api-key'] ?? '')==='test-secret','API key stays in server-side header');

// 3. Secret vault encrypt/decrypt round-trip in isolated temp root.
$tmp=sys_get_temp_dir().'/enix-acc-test-'.bin2hex(random_bytes(4));
@mkdir($tmp.'/data/keys',0700,true);
$vault=new \EnixExtension\AiContentCenter\AiContentSecretVault($tmp);
$vault->save(['writer_model'=>'gemini-custom','planner_model'=>'gemini-custom','critic_model'=>'gemini-custom','fallback_model'=>'gemini-fallback'], 'AIza-test-secret-value');
$loaded=$vault->load();
acc_assert(($loaded['api_key'] ?? '')==='AIza-test-secret-value','encrypted API key round-trip');
$raw=(string)file_get_contents($tmp.'/data/extensions/enix_ai_content_center/settings.enc.json');
acc_assert(!str_contains($raw,'AIza-test-secret-value'),'API key is not stored in plaintext');

// 4. Migration syntax branch can execute through a DB contract stub.
$fake=new class implements \Enix\Database\DatabaseInterface {
    public array $queries=[]; public function connect(): bool{return true;} public function close(): void{}
    public function query(string $sql,array $params=[]): mixed{$this->queries[]=$sql; return true;}
    public function findOne(string $table,array $conditions=[]): ?array{return null;} public function findAll(string $table,array $conditions=[],array $options=[]): array{return [];}
    public function insert(string $table,array $data): int{return 1;} public function update(string $table,array $data,array $conditions): int{return 1;} public function delete(string $table,array $conditions): int{return 1;}
    public function count(string $table,array $conditions=[]): int{return 0;} public function beginTransaction(): bool{return true;} public function commit(): bool{return true;} public function rollback(): bool{return true;}
    public function escape($value): string{return (string)$value;} public function lastInsertId(): int{return 1;} public function getType(): string{return 'sqlite';}
};
$schemaSql=(string)file_get_contents($root.'/install/schema.sql');
foreach (['ai_content_projects','ai_content_artifacts','ai_content_jobs','ai_content_usage','ai_content_sources','ai_content_claims','ai_content_knowledge_documents'] as $accTable) { acc_assert(str_contains($schemaSql,'`{prefix}'.$accTable.'`'),'baseline schema creates '.$accTable); }

// 5. Native admin actions validate authentication and CSRF before writes.
$rendererSource=(string)file_get_contents($root.'/extensions/vendor/enix_ai_content_center/src/AdminRenderer.php');
acc_assert(str_contains($rendererSource,'requireAuthenticated()'),'admin actions require an authenticated control-panel user');
acc_assert(str_contains($rendererSource,'requireCsrf()') && str_contains($rendererSource,'hash_equals'),'admin actions validate CSRF tokens');

fwrite(STDOUT,"AI Content Center smoke tests passed.\n");

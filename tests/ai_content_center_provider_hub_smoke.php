<?php
declare(strict_types=1);
$root=dirname(__DIR__);
define('ROOT_DIR',$root);define('DATA_DIR',$root.'/data');define('CORE_DIR',$root.'/core');define('CACHE_DIR',$root.'/cache');define('UPLOADS_DIR',$root.'/uploads');
require_once CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root.'/extensions/vendor/enix_ai_content_center/src/EnixAiContentCenterExtension.php';

function hub_assert(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);}fwrite(STDOUT,"OK: $message\n");}

$expected=['gemini','openrouter','groq','mistral','deepseek','together','cerebras','cloudflare','cohere','huggingface','openai','anthropic','xai','custom'];
foreach($expected as$id)hub_assert(\EnixExtension\AiContentCenter\ProviderRegistry::has($id),'registry contains '.$id);

$tmp=sys_get_temp_dir().'/enix-provider-hub-'.bin2hex(random_bytes(4));@mkdir($tmp.'/data/keys',0700,true);
$vault=new \EnixExtension\AiContentCenter\AiContentSecretVault($tmp);
$keys=[];foreach($expected as$id)$keys[$id.'_api_key']='key-'.$id.'-123456789';
$loaded=$vault->save(['provider'=>'groq','groq_planner_model'=>'llama-test','cloudflare_account_id'=>'account-123'],$keys);
hub_assert(($loaded['provider']??'')==='groq','Groq can be active provider');
hub_assert(($loaded['api_key']??'')==='key-groq-123456789','active alias uses Groq key');
hub_assert(($loaded['anthropic_api_key']??'')==='key-anthropic-123456789','Anthropic key is stored independently');
$loaded=$vault->save(['provider'=>'mistral'],array_fill_keys(array_map(fn($id)=>$id.'_api_key',$expected),''));
hub_assert(($loaded['api_key']??'')==='key-mistral-123456789','blank submitted secrets preserve saved keys');

$calls=[];
$transport=function(string $method,string $url,?array $payload,array $headers)use(&$calls):array{
    $calls[]=compact('method','url','payload','headers');
    if($method==='GET')return['status'=>200,'body'=>json_encode(['data'=>[['id'=>'llama-test','name'=>'Llama Test','context_window'=>131072,'capabilities'=>['tools','json_schema']]]])];
    return['status'=>200,'body'=>json_encode(['id'=>'chat-1','model'=>$payload['model'],'choices'=>[['finish_reason'=>'stop','message'=>['content'=>'{"ok":true}']]],'usage'=>['prompt_tokens'=>8,'completion_tokens'=>4,'total_tokens'=>12]])];
};
$client=new \EnixExtension\AiContentCenter\OpenAICompatibleClient([
    'provider'=>'groq','provider_title'=>'GroqCloud','api_key'=>'groq-key','api_base'=>'https://api.groq.com/openai/v1','planner_model'=>'llama-test','writer_model'=>'llama-test','max_attempts'=>1,
],$transport);
$r=$client->interact('JSON',['model'=>'llama-test','schema'=>['type'=>'object','properties'=>['ok'=>['type'=>'boolean']],'required'=>['ok'],'additionalProperties'=>false]]);
hub_assert(($r['json']['ok']??false)===true,'OpenAI-compatible structured response parsed');
hub_assert(($calls[0]['headers']['Authorization']??'')==='Bearer groq-key','OpenAI-compatible Bearer auth used');
hub_assert(isset($calls[0]['payload']['response_format']),'JSON schema is sent when supported');
$catalog=$client->listAvailableModelCatalog();hub_assert(($catalog[0]['id']??'')==='llama-test','OpenAI-compatible model catalog loaded');

$customCalls=[];
$custom=new \EnixExtension\AiContentCenter\OpenAICompatibleClient([
    'provider'=>'custom','provider_title'=>'Local Gateway','api_key'=>'custom-key','api_base'=>'https://gateway.example/api',
    'planner_model'=>'local-model','chat_path'=>'/v2/generate','models_path'=>'/v2/catalog','custom_auth_header'=>'X-Token','custom_auth_prefix'=>'Token ','max_attempts'=>1,
],function(string$m,string$u,?array$p,array$h)use(&$customCalls):array{$customCalls[]=compact('m','u','p','h');if($m==='GET')return['status'=>200,'body'=>json_encode(['data'=>[['id'=>'local-model']]])];return['status'=>200,'body'=>json_encode(['model'=>'local-model','choices'=>[['finish_reason'=>'stop','message'=>['content'=>'OK']]],'usage'=>[]])];});
$custom->testConnection();$custom->listAvailableModelCatalog();
hub_assert(($customCalls[0]['u']??'')==='https://gateway.example/api/v2/generate','custom provider uses configured chat path');
hub_assert(($customCalls[1]['u']??'')==='https://gateway.example/api/v2/catalog','custom provider uses configured models path');
hub_assert(($customCalls[0]['h']['X-Token']??'')==='Token custom-key','custom provider uses configured auth header');

$cfCalls=[];
$cf=new \EnixExtension\AiContentCenter\OpenAICompatibleClient([
    'provider'=>'cloudflare','provider_title'=>'Cloudflare Workers AI','api_key'=>'cf-key','api_base'=>'https://api.cloudflare.com/client/v4/accounts/{account_id}/ai/v1','account_id'=>'abc123','planner_model'=>'@cf/openai/gpt-oss-20b','max_attempts'=>1,
],function(string$m,string$u,?array$p,array$h)use(&$cfCalls):array{$cfCalls[]=$u;if($m==='GET')return['status'=>200,'body'=>json_encode(['data'=>[]])];return['status'=>200,'body'=>json_encode(['model'=>$p['model'],'choices'=>[['finish_reason'=>'stop','message'=>['content'=>'OK']]],'usage'=>[]])];});
$cf->testConnection();hub_assert(str_contains($cfCalls[0],'/accounts/abc123/ai/v1/chat/completions'),'Cloudflare Account ID is inserted into API base');

$cohereCalls=[];
$cohere=new \EnixExtension\AiContentCenter\CohereClient(['api_key'=>'co-key','api_base'=>'https://api.cohere.com','planner_model'=>'command-test','max_attempts'=>1],function(string$m,string$u,?array$p,array$h)use(&$cohereCalls):array{$cohereCalls[]=compact('m','u','p','h');if($m==='GET')return['status'=>200,'body'=>json_encode(['models'=>[['name'=>'command-test','endpoints'=>['chat'],'context_length'=>128000]]])];return['status'=>200,'body'=>json_encode(['id'=>'co-1','model'=>'command-test','message'=>['content'=>[['type'=>'text','text'=>'OK']]],'finish_reason'=>'COMPLETE','usage'=>['tokens'=>['input_tokens'=>4,'output_tokens'=>1]]])];});
$cr=$cohere->testConnection();hub_assert(($cr['text']??'')==='OK','Cohere v2 response parsed');hub_assert(($cohereCalls[0]['h']['Authorization']??'')==='Bearer co-key','Cohere Bearer auth used');

$anthropicCalls=[];
$anthropic=new \EnixExtension\AiContentCenter\AnthropicClient(['api_key'=>'ant-key','api_base'=>'https://api.anthropic.com/v1','planner_model'=>'claude-test','max_attempts'=>1],function(string$m,string$u,?array$p,array$h)use(&$anthropicCalls):array{$anthropicCalls[]=compact('m','u','p','h');if($m==='GET')return['status'=>200,'body'=>json_encode(['data'=>[['id'=>'claude-test','display_name'=>'Claude Test']]])];return['status'=>200,'body'=>json_encode(['id'=>'msg-1','model'=>'claude-test','content'=>[['type'=>'text','text'=>'OK']],'stop_reason'=>'end_turn','usage'=>['input_tokens'=>4,'output_tokens'=>1]])];});
$ar=$anthropic->testConnection();hub_assert(($ar['text']??'')==='OK','Anthropic Messages response parsed');hub_assert(($anthropicCalls[0]['h']['x-api-key']??'')==='ant-key','Anthropic x-api-key auth used');hub_assert(($anthropicCalls[0]['h']['anthropic-version']??'')==='2023-06-01','Anthropic version header used');

$source=(string)file_get_contents($root.'/extensions/vendor/enix_ai_content_center/src/AdminRenderer.php');
hub_assert(str_contains($source,'refresh_provider_models'),'generic model refresh action is present');
hub_assert(str_contains($source,'Provider Hub'),'Provider Hub UI is present');

fwrite(STDOUT,"AI Content Center Provider Hub smoke passed.\n");

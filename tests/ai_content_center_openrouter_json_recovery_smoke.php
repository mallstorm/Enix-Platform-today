<?php
declare(strict_types=1);
$root=dirname(__DIR__);
define('ROOT_DIR',$root); define('DATA_DIR',$root.'/data'); define('CORE_DIR',$root.'/core'); define('CACHE_DIR',$root.'/cache'); define('UPLOADS_DIR',$root.'/uploads');
require_once CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root.'/extensions/vendor/enix_ai_content_center/src/OpenRouterClient.php';
require_once $root.'/extensions/vendor/enix_ai_content_center/src/PromptLibrary.php';

function jr_assert(bool $ok,string $message): void { if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);} fwrite(STDOUT,"OK: $message\n"); }
function brief_payload(string $title='Тест'): array { return [
    'working_title'=>$title,'goal'=>'Подготовить материал','audience'=>'Покупатели','search_intent'=>'Информационный',
    'reader_problem'=>'Выбор роутера','key_answer'=>'Сравнить требования','unique_value'=>'Практические критерии',
    'main_points'=>['Стандарт Wi-Fi'],'mandatory_questions'=>['Что выбрать?'],'required_facts'=>[],
    'risks'=>[],'cta'=>'Проверить требования','recommended_words'=>1200,
]; }
function response(array|string $content,string $model='nvidia/nemotron-reasoning:free'): array {
    if(is_array($content))$content=json_encode($content,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    return ['status'=>200,'headers'=>[],'body'=>json_encode([
        'id'=>'gen-'.bin2hex(random_bytes(2)),'model'=>$model,
        'choices'=>[['message'=>['role'=>'assistant','content'=>$content],'finish_reason'=>'stop','native_finish_reason'=>'stop']],
        'usage'=>['prompt_tokens'=>10,'completion_tokens'=>20,'total_tokens'=>30],
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];
}
$settings=['api_key'=>'test-key','writer_model'=>'nvidia/nemotron-reasoning:free','openrouter_auto_fallback_enabled'=>false,'max_attempts'=>1,'openrouter_structured_recovery_attempts'=>2];
$schema=\EnixExtension\AiContentCenter\PromptLibrary::briefSchema();

// 1. Local healing: think block + prose + markdown + trailing comma.
$calls=[];
$transport=function(string $method,string $url,?array $payload,array $headers)use(&$calls):array{
    $calls[]=$payload;
    $json=json_encode(brief_payload('Локально исправлено'),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $json=preg_replace('/}$/',',}',$json);
    return response("<think>служебные рассуждения</think>\nВот результат:\n```json\n{$json}\n```");
};
$client=new \EnixExtension\AiContentCenter\OpenRouterClient($settings,$transport);
$r=$client->interact('Сформируй бриф',['model'=>$settings['writer_model'],'schema'=>$schema,'schema_name'=>'brief']);
jr_assert(($r['json']['working_title']??'')==='Локально исправлено','malformed JSON is repaired locally');
jr_assert(($r['structured_recovery_count']??-1)===0,'local repair does not make an extra request');
jr_assert(($r['json_repaired']??false)===true,'local repair is recorded');
jr_assert(($calls[0]['provider']['require_parameters']??false)===true,'structured request requires parameter-compatible endpoint');
jr_assert(($calls[0]['reasoning']['exclude']??false)===true,'reasoning is excluded from JSON content');
$pluginIds=array_map(static fn($p)=>(string)($p['id']??''),(array)($calls[0]['plugins']??[]));
jr_assert(in_array('response-healing',$pluginIds,true),'OpenRouter response-healing plugin is enabled');

// 2. Invalid first response is regenerated through json_object.
$calls=[];$n=0;
$transport=function(string $method,string $url,?array $payload,array $headers)use(&$calls,&$n):array{
    $calls[]=$payload;$n++;
    if($n===1)return response('<think>long reasoning</think>not-json');
    return response(brief_payload('Повтор JSON object'),'openrouter/free');
};
$client=new \EnixExtension\AiContentCenter\OpenRouterClient($settings,$transport);
$r=$client->interact('Сформируй бриф',['model'=>$settings['writer_model'],'schema'=>$schema,'schema_name'=>'brief']);
jr_assert(($r['json']['working_title']??'')==='Повтор JSON object','invalid JSON is regenerated');
jr_assert(($r['structured_recovery_count']??0)===1,'one structured recovery attempt is recorded');
jr_assert(($r['structured_mode']??'')==='json_object','first recovery downgrades to json_object');
jr_assert(($calls[1]['response_format']['type']??'')==='json_object','recovery request uses json_object');

// 3. Schema-invalid JSON + json_object HTTP 400 falls back to prompt-only JSON and rotates models.
$calls=[];$n=0;
$settings3=array_replace($settings,['fallback_model'=>'openrouter/free','openrouter_auto_fallback_enabled'=>true,'openrouter_fallback_models_limit'=>2]);
$transport=function(string $method,string $url,?array $payload,array $headers)use(&$calls,&$n):array{
    $calls[]=$payload;$n++;
    if($n===1)return response(['working_title'=>'Неполный']);
    if($n===2)return ['status'=>400,'headers'=>[],'body'=>json_encode(['error'=>['message'=>'response_format is not supported']])];
    return response(brief_payload('Prompt fallback'),'openrouter/free');
};
$client=new \EnixExtension\AiContentCenter\OpenRouterClient($settings3,$transport);
$r=$client->interact('Сформируй бриф',['model'=>$settings3['writer_model'],'schema'=>$schema,'schema_name'=>'brief']);
jr_assert(($r['json']['working_title']??'')==='Prompt fallback','prompt-only recovery returns valid schema data');
jr_assert(($r['structured_recovery_count']??0)===2,'second recovery mode is recorded');
jr_assert(($r['structured_mode']??'')==='prompt','last recovery uses strict prompt mode');
jr_assert(!isset($calls[2]['response_format']),'prompt-only recovery removes response_format');
$models=(array)($calls[2]['models']??[$calls[2]['model']??'']);
jr_assert(($models[0]??'')==='openrouter/free','failed model is rotated behind fallback');
jr_assert(count($models)<=3,'recovery still respects OpenRouter three-model limit');


// 4. Initial json_schema HTTP 400 is downgraded before the pipeline fails.
$calls=[];$n=0;
$transport=function(string $method,string $url,?array $payload,array $headers)use(&$calls,&$n):array{
    $calls[]=$payload;$n++;
    if($n===1)return ['status'=>400,'headers'=>[],'body'=>json_encode(['error'=>['message'=>'json_schema response_format is not supported']])];
    return response(brief_payload('Transport downgrade'),'openrouter/free');
};
$client=new \EnixExtension\AiContentCenter\OpenRouterClient($settings,$transport);
$r=$client->interact('Сформируй бриф',['model'=>$settings['writer_model'],'schema'=>$schema,'schema_name'=>'brief']);
jr_assert(($r['json']['working_title']??'')==='Transport downgrade','HTTP 400 structured parameter error is downgraded');
jr_assert(($r['structured_mode']??'')==='json_object','transport downgrade is reported as json_object');
jr_assert(($calls[1]['response_format']['type']??'')==='json_object','second transport request uses json_object');

fwrite(STDOUT,"AI Content Center OpenRouter JSON recovery smoke passed.\n");

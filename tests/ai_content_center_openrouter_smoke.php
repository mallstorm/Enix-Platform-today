<?php
declare(strict_types=1);
$root=dirname(__DIR__);
define('ROOT_DIR',$root); define('DATA_DIR',$root.'/data'); define('CORE_DIR',$root.'/core'); define('CACHE_DIR',$root.'/cache'); define('UPLOADS_DIR',$root.'/uploads');
require_once CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root.'/extensions/vendor/enix_ai_content_center/src/EnixAiContentCenterExtension.php';

function or_assert(bool $ok,string $message): void { if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);} fwrite(STDOUT,"OK: $message\n"); }

$calls=[];
$transport=function(string $method,string $url,?array $payload,array $headers) use (&$calls): array {
    $calls[]=compact('method','url','payload','headers');
    if ($method==='GET') {
        return ['status'=>200,'body'=>json_encode(['data'=>[
            ['id'=>'qwen/qwen3-30b-a3b:free','name'=>'Qwen 3 30B Free','context_length'=>131072,'pricing'=>['prompt'=>'0','completion'=>'0'],'supported_parameters'=>['response_format','tools'],'architecture'=>['modality'=>'text->text','input_modalities'=>['text'],'output_modalities'=>['text']]],
            ['id'=>'anthropic/claude-paid','name'=>'Claude Paid','context_length'=>200000,'pricing'=>['prompt'=>'0.000003','completion'=>'0.000015'],'supported_parameters'=>['tools'],'architecture'=>['modality'=>'text->text','input_modalities'=>['text'],'output_modalities'=>['text']]],
            ['id'=>'vendor/image-model','architecture'=>['modality'=>'text->image','output_modalities'=>['image']]],
        ]])];
    }
    $hasSchema=isset($payload['response_format']['json_schema']['schema']);
    $content=$hasSchema ? '{"ok":true,"message":"OpenRouter API доступен"}' : 'OK';
    return ['status'=>200,'body'=>json_encode([
        'id'=>'gen-test','model'=>$payload['model'] ?? 'openrouter/free',
        'choices'=>[['message'=>['role'=>'assistant','content'=>$content,'annotations'=>[[
            'type'=>'url_citation','url_citation'=>['url'=>'https://example.com/source','title'=>'Source','content'=>'Snippet']
        ]]]]],
        'usage'=>['prompt_tokens'=>11,'completion_tokens'=>7,'total_tokens'=>18]
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];
};
$settings=[
    'provider'=>'openrouter','api_key'=>'sk-or-test','api_base'=>'https://openrouter.invalid/api/v1',
    'planner_model'=>'openrouter/free','writer_model'=>'openrouter/free','critic_model'=>'openrouter/free',
    'grounding_enabled'=>true,'openrouter_web_max_results'=>4,'max_attempts'=>1,'request_timeout'=>20,
    'openrouter_site_url'=>'https://example.org','openrouter_app_title'=>'Enix Test'
];
$client=new \EnixExtension\AiContentCenter\OpenRouterClient($settings,$transport);
$result=$client->interact('Верни JSON',[ 'model'=>'openrouter/free','schema'=>[
    'type'=>'object','properties'=>['ok'=>['type'=>'boolean'],'message'=>['type'=>'string']],
    'required'=>['ok','message'],'additionalProperties'=>false,
], 'tools'=>[['type'=>'google_search']] ]);
or_assert(($result['json']['ok'] ?? false)===true,'structured OpenRouter JSON parsed');
or_assert(($calls[0]['headers']['Authorization'] ?? '')==='Bearer sk-or-test','OpenRouter key stays in Bearer header');
or_assert(($calls[0]['headers']['HTTP-Referer'] ?? '')==='https://example.org','optional site attribution header sent');
or_assert(isset($calls[0]['payload']['response_format']['json_schema']['schema']),'OpenRouter JSON Schema sent');
$pluginIds=array_column((array)($calls[0]['payload']['plugins'] ?? []),'id');
or_assert(in_array('response-healing',$pluginIds,true),'response healing enabled for structured output');
or_assert(in_array('web',$pluginIds,true),'Google-search stage mapped to OpenRouter web plugin');
or_assert(count($result['sources'] ?? [])===1,'OpenRouter URL citations normalized');
or_assert((int)($result['usage']['total_tokens'] ?? 0)===18,'OpenRouter usage normalized');
$models=$client->listAvailableTextModels();
or_assert(in_array('qwen/qwen3-30b-a3b:free',$models,true),'models endpoint keeps free text model');
or_assert(in_array('anthropic/claude-paid',$models,true),'models endpoint keeps paid text model');
or_assert(!in_array('vendor/image-model',$models,true),'models endpoint filters non-text models');
$catalog=$client->listAvailableModelCatalog();
$byId=[]; foreach($catalog as $row){$byId[$row['id']]=$row;}
or_assert(!empty($byId['qwen/qwen3-30b-a3b:free']['free']),'catalog marks zero-price model as free');
or_assert(empty($byId['anthropic/claude-paid']['free']),'catalog marks priced model as paid');
or_assert((int)$byId['qwen/qwen3-30b-a3b:free']['context_length']===131072,'catalog preserves context length');
or_assert(abs((float)$byId['anthropic/claude-paid']['completion_per_million']-15.0)<0.0001,'catalog converts completion price to per-million tokens');
or_assert(!empty($byId['qwen/qwen3-30b-a3b:free']['supports_structured']),'catalog detects structured output support');

$tmp=sys_get_temp_dir().'/enix-or-vault-'.bin2hex(random_bytes(4));
@mkdir($tmp.'/data/keys',0700,true);
$vault=new \EnixExtension\AiContentCenter\AiContentSecretVault($tmp);
$vault->save([
    'provider'=>'openrouter','openrouter_writer_model'=>'openrouter/free','openrouter_planner_model'=>'openrouter/free',
    'openrouter_critic_model'=>'openrouter/free','openrouter_web_search_enabled'=>0,
],['openrouter_api_key'=>'sk-or-secret','gemini_api_key'=>'AIza-secret']);
$loaded=$vault->load();
or_assert(($loaded['provider'] ?? '')==='openrouter','OpenRouter selected as active provider');
or_assert(($loaded['api_key'] ?? '')==='sk-or-secret','active provider alias uses OpenRouter key');
or_assert(($loaded['gemini_api_key'] ?? '')==='AIza-secret','Gemini key preserved independently');
$loaded=$vault->save(['provider'=>'gemini']);
or_assert(($loaded['api_key'] ?? '')==='AIza-secret','switching provider restores Gemini key');
or_assert(($loaded['openrouter_api_key'] ?? '')==='sk-or-secret','switching provider does not erase OpenRouter key');

// Regression: password fields are empty after rendering but are still submitted by the browser.
// Empty submitted secret fields must preserve both already stored provider keys.
$loaded=$vault->save([
    'provider'=>'openrouter',
    'openrouter_api_key'=>'',
    'gemini_api_key'=>'',
    'openrouter_writer_model'=>'openrouter/free',
],['openrouter_api_key'=>'','gemini_api_key'=>'']);
or_assert(($loaded['openrouter_api_key'] ?? '')==='sk-or-secret','blank OpenRouter password field preserves stored key');
or_assert(($loaded['gemini_api_key'] ?? '')==='AIza-secret','blank Gemini password field preserves stored key');

$loaded=$vault->save(['provider'=>'openrouter']);
$factory=\EnixExtension\AiContentCenter\AiProviderFactory::create($loaded);
or_assert($factory instanceof \EnixExtension\AiContentCenter\OpenRouterClient,'provider factory creates OpenRouter client');

fwrite(STDOUT,"AI Content Center OpenRouter smoke passed.\n");

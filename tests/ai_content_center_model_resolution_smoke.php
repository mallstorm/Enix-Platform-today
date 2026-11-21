<?php
require_once __DIR__ . '/../extensions/vendor/enix_ai_content_center/src/GeminiInteractionsClient.php';
require_once __DIR__ . '/../extensions/vendor/enix_ai_content_center/src/AiContentSecretVault.php';

use EnixExtension\AiContentCenter\GeminiInteractionsClient;
use EnixExtension\AiContentCenter\AiContentSecretVault;

function assertTrue(bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}

$calls=[];
$transport=function(string $method,string $url,?array $payload,array $headers) use (&$calls): array {
    $calls[]=['method'=>$method,'url'=>$url,'payload'=>$payload];
    if ($method==='GET' && str_contains($url,'/models?')) {
        return ['status'=>200,'body'=>json_encode(['models'=>[
            ['name'=>'models/gemini-3.5-flash','supportedGenerationMethods'=>['generateContent','countTokens']],
            ['name'=>'models/gemini-3.5-flash-lite','supportedGenerationMethods'=>['generateContent']],
            ['name'=>'models/gemini-3.1-flash-image','supportedGenerationMethods'=>['generateContent']],
            ['name'=>'models/gemini-embedding-2','supportedGenerationMethods'=>['embedContent']],
        ]])];
    }
    if (($payload['model'] ?? '')==='gemini-3.6-flash') {
        return ['status'=>404,'body'=>json_encode(['error'=>['message'=>'This model is no longer available to new users.']])];
    }
    if (($payload['model'] ?? '')==='gemini-3.5-flash') {
        return ['status'=>200,'body'=>json_encode([
            'id'=>'test-interaction',
            'model'=>'models/gemini-3.5-flash',
            'output_text'=>'{"ok":true,"message":"Gemini API доступен"}',
            'usage'=>['input_tokens'=>5,'output_tokens'=>8,'total_tokens'=>13],
        ],JSON_UNESCAPED_UNICODE)];
    }
    return ['status'=>500,'body'=>json_encode(['error'=>['message'=>'unexpected model']])];
};

$client=new GeminiInteractionsClient([
    'api_key'=>'test-key',
    'api_base'=>'https://example.invalid/v1beta',
    'planner_model'=>'gemini-2.5-flash',
    'writer_model'=>'gemini-2.5-flash',
    'max_attempts'=>1,
],$transport);
$result=$client->testConnection();
assertTrue(($result['json']['ok'] ?? false)===true,'structured response should be decoded');
assertTrue(($result['model'] ?? '')==='gemini-3.5-flash','available model should be selected');
assertTrue(!empty($result['auto_model_switch']),'switch flag should be set');
assertTrue(($result['requested_model'] ?? '')==='gemini-2.5-flash','original model should be retained for diagnostics');
assertTrue(count($calls)===3,'expected failed interaction, model discovery, successful retry');
assertTrue($calls[0]['payload']['model']==='gemini-3.6-flash','legacy model should proactively upgrade');
assertTrue($calls[1]['method']==='GET','second call should list models');
assertTrue($calls[2]['payload']['model']==='gemini-3.5-flash','retry should use discovered stable text model');

$root=sys_get_temp_dir().'/enix-aicc-model-'.bin2hex(random_bytes(4));
@mkdir($root.'/data/keys',0777,true);
$vault=new AiContentSecretVault($root);
$vault->save([
    'planner_model'=>'gemini-2.5-flash',
    'writer_model'=>'gemini-2.5-flash',
    'critic_model'=>'gemini-2.5-flash',
    'fallback_model'=>'gemini-2.5-flash-lite',
    'grounding_enabled'=>1,
],'AIza-test');
$loaded=$vault->load();
assertTrue($loaded['planner_model']==='gemini-3.6-flash','planner legacy default should migrate');
assertTrue($loaded['writer_model']==='gemini-3.6-flash','writer legacy default should migrate');
assertTrue($loaded['critic_model']==='gemini-3.6-flash','critic legacy default should migrate');
assertTrue($loaded['fallback_model']==='gemini-3.5-flash-lite','fallback legacy default should migrate');

fwrite(STDOUT,"OK: model discovery and legacy migration passed\n");

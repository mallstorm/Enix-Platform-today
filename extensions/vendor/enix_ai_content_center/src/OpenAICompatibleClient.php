<?php
namespace EnixExtension\AiContentCenter;

require_once __DIR__.'/AiProviderClientInterface.php';
require_once __DIR__.'/AiProviderApiException.php';
require_once __DIR__.'/ProviderRegistry.php';

use RuntimeException;
use Throwable;

final class OpenAICompatibleClient implements AiProviderClientInterface
{
    private array $settings;
    /** @var callable|null */
    private $transport;
    private ?array $catalogCache=null;

    public function __construct(array $settings, ?callable $transport=null)
    {
        $this->settings=$settings;
        $this->transport=$transport;
    }

    public function providerId(): string { return ProviderRegistry::normalize((string)($this->settings['provider'] ?? 'custom')); }
    public function providerTitle(): string { return (string)($this->settings['provider_title'] ?? ProviderRegistry::title($this->providerId())); }

    public function interact(string $input,array $options=[]): array
    {
        $apiKey=trim((string)($this->settings['api_key'] ?? ''));
        if ($apiKey==='') { throw new RuntimeException($this->providerTitle().' API key не настроен.'); }
        $base=$this->apiBase();
        if ($base==='') { throw new RuntimeException('Для '.$this->providerTitle().' не задан API base URL.'); }

        $requested=trim((string)($options['model'] ?? $this->settings['writer_model'] ?? ''));
        $model=$requested!==''?$requested:$this->resolveModel($apiKey,[]);
        if ($model==='') { throw new RuntimeException('Не выбрана модель '.$this->providerTitle().'. Обновите каталог моделей и назначьте модель.'); }

        $system=trim((string)($options['system'] ?? ''));
        $messages=[];
        if ($system!=='') { $messages[]=['role'=>'system','content'=>$system]; }
        $messages[]=['role'=>'user','content'=>$input];
        $baseMessages=$messages;
        $hasSchema=!empty($options['schema']) && is_array($options['schema']);
        $maxOutput=max(256,min(65536,(int)($options['max_output_tokens'] ?? $this->settings['writer_max_output_tokens'] ?? 4500)));
        $maxContinuations=max(0,min(5,(int)($options['max_continuations'] ?? $this->settings['max_continuations'] ?? 3)));
        $tailChars=max(1000,min(16000,(int)($options['continuation_tail_chars'] ?? $this->settings['continuation_tail_chars'] ?? 6000)));

        $payload=['model'=>$model,'messages'=>$messages,'stream'=>false];
        $tokenParam=(string)($this->settings['max_tokens_parameter'] ?? 'max_tokens');
        $payload[$tokenParam]=$maxOutput;
        if ($hasSchema) { $this->applyStructuredFormat($payload,(array)$options['schema'],(string)($options['schema_name'] ?? 'aicc_response'),'schema'); }

        $started=microtime(true);
        $assembled=''; $usage=['input_tokens'=>0,'output_tokens'=>0,'total_tokens'=>0];
        $raw=[]; $ids=[]; $continuations=0; $finish=''; $actualModel=$model; $schemaMode=$hasSchema?'schema':'none';
        $fallbackCandidates=$this->modelCandidates($model);

        while (true) {
            try {
                $response=$this->requestWithModelFallback($payload,$apiKey,$fallbackCandidates);
            } catch (AiProviderApiException $e) {
                if (!$hasSchema || $e->getCode()!==400 || $schemaMode==='prompt') { throw $e; }
                if ($schemaMode==='schema') {
                    $schemaMode='json_object';
                    $payload['messages']=$this->schemaPromptMessages($baseMessages,(array)$options['schema']);
                    $this->applyStructuredFormat($payload,(array)$options['schema'],(string)($options['schema_name'] ?? 'aicc_response'),'json_object');
                } else {
                    $schemaMode='prompt';
                    unset($payload['response_format']);
                    $payload['messages']=$this->schemaPromptMessages($baseMessages,(array)$options['schema']);
                }
                continue;
            }
            $body=(array)$response['json']; $raw[]=$body;
            $choice=(array)($body['choices'][0] ?? []);
            $message=(array)($choice['message'] ?? []);
            $part=$this->extractText($message);
            $before=$this->length($assembled);
            $assembled=$assembled===''?$part:$this->mergeContinuation($assembled,$part);
            if (!$hasSchema && $continuations>0 && $this->length($assembled)<=$before+10) {
                throw new RuntimeException($this->providerTitle().' не добавил нового текста при продолжении.');
            }
            $usage=$this->addUsage($usage,$this->extractUsage($body));
            $actualModel=trim((string)($body['model'] ?? $response['model'] ?? $model)) ?: $model;
            $id=trim((string)($body['id'] ?? '')); if ($id!=='') { $ids[]=$id; }
            $finish=strtolower(trim((string)($choice['finish_reason'] ?? $choice['stop_reason'] ?? '')));
            if (!$this->isLengthFinish($finish)) { break; }
            if ($continuations >= $maxContinuations) {
                throw new RuntimeException($this->providerTitle().' оборвал ответ по лимиту токенов после '.($continuations+1).' частей.');
            }
            $continuations++;
            if ($hasSchema) {
                $maxOutput=min(65536,max($maxOutput+1024,$maxOutput*2));
                unset($payload['max_tokens'],$payload['max_completion_tokens']);
                $payload[$tokenParam]=$maxOutput;
                $payload['messages']=$this->schemaPromptMessages($baseMessages,(array)$options['schema'],true);
                $assembled='';
            } else {
                $tail=$this->tail($assembled,$tailChars);
                $payload['messages']=$baseMessages;
                $payload['messages'][]=['role'=>'assistant','content'=>$tail];
                $payload['messages'][]=['role'=>'user','content'=>'Продолжи строго с места остановки. Не повторяй уже написанный текст и не начинай заново. Заверши весь запрошенный материал.'];
            }
        }

        $json=$hasSchema?$this->decodeJson($assembled):null;
        return [
            'provider'=>$this->providerId(),'text'=>$assembled,'json'=>$json,'model'=>$actualModel,'requested_model'=>$requested,
            'auto_model_switch'=>$actualModel!==$model,'model_switch_reason'=>$actualModel!==$model?'provider_model_fallback':'',
            'fallback_used'=>$actualModel!==$model,'interaction_id'=>implode(',',$ids),'usage'=>$usage,'sources'=>[],
            'duration_ms'=>(int)round((microtime(true)-$started)*1000),'finish_reason'=>$finish,
            'continuation_count'=>$continuations,'request_count'=>count($raw),'max_output_tokens'=>$maxOutput,
            'truncated'=>false,'raw'=>end($raw) ?: [],'raw_responses'=>$raw,'structured_mode'=>$schemaMode,
        ];
    }

    public function testConnection(): array
    {
        return $this->interact('Ответь одним коротким словом: OK',['model'=>(string)($this->settings['test_model'] ?? $this->settings['planner_model'] ?? '')]);
    }

    public function listAvailableTextModels(): array
    {
        return array_values(array_map(static fn(array $m): string=>(string)$m['id'],$this->listAvailableModelCatalog()));
    }

    public function listAvailableModelCatalog(): array
    {
        if ($this->catalogCache!==null) { return $this->catalogCache; }
        $apiKey=trim((string)($this->settings['api_key'] ?? ''));
        if ($apiKey==='') { throw new RuntimeException($this->providerTitle().' API key не настроен.'); }
        $modelsPath=(string)($this->settings['models_path'] ?? '/models');
        if ($modelsPath==='cloudflare-search') {
            $account=rawurlencode(trim((string)($this->settings['account_id'] ?? '')));
            if ($account==='') { throw new RuntimeException('Для Cloudflare Workers AI требуется Account ID.'); }
            $modelsPath='https://api.cloudflare.com/client/v4/accounts/'.$account.'/ai/models/search?task=text-generation';
        }
        $result=$this->request('GET',$modelsPath,null,$apiKey);
        $rows=(array)($result['json']['data'] ?? $result['json']['models'] ?? $result['json']['result'] ?? []);
        $models=[];
        foreach ($rows as $item) {
            if (is_string($item)) { $item=['id'=>$item]; }
            if (!is_array($item)) { continue; }
            $id=trim((string)($item['id'] ?? $item['name'] ?? ''));
            if ($id==='' || preg_match('/(?:embedding|image|video|audio|tts|stt|moderation|rerank)/i',$id)) { continue; }
            $context=(int)($item['context_window'] ?? $item['context_length'] ?? $item['max_model_len'] ?? 0);
            $pricing=(array)($item['pricing'] ?? []);
            $prompt=$this->priceValue($pricing['prompt'] ?? $pricing['input'] ?? 0);
            $completion=$this->priceValue($pricing['completion'] ?? $pricing['output'] ?? 0);
            $free=isset($item['free']) ? !empty($item['free']) : ($prompt===0.0 && $completion===0.0 && str_contains(strtolower($id),'free'));
            $models[$id]=[
                'id'=>$id,'name'=>trim((string)($item['display_name'] ?? $item['name'] ?? $id)) ?: $id,
                'description'=>trim((string)($item['description'] ?? '')),'free'=>$free,'billing'=>(string)(ProviderRegistry::get($this->providerId())['billing'] ?? 'account'),
                'context_length'=>$context,'prompt_per_million'=>$prompt>0 && $prompt<0.01?$prompt*1000000:$prompt,
                'completion_per_million'=>$completion>0 && $completion<0.01?$completion*1000000:$completion,
                'request_price'=>0.0,'supports_tools'=>$this->detectCapability($item,['tools','tool_call','function_calling']),
                'supports_structured'=>$this->detectCapability($item,['response_format','json_schema','structured_outputs']),
                'supports_images'=>$this->detectCapability($item,['vision','image']), 'supported_parameters'=>(array)($item['supported_parameters'] ?? []),
            ];
        }
        $models=array_values($models);
        usort($models,static fn(array $a,array $b): int=>strcasecmp((string)$a['name'],(string)$b['name']));
        $this->catalogCache=$models;
        return $models;
    }

    /** @return array{json:array,model:string} */
    private function requestWithModelFallback(array &$payload,string $apiKey,array $candidates): array
    {
        $last=null;
        foreach ($candidates as $candidate) {
            $payload['model']=$candidate;
            try {
                $result=$this->request('POST',(string)($this->settings['chat_path'] ?? '/chat/completions'),$payload,$apiKey);
                return ['json'=>(array)$result['json'],'model'=>$candidate];
            } catch (AiProviderApiException $e) {
                $last=$e;
                if (!in_array((int)$e->getCode(),[404,408,409,429,500,502,503,504],true)) { throw $e; }
            }
        }
        if ($last) { throw $last; }
        throw new RuntimeException('Нет доступной модели '.$this->providerTitle().'.');
    }

    /** @return array<int,string> */
    private function modelCandidates(string $primary): array
    {
        $out=[]; $add=static function(string $m) use (&$out): void { $m=trim($m); if ($m!==''&&!in_array($m,$out,true)){$out[]=$m;} };
        $add($primary); $add((string)($this->settings['fallback_model'] ?? ''));
        return $out;
    }

    private function resolveModel(string $apiKey,array $exclude): string
    {
        try {
            foreach ($this->listAvailableModelCatalog() as $row) {
                $id=(string)($row['id'] ?? ''); if ($id!==''&&!in_array($id,$exclude,true)) { return $id; }
            }
        } catch (Throwable) {}
        return '';
    }

    private function applyStructuredFormat(array &$payload,array $schema,string $name,string $mode): void
    {
        unset($payload['response_format']);
        if ($mode==='schema') {
            $payload['response_format']=['type'=>'json_schema','json_schema'=>['name'=>$this->schemaName($name),'strict'=>true,'schema'=>$schema]];
        } elseif ($mode==='json_object') {
            $payload['response_format']=['type'=>'json_object'];
        }
    }

    private function schemaPromptMessages(array $base,array $schema,bool $retry=false): array
    {
        $base[]=['role'=>'user','content'=>($retry?'Предыдущий JSON оборвался. ':'').'Верни только ПОЛНЫЙ валидный JSON без Markdown, соответствующий этой JSON Schema: '.json_encode($schema,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];
        return $base;
    }

    private function request(string $method,string $path,?array $payload,string $apiKey): array
    {
        $url=preg_match('#^https?://#i',$path)?$path:$this->apiBase().$path;
        $headers=$this->headers($apiKey);
        $attempts=max(1,min(5,(int)($this->settings['max_attempts'] ?? 3)));
        $last=null;
        for($attempt=1;$attempt<=$attempts;$attempt++) {
            try {
                $response=$this->transport ? ($this->transport)($method,$url,$payload,$headers) : $this->http($method,$url,$payload,$headers);
                $status=(int)($response['status'] ?? 0); $body=(string)($response['body'] ?? ''); $decoded=json_decode($body,true);
                if($status>=200&&$status<300&&is_array($decoded)&&empty($decoded['error'])) { return ['json'=>$decoded,'headers'=>(array)($response['headers'] ?? [])]; }
                $retryAfter=$this->retryAfter((array)($response['headers'] ?? []));
                $message=$this->errorMessage($status,$decoded,$body,$retryAfter);
                $exception=new AiProviderApiException($message,$status,$this->providerId(),(string)($decoded['error']['type'] ?? ''),(string)($decoded['error']['code'] ?? ''),$retryAfter);
                if(($status===429||$status>=500)&&$attempt<$attempts) { $wait=$retryAfter>0?min(10,$retryAfter):min(8,2**($attempt-1)); if($wait>0)usleep($wait*1000000+random_int(0,150000)); continue; }
                throw $exception;
            } catch(Throwable $e) {
                $last=$e; $code=(int)$e->getCode();
                if(in_array($code,[400,401,402,403,404],true)||$attempt>=$attempts)break;
                usleep(min(8,2**($attempt-1))*1000000+random_int(0,150000));
            }
        }
        if($last instanceof AiProviderApiException) { throw $last; }
        throw new AiProviderApiException($this->providerTitle().' API недоступен: '.($last?->getMessage() ?? 'неизвестная ошибка'),(int)($last?->getCode() ?? 0),$this->providerId(),'','',0,$last);
    }

    private function apiBase(): string
    {
        $base=rtrim((string)($this->settings['api_base'] ?? ''),'/');
        if(str_contains($base,'{account_id}')) { $base=ProviderRegistry::resolveApiBase($base,(string)($this->settings['account_id'] ?? '')); }
        return $base;
    }

    private function headers(string $apiKey): array
    {
        $headers=['Authorization'=>'Bearer '.$apiKey,'Content-Type'=>'application/json','Accept'=>'application/json'];
        if($this->providerId()==='custom') {
            $name=trim((string)($this->settings['custom_auth_header'] ?? 'Authorization'));
            $prefix=(string)($this->settings['custom_auth_prefix'] ?? 'Bearer ');
            unset($headers['Authorization']); $headers[$name]=$prefix.$apiKey;
            $extra=json_decode((string)($this->settings['custom_headers_json'] ?? ''),true);
            if(is_array($extra)) foreach($extra as $k=>$v) if(is_string($k)&&is_scalar($v)) $headers[$k]=(string)$v;
        }
        return $headers;
    }

    private function http(string $method,string $url,?array $payload,array $headers): array
    {
        $body=$payload===null?'':(string)json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $timeout=max(20,min(300,(int)($this->settings['request_timeout'] ?? 120)));
        $lines=[]; foreach($headers as $k=>$v)$lines[]=$k.': '.$v;
        if(function_exists('curl_init')) {
            $ch=curl_init($url); $responseHeaders=[];
            $opts=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>$timeout,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_HTTPHEADER=>$lines,CURLOPT_ENCODING=>'',CURLOPT_HEADERFUNCTION=>static function($ch,string $line)use(&$responseHeaders):int{$len=strlen($line);$line=trim($line);if($line!==''&&str_contains($line,':')){[$n,$v]=array_map('trim',explode(':',$line,2));$responseHeaders[strtolower($n)]=$v;}return $len;}];
            if($payload!==null)$opts[CURLOPT_POSTFIELDS]=$body; curl_setopt_array($ch,$opts); $resp=curl_exec($ch);
            if($resp===false){$err=curl_error($ch);curl_close($ch);throw new RuntimeException('HTTP transport: '.$err);} $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
            return ['status'=>$status,'body'=>(string)$resp,'headers'=>$responseHeaders];
        }
        if(!filter_var(ini_get('allow_url_fopen'),FILTER_VALIDATE_BOOL))throw new RuntimeException('Требуется PHP cURL или allow_url_fopen.');
        $opts=['method'=>$method,'timeout'=>$timeout,'ignore_errors'=>true,'header'=>implode("\r\n",$lines)."\r\n"];if($payload!==null)$opts['content']=$body;
        $resp=@file_get_contents($url,false,stream_context_create(['http'=>$opts]));$raw=$http_response_header??[];$status=0;$responseHeaders=[];
        if(isset($raw[0])&&preg_match('/\s(\d{3})\s/',(string)$raw[0],$m))$status=(int)$m[1];
        foreach($raw as $line)if(str_contains((string)$line,':')){[$n,$v]=array_map('trim',explode(':',(string)$line,2));$responseHeaders[strtolower($n)]=$v;}
        if($resp===false&&$status===0)throw new RuntimeException('Не удалось выполнить HTTPS-запрос.');
        return ['status'=>$status,'body'=>(string)$resp,'headers'=>$responseHeaders];
    }

    private function extractText(array $message): string
    {
        $content=$message['content'] ?? '';
        if(is_string($content))$text=trim($content);
        elseif(is_array($content)){ $parts=[];foreach($content as $p){if(is_array($p)&&isset($p['text']))$parts[]=(string)$p['text'];} $text=trim(implode("\n",$parts)); }
        else $text='';
        if($text==='')throw new RuntimeException($this->providerTitle().' не вернул текстовый результат.');
        return $text;
    }
    private function extractUsage(array $body): array { $u=(array)($body['usage']??[]);$i=(int)($u['prompt_tokens']??$u['input_tokens']??0);$o=(int)($u['completion_tokens']??$u['output_tokens']??0);return ['input_tokens'=>$i,'output_tokens'=>$o,'total_tokens'=>(int)($u['total_tokens']??($i+$o))]; }
    private function decodeJson(string $text): array { $clean=trim(preg_replace('/^```(?:json)?\s*|\s*```$/i','',trim($text))??$text);$d=json_decode($clean,true);if(!is_array($d))throw new RuntimeException($this->providerTitle().' нарушил JSON-формат: '.json_last_error_msg());return $d; }
    private function isLengthFinish(string $r): bool { return in_array(strtolower(trim($r)),['length','max_tokens','max_output_tokens','token_limit'],true); }
    private function addUsage(array $a,array $b): array { foreach(['input_tokens','output_tokens','total_tokens']as$k)$a[$k]=(int)($a[$k]??0)+(int)($b[$k]??0);return $a; }
    private function mergeContinuation(string $a,string $b): string { $a=rtrim($a);$b=ltrim($b);if($a==='')return$b;if($b==='')return$a;$max=min(4000,$this->length($a),$this->length($b));for($n=$max;$n>=24;$n--){if($this->slice($a,-$n)===$this->slice($b,0,$n))return$a.$this->slice($b,$n);}return$a."\n".$b; }
    private function tail(string $v,int $n): string{return$this->length($v)<=$n?$v:$this->slice($v,-$n);} private function length(string $v):int{return function_exists('mb_strlen')?mb_strlen($v,'UTF-8'):strlen($v);} private function slice(string $v,int $s,?int $l=null):string{return function_exists('mb_substr')?(string)mb_substr($v,$s,$l,'UTF-8'):($l===null?(string)substr($v,$s):(string)substr($v,$s,$l));}
    private function retryAfter(array $h): int { $v=trim((string)($h['retry-after']??$h['Retry-After']??''));if($v==='')return 0;if(ctype_digit($v))return max(0,min(86400,(int)$v));$t=strtotime($v);return$t===false?0:max(0,min(86400,$t-time())); }
    private function errorMessage(int $status,mixed $json,string $body,int $retry): string { $raw='';if(is_array($json)){$e=$json['error']??$json;$raw=is_array($e)?(string)($e['message']??$e['detail']??''):(string)$e;}if($raw==='')$raw=trim(substr($body,0,500));$m=$this->providerTitle().' API HTTP '.$status;if($raw!=='')$m.=': '.$raw;if($retry>0)$m.='. Повтор через '.$retry.' сек.';return$m; }
    private function schemaName(string $n):string{return substr(preg_replace('/[^a-zA-Z0-9_-]/','_',$n)?:'aicc_response',0,64);} private function priceValue(mixed $v):float{return is_numeric($v)?max(0.0,(float)$v):0.0;}
    private function detectCapability(array $item,array $needles): bool { $hay=strtolower(json_encode([$item['capabilities']??null,$item['supported_parameters']??null,$item['features']??null],JSON_UNESCAPED_SLASHES)?:'');foreach($needles as$n)if(str_contains($hay,strtolower($n)))return true;return false; }
}

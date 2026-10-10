<?php
namespace EnixExtension\AiContentCenter;

require_once __DIR__ . '/AiProviderClientInterface.php';
require_once __DIR__ . '/AiProviderApiException.php';

use RuntimeException;
use Throwable;

final class OpenRouterApiException extends AiProviderApiException
{
    public function __construct(string $message,int $statusCode=0,string $errorType='',string $providerCode='',int $retryAfterSeconds=0,?Throwable $previous=null)
    { parent::__construct($message,$statusCode,'openrouter',$errorType,$providerCode,$retryAfterSeconds,$previous); }
}

final class OpenRouterClient implements AiProviderClientInterface
{
    private const MAX_ROUTING_MODELS = 3;

    private array $settings;
    /** @var callable|null */
    private $transport;
    /** @var array<int,string>|null */
    private ?array $availableModelCache = null;
    /** @var array<int,array<string,mixed>>|null */
    private ?array $availableModelCatalogCache = null;

    public function __construct(array $settings, ?callable $transport = null)
    {
        $this->settings = $settings;
        $this->transport = $transport;
    }

    public function providerId(): string { return 'openrouter'; }
    public function providerTitle(): string { return 'OpenRouter'; }

    public function interact(string $input, array $options = []): array
    {
        $apiKey = trim((string)($this->settings['api_key'] ?? $this->settings['openrouter_api_key'] ?? ''));
        if ($apiKey === '') { throw new RuntimeException('OpenRouter API key не настроен.'); }

        $requestedModel = trim((string)($options['model'] ?? $this->settings['writer_model'] ?? 'openrouter/free'));
        $model = $requestedModel !== '' ? $requestedModel : 'openrouter/free';
        $system = trim((string)($options['system'] ?? ''));
        $baseMessages = array_values(array_filter([
            $system !== '' ? ['role'=>'system','content'=>$system] : null,
            ['role'=>'user','content'=>$input],
        ]));
        $hasSchema = !empty($options['schema']) && is_array($options['schema']);
        $maxOutputTokens = max(256, min(32768, (int)($options['max_output_tokens'] ?? $this->settings['writer_max_output_tokens'] ?? 4500)));
        $maxContinuations = max(0, min(5, (int)($options['max_continuations'] ?? $this->settings['max_continuations'] ?? 3)));
        $tailChars = max(1000, min(16000, (int)($options['continuation_tail_chars'] ?? $this->settings['continuation_tail_chars'] ?? 6000)));
        $structuredRecoveryLimit = max(0, min(3, (int)($options['structured_recovery_attempts'] ?? $this->settings['openrouter_structured_recovery_attempts'] ?? 2)));

        $payload = [
            'model' => $model,
            'messages' => $baseMessages,
            'stream' => false,
            'max_tokens' => $maxOutputTokens,
        ];

        $plugins = [];
        if ($hasSchema) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => $this->schemaName((string)($options['schema_name'] ?? 'aicc_response')),
                    'strict' => true,
                    'schema' => $options['schema'],
                ],
            ];
            $plugins[] = ['id'=>'response-healing'];
            // Reasoning may still be used internally, but must not leak into the JSON body.
            $payload['reasoning'] = ['exclude'=>true];
        }
        if ($this->wantsWebSearch((array)($options['tools'] ?? [])) && !empty($this->settings['grounding_enabled'])) {
            $plugins[] = [
                'id'=>'web',
                'max_results'=>max(1,min(10,(int)($this->settings['openrouter_web_max_results'] ?? 5))),
            ];
        }
        if ($plugins) { $payload['plugins'] = $plugins; }
        $payload['provider'] = ['allow_fallbacks'=>true];
        if ($hasSchema) {
            // Route only through endpoints that support the requested structured parameters.
            $payload['provider']['require_parameters'] = true;
        }
        $routingModels = $this->fallbackModels($apiKey,$model,$hasSchema);
        $this->applyModelRouting($payload,$routingModels);

        $started = microtime(true);
        $assembled = '';
        $usage = ['input_tokens'=>0,'output_tokens'=>0,'total_tokens'=>0];
        $sources = [];
        $rawResponses = [];
        $interactionIds = [];
        $continuationCount = 0;
        $finishReason = '';
        $nativeFinishReason = '';
        $responseModel = $model;
        $activeStructuredMode = $hasSchema ? 'json_schema' : 'none';
        $structuredTransportDowngrades = 0;

        while (true) {
            try {
                [$result,$model,$routingModels] = $this->requestWithModelDiscovery(
                    $payload,$apiKey,$model,$activeStructuredMode!=='prompt' && $hasSchema,$routingModels
                );
            } catch (Throwable $requestError) {
                if (!$hasSchema || !$this->isStructuredParameterError($requestError) || $structuredTransportDowngrades>=2) {
                    throw $requestError;
                }
                $structuredTransportDowngrades++;
                if ($activeStructuredMode==='json_schema') {
                    $activeStructuredMode='json_object';
                    $payload['response_format']=['type'=>'json_object'];
                    $payload['messages']=$baseMessages;
                    $payload['messages'][]=[
                        'role'=>'user',
                        'content'=>'Верни только один полный валидный JSON-объект по указанной в задании структуре. Без Markdown, пояснений и текста до или после JSON.',
                    ];
                    $payload['provider']['require_parameters']=true;
                } else {
                    $activeStructuredMode='prompt';
                    unset($payload['response_format'],$payload['provider']['require_parameters']);
                    $payload['plugins']=array_values(array_filter(
                        (array)($payload['plugins'] ?? []),
                        static fn($plugin): bool=>!is_array($plugin) || (string)($plugin['id'] ?? '')!=='response-healing'
                    ));
                    if (!$payload['plugins']) { unset($payload['plugins']); }
                    $payload['messages']=$baseMessages;
                    $payload['messages'][]=[
                        'role'=>'user',
                        'content'=>'Верни только один полный JSON-объект, строго соответствующий требуемой структуре. Не используй Markdown, code fences, рассуждения или пояснения.',
                    ];
                }
                continue;
            }
            $this->applyModelRouting($payload,$routingModels);
            $body = (array)($result['json'] ?? []);
            $rawResponses[] = $body;
            $choice = (array)($body['choices'][0] ?? []);
            $message = (array)($choice['message'] ?? []);
            $part = $this->extractText($message);
            $beforeLength=$this->length($assembled);
            $assembled = $assembled === '' ? $part : $this->mergeContinuation($assembled,$part);
            if (!$hasSchema && $continuationCount>0 && $this->length($assembled)<=$beforeLength+10) {
                throw new RuntimeException('OpenRouter не добавил нового текста при автопродолжении. Попробуйте другую модель или увеличьте лимит токенов.');
            }
            $usage = $this->addUsage($usage,$this->extractUsage($body));
            foreach ($this->extractSources($message) as $source) {
                $url=(string)($source['url'] ?? '');
                if ($url!=='') { $sources[$url]=$source; }
            }
            $responseModel = trim((string)($body['model'] ?? $model)) ?: $model;
            $interactionId = trim((string)($body['id'] ?? ''));
            if ($interactionId !== '') { $interactionIds[] = $interactionId; }
            $finishReason = strtolower(trim((string)($choice['finish_reason'] ?? '')));
            $nativeFinishReason = strtolower(trim((string)($choice['native_finish_reason'] ?? '')));

            if (!$this->isLengthFinish($finishReason,$nativeFinishReason)) { break; }
            if ($continuationCount >= $maxContinuations) {
                throw new RuntimeException(
                    'OpenRouter оборвал ответ по лимиту токенов после '.($continuationCount+1).' частей. '
                    .'Увеличьте лимит выходных токенов или число автопродолжений.'
                );
            }
            $continuationCount++;

            if ($hasSchema) {
                // A partial JSON document cannot be safely concatenated. Repeat the original request
                // with a larger output allowance and an explicit compactness instruction.
                $maxOutputTokens = min(32768, max($maxOutputTokens + 1024, $maxOutputTokens * 2));
                $payload['max_tokens'] = $maxOutputTokens;
                $payload['messages'] = $baseMessages;
                $payload['messages'][] = [
                    'role'=>'user',
                    'content'=>'Предыдущий JSON-ответ оборвался из-за лимита. Верни заново ПОЛНЫЙ валидный JSON по заданной схеме. Пиши компактно, без пояснений и Markdown.',
                ];
                $assembled = '';
            } else {
                $tail = $this->tail($assembled,$tailChars);
                $payload['messages'] = $baseMessages;
                $payload['messages'][] = ['role'=>'assistant','content'=>$tail];
                $payload['messages'][] = [
                    'role'=>'user',
                    'content'=>'Продолжи строго с места остановки. Не повторяй уже написанный текст, не начинай раздел заново и не добавляй вводных фраз. Заверши текущую мысль и весь запрошенный материал.',
                ];
            }
        }

        $json = null;
        $jsonRepaired = false;
        $structuredRecoveryCount = 0;
        $structuredMode = $activeStructuredMode;
        if ($hasSchema) {
            try {
                $decoded = $this->decodeJsonWithMeta($assembled,(array)$options['schema']);
                $json = $decoded['json'];
                $jsonRepaired = (bool)$decoded['repaired'];
            } catch (RuntimeException $initialJsonError) {
                if ($structuredRecoveryLimit < 1) { throw $initialJsonError; }
                $recovery = $this->recoverStructuredJson(
                    $apiKey,
                    $baseMessages,
                    (array)$options['schema'],
                    $payload,
                    $model,
                    $routingModels,
                    $responseModel,
                    $maxOutputTokens,
                    $structuredRecoveryLimit,
                    $initialJsonError
                );
                $json = $recovery['json'];
                $assembled = $recovery['text'];
                $jsonRepaired = true;
                $structuredRecoveryCount = (int)$recovery['attempts'];
                $structuredMode = (string)$recovery['mode'];
                $usage = $this->addUsage($usage,(array)$recovery['usage']);
                $rawResponses = array_merge($rawResponses,(array)$recovery['raw_responses']);
                $interactionIds = array_merge($interactionIds,(array)$recovery['interaction_ids']);
                $responseModel = (string)$recovery['model'];
                $routingModels = (array)$recovery['routing_models'];
                $finishReason = (string)$recovery['finish_reason'];
                $nativeFinishReason = (string)$recovery['native_finish_reason'];
                $maxOutputTokens = (int)$recovery['max_output_tokens'];
            }
        }
        $isRouterRequest=in_array($requestedModel,['openrouter/free','openrouter/auto'],true);
        $autoSwitched = !$isRouterRequest && $responseModel !== '' && $responseModel !== $requestedModel;

        return [
            'provider' => 'openrouter',
            'text' => $assembled,
            'json' => $json,
            'model' => $responseModel !== '' ? $responseModel : $model,
            'requested_model' => $requestedModel,
            'auto_model_switch' => $autoSwitched,
            'model_switch_reason' => $autoSwitched ? 'openrouter_model_fallback' : '',
            'routing_models' => $routingModels,
            'fallback_used' => $autoSwitched,
            'interaction_id' => implode(',',$interactionIds),
            'usage' => $usage,
            'sources' => array_values($sources),
            'duration_ms' => (int)round((microtime(true)-$started)*1000),
            'finish_reason' => $finishReason !== '' ? $finishReason : $nativeFinishReason,
            'native_finish_reason' => $nativeFinishReason,
            'continuation_count' => $continuationCount,
            'structured_recovery_count' => $structuredRecoveryCount,
            'structured_mode' => $structuredMode,
            'json_repaired' => $jsonRepaired,
            'request_count' => count($rawResponses),
            'max_output_tokens' => $maxOutputTokens,
            'truncated' => false,
            'raw' => end($rawResponses) ?: [],
            'raw_responses' => $rawResponses,
        ];
    }

    public function testConnection(): array
    {
        return $this->interact('Ответь одним коротким словом: OK', [
            'model' => (string)($this->settings['test_model'] ?? $this->settings['planner_model'] ?? 'openrouter/free'),
        ]);
    }

    /** @return array<int,string> */
    public function listAvailableTextModels(): array
    {
        $apiKey = trim((string)($this->settings['api_key'] ?? $this->settings['openrouter_api_key'] ?? ''));
        if ($apiKey === '') { throw new RuntimeException('OpenRouter API key не настроен.'); }
        return $this->availableTextModels($apiKey);
    }

    /**
     * Normalized OpenRouter text model catalog for the admin selector.
     * @return array<int,array<string,mixed>>
     */
    public function listAvailableModelCatalog(): array
    {
        $apiKey = trim((string)($this->settings['api_key'] ?? $this->settings['openrouter_api_key'] ?? ''));
        if ($apiKey === '') { throw new RuntimeException('OpenRouter API key не настроен.'); }
        return $this->availableModelCatalog($apiKey);
    }

    /** @return array{0:array,1:string,2:array<int,string>} */
    private function requestWithModelDiscovery(array $payload,string $apiKey,string $model,bool $hasSchema,array $routingModels): array
    {
        try {
            return [$this->request('POST','/chat/completions',$payload,$apiKey),$model,$routingModels];
        } catch (Throwable $e) {
            if (!$this->isModelUnavailable($e)) { throw $e; }
            $this->availableModelCache=null;
            $this->availableModelCatalogCache=null;
            $replacement=$this->resolveAvailableTextModel($apiKey,[$model],$hasSchema);
            if ($replacement==='' || $replacement===$model) { throw $e; }
            $model=$replacement;
            $routingModels=$this->fallbackModels($apiKey,$model,$hasSchema);
            $this->applyModelRouting($payload,$routingModels);
            return [$this->request('POST','/chat/completions',$payload,$apiKey),$model,$routingModels];
        }
    }

    /** @return array<int,string> */
    private function fallbackModels(string $apiKey,string $primary,bool $hasSchema): array
    {
        $models=[];
        $add=static function(string $model) use (&$models): void {
            $model=trim($model);
            if ($model!=='' && !in_array($model,$models,true)) { $models[]=$model; }
        };
        $add($primary);
        if (empty($this->settings['openrouter_auto_fallback_enabled'])) { return $models; }

        $configured=trim((string)($this->settings['fallback_model'] ?? $this->settings['openrouter_fallback_model'] ?? ''));
        $add($configured);
        $primaryFree=$this->isFreeModelId($primary);
        if (!$primaryFree) { return array_slice($models,0,2); }

        // OpenRouter currently accepts no more than three entries in the `models` array.
        // Reserve one slot for the free router because it can select another available free model.
        $add('openrouter/free');
        foreach (['planner_model','writer_model','critic_model'] as $key) {
            $candidate=trim((string)($this->settings[$key] ?? ''));
            if ($this->isFreeModelId($candidate)) { $add($candidate); }
        }

        $limit=max(2,min(self::MAX_ROUTING_MODELS,(int)($this->settings['openrouter_fallback_models_limit'] ?? self::MAX_ROUTING_MODELS)));
        if (count($models)<$limit) {
            try {
                foreach ($this->availableModelCatalog($apiKey) as $item) {
                    if (empty($item['free'])) { continue; }
                    if ($hasSchema && empty($item['supports_structured'])) { continue; }
                    $id=trim((string)($item['id'] ?? ''));
                    if ($id==='' || $id==='openrouter/auto') { continue; }
                    $add($id);
                    if (count($models)>=$limit) { break; }
                }
            } catch (Throwable $ignored) {
                // Catalog availability must not block the primary generation request.
            }
        }
        return array_slice($models,0,$limit);
    }

    /** @param array<int,string> $models */
    private function applyModelRouting(array &$payload,array $models): void
    {
        $models=array_slice(
            array_values(array_unique(array_values(array_filter(array_map('trim',$models))))),
            0,
            self::MAX_ROUTING_MODELS
        );
        unset($payload['model'],$payload['models']);
        if (count($models)>1) { $payload['models']=$models; }
        else { $payload['model']=$models[0] ?? 'openrouter/free'; }
    }

    private function isFreeModelId(string $model): bool
    {
        $model=strtolower(trim($model));
        return $model==='openrouter/free' || str_ends_with($model,':free');
    }

    private function isLengthFinish(string $finishReason,string $nativeFinishReason): bool
    {
        foreach ([$finishReason,$nativeFinishReason] as $reason) {
            $reason=strtolower(trim($reason));
            if (in_array($reason,['length','max_tokens','max_output_tokens','token_limit'],true)) { return true; }
        }
        return false;
    }

    /** @param array{input_tokens:int,output_tokens:int,total_tokens:int} $total
     *  @param array{input_tokens:int,output_tokens:int,total_tokens:int} $part
     *  @return array{input_tokens:int,output_tokens:int,total_tokens:int}
     */
    private function addUsage(array $total,array $part): array
    {
        $total['input_tokens']=(int)($total['input_tokens'] ?? 0)+(int)($part['input_tokens'] ?? 0);
        $total['output_tokens']=(int)($total['output_tokens'] ?? 0)+(int)($part['output_tokens'] ?? 0);
        $total['total_tokens']=(int)($total['total_tokens'] ?? 0)+(int)($part['total_tokens'] ?? 0);
        return $total;
    }

    private function mergeContinuation(string $existing,string $next): string
    {
        $existing=rtrim($existing);
        $next=ltrim($next);
        if ($existing==='') { return $next; }
        if ($next==='') { return $existing; }

        $max=min(4000,$this->length($existing),$this->length($next));
        for ($length=$max;$length>=24;$length--) {
            $suffix=$this->slice($existing,-$length);
            $prefix=$this->slice($next,0,$length);
            if ($suffix===$prefix) {
                return $existing.$this->slice($next,$length);
            }
        }

        // Models sometimes repeat the final sentence with slightly different leading whitespace.
        $tail=$this->tail($existing,1200);
        $sentences=preg_split('/(?<=[.!?…>])\s+/u',$tail,-1,PREG_SPLIT_NO_EMPTY) ?: [];
        for ($i=count($sentences)-1;$i>=0;$i--) {
            $sentence=trim((string)$sentences[$i]);
            if ($this->length($sentence)<24) { continue; }
            $pos=$this->position($next,$sentence);
            if ($pos===0) { return $existing.$this->slice($next,$this->length($sentence)); }
        }
        return $existing."\n".$next;
    }

    private function tail(string $value,int $chars): string
    {
        return $this->length($value)<=$chars ? $value : $this->slice($value,-$chars);
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value,'UTF-8') : strlen($value);
    }

    private function slice(string $value,int $start,?int $length=null): string
    {
        if (function_exists('mb_substr')) { return (string)mb_substr($value,$start,$length,'UTF-8'); }
        return $length===null ? (string)substr($value,$start) : (string)substr($value,$start,$length);
    }

    private function position(string $haystack,string $needle): int|false
    {
        return function_exists('mb_strpos') ? mb_strpos($haystack,$needle,0,'UTF-8') : strpos($haystack,$needle);
    }

    private function request(string $method, string $path, ?array $payload, string $apiKey): array
    {
        $base = rtrim((string)($this->settings['api_base'] ?? $this->settings['openrouter_api_base'] ?? 'https://openrouter.ai/api/v1'), '/');
        $url = $base . $path;
        $headers = [
            'Authorization'=>'Bearer '.$apiKey,
            'Content-Type'=>'application/json',
            'Accept'=>'application/json',
            'X-OpenRouter-Metadata'=>'enabled',
        ];
        $referer = trim((string)($this->settings['openrouter_site_url'] ?? ''));
        $title = trim((string)($this->settings['openrouter_app_title'] ?? 'Enix AI Content Center'));
        if ($referer !== '') { $headers['HTTP-Referer'] = $referer; }
        if ($title !== '') { $headers['X-OpenRouter-Title'] = $title; }

        $attempts = max(1,min(5,(int)($this->settings['max_attempts'] ?? 3)));
        $inlineRetryCap=max(0,min(15,(int)($this->settings['openrouter_inline_retry_cap_seconds'] ?? 6)));
        $last = null;
        for ($attempt=1;$attempt<=$attempts;$attempt++) {
            try {
                $response = $this->transport
                    ? ($this->transport)($method,$url,$payload,$headers)
                    : $this->http($method,$url,$payload,$headers);
                $status = (int)($response['status'] ?? 0);
                $responseHeaders=(array)($response['headers'] ?? []);
                $retryAfter=$this->retryAfterSeconds($responseHeaders);
                $bodyString=(string)($response['body'] ?? '');
                $decoded = json_decode($bodyString,true);

                if ($status >= 200 && $status < 300 && is_array($decoded) && empty($decoded['error'])) {
                    return ['status'=>$status,'json'=>$decoded,'headers'=>$responseHeaders];
                }
                if ($status >= 200 && $status < 300 && !is_array($decoded)) {
                    throw new OpenRouterApiException('OpenRouter вернул некорректный JSON HTTP-ответ.',$status);
                }

                $details=$this->apiErrorDetails($bodyString,$status,$retryAfter);
                $exception=new OpenRouterApiException(
                    $details['message'],$status,$details['error_type'],$details['provider_code'],$retryAfter
                );
                $retryable=in_array($status,[408,409,429,502,503],true) || $status>=500;
                if ($retryable && $attempt<$attempts) {
                    if ($retryAfter>$inlineRetryCap && $inlineRetryCap>0) { throw $exception; }
                    $wait=$retryAfter>0 ? $retryAfter : min($inlineRetryCap,max(1,(int)(2 ** ($attempt-1))));
                    if ($wait>0) { usleep($wait*1000000 + random_int(0,180000)); }
                    continue;
                }
                throw $exception;
            } catch (Throwable $e) {
                $last=$e;
                $code=(int)$e->getCode();
                if ($e instanceof OpenRouterApiException && $e->retryAfterSeconds>$inlineRetryCap && $inlineRetryCap>0) { break; }
                if (in_array($code,[400,401,402,403,404],true) || $attempt>=$attempts) { break; }
                $wait=min($inlineRetryCap,max(1,(int)(2 ** ($attempt-1))));
                if ($wait>0) { usleep($wait*1000000 + random_int(0,180000)); }
            }
        }
        if ($last instanceof OpenRouterApiException) {
            throw new OpenRouterApiException(
                'OpenRouter API недоступен: '.$last->getMessage(),
                (int)$last->getCode(),$last->errorType,$last->providerCode,$last->retryAfterSeconds,$last
            );
        }
        throw new RuntimeException('OpenRouter API недоступен: '.($last?->getMessage() ?? 'неизвестная ошибка'),(int)($last?->getCode() ?? 0),$last);
    }

    private function http(string $method,string $url,?array $payload,array $headers): array
    {
        $body=$payload===null?'':(string)json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $timeout=max(20,min(300,(int)($this->settings['request_timeout'] ?? 120)));
        $headerLines=[];
        foreach ($headers as $name=>$value) { $headerLines[]=$name.': '.$value; }
        if (function_exists('curl_init')) {
            $ch=curl_init($url);
            $responseHeaders=[];
            $opts=[
                CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>$timeout,
                CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_HTTPHEADER=>$headerLines,CURLOPT_ENCODING=>'',
                CURLOPT_HEADERFUNCTION=>static function($curl,string $line) use (&$responseHeaders): int {
                    $length=strlen($line);
                    $line=trim($line);
                    if ($line!=='' && str_contains($line,':')) {
                        [$name,$value]=array_map('trim',explode(':',$line,2));
                        $responseHeaders[strtolower($name)]=$value;
                    }
                    return $length;
                },
            ];
            if ($payload!==null) { $opts[CURLOPT_POSTFIELDS]=$body; }
            curl_setopt_array($ch,$opts);
            $response=curl_exec($ch);
            if ($response===false) { $err=curl_error($ch); curl_close($ch); throw new RuntimeException('HTTP transport: '.$err); }
            $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
            return ['status'=>$status,'body'=>(string)$response,'headers'=>$responseHeaders];
        }
        if (!filter_var(ini_get('allow_url_fopen'),FILTER_VALIDATE_BOOL)) { throw new RuntimeException('Для OpenRouter API требуется PHP cURL или allow_url_fopen.'); }
        $httpOptions=['method'=>$method,'timeout'=>$timeout,'ignore_errors'=>true,'header'=>implode("\r\n",$headerLines)."\r\n"];
        if ($payload!==null) { $httpOptions['content']=$body; }
        $context=stream_context_create(['http'=>$httpOptions]);
        $response=@file_get_contents($url,false,$context);
        $rawHeaders=$http_response_header ?? []; $status=0; $responseHeaders=[];
        if (isset($rawHeaders[0]) && preg_match('/\s(\d{3})\s/',(string)$rawHeaders[0],$m)) { $status=(int)$m[1]; }
        foreach ($rawHeaders as $line) {
            if (!str_contains((string)$line,':')) { continue; }
            [$name,$value]=array_map('trim',explode(':',(string)$line,2));
            $responseHeaders[strtolower($name)]=$value;
        }
        if ($response===false && $status===0) { throw new RuntimeException('Не удалось выполнить HTTPS-запрос к OpenRouter API.'); }
        return ['status'=>$status,'body'=>(string)$response,'headers'=>$responseHeaders];
    }

    private function retryAfterSeconds(array $headers): int
    {
        $value=trim((string)($headers['retry-after'] ?? $headers['Retry-After'] ?? ''));
        if ($value==='') { return 0; }
        if (ctype_digit($value)) { return max(0,min(86400,(int)$value)); }
        $timestamp=strtotime($value);
        return $timestamp===false ? 0 : max(0,min(86400,$timestamp-time()));
    }

    /** @return array<int,string> */
    private function availableTextModels(string $apiKey): array
    {
        if ($this->availableModelCache!==null) { return $this->availableModelCache; }
        $models=array_map(static fn(array $row): string=>(string)$row['id'],$this->availableModelCatalog($apiKey));
        $this->availableModelCache=$models;
        return $models;
    }

    /** @return array<int,array<string,mixed>> */
    private function availableModelCatalog(string $apiKey): array
    {
        if ($this->availableModelCatalogCache!==null) { return $this->availableModelCatalogCache; }
        $result=$this->request('GET','/models',null,$apiKey);
        $models=[];
        foreach ((array)($result['json']['data'] ?? []) as $item) {
            if (!is_array($item)) { continue; }
            $id=trim((string)($item['id'] ?? ''));
            $architecture=(array)($item['architecture'] ?? []);
            $outputs=array_map('strval',(array)($architecture['output_modalities'] ?? []));
            $inputs=array_map('strval',(array)($architecture['input_modalities'] ?? []));
            $modality=strtolower((string)($architecture['modality'] ?? ''));
            if ($id==='' || preg_match('/(?:embedding|image|video|audio|tts|stt|moderation)/i',$id)) { continue; }
            if ($outputs && !in_array('text',$outputs,true)) { continue; }
            if ($modality!=='' && !str_contains($modality,'text')) { continue; }

            $pricing=(array)($item['pricing'] ?? []);
            $prompt=max(0.0,(float)($pricing['prompt'] ?? 0));
            $completion=max(0.0,(float)($pricing['completion'] ?? 0));
            $request=max(0.0,(float)($pricing['request'] ?? 0));
            $free=str_ends_with($id,':free') || $id==='openrouter/free' || ($prompt<=0.0 && $completion<=0.0 && $request<=0.0);
            $supported=array_values(array_unique(array_map('strval',(array)($item['supported_parameters'] ?? []))));
            $models[$id]=[
                'id'=>$id,
                'name'=>trim((string)($item['name'] ?? $id)) ?: $id,
                'description'=>trim((string)($item['description'] ?? '')),
                'free'=>$free,
                'context_length'=>max(0,(int)($item['context_length'] ?? 0)),
                'prompt_per_million'=>$prompt*1000000,
                'completion_per_million'=>$completion*1000000,
                'request_price'=>$request,
                'supports_tools'=>in_array('tools',$supported,true) || in_array('tool_choice',$supported,true),
                'supports_structured'=>in_array('response_format',$supported,true) || in_array('structured_outputs',$supported,true),
                'supports_images'=>in_array('image',$inputs,true),
                'supported_parameters'=>$supported,
            ];
        }
        $models['openrouter/free']=[
            'id'=>'openrouter/free','name'=>'OpenRouter Free Router','description'=>'Автоматически выбирает доступную бесплатную модель.','free'=>true,
            'context_length'=>0,'prompt_per_million'=>0.0,'completion_per_million'=>0.0,'request_price'=>0.0,
            'supports_tools'=>true,'supports_structured'=>true,'supports_images'=>false,'supported_parameters'=>[],
        ];
        $models['openrouter/auto']=[
            'id'=>'openrouter/auto','name'=>'OpenRouter Auto Router','description'=>'Автоматически выбирает подходящую платную или бесплатную модель.','free'=>false,
            'context_length'=>0,'prompt_per_million'=>0.0,'completion_per_million'=>0.0,'request_price'=>0.0,
            'supports_tools'=>true,'supports_structured'=>true,'supports_images'=>false,'supported_parameters'=>[],
        ];
        $models=array_values($models);
        usort($models,function(array $a,array $b): int {
            if ((bool)$a['free'] !== (bool)$b['free']) { return !empty($a['free']) ? -1 : 1; }
            $score=$this->modelScore((string)$b['id'])<=>$this->modelScore((string)$a['id']);
            if ($score!==0) { return $score; }
            if (empty($a['free']) && empty($b['free'])) {
                $aPrice=(float)$a['completion_per_million']+(float)$a['prompt_per_million'];
                $bPrice=(float)$b['completion_per_million']+(float)$b['prompt_per_million'];
                if ($aPrice!==$bPrice) { return $aPrice<=>$bPrice; }
            }
            return strcasecmp((string)$a['name'],(string)$b['name']);
        });
        $this->availableModelCatalogCache=$models;
        return $models;
    }

    private function resolveAvailableTextModel(string $apiKey,array $exclude=[],bool $requiresStructured=false): string
    {
        $exclude=array_values(array_filter(array_map('strval',$exclude)));
        $catalog=$this->availableModelCatalog($apiKey);
        foreach (['openrouter/free','openrouter/auto'] as $router) {
            if (!in_array($router,$exclude,true)) { return $router; }
        }
        foreach ($catalog as $item) {
            $model=(string)($item['id'] ?? '');
            if ($model==='' || in_array($model,$exclude,true)) { continue; }
            if ($requiresStructured && empty($item['supports_structured'])) { continue; }
            return $model;
        }
        return '';
    }

    private function modelScore(string $id): int
    {
        $score=0;
        if ($id==='openrouter/free') { return 1000000; }
        if (str_ends_with($id,':free')) { $score+=500000; }
        if (preg_match('/(?:qwen|llama|mistral|deepseek|gemma|gpt-oss)/i',$id)) { $score+=10000; }
        if (preg_match('/(?:instruct|chat)/i',$id)) { $score+=1000; }
        return $score;
    }

    private function wantsWebSearch(array $tools): bool
    {
        foreach ($tools as $tool) {
            if (!is_array($tool)) { continue; }
            $type=strtolower((string)($tool['type'] ?? ''));
            if (in_array($type,['google_search','web_search','web'],true)) { return true; }
        }
        return false;
    }

    private function extractText(array $message): string
    {
        $content=$message['content'] ?? '';
        if (is_string($content)) { $text=trim($content); }
        elseif (is_array($content)) {
            $parts=[];
            foreach ($content as $part) {
                if (!is_array($part)) { continue; }
                if (isset($part['text'])) { $parts[]=(string)$part['text']; }
                elseif (($part['type'] ?? '')==='output_text' && isset($part['content'])) { $parts[]=(string)$part['content']; }
            }
            $text=trim(implode("\n",$parts));
        } else { $text=''; }

        // Some structured-output endpoints expose an already parsed object separately.
        if ($text==='' && isset($message['parsed'])) {
            $parsed=$message['parsed'];
            if (is_array($parsed)) {
                $text=(string)json_encode($parsed,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            } elseif (is_string($parsed)) { $text=trim($parsed); }
        }
        if ($text==='') { throw new RuntimeException('OpenRouter не вернул текстовый результат.'); }
        return $text;
    }

    /**
     * Performs additional requests when a model returned malformed or schema-invalid JSON.
     * Attempt 1 uses json_object + response-healing; attempt 2+ use a strict prompt and
     * rotate the failed model behind available fallbacks.
     *
     * @return array<string,mixed>
     */
    private function recoverStructuredJson(
        string $apiKey,
        array $baseMessages,
        array $schema,
        array $originalPayload,
        string $model,
        array $routingModels,
        string $failedModel,
        int $maxOutputTokens,
        int $attemptLimit,
        RuntimeException $initialError
    ): array {
        $usage=['input_tokens'=>0,'output_tokens'=>0,'total_tokens'=>0];
        $rawResponses=[];
        $interactionIds=[];
        $lastError=$initialError;
        $currentModels=$routingModels;
        $currentModel=$model;
        $schemaJson=(string)json_encode($schema,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

        for ($attempt=1;$attempt<=$attemptLimit;$attempt++) {
            $mode=$attempt===1 ? 'json_object' : 'prompt';
            $payload=$originalPayload;
            $payload['messages']=$baseMessages;
            $payload['messages'][]=[
                'role'=>'user',
                'content'=>"Предыдущий структурированный ответ невозможно разобрать. Верни заново только один ПОЛНЫЙ JSON-объект, строго соответствующий схеме ниже. Никаких пояснений, Markdown, code fences, тегов <think> или текста до/после JSON. Все обязательные поля должны присутствовать.\nJSON Schema:\n".$schemaJson,
            ];
            $maxOutputTokens=min(32768,max(4096,$maxOutputTokens+($attempt*1024)));
            $payload['max_tokens']=$maxOutputTokens;
            $payload['reasoning']=['exclude'=>true];

            $plugins=(array)($payload['plugins'] ?? []);
            $hasHealing=false;
            foreach ($plugins as $plugin) {
                if (is_array($plugin) && (string)($plugin['id'] ?? '')==='response-healing') { $hasHealing=true; break; }
            }
            if (!$hasHealing) { array_unshift($plugins,['id'=>'response-healing']); }
            $payload['plugins']=$plugins;
            $payload['provider']=['allow_fallbacks'=>true];

            if ($mode==='json_object') {
                $payload['response_format']=['type'=>'json_object'];
                $payload['provider']['require_parameters']=true;
            } else {
                unset($payload['response_format']);
                $payload['plugins']=array_values(array_filter(
                    (array)($payload['plugins'] ?? []),
                    static fn($plugin): bool=>!is_array($plugin) || (string)($plugin['id'] ?? '')!=='response-healing'
                ));
                if (!$payload['plugins']) { unset($payload['plugins']); }
                $currentModels=$this->rotateRecoveryModels($routingModels,$failedModel);
            }
            $this->applyModelRouting($payload,$currentModels);

            try {
                [$result,$currentModel,$currentModels]=$this->requestWithModelDiscovery(
                    $payload,$apiKey,$currentModel,$mode==='json_object',$currentModels
                );
                $body=(array)($result['json'] ?? []);
                $rawResponses[]=$body;
                $choice=(array)($body['choices'][0] ?? []);
                $message=(array)($choice['message'] ?? []);
                $part=$this->extractText($message);
                $usage=$this->addUsage($usage,$this->extractUsage($body));
                $interactionId=trim((string)($body['id'] ?? ''));
                if ($interactionId!=='') { $interactionIds[]=$interactionId; }
                $responseModel=trim((string)($body['model'] ?? $currentModel)) ?: $currentModel;
                $finishReason=strtolower(trim((string)($choice['finish_reason'] ?? '')));
                $nativeFinishReason=strtolower(trim((string)($choice['native_finish_reason'] ?? '')));
                if ($this->isLengthFinish($finishReason,$nativeFinishReason)) {
                    $lastError=new RuntimeException('Восстановительный JSON-ответ снова оборвался по лимиту токенов.');
                    continue;
                }
                $decoded=$this->decodeJsonWithMeta($part,$schema);
                return [
                    'json'=>$decoded['json'],
                    'text'=>$part,
                    'attempts'=>$attempt,
                    'mode'=>$mode,
                    'usage'=>$usage,
                    'raw_responses'=>$rawResponses,
                    'interaction_ids'=>$interactionIds,
                    'model'=>$responseModel,
                    'routing_models'=>$currentModels,
                    'finish_reason'=>$finishReason,
                    'native_finish_reason'=>$nativeFinishReason,
                    'max_output_tokens'=>$maxOutputTokens,
                ];
            } catch (Throwable $e) {
                $lastError=$e;
                // json_object may be rejected by a particular endpoint; the next pass uses prompt-only JSON.
                continue;
            }
        }

        $modelHint=$failedModel!=='' ? ' Модель: '.$failedModel.'.' : '';
        throw new RuntimeException(
            'OpenRouter вернул повреждённый JSON и не смог восстановить его за '.$attemptLimit.' попытки. '
            .'Последняя ошибка: '.$lastError->getMessage().'.'.$modelHint
            .' Назначьте Архитектору другую модель или укажите резервную модель с поддержкой structured output.',
            0,
            $lastError
        );
    }

    /** @param array<int,string> $models @return array<int,string> */
    private function rotateRecoveryModels(array $models,string $failedModel): array
    {
        $models=array_values(array_unique(array_values(array_filter(array_map('trim',$models)))));
        if (count($models)<2 || $failedModel==='') { return array_slice($models,0,self::MAX_ROUTING_MODELS); }
        $preferred=[];$failed=[];
        foreach ($models as $candidate) {
            if ($candidate===$failedModel) { $failed[]=$candidate; }
            else { $preferred[]=$candidate; }
        }
        return array_slice(array_merge($preferred,$failed),0,self::MAX_ROUTING_MODELS);
    }

    /** @return array{json:array,repaired:bool} */
    private function decodeJsonWithMeta(string $text,array $schema=[]): array
    {
        $original=trim($text);
        $lastError='Syntax error';
        foreach ($this->jsonCandidates($text) as $candidate) {
            $decoded=json_decode($candidate,true);
            $decodeError=json_last_error_msg();
            if (is_string($decoded)) {
                $nested=json_decode($decoded,true);
                if (is_array($nested)) { $decoded=$nested; }
            }
            if (!is_array($decoded)) { $lastError=$decodeError; continue; }
            $schemaError=$schema ? $this->schemaValidationError($decoded,$schema) : '';
            if ($schemaError!=='') { $lastError=$schemaError; continue; }
            return ['json'=>$decoded,'repaired'=>trim($candidate)!==$original];
        }
        throw new RuntimeException('OpenRouter нарушил требуемую JSON-схему: '.$lastError);
    }

    private function decodeJson(string $text,array $schema=[]): array
    {
        return $this->decodeJsonWithMeta($text,$schema)['json'];
    }

    /** @return array<int,string> */
    private function jsonCandidates(string $text): array
    {
        $clean=trim(ltrim($text,"\xEF\xBB\xBF"));
        $withoutThinking=preg_replace('#<(?:think|analysis)\b[^>]*>.*?</(?:think|analysis)>#is','',$clean) ?? $clean;
        $candidates=[$clean,$withoutThinking];

        if (preg_match_all('/```(?:json)?\s*(.*?)```/is',$withoutThinking,$blocks)) {
            foreach ((array)($blocks[1] ?? []) as $block) { $candidates[]=trim((string)$block); }
        }
        foreach ([['{','}'],['[',']']] as [$open,$close]) {
            $start=strpos($withoutThinking,$open);
            $end=strrpos($withoutThinking,$close);
            if ($start!==false && $end!==false && $end>$start) {
                $candidates[]=substr($withoutThinking,$start,$end-$start+1);
            }
        }

        $expanded=[];
        foreach ($candidates as $candidate) {
            $candidate=trim((string)$candidate);
            if ($candidate==='') { continue; }
            $expanded[]=$candidate;
            $repair=preg_replace('/^\s*json\s*[:\-]?\s*/i','',$candidate) ?? $candidate;
            $repair=strtr($repair,['“'=>'"','”'=>'"','„'=>'"']);
            $repair=preg_replace('/,\s*([}\]])/u','$1',$repair) ?? $repair;
            $repair=preg_replace('/([{,]\s*)([A-Za-z_][A-Za-z0-9_-]*)(\s*:)/u','$1"$2"$3',$repair) ?? $repair;
            if (trim($repair)!==$candidate) { $expanded[]=trim($repair); }
        }
        return array_values(array_unique(array_values(array_filter($expanded,static fn(string $v): bool=>$v!==''))));
    }

    private function schemaValidationError(mixed $value,array $schema,string $path='$'): string
    {
        if (isset($schema['enum']) && is_array($schema['enum']) && !in_array($value,$schema['enum'],true)) {
            return $path.' содержит значение вне enum';
        }
        $type=$schema['type'] ?? '';
        if (is_array($type)) {
            foreach ($type as $candidateType) {
                $candidateSchema=$schema;$candidateSchema['type']=$candidateType;
                if ($this->schemaValidationError($value,$candidateSchema,$path)==='') { return ''; }
            }
            return $path.' имеет неподдерживаемый тип';
        }
        switch ((string)$type) {
            case 'object':
                if (!is_array($value) || ($value!==[] && $this->isListArray($value))) { return $path.' должен быть объектом'; }
                $properties=(array)($schema['properties'] ?? []);
                foreach ((array)($schema['required'] ?? []) as $required) {
                    if (!array_key_exists((string)$required,$value)) { return $path.' не содержит обязательное поле '.(string)$required; }
                }
                if (($schema['additionalProperties'] ?? true)===false) {
                    foreach (array_keys($value) as $key) {
                        if (!array_key_exists((string)$key,$properties)) { return $path.' содержит лишнее поле '.(string)$key; }
                    }
                }
                foreach ($properties as $key=>$propertySchema) {
                    if (!array_key_exists((string)$key,$value) || !is_array($propertySchema)) { continue; }
                    $error=$this->schemaValidationError($value[(string)$key],$propertySchema,$path.'.'.(string)$key);
                    if ($error!=='') { return $error; }
                }
                return '';
            case 'array':
                if (!is_array($value) || !$this->isListArray($value)) { return $path.' должен быть массивом'; }
                if (isset($schema['minItems']) && count($value)<(int)$schema['minItems']) { return $path.' содержит меньше '.(int)$schema['minItems'].' элементов'; }
                $itemSchema=$schema['items'] ?? null;
                if (is_array($itemSchema)) {
                    foreach ($value as $index=>$item) {
                        $error=$this->schemaValidationError($item,$itemSchema,$path.'['.$index.']');
                        if ($error!=='') { return $error; }
                    }
                }
                return '';
            case 'string': return is_string($value) ? '' : $path.' должен быть строкой';
            case 'integer': return is_int($value) ? '' : $path.' должен быть целым числом';
            case 'number': return (is_int($value)||is_float($value)) ? '' : $path.' должен быть числом';
            case 'boolean': return is_bool($value) ? '' : $path.' должен быть boolean';
            case 'null': return $value===null ? '' : $path.' должен быть null';
            case '': return '';
            default: return '';
        }
    }

    private function isListArray(array $value): bool
    {
        if ($value===[]) { return true; }
        return function_exists('array_is_list') ? array_is_list($value) : array_keys($value)===range(0,count($value)-1);
    }

    private function extractUsage(array $body): array
    {
        $u=(array)($body['usage'] ?? []);
        $input=(int)($u['prompt_tokens'] ?? $u['input_tokens'] ?? 0);
        $output=(int)($u['completion_tokens'] ?? $u['output_tokens'] ?? 0);
        $total=(int)($u['total_tokens'] ?? ($input+$output));
        return ['input_tokens'=>$input,'output_tokens'=>$output,'total_tokens'=>$total];
    }

    private function extractSources(array $message): array
    {
        $out=[];
        foreach ((array)($message['annotations'] ?? []) as $annotation) {
            if (!is_array($annotation) || (string)($annotation['type'] ?? '')!=='url_citation') { continue; }
            $citation=(array)($annotation['url_citation'] ?? []);
            $url=trim((string)($citation['url'] ?? ''));
            if ($url==='' || !preg_match('#^https?://#i',$url)) { continue; }
            $out[$url]=[
                'url'=>$url,
                'title'=>(string)($citation['title'] ?? parse_url($url,PHP_URL_HOST)),
                'snippet'=>(string)($citation['content'] ?? ''),
            ];
        }
        return array_values($out);
    }

    /** @return array{message:string,error_type:string,provider_code:string} */
    private function apiErrorDetails(string $body,int $status,int $retryAfter=0): array
    {
        $json=json_decode($body,true);
        $error=is_array($json)?(array)($json['error'] ?? []):[];
        $metadata=(array)($error['metadata'] ?? []);
        $raw=trim((string)($error['message'] ?? (is_array($json)?($json['message'] ?? ''):'')));
        $errorType=trim((string)($metadata['error_type'] ?? $error['code'] ?? ''));
        $providerCode=trim((string)($metadata['provider_code'] ?? ''));
        $message='OpenRouter API HTTP '.$status;
        if ($status===429) {
            $message.=': выбранная модель или её upstream-провайдер временно ограничили запросы';
            if ($raw!=='' && strtolower($raw)!=='provider returned error') { $message.=' — '.$raw; }
            if ($retryAfter>0) { $message.='. Рекомендуемый повтор через '.$retryAfter.' сек.'; }
            else { $message.='. Для бесплатных моделей это обычно перегрузка провайдера или общий дневной лимит.'; }
        } elseif ($status===502 || $status===503) {
            $message.=': провайдер модели временно недоступен или перегружен';
            if ($raw!=='') { $message.=' — '.$raw; }
        } elseif ($raw!=='') {
            $message.=': '.$raw;
        }
        return ['message'=>$message,'error_type'=>$errorType,'provider_code'=>$providerCode];
    }

    private function isStructuredParameterError(Throwable $e): bool
    {
        if ((int)$e->getCode()!==400) { return false; }
        $message=strtolower($e->getMessage());
        foreach (['response_format','json_schema','structured output','structured_outputs','schema is not supported','unsupported parameter'] as $needle) {
            if (str_contains($message,$needle)) { return true; }
        }
        return false;
    }

    private function isModelUnavailable(Throwable $e): bool
    {
        $message=strtolower($e->getMessage());
        return (int)$e->getCode()===404
            || str_contains($message,'model not found')
            || str_contains($message,'no endpoints found')
            || str_contains($message,'not a valid model')
            || str_contains($message,'unknown model');
    }

    private function schemaName(string $name): string
    {
        $name=preg_replace('/[^a-zA-Z0-9_-]/','_',$name) ?: 'aicc_response';
        return substr($name,0,64);
    }
}

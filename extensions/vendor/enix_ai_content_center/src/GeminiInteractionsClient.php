<?php
namespace EnixExtension\AiContentCenter;

require_once __DIR__ . '/AiProviderClientInterface.php';

use RuntimeException;
use Throwable;

final class GeminiInteractionsClient implements AiProviderClientInterface
{
    private array $settings;
    /** @var callable|null */
    private $transport;
    /** @var array<int,string>|null */
    private ?array $availableModelCache = null;

    public function __construct(array $settings, ?callable $transport = null)
    {
        $this->settings = $settings;
        $this->transport = $transport;
    }

    public function providerId(): string { return 'gemini'; }
    public function providerTitle(): string { return 'Google Gemini'; }

    public function interact(string $input, array $options = []): array
    {
        $apiKey = trim((string)($this->settings['api_key'] ?? ''));
        if ($apiKey === '') { throw new RuntimeException('Gemini API key не настроен.'); }

        $requestedModel = $this->normalizeModel((string)($options['model'] ?? $this->settings['writer_model'] ?? 'gemini-3.6-flash'));
        $model = $this->upgradeKnownLegacyModel($requestedModel);
        $system = trim((string)($options['system'] ?? ''));
        $payload = [
            'model' => $model,
            'input' => ($system !== '' ? "СИСТЕМНЫЕ ПРАВИЛА:\n" . $system . "\n\nЗАДАНИЕ:\n" : '') . $input,
            'store' => false,
        ];
        // Interactions GenerationConfig: https://ai.google.dev/api/interactions-api
        if (isset($options['max_output_tokens'])) { $payload['generation_config']=['max_output_tokens'=>max(256,min(65536,(int)$options['max_output_tokens']))]; }
        if (!empty($options['tools'])) { $payload['tools'] = array_values((array)$options['tools']); }
        if (!empty($options['schema']) && is_array($options['schema'])) {
            $payload['response_format'] = [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => $options['schema'],
            ];
        }

        $started = microtime(true);
        $autoSwitched = $model !== $requestedModel;
        $switchReason = $autoSwitched ? 'legacy_model_upgrade' : '';

        try {
            $result = $this->request('POST', '/interactions', $payload, $apiKey);
        } catch (Throwable $e) {
            if (!$this->isModelUnavailable($e)) { throw $e; }

            $replacement = $this->resolveAvailableTextModel($apiKey, [$model, $requestedModel]);
            if ($replacement === '' || $replacement === $model) { throw $e; }

            $payload['model'] = $replacement;
            $model = $replacement;
            $autoSwitched = true;
            $switchReason = 'api_model_discovery';
            $result = $this->request('POST', '/interactions', $payload, $apiKey);
        }

        $body = (array)($result['json'] ?? []);
        $text = $this->extractText($body);
        $json = null;
        if (!empty($options['schema'])) { $json = $this->decodeJson($text); }
        $usage = $this->extractUsage($body);
        $responseModel = $this->normalizeModel((string)($body['model'] ?? $model));

        return [
            'provider' => 'gemini',
            'text' => $text,
            'json' => $json,
            'model' => $responseModel !== '' ? $responseModel : $model,
            'requested_model' => $requestedModel,
            'auto_model_switch' => $autoSwitched,
            'model_switch_reason' => $switchReason,
            'interaction_id' => (string)($body['id'] ?? ''),
            'usage' => $usage,
            'sources' => $this->extractSources($body),
            'duration_ms' => (int)round((microtime(true)-$started)*1000),
            'raw' => $body,
        ];
    }

    public function testConnection(): array
    {
        return $this->interact('Верни JSON с полями ok=true и message="Gemini API доступен".', [
            'model' => (string)($this->settings['test_model'] ?? $this->settings['planner_model'] ?? 'gemini-3.6-flash'),
            'schema' => [
                'type'=>'object','properties'=>[
                    'ok'=>['type'=>'boolean'], 'message'=>['type'=>'string']
                ],'required'=>['ok','message'],'additionalProperties'=>false,
            ],
        ]);
    }

    /**
     * Возвращает доступные именно этому API key текстовые Gemini-модели.
     * Имена нормализованы без префикса models/.
     *
     * @return array<int,string>
     */
    public function listAvailableTextModels(): array
    {
        $apiKey = trim((string)($this->settings['api_key'] ?? ''));
        if ($apiKey === '') { throw new RuntimeException('Gemini API key не настроен.'); }
        return $this->availableTextModels($apiKey);
    }

    /** @return array<int,array<string,mixed>> */
    public function listAvailableModelCatalog(): array
    {
        $models=$this->listAvailableTextModels();
        return array_map(static fn(string $id): array => [
            'id'=>$id,'name'=>$id,'description'=>'','free'=>false,'billing'=>'mixed','context_length'=>0,
            'prompt_per_million'=>0.0,'completion_per_million'=>0.0,'request_price'=>0.0,
            'supports_tools'=>true,'supports_structured'=>true,'supports_images'=>true,'supported_parameters'=>[],
        ],$models);
    }

    private function request(string $method, string $path, ?array $payload, string $apiKey): array
    {
        $base = rtrim((string)($this->settings['api_base'] ?? 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $url = $base . $path;
        $attempts = max(1, min(5, (int)($this->settings['max_attempts'] ?? 3)));
        $last = null;
        for ($attempt=1; $attempt<=$attempts; $attempt++) {
            try {
                $response = $this->transport
                    ? ($this->transport)($method, $url, $payload, ['x-goog-api-key'=>$apiKey])
                    : $this->http($method, $url, $payload, $apiKey);
                $status = (int)($response['status'] ?? 0);
                if ($status >= 200 && $status < 300) {
                    $decoded = json_decode((string)($response['body'] ?? ''), true);
                    if (!is_array($decoded)) { throw new RuntimeException('Gemini вернул некорректный JSON HTTP-ответ.'); }
                    return ['status'=>$status,'json'=>$decoded];
                }
                $message = $this->apiError((string)($response['body'] ?? ''), $status);
                if (($status === 429 || $status >= 500) && $attempt < $attempts) {
                    usleep((int)((2 ** ($attempt-1))*350000 + random_int(0,180000)));
                    continue;
                }
                throw new RuntimeException($message, $status);
            } catch (Throwable $e) {
                $last = $e;
                $code = (int)$e->getCode();
                if (in_array($code, [400,401,403,404], true)) { break; }
                if ($attempt >= $attempts) { break; }
                usleep((int)((2 ** ($attempt-1))*350000 + random_int(0,180000)));
            }
        }
        throw new RuntimeException('Gemini API недоступен: ' . ($last?->getMessage() ?? 'неизвестная ошибка'), (int)($last?->getCode() ?? 0), $last);
    }

    private function http(string $method, string $url, ?array $payload, string $apiKey): array
    {
        $body = $payload === null ? '' : (string)json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $timeout = max(20, min(300, (int)($this->settings['request_timeout'] ?? 120)));
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $curlOptions = [
                CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>$timeout,
                CURLOPT_CONNECTTIMEOUT=>15, CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','x-goog-api-key: '.$apiKey],
                CURLOPT_ENCODING=>'',
            ];
            if ($payload !== null) { $curlOptions[CURLOPT_POSTFIELDS] = $body; }
            curl_setopt_array($ch, $curlOptions);
            $response = curl_exec($ch);
            if ($response === false) { $err=curl_error($ch); curl_close($ch); throw new RuntimeException('HTTP transport: '.$err); }
            $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
            return ['status'=>$status,'body'=>(string)$response];
        }
        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('Для Gemini API требуется PHP cURL или allow_url_fopen.');
        }
        $httpOptions = [
            'method'=>$method,'timeout'=>$timeout,'ignore_errors'=>true,
            'header'=>"Content-Type: application/json\r\nAccept: application/json\r\nx-goog-api-key: {$apiKey}\r\n",
        ];
        if ($payload !== null) { $httpOptions['content'] = $body; }
        $context=stream_context_create(['http'=>$httpOptions]);
        $response=@file_get_contents($url,false,$context);
        $headers=$http_response_header ?? [];
        $status=0;
        if (isset($headers[0]) && preg_match('/\s(\d{3})\s/',(string)$headers[0],$m)) { $status=(int)$m[1]; }
        if ($response===false && $status===0) { throw new RuntimeException('Не удалось выполнить HTTPS-запрос к Gemini API.'); }
        return ['status'=>$status,'body'=>(string)$response];
    }

    /** @return array<int,string> */
    private function availableTextModels(string $apiKey): array
    {
        if ($this->availableModelCache !== null) { return $this->availableModelCache; }

        $result = $this->request('GET', '/models?pageSize=1000', null, $apiKey);
        $models = [];
        foreach ((array)($result['json']['models'] ?? []) as $item) {
            if (!is_array($item)) { continue; }
            $name = $this->normalizeModel((string)($item['name'] ?? ''));
            if (!$this->isTextGenerationModel($name, $item)) { continue; }
            $models[$name] = $name;
        }

        $models = array_values($models);
        usort($models, fn(string $a, string $b): int => $this->modelScore($b) <=> $this->modelScore($a));
        $this->availableModelCache = $models;
        return $models;
    }

    private function resolveAvailableTextModel(string $apiKey, array $exclude = []): string
    {
        $exclude = array_values(array_filter(array_map(fn($v)=>$this->normalizeModel((string)$v), $exclude)));
        $available = $this->availableTextModels($apiKey);
        if (!$available) { return ''; }

        $preferred = [
            'gemini-3.6-flash',
            'gemini-3.5-flash',
            'gemini-3.5-flash-lite',
            'gemini-3.1-flash-lite',
            'gemini-flash-latest',
        ];
        foreach ($preferred as $candidate) {
            if (in_array($candidate, $available, true) && !in_array($candidate, $exclude, true)) { return $candidate; }
        }
        foreach ($available as $candidate) {
            if (!in_array($candidate, $exclude, true)) { return $candidate; }
        }
        return '';
    }

    private function isTextGenerationModel(string $name, array $metadata): bool
    {
        if ($name === '' || !str_starts_with($name, 'gemini-')) { return false; }
        if (preg_match('/(?:embedding|image|imagen|veo|lyria|tts|live|audio|robotics|computer-use)/i', $name)) { return false; }

        $methods = array_map('strval', (array)($metadata['supportedGenerationMethods'] ?? []));
        if ($methods && !in_array('generateContent', $methods, true)) { return false; }
        return true;
    }

    private function modelScore(string $name): int
    {
        $score = 0;
        if ($name === 'gemini-3.6-flash') { return 1000000; }
        if ($name === 'gemini-3.5-flash') { return 990000; }
        if ($name === 'gemini-3.5-flash-lite') { return 980000; }
        if ($name === 'gemini-3.1-flash-lite') { return 970000; }
        if ($name === 'gemini-flash-latest') { return 960000; }

        if (preg_match('/gemini-(\d+)\.(\d+)/', $name, $m)) {
            $score += ((int)$m[1])*10000 + ((int)$m[2])*100;
        }
        if (str_contains($name, 'flash')) { $score += 5000; }
        if (str_contains($name, 'lite')) { $score -= 100; }
        if (str_contains($name, 'pro')) { $score -= 500; }
        if (str_contains($name, 'preview')) { $score -= 2000; }
        if (str_contains($name, 'experimental') || str_contains($name, 'exp')) { $score -= 4000; }
        return $score;
    }

    private function normalizeModel(string $model): string
    {
        $model = trim($model);
        if (str_starts_with($model, 'models/')) { $model = substr($model, 7); }
        return trim($model);
    }

    private function upgradeKnownLegacyModel(string $model): string
    {
        return match ($model) {
            'gemini-2.5-flash',
            'gemini-2.5-flash-preview-09-2025',
            'gemini-2.5-flash-preview-05-20',
            'gemini-2.0-flash',
            'gemini-2.0-flash-001' => 'gemini-3.6-flash',

            'gemini-2.5-flash-lite',
            'gemini-2.5-flash-lite-preview-09-2025',
            'gemini-2.0-flash-lite',
            'gemini-2.0-flash-lite-001' => 'gemini-3.5-flash-lite',
            default => $model,
        };
    }

    private function isModelUnavailable(Throwable $e): bool
    {
        $message = strtolower($e->getMessage());
        return (int)$e->getCode() === 404
            || str_contains($message, 'no longer available')
            || str_contains($message, 'model not found')
            || str_contains($message, 'models/') && str_contains($message, 'not found')
            || str_contains($message, 'unsupported model');
    }

    private function extractText(array $body): string
    {
        $texts=[];
        foreach ((array)($body['steps'] ?? []) as $step) {
            if (!is_array($step) || (string)($step['type'] ?? '') !== 'model_output') { continue; }
            foreach ((array)($step['content'] ?? []) as $part) {
                if (is_array($part) && (string)($part['type'] ?? '') === 'text') { $texts[]=(string)($part['text'] ?? ''); }
            }
        }
        if (!$texts && isset($body['output_text'])) { $texts[]=(string)$body['output_text']; }
        $text=trim(implode("\n",array_filter($texts,static fn($v)=>trim($v)!=='')));
        if ($text==='') { throw new RuntimeException('Gemini не вернул текстовый результат.'); }
        return $text;
    }

    private function decodeJson(string $text): array
    {
        $clean=trim($text);
        $clean=preg_replace('/^```(?:json)?\s*|\s*```$/i','',$clean) ?? $clean;
        $decoded=json_decode($clean,true);
        if (!is_array($decoded)) { throw new RuntimeException('Gemini нарушил требуемую JSON-схему: '.json_last_error_msg()); }
        return $decoded;
    }

    private function extractUsage(array $body): array
    {
        $u=(array)($body['usage'] ?? $body['usage_metadata'] ?? []);
        $input=(int)($u['input_tokens'] ?? $u['prompt_token_count'] ?? 0);
        $output=(int)($u['output_tokens'] ?? $u['candidates_token_count'] ?? 0);
        $total=(int)($u['total_tokens'] ?? $u['total_token_count'] ?? ($input+$output));
        return ['input_tokens'=>$input,'output_tokens'=>$output,'total_tokens'=>$total];
    }

    private function extractSources(array $body): array
    {
        $out=[];
        $walk=function($node) use (&$walk,&$out): void {
            if (!is_array($node)) { return; }
            $url=''; $title='';
            foreach (['url','uri','source_url'] as $k) { if (!empty($node[$k]) && is_string($node[$k])) { $url=$node[$k]; break; } }
            foreach (['title','source_title','name'] as $k) { if (!empty($node[$k]) && is_string($node[$k])) { $title=$node[$k]; break; } }
            if ($url!=='' && preg_match('#^https?://#i',$url)) { $out[$url]=['url'=>$url,'title'=>$title ?: parse_url($url,PHP_URL_HOST)]; }
            foreach ($node as $v) { if (is_array($v)) { $walk($v); } }
        };
        $walk($body);
        return array_values($out);
    }

    private function apiError(string $body, int $status): string
    {
        $json=json_decode($body,true);
        $msg=is_array($json)?(string)($json['error']['message'] ?? $json['message'] ?? ''):'';
        return 'Gemini API HTTP '.$status.($msg!==''?': '.$msg:'');
    }
}

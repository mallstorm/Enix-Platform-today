<?php
namespace EnixExtension\AiContentCenter;

require_once __DIR__.'/AiProviderClientInterface.php';
require_once __DIR__.'/AiProviderApiException.php';
require_once __DIR__.'/NativeClientSupport.php';

use RuntimeException;
use Throwable;

final class AnthropicClient implements AiProviderClientInterface
{
    use NativeClientSupport;
    private array $settings; private $transport; private ?array $catalog=null;
    public function __construct(array $settings,?callable $transport=null){$this->settings=$settings;$this->transport=$transport;}
    public function providerId():string{return'anthropic';} public function providerTitle():string{return'Anthropic Claude';}

    public function interact(string $input,array $options=[]):array
    {
        $key=trim((string)($this->settings['api_key']??''));if($key==='')throw new RuntimeException('Anthropic API key не настроен.');
        $requested=trim((string)($options['model']??$this->settings['writer_model']??''));$model=$requested!==''?$requested:$this->firstModel($key);if($model==='')throw new RuntimeException('Не выбрана модель Anthropic. Обновите каталог моделей.');
        $system=trim((string)($options['system']??''));$baseMessages=[['role'=>'user','content'=>$input]];
        $schema=is_array($options['schema']??null)?(array)$options['schema']:null;
        if($schema){$baseMessages[]=['role'=>'user','content'=>'Верни только ПОЛНЫЙ валидный JSON без Markdown по этой JSON Schema: '.json_encode($schema,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];}
        $max=max(256,min(65536,(int)($options['max_output_tokens']??$this->settings['writer_max_output_tokens']??4500)));$maxCont=max(0,min(5,(int)($options['max_continuations']??$this->settings['max_continuations']??3)));$tailChars=max(1000,min(16000,(int)($options['continuation_tail_chars']??$this->settings['continuation_tail_chars']??6000)));
        $payload=['model'=>$model,'messages'=>$baseMessages,'max_tokens'=>$max];if($system!=='')$payload['system']=$system;
        $assembled='';$usage=['input_tokens'=>0,'output_tokens'=>0,'total_tokens'=>0];$raw=[];$cont=0;$finish='';$actual=$model;$started=microtime(true);
        while(true){
            $body=$this->postWithFallback($payload,$key,$this->candidates($model));$raw[]=$body;$actual=trim((string)($body['model']??$model))?:$model;
            $part='';foreach((array)($body['content']??[])as$c){if(is_array($c)&&($c['type']??'')==='text')$part.=(string)($c['text']??'');}$part=trim($part);if($part==='')throw new RuntimeException('Anthropic не вернул текстовый результат.');
            $assembled=$assembled===''?$part:$this->nativeMerge($assembled,$part);$u=(array)($body['usage']??[]);$in=(int)($u['input_tokens']??0);$out=(int)($u['output_tokens']??0);$usage=$this->nativeAddUsage($usage,['input_tokens'=>$in,'output_tokens'=>$out,'total_tokens'=>$in+$out]);
            $finish=strtolower((string)($body['stop_reason']??''));if($finish!=='max_tokens')break;if($cont>=$maxCont)throw new RuntimeException('Anthropic оборвал ответ по лимиту токенов после '.($cont+1).' частей.');$cont++;
            if($schema){$max=min(65536,max($max+1024,$max*2));$payload['max_tokens']=$max;$payload['messages']=$baseMessages;$payload['messages'][]=['role'=>'user','content'=>'Предыдущий JSON оборвался. Верни заново полный компактный JSON без Markdown.'];$assembled='';}
            else{$tail=$this->nativeTail($assembled,$tailChars);$payload['messages']=$baseMessages;$payload['messages'][]=['role'=>'assistant','content'=>$tail];$payload['messages'][]=['role'=>'user','content'=>'Продолжи строго с места остановки, без повторов и вводных фраз. Заверши весь материал.'];}
        }
        return['provider'=>'anthropic','text'=>$assembled,'json'=>$schema?$this->nativeDecodeJson($assembled,'Anthropic'):null,'model'=>$actual,'requested_model'=>$requested,'auto_model_switch'=>$actual!==$model,'model_switch_reason'=>$actual!==$model?'provider_model_fallback':'','fallback_used'=>$actual!==$model,'interaction_id'=>(string)($raw[count($raw)-1]['id']??''),'usage'=>$usage,'sources'=>[],'duration_ms'=>(int)round((microtime(true)-$started)*1000),'finish_reason'=>$finish,'continuation_count'=>$cont,'request_count'=>count($raw),'max_output_tokens'=>$max,'truncated'=>false,'raw'=>end($raw)?:[],'raw_responses'=>$raw];
    }
    public function testConnection():array{return$this->interact('Ответь одним коротким словом: OK',['model'=>(string)($this->settings['test_model']??$this->settings['planner_model']??'')]);}
    public function listAvailableTextModels():array{return array_map(static fn(array$m):string=>(string)$m['id'],$this->listAvailableModelCatalog());}
    public function listAvailableModelCatalog():array
    {
        if($this->catalog!==null)return$this->catalog;$key=trim((string)($this->settings['api_key']??''));if($key==='')throw new RuntimeException('Anthropic API key не настроен.');$body=$this->request('GET','/models',null,$key);$out=[];
        foreach((array)($body['data']??[])as$m){if(!is_array($m))continue;$id=trim((string)($m['id']??''));if($id==='')continue;$out[]=['id'=>$id,'name'=>(string)($m['display_name']??$id),'description'=>'','free'=>false,'billing'=>'paid','context_length'=>(int)($m['context_window']??0),'prompt_per_million'=>0.0,'completion_per_million'=>0.0,'request_price'=>0.0,'supports_tools'=>true,'supports_structured'=>false,'supports_images'=>true,'supported_parameters'=>[]];}
        return$this->catalog=$out;
    }
    private function firstModel(string $key):string{try{$c=$this->listAvailableModelCatalog();return(string)($c[0]['id']??'');}catch(Throwable){return'';}}
    private function candidates(string $primary):array{$out=[];foreach([$primary,(string)($this->settings['fallback_model']??'')]as$m){$m=trim($m);if($m!==''&&!in_array($m,$out,true))$out[]=$m;}return$out;}
    private function postWithFallback(array &$payload,string $key,array $models):array{$last=null;foreach($models as$m){$payload['model']=$m;try{return$this->request('POST','/messages',$payload,$key);}catch(AiProviderApiException$e){$last=$e;if(!in_array($e->getCode(),[404,408,409,429,500,502,503,504],true))throw$e;}}if($last)throw$last;throw new RuntimeException('Нет доступной модели Anthropic.');}
    private function request(string $method,string $path,?array $payload,string $key):array
    {
        $base=rtrim((string)($this->settings['api_base']??'https://api.anthropic.com/v1'),'/');$url=$base.$path;$headers=['x-api-key'=>$key,'anthropic-version'=>'2023-06-01','content-type'=>'application/json','accept'=>'application/json'];$attempts=max(1,min(5,(int)($this->settings['max_attempts']??3)));$last=null;
        for($i=1;$i<=$attempts;$i++){try{$r=$this->transport?($this->transport)($method,$url,$payload,$headers):$this->nativeHttp($method,$url,$payload,$headers,max(20,min(300,(int)($this->settings['request_timeout']??120))));$status=(int)($r['status']??0);$json=json_decode((string)($r['body']??''),true);if($status>=200&&$status<300&&is_array($json))return$json;$retry=$this->nativeRetryAfter((array)($r['headers']??[]));$raw=is_array($json)?(string)($json['error']['message']??$json['message']??''):trim((string)($r['body']??''));$e=new AiProviderApiException('Anthropic API HTTP '.$status.($raw!==''?': '.$raw:''),$status,'anthropic',(string)($json['error']['type']??''),'',$retry);if(($status===429||$status>=500)&&$i<$attempts){usleep(min(8,$retry>0?$retry:2**($i-1))*1000000);continue;}throw$e;}catch(Throwable$e){$last=$e;if(in_array((int)$e->getCode(),[400,401,402,403,404],true)||$i>=$attempts)break;usleep(min(8,2**($i-1))*1000000);}}
        if($last instanceof AiProviderApiException)throw$last;throw new AiProviderApiException('Anthropic API недоступен: '.($last?->getMessage()??'неизвестная ошибка'),(int)($last?->getCode()??0),'anthropic','','',0,$last);
    }
}

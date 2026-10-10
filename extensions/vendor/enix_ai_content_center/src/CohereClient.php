<?php
namespace EnixExtension\AiContentCenter;

require_once __DIR__.'/AiProviderClientInterface.php';
require_once __DIR__.'/AiProviderApiException.php';
require_once __DIR__.'/NativeClientSupport.php';

use RuntimeException;
use Throwable;

final class CohereClient implements AiProviderClientInterface
{
    use NativeClientSupport;
    private array $settings; private $transport; private ?array $catalog=null;
    public function __construct(array $settings,?callable $transport=null){$this->settings=$settings;$this->transport=$transport;}
    public function providerId():string{return'cohere';} public function providerTitle():string{return'Cohere';}

    public function interact(string $input,array $options=[]):array
    {
        $key=trim((string)($this->settings['api_key']??''));if($key==='')throw new RuntimeException('Cohere API key не настроен.');
        $requested=trim((string)($options['model']??$this->settings['writer_model']??''));$model=$requested!==''?$requested:$this->firstModel();if($model==='')throw new RuntimeException('Не выбрана модель Cohere. Обновите каталог моделей.');
        $system=trim((string)($options['system']??''));$baseMessages=[];if($system!=='')$baseMessages[]=['role'=>'system','content'=>$system];$baseMessages[]=['role'=>'user','content'=>$input];
        $schema=is_array($options['schema']??null)?(array)$options['schema']:null;if($schema)$baseMessages[]=['role'=>'user','content'=>'Верни только ПОЛНЫЙ валидный JSON без Markdown по этой JSON Schema: '.json_encode($schema,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];
        $max=max(256,min(32768,(int)($options['max_output_tokens']??$this->settings['writer_max_output_tokens']??4500)));$maxCont=max(0,min(5,(int)($options['max_continuations']??$this->settings['max_continuations']??3)));$tailChars=max(1000,min(16000,(int)($options['continuation_tail_chars']??$this->settings['continuation_tail_chars']??6000)));
        $payload=['model'=>$model,'messages'=>$baseMessages,'max_tokens'=>$max,'stream'=>false];if($schema)$payload['response_format']=['type'=>'json_object','schema'=>$schema];
        $assembled='';$usage=['input_tokens'=>0,'output_tokens'=>0,'total_tokens'=>0];$raw=[];$cont=0;$finish='';$actual=$model;$started=microtime(true);$structuredNative=(bool)$schema;
        while(true){
            try{$body=$this->postWithFallback($payload,$key,$this->candidates($model));}
            catch(AiProviderApiException$e){if(!$schema||$e->getCode()!==400||!$structuredNative)throw$e;unset($payload['response_format']);$structuredNative=false;continue;}
            $raw[]=$body;$actual=trim((string)($body['model']??$model))?:$model;$part='';foreach((array)($body['message']['content']??[])as$c){if(is_array($c)&&isset($c['text']))$part.=(string)$c['text'];}$part=trim($part);if($part==='')throw new RuntimeException('Cohere не вернул текстовый результат.');$assembled=$assembled===''?$part:$this->nativeMerge($assembled,$part);
            $u=(array)($body['usage']??[]);$tokens=(array)($u['tokens']??[]);$billed=(array)($u['billed_units']??[]);$in=(int)($tokens['input_tokens']??$billed['input_tokens']??0);$out=(int)($tokens['output_tokens']??$billed['output_tokens']??0);$usage=$this->nativeAddUsage($usage,['input_tokens'=>$in,'output_tokens'=>$out,'total_tokens'=>$in+$out]);
            $finish=strtolower((string)($body['finish_reason']??''));if(!in_array($finish,['max_tokens','length'],true))break;if($cont>=$maxCont)throw new RuntimeException('Cohere оборвал ответ по лимиту токенов после '.($cont+1).' частей.');$cont++;
            if($schema){$max=min(32768,max($max+1024,$max*2));$payload['max_tokens']=$max;$payload['messages']=$baseMessages;$payload['messages'][]=['role'=>'user','content'=>'Предыдущий JSON оборвался. Верни заново полный компактный JSON без Markdown.'];$assembled='';}
            else{$tail=$this->nativeTail($assembled,$tailChars);$payload['messages']=$baseMessages;$payload['messages'][]=['role'=>'assistant','content'=>$tail];$payload['messages'][]=['role'=>'user','content'=>'Продолжи строго с места остановки, без повторов и вводных фраз. Заверши весь материал.'];}
        }
        return['provider'=>'cohere','text'=>$assembled,'json'=>$schema?$this->nativeDecodeJson($assembled,'Cohere'):null,'model'=>$actual,'requested_model'=>$requested,'auto_model_switch'=>$actual!==$model,'model_switch_reason'=>$actual!==$model?'provider_model_fallback':'','fallback_used'=>$actual!==$model,'interaction_id'=>(string)($raw[count($raw)-1]['id']??''),'usage'=>$usage,'sources'=>[],'duration_ms'=>(int)round((microtime(true)-$started)*1000),'finish_reason'=>$finish,'continuation_count'=>$cont,'request_count'=>count($raw),'max_output_tokens'=>$max,'truncated'=>false,'raw'=>end($raw)?:[],'raw_responses'=>$raw,'structured_mode'=>$structuredNative?'native':'prompt'];
    }
    public function testConnection():array{return$this->interact('Ответь одним коротким словом: OK',['model'=>(string)($this->settings['test_model']??$this->settings['planner_model']??'')]);}
    public function listAvailableTextModels():array{return array_map(static fn(array$m):string=>(string)$m['id'],$this->listAvailableModelCatalog());}
    public function listAvailableModelCatalog():array
    {
        if($this->catalog!==null)return$this->catalog;$key=trim((string)($this->settings['api_key']??''));if($key==='')throw new RuntimeException('Cohere API key не настроен.');$body=$this->request('GET','/v1/models?endpoint=chat',null,$key);$out=[];
        foreach((array)($body['models']??[])as$m){if(!is_array($m))continue;$id=trim((string)($m['name']??$m['id']??''));if($id==='')continue;$endpoints=array_map('strval',(array)($m['endpoints']??[]));if($endpoints&&!in_array('chat',$endpoints,true))continue;$out[]=['id'=>$id,'name'=>$id,'description'=>(string)($m['description']??''),'free'=>false,'billing'=>'mixed','context_length'=>(int)($m['context_length']??0),'prompt_per_million'=>0.0,'completion_per_million'=>0.0,'request_price'=>0.0,'supports_tools'=>true,'supports_structured'=>true,'supports_images'=>false,'supported_parameters'=>[]];}
        return$this->catalog=$out;
    }
    private function firstModel():string{try{$c=$this->listAvailableModelCatalog();return(string)($c[0]['id']??'');}catch(Throwable){return'';}}
    private function candidates(string$primary):array{$out=[];foreach([$primary,(string)($this->settings['fallback_model']??'')]as$m){$m=trim($m);if($m!==''&&!in_array($m,$out,true))$out[]=$m;}return$out;}
    private function postWithFallback(array&$payload,string$key,array$models):array{$last=null;foreach($models as$m){$payload['model']=$m;try{return$this->request('POST','/v2/chat',$payload,$key);}catch(AiProviderApiException$e){$last=$e;if(!in_array($e->getCode(),[404,408,409,429,500,502,503,504],true))throw$e;}}if($last)throw$last;throw new RuntimeException('Нет доступной модели Cohere.');}
    private function request(string$method,string$path,?array$payload,string$key):array
    {
        $base=rtrim((string)($this->settings['api_base']??'https://api.cohere.com'),'/');$url=$base.$path;$headers=['Authorization'=>'Bearer '.$key,'content-type'=>'application/json','accept'=>'application/json'];$attempts=max(1,min(5,(int)($this->settings['max_attempts']??3)));$last=null;
        for($i=1;$i<=$attempts;$i++){try{$r=$this->transport?($this->transport)($method,$url,$payload,$headers):$this->nativeHttp($method,$url,$payload,$headers,max(20,min(300,(int)($this->settings['request_timeout']??120))));$status=(int)($r['status']??0);$json=json_decode((string)($r['body']??''),true);if($status>=200&&$status<300&&is_array($json))return$json;$retry=$this->nativeRetryAfter((array)($r['headers']??[]));$raw=is_array($json)?(string)($json['message']??$json['error']['message']??''):trim((string)($r['body']??''));$e=new AiProviderApiException('Cohere API HTTP '.$status.($raw!==''?': '.$raw:''),$status,'cohere',(string)($json['error']['type']??''),'',$retry);if(($status===429||$status>=500)&&$i<$attempts){usleep(min(8,$retry>0?$retry:2**($i-1))*1000000);continue;}throw$e;}catch(Throwable$e){$last=$e;if(in_array((int)$e->getCode(),[400,401,402,403,404],true)||$i>=$attempts)break;usleep(min(8,2**($i-1))*1000000);}}
        if($last instanceof AiProviderApiException)throw$last;throw new AiProviderApiException('Cohere API недоступен: '.($last?->getMessage()??'неизвестная ошибка'),(int)($last?->getCode()??0),'cohere','','',0,$last);
    }
}

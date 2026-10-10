<?php
namespace EnixExtension\AiContentCenter;

use RuntimeException;

trait NativeClientSupport
{
    private function nativeHttp(string $method,string $url,?array $payload,array $headers,int $timeout=120): array
    {
        $body=$payload===null?'':(string)json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $lines=[];foreach($headers as$k=>$v)$lines[]=$k.': '.$v;
        if(function_exists('curl_init')){
            $ch=curl_init($url);$responseHeaders=[];
            $opts=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>$timeout,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_HTTPHEADER=>$lines,CURLOPT_ENCODING=>'',CURLOPT_HEADERFUNCTION=>static function($ch,string $line)use(&$responseHeaders):int{$len=strlen($line);$line=trim($line);if($line!==''&&str_contains($line,':')){[$n,$v]=array_map('trim',explode(':',$line,2));$responseHeaders[strtolower($n)]=$v;}return$len;}];
            if($payload!==null)$opts[CURLOPT_POSTFIELDS]=$body;curl_setopt_array($ch,$opts);$resp=curl_exec($ch);
            if($resp===false){$err=curl_error($ch);curl_close($ch);throw new RuntimeException('HTTP transport: '.$err);} $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
            return['status'=>$status,'body'=>(string)$resp,'headers'=>$responseHeaders];
        }
        if(!filter_var(ini_get('allow_url_fopen'),FILTER_VALIDATE_BOOL))throw new RuntimeException('Требуется PHP cURL или allow_url_fopen.');
        $opts=['method'=>$method,'timeout'=>$timeout,'ignore_errors'=>true,'header'=>implode("\r\n",$lines)."\r\n"];if($payload!==null)$opts['content']=$body;
        $resp=@file_get_contents($url,false,stream_context_create(['http'=>$opts]));$raw=$http_response_header??[];$status=0;$responseHeaders=[];
        if(isset($raw[0])&&preg_match('/\s(\d{3})\s/',(string)$raw[0],$m))$status=(int)$m[1];
        foreach($raw as$line)if(str_contains((string)$line,':')){[$n,$v]=array_map('trim',explode(':',(string)$line,2));$responseHeaders[strtolower($n)]=$v;}
        if($resp===false&&$status===0)throw new RuntimeException('Не удалось выполнить HTTPS-запрос.');
        return['status'=>$status,'body'=>(string)$resp,'headers'=>$responseHeaders];
    }
    private function nativeRetryAfter(array $h):int{$v=trim((string)($h['retry-after']??$h['Retry-After']??''));if($v==='')return 0;if(ctype_digit($v))return max(0,min(86400,(int)$v));$t=strtotime($v);return$t===false?0:max(0,min(86400,$t-time()));}
    private function nativeLength(string $v):int{return function_exists('mb_strlen')?mb_strlen($v,'UTF-8'):strlen($v);} private function nativeSlice(string $v,int $s,?int $l=null):string{return function_exists('mb_substr')?(string)mb_substr($v,$s,$l,'UTF-8'):($l===null?(string)substr($v,$s):(string)substr($v,$s,$l));}
    private function nativeTail(string $v,int $n):string{return$this->nativeLength($v)<=$n?$v:$this->nativeSlice($v,-$n);} private function nativeMerge(string $a,string $b):string{$a=rtrim($a);$b=ltrim($b);if($a==='')return$b;if($b==='')return$a;$max=min(4000,$this->nativeLength($a),$this->nativeLength($b));for($n=$max;$n>=24;$n--){if($this->nativeSlice($a,-$n)===$this->nativeSlice($b,0,$n))return$a.$this->nativeSlice($b,$n);}return$a."\n".$b;}
    private function nativeDecodeJson(string $t,string $title):array{$clean=trim(preg_replace('/^```(?:json)?\s*|\s*```$/i','',trim($t))??$t);$d=json_decode($clean,true);if(!is_array($d))throw new RuntimeException($title.' нарушил JSON-формат: '.json_last_error_msg());return$d;}
    private function nativeAddUsage(array $a,array $b):array{foreach(['input_tokens','output_tokens','total_tokens']as$k)$a[$k]=(int)($a[$k]??0)+(int)($b[$k]??0);return$a;}
}

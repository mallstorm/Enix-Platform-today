<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;
use RuntimeException;

/** Only administrator-listed HTTPS documents. DNS is checked and pinned; redirects are rejected. */
final class EditorialSourceReader
{
    public static function url(string $url): string
    {
        $p=parse_url(trim($url));
        if (!$p || ($p['scheme'] ?? '')!=='https' || empty($p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['fragment']) || (isset($p['port']) && $p['port']!==443)
            || !preg_match('/^[a-z0-9.-]+$/i',$p['host']) || !str_contains($p['host'],'.') || filter_var($p['host'],FILTER_VALIDATE_IP)
            || preg_match('/[\x00-\x20\\\\]/',trim($url))) { throw new RuntimeException('Источники: укажите публичный HTTPS URL без авторизации, IP-адреса и нестандартного порта.'); }
        return trim($url);
    }
    public function read(string $url): array
    {
        $url=self::url($url); $host=(string)parse_url($url,PHP_URL_HOST);
        $ips=gethostbynamel($host) ?: [];
        if (!$ips || !function_exists('curl_init')) { throw new RuntimeException('Для чтения источника нужны cURL и публичный DNS.'); }
        foreach ($ips as $ip) {
            if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) { throw new RuntimeException('Внутренний адрес источника запрещён.'); }
        }
        $body=''; $ch=curl_init($url);
        curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_RESOLVE=>[$host.':443:'.$ips[0]],CURLOPT_PROXY=>'',
            CURLOPT_USERAGENT=>'Enix-Editorial-Research/2',CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk) use (&$body): int {
                if (strlen($body)+strlen($chunk)>1048576) { return 0; } $body.=$chunk;return strlen($chunk);
            }]);
        $ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$type=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);curl_close($ch);
        if ($ok===false || $code!==200 || !preg_match('#(?:text/|application/(?:rss\+xml|atom\+xml|xml|json))#i',$type)) { throw new RuntimeException('Источник не прочитан: HTTP '.$code.'; перенаправления и двоичные файлы не принимаются.'); }
        // XML is retained as text, never evaluated; feed titles, dates and summaries remain usable.
        $body=preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is','',$body) ?? '';
        $body=preg_replace_callback('/<!\[CDATA\[(.*?)\]\]>/s',static fn($m)=>htmlspecialchars($m[1],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),$body) ?? '';
        $text=html_entity_decode(strip_tags(str_replace('><',">\n<",$body)),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $text=trim(preg_replace('/[\t ]+/u',' ',$text) ?? '');
        if ($text==='' || Text::len($text)>100000) { throw new RuntimeException('Источник пуст или длиннее 100 000 символов; укажите более точную страницу.'); }
        return ['url'=>$url,'title'=>$host,'text'=>$text,'retrieved_at'=>gmdate('c'),'checksum'=>hash('sha256',$text)];
    }
}

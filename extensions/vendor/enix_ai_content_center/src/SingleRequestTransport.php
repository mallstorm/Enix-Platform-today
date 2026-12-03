<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;
require_once __DIR__.'/NativeClientSupport.php';
use RuntimeException;

/** One reservation permits one billable POST, including provider-internal recovery paths. */
final class SingleRequestTransport
{
    use NativeClientSupport;
    private int $posts=0;
    public function __construct(private int $timeout=120,private $transport=null) {}
    public function __invoke(string $method,string $url,?array $payload,array $headers): array
    {
        if (strtoupper($method)==='POST' && ++$this->posts>1) { throw new RuntimeException('Дополнительный AI-запрос требует нового бюджетного резервирования.'); }
        return $this->transport?($this->transport)($method,$url,$payload,$headers):$this->nativeHttp($method,$url,$payload,$headers,$this->timeout);
    }
}

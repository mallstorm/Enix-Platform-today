<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingExternalApiConnectorService;

final class TradingExternalApiController extends BaseController
{
    public function claimAction():void{$this->worker('claim');}
    public function submitAction():void{$this->worker('submit');}
    public function failAction():void{$this->worker('fail');}
    private function worker(string $mode):void
    {
        try{$raw=(string)file_get_contents('php://input');$headers=['token'=>(string)($_SERVER['HTTP_X_ENIX_EXTERNAL_TOKEN']??''),'timestamp'=>(string)($_SERVER['HTTP_X_ENIX_EXTERNAL_TIMESTAMP']??''),'nonce'=>(string)($_SERVER['HTTP_X_ENIX_EXTERNAL_NONCE']??''),'signature'=>(string)($_SERVER['HTTP_X_ENIX_EXTERNAL_SIGNATURE']??'')];$service=new TradingExternalApiConnectorService($this->db,ROOT_DIR);$ip=(string)($_SERVER['REMOTE_ADDR']??'');$result=$mode==='claim'?$service->claimJob($raw,$headers,$ip):($mode==='submit'?$service->submitJob($raw,$headers,$ip):$service->reportJobFailure($raw,$headers,$ip));$this->json(['ok'=>true,'data'=>$result]);}
        catch(\Throwable $e){$this->json(['ok'=>false,'error'=>$e->getMessage()],422);}
    }
}

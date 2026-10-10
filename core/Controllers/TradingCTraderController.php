<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingCTraderOAuthService;

final class TradingCTraderController extends BaseController
{
    public function callbackAction(): void
    {
        try{$id=(new TradingCTraderOAuthService($this->db,ROOT_DIR))->completeAuthorization((string)($_GET['code']??''),(string)($_GET['state']??''),(string)($_GET['label']??'cTrader OAuth'));$this->json(['ok'=>true,'connection_id'=>$id,'message'=>'Read-only cTrader OAuth подключён. Вернитесь в админку и запустите обнаружение счетов.']);}
        catch(\Throwable $e){$this->json(['ok'=>false,'error'=>$e->getMessage()],422);}
    }
    public function claimAction(): void { $this->worker('claim'); }
    public function submitAction(): void { $this->worker('submit'); }
    public function failAction(): void { $this->worker('fail'); }
    private function worker(string $mode): void
    {
        try{$raw=(string)file_get_contents('php://input');$headers=['token'=>(string)($_SERVER['HTTP_X_ENIX_CTRADER_TOKEN']??''),'timestamp'=>(string)($_SERVER['HTTP_X_ENIX_CTRADER_TIMESTAMP']??''),'nonce'=>(string)($_SERVER['HTTP_X_ENIX_CTRADER_NONCE']??''),'signature'=>(string)($_SERVER['HTTP_X_ENIX_CTRADER_SIGNATURE']??'')];$service=new TradingCTraderOAuthService($this->db,ROOT_DIR);$ip=(string)($_SERVER['REMOTE_ADDR']??'');$result=$mode==='claim'?$service->claimJob($raw,$headers,$ip):($mode==='submit'?$service->submitJob($raw,$headers,$ip):$service->reportJobFailure($raw,$headers,$ip));$this->json(['ok'=>true,'data'=>$result]);}
        catch(\Throwable $e){$this->json(['ok'=>false,'error'=>$e->getMessage()],422);}
    }
}

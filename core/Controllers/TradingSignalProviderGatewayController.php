<?php
namespace Enix\Controllers;
use Enix\Services\Trading\TradingSignalProviderGatewayService;
final class TradingSignalProviderGatewayController extends BaseController
{
    private function service():TradingSignalProviderGatewayService{return new TradingSignalProviderGatewayService($this->db,ROOT_DIR);}
    public function providerHeartbeatAction():void{$this->respond(fn()=>$this->service()->providerHeartbeat((string)file_get_contents('php://input'),$this->headers(),(string)($_SERVER['REMOTE_ADDR']??'')));}
    public function providerEventAction():void{$this->respond(fn()=>$this->service()->ingestProviderEvent((string)file_get_contents('php://input'),$this->headers(),(string)($_SERVER['REMOTE_ADDR']??'')));}
    private function respond(callable $fn):void{try{$this->json(['ok'=>true,'data'=>$fn()]);}catch(\Throwable $e){$this->json(['ok'=>false,'error'=>$e->getMessage()],422);}}
    private function headers():array{return ['token'=>(string)($_SERVER['HTTP_X_ENIX_SIGNAL_TOKEN']??''),'timestamp'=>(string)($_SERVER['HTTP_X_ENIX_SIGNAL_TIMESTAMP']??''),'nonce'=>(string)($_SERVER['HTTP_X_ENIX_SIGNAL_NONCE']??''),'signature'=>(string)($_SERVER['HTTP_X_ENIX_SIGNAL_SIGNATURE']??'')];}
}

<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingSignalRealCopyService;

final class TradingSignalRealCopyController extends BaseController
{
    private function service():TradingSignalRealCopyService{return new TradingSignalRealCopyService($this->db,ROOT_DIR);}
    public function agentHeartbeatAction():void{$this->respond(fn()=>$this->service()->agentHeartbeat((string)file_get_contents('php://input'),$this->headers(),(string)($_SERVER['REMOTE_ADDR']??'')));}
    public function agentClaimAction():void{$this->respond(fn()=>$this->service()->claimAgentJob((string)file_get_contents('php://input'),$this->headers(),(string)($_SERVER['REMOTE_ADDR']??'')));}
    public function agentSubmitAction():void{$this->respond(fn()=>$this->service()->submitAgentResult((string)file_get_contents('php://input'),$this->headers(),(string)($_SERVER['REMOTE_ADDR']??'')));}
    public function agentFailAction():void{$this->respond(fn()=>$this->service()->reportAgentFailure((string)file_get_contents('php://input'),$this->headers(),(string)($_SERVER['REMOTE_ADDR']??'')));}
    public function agentReconcileAction():void{$this->respond(fn()=>$this->service()->reconcileAgentState((string)file_get_contents('php://input'),$this->headers(),(string)($_SERVER['REMOTE_ADDR']??'')));}
    private function respond(callable $fn):void{try{$this->json(['ok'=>true,'data'=>$fn()]);}catch(\Throwable $e){$this->json(['ok'=>false,'error'=>$e->getMessage()],422);}}
    private function headers():array{return ['token'=>(string)($_SERVER['HTTP_X_ENIX_SIGNAL_TOKEN']??''),'timestamp'=>(string)($_SERVER['HTTP_X_ENIX_SIGNAL_TIMESTAMP']??''),'nonce'=>(string)($_SERVER['HTTP_X_ENIX_SIGNAL_NONCE']??''),'signature'=>(string)($_SERVER['HTTP_X_ENIX_SIGNAL_SIGNATURE']??'')];}
}

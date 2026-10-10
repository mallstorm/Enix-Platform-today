<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingSignalRealCopyService;

/** Enix Platform 2.1.0: public subscriber setup contains only the real trading contour. */
final class TradingSignalsSubscriberController extends BaseController
{
    private function realService():TradingSignalRealCopyService{return new TradingSignalRealCopyService($this->db,ROOT_DIR);}
    private function userId():int{$user=$this->getCurrentUser()?:[];return (int)($user['id']??0);}

    public function indexAction():void
    {
        $this->requireAuth();
        $this->render('trading/signal-subscriptions',['subscriptions'=>$this->realService()->listForUser($this->userId()),'current_page'=>'trading-signal-subscriptions','layout_context'=>'trading','hide_sidebar'=>true,'flash'=>$this->getFlash()]);
    }
    public function realSetupAction():void
    {
        $this->requireAuth();$id=(int)($this->params['id']??0);
        $this->render('trading/signal-subscription-real-setup',['setup'=>$this->realService()->setupForUser($this->userId(),$id),'one_time_credentials'=>$this->popCredentials('signal_real_agent_credentials'),'current_page'=>'trading-signal-real-setup','layout_context'=>'trading','hide_sidebar'=>true,'flash'=>$this->getFlash()]);
    }
    public function saveRealSettingsAction():void
    {
        $this->requireAuth();$this->guardCsrf();$id=(int)($this->params['id']??0);$_POST['subscription_id']=$id;foreach(['copy_stop_levels','close_on_unsubscribe','copy_only_new_positions','protect_manual_positions'] as $field){$_POST[$field]=!empty($_POST[$field])?1:0;}$this->realService()->setupForUser($this->userId(),$id);$this->realService()->saveRiskProfile($_POST);$this->flash('success','Risk-профиль реального копирования сохранён.');$this->redirect(url('trading/signals/subscription/'.$id.'/real-setup'));
    }
    public function acceptRealConsentAction():void
    {
        $this->requireAuth();$this->guardCsrf();$id=(int)($this->params['id']??0);$this->realService()->recordConsentForUser($this->userId(),$id,$_POST,(string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''));$this->flash('success','Согласие на автоматическое real-copy зафиксировано. В базе сохранён только SHA-256 evidence hash.');$this->redirect(url('trading/signals/subscription/'.$id.'/real-setup'));
    }
    public function revokeRealConsentAction():void
    {
        $this->requireAuth();$this->guardCsrf();$id=(int)($this->params['id']??0);$this->realService()->revokeConsentForUser($this->userId(),$id);$this->flash('success','Согласие real-copy отозвано, подписка переведена на паузу.');$this->redirect(url('trading/signals/subscription/'.$id.'/real-setup'));
    }
    public function issueRealAgentTokenAction():void
    {
        $this->requireAuth();$this->guardCsrf();$id=(int)($this->params['id']??0);$_SESSION['signal_real_agent_credentials']=$this->realService()->issueAgentTokenForUser($this->userId(),$id,$_POST);$this->flash('success','Real-agent token выпущен. Скопируйте реквизиты сейчас: повторно secret не показывается.');$this->redirect(url('trading/signals/subscription/'.$id.'/real-setup'));
    }
    public function revokeRealAgentTokenAction():void
    {
        $this->requireAuth();$this->guardCsrf();$id=(int)($this->params['id']??0);$token=(int)($this->params['token_id']??0);$this->realService()->revokeAgentTokenForUser($this->userId(),$id,$token);$this->flash('success','Real-agent token отозван.');$this->redirect(url('trading/signals/subscription/'.$id.'/real-setup'));
    }

    private function guardCsrf():void{if(!$this->verifyCsrf()){http_response_code(419);exit('CSRF token mismatch');}}
    /** @return array<string,mixed> */
    private function popCredentials(string $key):array{$row=(array)($_SESSION[$key]??[]);unset($_SESSION[$key]);return $row;}
}

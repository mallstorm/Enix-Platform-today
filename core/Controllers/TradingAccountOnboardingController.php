<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingAccountOnboardingService;
use RuntimeException;
use Throwable;

final class TradingAccountOnboardingController extends BaseController
{
    private function service(): TradingAccountOnboardingService { return new TradingAccountOnboardingService($this->db, ROOT_DIR); }

    public function indexAction(): void
    {
        $user = $this->getCurrentUser();
        if (!$user) { $_SESSION['return_url']=url('trading/accounts'); $this->redirect(url('login')); }
        $this->render('trading/accounts-my', [
            'accounts'=>$this->service()->accountsForUser((int)$user['id']),
            'flash'=>$this->getFlash(),
            'current_page'=>'trading-accounts','layout_context'=>'trading','hide_sidebar'=>true,
        ]);
    }

    public function connectAction(): void
    {
        $user = $this->getCurrentUser();
        if (!$user) { $_SESSION['return_url']=url('trading/accounts/connect'); $this->redirect(url('login')); }
        if (is_post()) {
            if (!$this->verifyCsrf()) { $this->flash('error','Ошибка безопасности. Обновите страницу и повторите попытку.'); $this->redirect(url('trading/accounts/connect')); }
            try {
                $status=$this->service()->createAccountForUser((int)$user['id'], $_POST);
                $this->flash('success','Счёт зарегистрирован. Начинаем read-only подключение и сбор статистики.');
                $this->redirect(url('trading/accounts/'.(int)$status['account_id']));
            } catch (Throwable $e) {
                $this->flash('error',$e->getMessage());
                $this->redirect(url('trading/accounts/connect'));
            }
        }
        $this->render('trading/accounts-connect', [
            'portfolios'=>$this->service()->portfoliosForUser((int)$user['id']),
            'flash'=>$this->getFlash(),
            'current_page'=>'trading-account-connect','layout_context'=>'trading','hide_sidebar'=>true,
        ]);
    }

    public function viewAction(): void
    {
        $user = $this->getCurrentUser();
        if (!$user) { $_SESSION['return_url']=url('trading/accounts/'.(int)($this->params['id']??0)); $this->redirect(url('login')); }
        $id=(int)($this->params['id']??0);
        $account=$this->service()->accountForUser((int)$user['id'],$id);
        if(!$account){http_response_code(404);$this->render('trading/account-private',['account'=>null,'status'=>null,'flash'=>$this->getFlash(),'current_page'=>'trading-account-private','layout_context'=>'trading','hide_sidebar'=>true]);return;}
        $secret=(string)($_SESSION['trading_ownership_challenge_secret'][$id]??'');
        unset($_SESSION['trading_ownership_challenge_secret'][$id]);
        $this->render('trading/account-private',[
            'account'=>$account,
            'status'=>$this->service()->statusForUser((int)$user['id'],$id),
            'ownership_challenge_secret'=>$secret,
            'flash'=>$this->getFlash(),
            'current_page'=>'trading-account-private','layout_context'=>'trading','hide_sidebar'=>true,
        ]);
    }

    public function statusAction(): void
    {
        $user=$this->getCurrentUser();
        if(!$user){$this->json(['ok'=>false,'error'=>'auth_required'],401);}
        try{$this->json(['ok'=>true,'account'=>$this->service()->statusForUser((int)$user['id'],(int)($this->params['id']??0))]);}
        catch(Throwable $e){$this->json(['ok'=>false,'error'=>$e->getMessage()],404);}
    }

    public function retryAction(): void
    {
        $user=$this->getCurrentUser();if(!$user){$this->redirect(url('login'));}
        if(!$this->verifyCsrf()){$this->flash('error','Ошибка безопасности.');$this->redirect(url('trading/accounts'));}
        $id=(int)($this->params['id']??0);
        try{$this->service()->retrySync((int)$user['id'],$id);$this->flash('success','Повторная read-only синхронизация поставлена в очередь.');}
        catch(Throwable $e){$this->flash('error',$e->getMessage());}
        $this->redirect(url('trading/accounts/'.$id));
    }

    public function deleteAction(): void
    {
        $user=$this->getCurrentUser();if(!$user){$this->redirect(url('login'));}
        if(!$this->verifyCsrf()){$this->flash('error','Ошибка безопасности.');$this->redirect(url('trading/accounts'));}
        try{$this->service()->deleteAccountForUser((int)$user['id'],(int)($this->params['id']??0));$this->flash('success','Счёт удалён из мониторинга.');}
        catch(Throwable $e){$this->flash('error',$e->getMessage());}
        $this->redirect(url('trading/accounts'));
    }

    public function ownershipStartAction(): void
    {
        $user=$this->getCurrentUser();if(!$user){$this->redirect(url('login'));}
        $id=(int)($this->params['id']??0);
        if(!$this->verifyCsrf()){$this->flash('error','Ошибка безопасности.');$this->redirect(url('trading/accounts/'.$id));}
        try{$challenge=$this->service()->issueOwnershipChallenge((int)$user['id'],$id);$_SESSION['trading_ownership_challenge_secret'][$id]=(string)($challenge['challenge_secret']??'');$this->flash('success','Challenge создан. Скопируйте его сейчас и временно установите как инвестиционный пароль у брокера.');}
        catch(Throwable $e){$this->flash('error',$e->getMessage());}
        $this->redirect(url('trading/accounts/'.$id).'#ownership-verification');
    }

    public function ownershipVerifyAction(): void
    {
        $user=$this->getCurrentUser();if(!$user){$this->redirect(url('login'));}
        $id=(int)($this->params['id']??0);
        if(!$this->verifyCsrf()){$this->flash('error','Ошибка безопасности.');$this->redirect(url('trading/accounts/'.$id));}
        try{$this->service()->queueOwnershipVerification((int)$user['id'],$id);$this->flash('success','Read-only проверка владения поставлена в очередь. После подтверждения верните обычный инвестиционный пароль у брокера.');}
        catch(Throwable $e){$this->flash('error',$e->getMessage());}
        $this->redirect(url('trading/accounts/'.$id).'#ownership-verification');
    }

    public function brokersAction(): void
    {
        $user=$this->getCurrentUser();if(!$user){$this->json(['ok'=>false,'error'=>'auth_required'],401);}
        try{$rows=$this->service()->searchBrokers((string)($_GET['q']??''),(string)($_GET['platform']??'mt5'),40);$this->json(['ok'=>true,'items'=>$rows]);}
        catch(Throwable $e){$this->json(['ok'=>false,'error'=>$e->getMessage()],422);}
    }

    public function serversAction(): void
    {
        $user=$this->getCurrentUser();if(!$user){$this->json(['ok'=>false,'error'=>'auth_required'],401);}
        try{$rows=$this->service()->serversForBroker((int)($_GET['broker_id']??0),(string)($_GET['platform']??'mt5'));$this->json(['ok'=>true,'items'=>$rows]);}
        catch(Throwable $e){$this->json(['ok'=>false,'error'=>$e->getMessage()],422);}
    }

    public function brokerRequestAction(): void
    {
        $user=$this->getCurrentUser();if(!$user){$this->redirect(url('login'));}
        if(!$this->verifyCsrf()){$this->flash('error','Ошибка безопасности.');$this->redirect(url('trading/accounts/connect'));}
        try{$this->service()->createBrokerRegistryRequest((int)$user['id'],$_POST);$this->flash('success','Запрос отправлен на модерацию. После проверки брокер и сервер появятся в справочнике.');}
        catch(Throwable $e){$this->flash('error',$e->getMessage());}
        $this->redirect(url('trading/accounts/connect').'#broker-request');
    }
}

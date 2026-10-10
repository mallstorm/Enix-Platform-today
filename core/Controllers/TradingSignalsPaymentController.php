<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingSignalSubscriptionBillingService;
use Enix\Services\Trading\TradingSignalsCatalogService;

final class TradingSignalsPaymentController extends BaseController
{
    private function billing(): TradingSignalSubscriptionBillingService { return new TradingSignalSubscriptionBillingService($this->db, ROOT_DIR); }
    private function catalog(): TradingSignalsCatalogService { return new TradingSignalsCatalogService($this->db, ROOT_DIR); }

    public function subscribeAction(): void
    {
        $this->requireAuth();
        if (!$this->verifyCsrf()) { http_response_code(419); exit('CSRF token mismatch'); }
        $signal = $this->catalog()->publicProductBySlug((string)($this->params['slug'] ?? ''));
        if (!$signal) { http_response_code(404); exit('Signal not found'); }
        $user = $this->getCurrentUser() ?: [];
        $order = $this->billing()->createRubOrder((int)($user['id'] ?? 0), (int)$signal['id'], (int)($_POST['plan_id'] ?? 0));
        $this->redirect(url('trading/signals/order/' . rawurlencode((string)$order['order_code'])));
    }

    public function orderAction(): void
    {
        $this->requireAuth();
        $user = $this->getCurrentUser() ?: [];
        $order = $this->billing()->orderByCodeForUser((string)($this->params['code'] ?? ''), (int)($user['id'] ?? 0));
        $this->render('trading/signal-order', ['order'=>$order,'current_page'=>'trading-signal-order','layout_context'=>'trading','hide_sidebar'=>true]);
    }

    public function payAction(): void
    {
        $this->requireAuth();
        if (!$this->verifyCsrf()) { http_response_code(419); exit('CSRF token mismatch'); }
        $user = $this->getCurrentUser() ?: [];
        $code = (string)($this->params['code'] ?? '');
        $this->billing()->orderByCodeForUser($code, (int)($user['id'] ?? 0));
        $returnUrl = url('trading/signals/order/' . rawurlencode($code) . '?payment=return');
        $order = $this->billing()->beginPayment($code, $returnUrl);
        $confirmation = trim((string)($order['confirmation_url'] ?? ''));
        if ($confirmation !== '') { $this->redirect($confirmation); }
        $this->redirect(url('trading/signals/order/' . rawurlencode($code)));
    }

    public function renewAction():void
    {
        $this->requireAuth();if(!$this->verifyCsrf()){http_response_code(419);exit('CSRF token mismatch');}$user=$this->getCurrentUser()?:[];$order=$this->billing()->createRenewalOrder((int)($user['id']??0),(int)($this->params['id']??0));$this->redirect(url('trading/signals/order/'.rawurlencode((string)$order['order_code'])));
    }

    public function cancelAction():void
    {
        $this->requireAuth();if(!$this->verifyCsrf()){http_response_code(419);exit('CSRF token mismatch');}$user=$this->getCurrentUser()?:[];$this->billing()->cancelSubscriptionForUser((int)($user['id']??0),(int)($this->params['id']??0),false);$this->redirect(url('trading/signals'));
    }

    public function webhookAction(): void
    {
        try {
            $result = $this->billing()->processYooKassaWebhook((string)file_get_contents('php://input'), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
            $this->json(['ok'=>true,'data'=>$result]);
        } catch (\Throwable $e) { $this->json(['ok'=>false,'error'=>$e->getMessage()], 422); }
    }
}

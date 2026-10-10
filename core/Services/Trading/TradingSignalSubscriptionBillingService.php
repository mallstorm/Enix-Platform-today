<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0 RUB billing lifecycle for the proprietary Enix Platform Signals catalogue.
 *
 * Boundaries:
 * - accepts only RUB tariffs;
 * - activates catalogue subscriptions after a verified payment;
 * - does not create broker orders and does not unlock live trade execution;
 * - supports YooKassa redirect payments and SBP through YooKassa;
 * - supports a strictly local test confirmation method for smoke tests/admin staging.
 */
final class TradingSignalSubscriptionBillingService
{
    public const CURRENCY = 'RUB';
    public const DEFAULT_GATEWAY = 'yookassa';
    public const SUPPORTED_PAYMENT_METHODS = ['any','bank_card','sbp'];

    private DatabaseInterface $db;
    private string $rootDir;
    private TradingSecretVault $vault;
    /** @var null|callable(string,string,array<string,string>,array<string,mixed>,array<string,string>):array<string,mixed> */
    private $transport;

    /**
     * @param null|callable(string,string,array<string,string>,array<string,mixed>,array<string,string>):array<string,mixed> $transport
     */
    public function __construct(DatabaseInterface $db, string $rootDir, ?callable $transport = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir, '/\\');
        $this->vault = new TradingSecretVault($this->rootDir);
        $this->transport = $transport;
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $dashboard = [
            'signal_billing_gateways' => array_map(fn(array $row): array => $this->decorateGateway($row), $this->safeFindAll('trading_signal_payment_gateways', [], ['order'=>'id DESC'])),
            'signal_billing_orders' => array_map(fn(array $row): array => $this->decorateOrder($row), $this->safeFindAll('trading_signal_subscription_orders', [], ['order'=>'id DESC','limit'=>100])),
            'signal_billing_events' => $this->safeFindAll('trading_signal_payment_events', [], ['order'=>'id DESC','limit'=>100]),
            'signal_billing_currency' => self::CURRENCY,
            'signal_billing_webhook_endpoint' => '/api/trading/signals/payments/yookassa/webhook',
            'signal_billing_supported_payment_methods' => self::SUPPORTED_PAYMENT_METHODS,
        ];
        return array_merge($dashboard, (new TradingSignalSubscriptionLifecycleService($this->db, $this->rootDir))->dashboard());
    }

    /** @param array<string,mixed> $input */
    public function saveYooKassaSettings(array $input): int
    {
        $existing = $this->safeFindOne('trading_signal_payment_gateways', ['code'=>self::DEFAULT_GATEWAY]);
        $shopId = trim((string)($input['shop_id'] ?? ''));
        $secret = trim((string)($input['secret_key'] ?? ''));
        $now = $this->now();
        $data = [
            'code'=>self::DEFAULT_GATEWAY,
            'title'=>'ЮKassa',
            'mode'=>$this->enum((string)($input['mode'] ?? 'test'), ['test','live'], 'test'),
            'enabled'=>!empty($input['enabled']) ? 1 : 0,
            'payment_method'=>$this->enum((string)($input['payment_method'] ?? 'any'), self::SUPPORTED_PAYMENT_METHODS, 'any'),
            'enforce_ip_check'=>isset($input['enforce_ip_check']) ? (!empty($input['enforce_ip_check']) ? 1 : 0) : 1,
            'updated_at'=>$now,
        ];
        if ($shopId !== '') { $data['shop_id_cipher'] = $this->vault->encrypt($shopId, 'signal-yookassa-shop-id'); }
        elseif (!$existing) { $data['shop_id_cipher'] = ''; }
        if ($secret !== '') { $data['secret_cipher'] = $this->vault->encrypt($secret, 'signal-yookassa-secret'); }
        elseif (!$existing) { $data['secret_cipher'] = ''; }
        if ($existing) {
            $this->db->update('trading_signal_payment_gateways', $data, ['id'=>(int)$existing['id']]);
            return (int)$existing['id'];
        }
        $data['created_at'] = $now;
        return $this->db->insert('trading_signal_payment_gateways', $data);
    }

    /**
     * Create a RUB order linked to a logged-in CMS user.
     * @return array<string,mixed>
     */
    public function createRubOrder(int $userId, int $productId, int $planId, string $subscriberRefMasked = '', string $gateway = self::DEFAULT_GATEWAY): array
    {
        return $this->createOrder($userId,$productId,$planId,$subscriberRefMasked,$gateway,0);
    }

    /** Explicit renewal: no hidden recurring debit. @return array<string,mixed> */
    public function createRenewalOrder(int $userId,int $subscriptionId,string $gateway=self::DEFAULT_GATEWAY):array
    {
        $lifecycle=new TradingSignalSubscriptionLifecycleService($this->db,$this->rootDir);$subscription=$lifecycle->subscriptionForUser($subscriptionId,$userId);
        $plan=$this->safeFindOne('trading_signal_plans',['id'=>(int)($subscription['plan_id']??0),'product_id'=>(int)($subscription['product_id']??0)]);
        if(!$plan||!in_array((string)($plan['billing_period']??''),['monthly','yearly'],true)){throw new RuntimeException('Для этого тарифа явное продление не требуется.');}
        return $this->createOrder($userId,(int)$subscription['product_id'],(int)$subscription['plan_id'],(string)($subscription['subscriber_ref_masked']??''),$gateway,$subscriptionId);
    }

    /** @return array<string,mixed> */
    public function cancelSubscriptionForUser(int $userId,int $subscriptionId,bool $immediate=false):array{return (new TradingSignalSubscriptionLifecycleService($this->db,$this->rootDir))->requestCancellation($subscriptionId,$userId,$immediate);}
    public function maintainSubscriptionLifecycle():int{return (new TradingSignalSubscriptionLifecycleService($this->db,$this->rootDir))->refreshAll();}

    /** @return array<string,mixed> */
    private function createOrder(int $userId, int $productId, int $planId, string $subscriberRefMasked = '', string $gateway = self::DEFAULT_GATEWAY, int $renewalSubscriptionId = 0): array
    {
        if ($userId <= 0) { throw new RuntimeException('Для подписки требуется авторизация пользователя.'); }
        $product = $this->safeFindOne('trading_signal_products', ['id'=>$productId]);
        if (!$product || (string)($product['status'] ?? '') !== 'published' || empty($product['subscription_enabled'])) {
            throw new RuntimeException('Стратегия не опубликована или подписка отключена.');
        }
        $plan = $this->safeFindOne('trading_signal_plans', ['id'=>$planId,'product_id'=>$productId]);
        if (!$plan || (string)($plan['status'] ?? '') !== 'active') { throw new RuntimeException('Тариф стратегии не найден или выключен.'); }
        $currency = strtoupper(trim((string)($plan['currency'] ?? '')));
        if ($currency !== self::CURRENCY) { throw new RuntimeException('Для Enix Platform Signals принимаются только тарифы в RUB.'); }
        $amount = round(max(0, (float)($plan['price'] ?? 0)), 2);
        $gateway = $amount <= 0 ? 'free' : $this->enum(strtolower(trim($gateway)), [self::DEFAULT_GATEWAY], self::DEFAULT_GATEWAY);
        $orderCode = 'sigord_' . $this->base64Url(random_bytes(18));
        $idempotenceKey = 'sigpay_' . $this->base64Url(random_bytes(24));
        $masked = $this->maskSubscriberRef($subscriberRefMasked !== '' ? $subscriberRefMasked : 'user-' . $userId);
        $now = $this->now();
        $id = $this->db->insert('trading_signal_subscription_orders', [
            'order_code'=>$orderCode,
            'user_id'=>$userId,
            'subscriber_ref_hash'=>hash('sha256', 'user:' . $userId),
            'subscriber_ref_masked'=>$masked,
            'product_id'=>$productId,
            'plan_id'=>$planId,
            'order_kind'=>$renewalSubscriptionId>0?'renewal':'initial',
            'renewal_subscription_id'=>$renewalSubscriptionId,
            'amount'=>$amount,
            'currency'=>self::CURRENCY,
            'gateway_code'=>$gateway,
            'status'=>$amount <= 0 ? 'paid' : 'pending_payment',
            'provider_payment_id'=>'',
            'provider_status'=>$amount <= 0 ? 'succeeded' : '',
            'idempotence_key_hash'=>hash('sha256', $idempotenceKey),
            'idempotence_key_cipher'=>$this->vault->encrypt($idempotenceKey, 'signal-payment-idempotence'),
            'confirmation_url'=>'',
            'catalog_subscription_id'=>$renewalSubscriptionId,
            'paid_at'=>$amount <= 0 ? $now : null,
            'service_period_start'=>null,
            'service_period_end'=>null,
            'expires_at'=>date('Y-m-d H:i:s', time() + 86400),
            'created_at'=>$now,
            'updated_at'=>$now,
        ]);
        if ($amount <= 0) { $this->activateOrder($id, 'free_plan'); }
        return $this->decorateOrder($this->requireOrderById($id));
    }

    /** @return array<string,mixed> */
    public function beginPayment(string $orderCode, string $returnUrl): array
    {
        $order = $this->requireOrderByCode($orderCode);
        if ((string)($order['status'] ?? '') === 'paid') { return $this->decorateOrder($order); }
        if ((string)($order['status'] ?? '') !== 'pending_payment') { throw new RuntimeException('Заказ не ожидает оплату.'); }
        if ((string)($order['currency'] ?? '') !== self::CURRENCY) { throw new RuntimeException('Платёж должен быть в RUB.'); }
        if ((string)($order['gateway_code'] ?? '') !== self::DEFAULT_GATEWAY) { throw new RuntimeException('Неподдерживаемый платёжный шлюз.'); }
        $settings = $this->requireYooKassaSettings();
        $paymentMethod = (string)($settings['payment_method'] ?? 'any');
        $payload = [
            'amount'=>['value'=>number_format((float)$order['amount'], 2, '.', ''),'currency'=>self::CURRENCY],
            'capture'=>true,
            'confirmation'=>['type'=>'redirect','return_url'=>$this->safeHttpUrl($returnUrl)],
            'description'=>'Подписка Enix Platform Signals: заказ ' . (string)$order['order_code'],
            'metadata'=>[
                'enix_order_code'=>(string)$order['order_code'],
                'enix_order_id'=>(string)$order['id'],
                'enix_product_id'=>(string)$order['product_id'],
                'enix_plan_id'=>(string)$order['plan_id'],
            ],
        ];
        if ($paymentMethod !== 'any') { $payload['payment_method'] = ['type'=>$paymentMethod]; }
        $idempotence = $this->vault->decrypt((string)($order['idempotence_key_cipher'] ?? ''), 'signal-payment-idempotence');
        $response = $this->requestYooKassa('POST', '/v3/payments', $payload, ['Idempotence-Key'=>$idempotence]);
        $providerId = trim((string)($response['id'] ?? ''));
        if ($providerId === '') { throw new RuntimeException('ЮKassa не вернула идентификатор платежа.'); }
        $status = strtolower(trim((string)($response['status'] ?? 'pending')));
        $confirmationUrl = $this->safeOptionalHttpUrl((string)($response['confirmation']['confirmation_url'] ?? ''));
        $this->db->update('trading_signal_subscription_orders', [
            'provider_payment_id'=>$providerId,
            'provider_status'=>$status,
            'confirmation_url'=>$confirmationUrl,
            'updated_at'=>$this->now(),
        ], ['id'=>(int)$order['id']]);
        if ($status === 'succeeded') { $this->activateOrder((int)$order['id'], 'provider_immediate_success'); }
        return $this->decorateOrder($this->requireOrderById((int)$order['id']));
    }

    /**
     * Process a YooKassa webhook. Authenticity is checked using a provider GET
     * request and, when enabled, YooKassa source IP ranges.
     * @return array<string,mixed>
     */
    public function processYooKassaWebhook(string $rawBody, string $remoteIp = ''): array
    {
        $settings = $this->requireYooKassaSettings();
        if (!empty($settings['enforce_ip_check']) && !$this->isYooKassaIp($remoteIp)) {
            throw new RuntimeException('Webhook ЮKassa отклонён: IP-адрес не входит в разрешённые диапазоны.');
        }
        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || (string)($payload['type'] ?? '') !== 'notification') { throw new RuntimeException('Некорректное уведомление ЮKassa.'); }
        $event = strtolower(trim((string)($payload['event'] ?? '')));
        if (!in_array($event, ['payment.succeeded','payment.canceled'], true)) { throw new RuntimeException('Событие ЮKassa не поддерживается: ' . $event); }
        $providerPaymentId = trim((string)($payload['object']['id'] ?? ''));
        if ($providerPaymentId === '') { throw new RuntimeException('В webhook отсутствует идентификатор платежа.'); }
        $hash = hash('sha256', $rawBody);
        $existingEvent = $this->safeFindOne('trading_signal_payment_events', ['payload_hash'=>$hash]);
        if ($existingEvent) { return ['ok'=>true,'duplicate'=>true,'event_id'=>(int)$existingEvent['id']]; }
        $providerPayment = $this->requestYooKassa('GET', '/v3/payments/' . rawurlencode($providerPaymentId));
        $orderCode = trim((string)($providerPayment['metadata']['enix_order_code'] ?? ''));
        if ($orderCode === '') { throw new RuntimeException('ЮKassa-платёж не связан с заказом Enix Platform Signals.'); }
        $order = $this->requireOrderByCode($orderCode);
        if ((string)($order['provider_payment_id'] ?? '') !== '' && !hash_equals((string)$order['provider_payment_id'], $providerPaymentId)) {
            throw new RuntimeException('Идентификатор платежа не совпадает с заказом.');
        }
        $this->assertProviderPaymentMatchesOrder($providerPayment, $order);
        $providerStatus = strtolower(trim((string)($providerPayment['status'] ?? '')));
        $storedEventId = $this->db->insert('trading_signal_payment_events', [
            'order_id'=>(int)$order['id'],
            'gateway_code'=>self::DEFAULT_GATEWAY,
            'provider_payment_id'=>$providerPaymentId,
            'event_type'=>$event,
            'payload_hash'=>$hash,
            'payload_json'=>json_encode($this->redactWebhookPayload($payload), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            'remote_ip'=>substr($remoteIp, 0, 64),
            'verification_mode'=>!empty($settings['enforce_ip_check']) ? 'provider_get+ip' : 'provider_get',
            'status'=>'verified',
            'created_at'=>$this->now(),
        ]);
        $this->db->update('trading_signal_subscription_orders', ['provider_status'=>$providerStatus,'updated_at'=>$this->now()], ['id'=>(int)$order['id']]);
        if ($providerStatus === 'succeeded' && $event === 'payment.succeeded') {
            $this->activateOrder((int)$order['id'], 'verified_yookassa_webhook');
        } elseif ($providerStatus === 'canceled') {
            $this->db->update('trading_signal_subscription_orders', ['status'=>'canceled','updated_at'=>$this->now()], ['id'=>(int)$order['id']]);
        }
        return ['ok'=>true,'duplicate'=>false,'event_id'=>$storedEventId,'order'=>$this->decorateOrder($this->requireOrderById((int)$order['id']))];
    }

    /** Local staging helper. It is never exposed through a public route. */
    public function confirmTestOrder(string $orderCode): array
    {
        $settings = $this->requireYooKassaSettings();
        if ((string)($settings['mode'] ?? '') !== 'test') { throw new RuntimeException('Ручное подтверждение доступно только в test-режиме.'); }
        $order = $this->requireOrderByCode($orderCode);
        $this->db->update('trading_signal_subscription_orders', ['provider_status'=>'succeeded','updated_at'=>$this->now()], ['id'=>(int)$order['id']]);
        $this->activateOrder((int)$order['id'], 'admin_test_confirmation');
        return $this->decorateOrder($this->requireOrderById((int)$order['id']));
    }

    /** @return array<string,mixed> */
    public function orderByCodeForUser(string $orderCode, int $userId): array
    {
        $order = $this->requireOrderByCode($orderCode);
        if ($userId <= 0 || (int)($order['user_id'] ?? 0) !== $userId) { throw new RuntimeException('Заказ подписки не найден.'); }
        return $this->decorateOrder($order);
    }

    /** @return array<string,mixed> */
    private function activateOrder(int $orderId, string $source): array
    {
        $order = $this->requireOrderById($orderId);
        if ((string)($order['status'] ?? '') === 'paid' && (int)($order['catalog_subscription_id'] ?? 0) > 0) { return $order; }
        $plan = $this->safeFindOne('trading_signal_plans', ['id'=>(int)$order['plan_id'],'product_id'=>(int)$order['product_id']]);
        if (!$plan) { throw new RuntimeException('Тариф заказа больше не существует.'); }
        $this->db->beginTransaction();
        try {
            $paidAt = $this->now();
            $catalogSubscriptionId = (int)($order['renewal_subscription_id'] ?? $order['catalog_subscription_id'] ?? 0);
            $existingSubscription=$catalogSubscriptionId>0?$this->safeFindOne('trading_signal_subscriptions',['id'=>$catalogSubscriptionId]):null;
            if($catalogSubscriptionId>0&&(!$existingSubscription||(int)($existingSubscription['product_id']??0)!==(int)$order['product_id']||(int)($existingSubscription['plan_id']??0)!==(int)$order['plan_id']||(int)($existingSubscription['user_id']??0)!==(int)$order['user_id'])){throw new RuntimeException('Подписка продления не совпадает с заказом.');}
            $periodStart=$paidAt;if($existingSubscription){$oldEnd=(string)($existingSubscription['current_period_end']??$existingSubscription['expires_at']??'');if($oldEnd!==''&&(strtotime($oldEnd)?:0)>time()){$periodStart=$oldEnd;}}
            $expiresAt = $this->calculateSubscriptionExpiryFrom((string)($plan['billing_period'] ?? 'monthly'), (int)($plan['trial_days'] ?? 0),$periodStart);
            $fromStatus=(string)($existingSubscription['status']??'new');
            if ($catalogSubscriptionId <= 0) {
                $catalogSubscriptionId = $this->db->insert('trading_signal_subscriptions', [
                    'user_id'=>(int)$order['user_id'],'product_id'=>(int)$order['product_id'],'plan_id'=>(int)$order['plan_id'],
                    'subscriber_ref_masked'=>(string)$order['subscriber_ref_masked'],'status'=>'active','starts_at'=>$periodStart,
                    'current_period_start'=>$periodStart,'current_period_end'=>$expiresAt,'grace_until'=>null,'cancel_at_period_end'=>0,'canceled_at'=>null,'last_paid_order_id'=>$orderId,
                    'expires_at'=>$expiresAt,'created_at'=>$paidAt,'updated_at'=>$paidAt,
                ]);
            } else {
                $this->db->update('trading_signal_subscriptions', ['status'=>'active','current_period_start'=>$periodStart,'current_period_end'=>$expiresAt,'grace_until'=>null,'cancel_at_period_end'=>0,'canceled_at'=>null,'last_paid_order_id'=>$orderId,'expires_at'=>$expiresAt,'updated_at'=>$paidAt], ['id'=>$catalogSubscriptionId]);
            }
            $this->db->update('trading_signal_subscription_orders', [
                'status'=>'paid','provider_status'=>'succeeded','catalog_subscription_id'=>$catalogSubscriptionId,'paid_at'=>$paidAt,'service_period_start'=>$periodStart,'service_period_end'=>$expiresAt,'updated_at'=>$paidAt,
            ], ['id'=>$orderId]);
            (new TradingSignalSubscriptionLifecycleService($this->db,$this->rootDir))->recordActivation($catalogSubscriptionId,$orderId,$fromStatus,$periodStart,$expiresAt,(string)($order['order_kind']??'initial'));
            $this->db->insert('trading_signal_payment_events', [
                'order_id'=>$orderId,'gateway_code'=>(string)$order['gateway_code'],'provider_payment_id'=>(string)($order['provider_payment_id'] ?? ''),
                'event_type'=>'enix.subscription.activated','payload_hash'=>hash('sha256', 'activate:' . $orderId . ':' . $catalogSubscriptionId),
                'payload_json'=>json_encode(['source'=>$source,'catalog_subscription_id'=>$catalogSubscriptionId], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                'remote_ip'=>'','verification_mode'=>'internal','status'=>'applied','created_at'=>$paidAt,
            ]);
            $this->db->commit();
            (new TradingSignalsCatalogService($this->db, $this->rootDir))->refreshProductMetrics((int)$order['product_id']);
            return $this->requireOrderById($orderId);
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    private function requireYooKassaSettings(): array
    {
        $settings = $this->safeFindOne('trading_signal_payment_gateways', ['code'=>self::DEFAULT_GATEWAY]);
        if (!$settings || empty($settings['enabled'])) { throw new RuntimeException('Шлюз ЮKassa для Trading Signals не настроен или выключен.'); }
        $shopId = $this->vault->decrypt((string)($settings['shop_id_cipher'] ?? ''), 'signal-yookassa-shop-id');
        $secret = $this->vault->decrypt((string)($settings['secret_cipher'] ?? ''), 'signal-yookassa-secret');
        if ($shopId === '' || $secret === '') { throw new RuntimeException('Не заполнены shop_id и secret_key ЮKassa.'); }
        $settings['shop_id'] = $shopId;
        $settings['secret_key'] = $secret;
        return $settings;
    }

    /** @return array<string,mixed> */
    private function requestYooKassa(string $method, string $path, array $payload = [], array $headers = []): array
    {
        $settings = $this->requireYooKassaSettings();
        $url = 'https://api.yookassa.ru' . $path;
        $headerMap = array_merge(['Content-Type'=>'application/json'], $headers);
        $auth = ['username'=>(string)$settings['shop_id'],'password'=>(string)$settings['secret_key']];
        if (is_callable($this->transport)) {
            $response = ($this->transport)(strtoupper($method), $url, $headerMap, $payload, $auth);
            if (!is_array($response)) { throw new RuntimeException('Тестовый транспорт ЮKassa вернул некорректный ответ.'); }
            return $response;
        }
        if (!function_exists('curl_init')) { throw new RuntimeException('Для ЮKassa требуется расширение cURL.'); }
        $ch = curl_init($url);
        if ($ch === false) { throw new RuntimeException('Не удалось инициализировать запрос ЮKassa.'); }
        $curlHeaders = [];
        foreach ($headerMap as $name=>$value) { $curlHeaders[] = $name . ': ' . $value; }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>20,
            CURLOPT_CONNECTTIMEOUT=>10,
            CURLOPT_USERPWD=>(string)$settings['shop_id'] . ':' . (string)$settings['secret_key'],
            CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,
            CURLOPT_HTTPHEADER=>$curlHeaders,
            CURLOPT_CUSTOMREQUEST=>strtoupper($method),
        ]);
        if (strtoupper($method) !== 'GET') { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)); }
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if (!is_string($raw)) { throw new RuntimeException('Ошибка сети ЮKassa: ' . $error); }
        $decoded = json_decode($raw, true);
        if ($status < 200 || $status >= 300 || !is_array($decoded)) { throw new RuntimeException('ЮKassa вернула HTTP ' . $status . '.'); }
        return $decoded;
    }

    /** @param array<string,mixed> $providerPayment @param array<string,mixed> $order */
    private function assertProviderPaymentMatchesOrder(array $providerPayment, array $order): void
    {
        $amount = number_format((float)($providerPayment['amount']['value'] ?? -1), 2, '.', '');
        $expected = number_format((float)($order['amount'] ?? -2), 2, '.', '');
        $currency = strtoupper((string)($providerPayment['amount']['currency'] ?? ''));
        if ($amount !== $expected || $currency !== self::CURRENCY) { throw new RuntimeException('Сумма или валюта платежа ЮKassa не совпадает с заказом.'); }
        $providerOrderId = (int)($providerPayment['metadata']['enix_order_id'] ?? 0);
        if ($providerOrderId > 0 && $providerOrderId !== (int)$order['id']) { throw new RuntimeException('metadata платежа ЮKassa не совпадает с заказом.'); }
    }

    /** @return array<string,mixed> */
    private function requireOrderByCode(string $orderCode): array
    {
        $order = $this->safeFindOne('trading_signal_subscription_orders', ['order_code'=>trim($orderCode)]);
        if (!$order) { throw new RuntimeException('Заказ подписки не найден.'); }
        return $order;
    }

    /** @return array<string,mixed> */
    private function requireOrderById(int $id): array
    {
        $order = $this->safeFindOne('trading_signal_subscription_orders', ['id'=>$id]);
        if (!$order) { throw new RuntimeException('Заказ подписки не найден.'); }
        return $order;
    }

    /** @param array<string,mixed> $order @return array<string,mixed> */
    private function decorateOrder(array $order): array
    {
        unset($order['subscriber_ref_hash'], $order['idempotence_key_hash'], $order['idempotence_key_cipher']);
        $order['product'] = $this->safeFindOne('trading_signal_products', ['id'=>(int)($order['product_id'] ?? 0)]);
        $order['plan'] = $this->safeFindOne('trading_signal_plans', ['id'=>(int)($order['plan_id'] ?? 0)]);
        $order['subscription']=(int)($order['catalog_subscription_id']??0)>0?$this->safeFindOne('trading_signal_subscriptions',['id'=>(int)$order['catalog_subscription_id']]):null;
        return $order;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decorateGateway(array $row): array
    {
        $row['credentials_configured'] = !empty($row['shop_id_cipher']) && !empty($row['secret_cipher']);
        unset($row['shop_id_cipher'], $row['secret_cipher']);
        return $row;
    }

    /** @param array<string,mixed> $payload @return array<string,mixed> */
    private function redactWebhookPayload(array $payload): array
    {
        if (isset($payload['object']['payment_method'])) {
            $method = (array)$payload['object']['payment_method'];
            $payload['object']['payment_method'] = ['type'=>(string)($method['type'] ?? ''),'saved'=>!empty($method['saved'])];
        }
        unset($payload['object']['authorization_details'], $payload['object']['recipient'], $payload['object']['refunded_amount']);
        return $payload;
    }

    private function calculateSubscriptionExpiry(string $period, int $trialDays): ?string
    { return $this->calculateSubscriptionExpiryFrom($period,$trialDays,$this->now()); }

    private function calculateSubscriptionExpiryFrom(string $period,int $trialDays,string $base):?string
    {
        $days = max(0, $trialDays);
        if ($period === 'one_time') { return null; }
        $baseTs=strtotime($base)?:time();
        if ($period === 'yearly') { return date('Y-m-d H:i:s', strtotime('+1 year +' . $days . ' days',$baseTs)); }
        if ($period === 'free') { return $days > 0 ? date('Y-m-d H:i:s', strtotime('+' . $days . ' days',$baseTs)) : null; }
        return date('Y-m-d H:i:s', strtotime('+1 month +' . $days . ' days',$baseTs));
    }

    private function maskSubscriberRef(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return 'user-***'; }
        if (str_contains($value, '@')) { throw new RuntimeException('Не передавайте email в маскированную ссылку подписчика.'); }
        $safe = preg_replace('/[^A-Za-z0-9_.*-]/', '', $value) ?? '';
        if ($safe === '') { return 'user-***'; }
        if (str_contains($safe, '***')) { return substr($safe, 0, 191); }
        return substr($safe, 0, 8) . '-***-' . substr($safe, -4);
    }

    private function safeHttpUrl(string $url): string
    {
        $safe = $this->safeOptionalHttpUrl($url);
        if ($safe === '') { throw new RuntimeException('Некорректный return_url платежа.'); }
        return $safe;
    }

    private function safeOptionalHttpUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') { return ''; }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http','https'], true) ? substr($url, 0, 1000) : '';
    }

    private function isYooKassaIp(string $ip): bool
    {
        $ranges = ['185.71.76.0/27','185.71.77.0/27','77.75.153.0/25','77.75.156.11/32','77.75.156.35/32','77.75.154.128/25','2a02:5180::/32'];
        foreach ($ranges as $range) { if ($this->ipInCidr($ip, $range)) { return true; } }
        return false;
    }

    private function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $cidr, 2), 2, '');
        $ipBin = @inet_pton($ip); $subnetBin = @inet_pton($subnet);
        if (!is_string($ipBin) || !is_string($subnetBin) || strlen($ipBin) !== strlen($subnetBin)) { return false; }
        $bitsInt = (int)$bits; $maxBits = strlen($ipBin) * 8;
        if ($bitsInt < 0 || $bitsInt > $maxBits) { return false; }
        $bytes = intdiv($bitsInt, 8); $remaining = $bitsInt % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) { return false; }
        if ($remaining === 0) { return true; }
        $mask = (0xFF << (8 - $remaining)) & 0xFF;
        return (ord($ipBin[$bytes]) & $mask) === (ord($subnetBin[$bytes]) & $mask);
    }

    private function enum(string $value, array $allowed, string $default): string { return in_array($value, $allowed, true) ? $value : $default; }
    private function now(): string { return date('Y-m-d H:i:s'); }
    private function base64Url(string $value): string { return rtrim(strtr(base64_encode($value), '+/', '-_'), '='); }
    private function safeFindAll(string $table, array $conditions = [], array $options = []): array { try { return $this->db->findAll($table, $conditions, $options); } catch (Throwable $e) { return []; } }
    private function safeFindOne(string $table, array $conditions = []): ?array { try { return $this->db->findOne($table, $conditions); } catch (Throwable $e) { return null; } }
}

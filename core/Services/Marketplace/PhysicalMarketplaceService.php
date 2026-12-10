<?php
declare(strict_types=1);

namespace Enix\Services\Marketplace;

use Enix\Database\DatabaseInterface;
use DomainException;
use RuntimeException;
use Throwable;

/** Physical checkout, fulfillment and inventory. Not used to issue digital licenses. */
final class PhysicalMarketplaceService
{
    private ?bool $schemaReady = null;
    public function __construct(private DatabaseInterface $db) {}

    public function ready(): bool
    {
        if ($this->schemaReady !== null) { return $this->schemaReady; }
        try {
            foreach (['marketplace_fulfillment_products','marketplace_fulfillment_orders','marketplace_fulfillment_lines'] as $table) {
                if (method_exists($this->db, 'tableExists') && !$this->db->tableExists($table)) { return $this->schemaReady = false; }
                $this->db->count($table);
            }
            return $this->schemaReady = true;
        } catch (Throwable) { return $this->schemaReady = false; }
    }

    public function writable(): bool
    {
        if (!$this->ready()) { return false; }
        return ($this->db->getType()==='sqlite' && method_exists($this->db,'getRuntimeMode') && $this->db->getRuntimeMode()==='sqlite_standalone')
            || ($this->db->getType()==='mysql' && (!method_exists($this->db,'getPhysicalType') || $this->db->getPhysicalType()==='mysql'));
    }

    public function requireWritable(): void
    {
        if (!$this->writable()) { throw new DomainException('Заказы с остатками временно недоступны: нужна основная база с миграцией 005.'); }
    }

    public function product(int $productId): ?array
    {
        return $this->ready() ? $this->db->findOne('marketplace_fulfillment_products', ['product_id'=>$productId]) : null;
    }

    public function catalog(array $ids): array
    {
        if (!$ids || !$this->ready()) { return []; }
        $result=[];
        foreach ($this->db->findAll('marketplace_fulfillment_products',['product_id'=>array_values($ids)]) as $row) {
            $result[(int)$row['product_id']]=$row;
        }
        return $result;
    }

    public function order(int $orderId): ?array
    {
        return $this->ready() && $orderId > 0 ? $this->db->findOne('marketplace_fulfillment_orders',['order_id'=>$orderId]) : null;
    }

    public function details(array $physical, bool $forSeller=false): array
    {
        $keep=['order_id','seller_id','method','fulfillment_status','subtotal','shipping_amount','total','currency',
            'tracking_code','pickup_address','reservation_expires_at'];
        if ($forSeller) { $keep = array_merge($keep,['recipient_name','recipient_phone','delivery_address','buyer_note']); }
        $visible=array_intersect_key($physical,array_flip($keep));
        $visible['lines']=$this->db->findAll('marketplace_fulfillment_lines',['order_id'=>(int)$physical['order_id']],['order'=>'id ASC']);
        return $visible;
    }

    public function sellerPayment(int $sellerId): string
    {
        try {
            $row = $this->db->findOne('marketplace_fulfillment_sellers',['seller_id'=>$sellerId]);
            return (string)($row['payment_details'] ?? '');
        } catch (Throwable) { return ''; }
    }

    public function saveSellerPayment(int $sellerId,mixed $details): void
    {
        $this->requireWritable();
        if ($sellerId<=0) { throw new DomainException('Сначала войдите в кабинет продавца.'); }
        $details=self::text($details,1000);
        $row=$this->db->findOne('marketplace_fulfillment_sellers',['seller_id'=>$sellerId]);
        if ($details==='') { $this->db->delete('marketplace_fulfillment_sellers',['seller_id'=>$sellerId]); return; }
        if ($row) { $this->db->update('marketplace_fulfillment_sellers',['payment_details'=>$details],['seller_id'=>$sellerId]); }
        elseif ($this->db->insert('marketplace_fulfillment_sellers',['seller_id'=>$sellerId,'payment_details'=>$details])<=0) {
            throw new RuntimeException('Не удалось сохранить способ оплаты.');
        }
    }

    public function orderPaymentNote(int $orderId): ?string
    {
        try {
            $note=$this->db->findOne('marketplace_fulfillment_payment_notes',['order_id'=>$orderId]);
            return $note?(string)$note['payment_details']:null;
        } catch (Throwable) { return null; }
    }

    private static function text(mixed $value,int $max): string
    {
        return is_scalar($value) ? mb_substr(trim((string)$value),0,$max,'UTF-8') : '';
    }

    private static function money(mixed $value): int
    {
        $raw=self::text($value,30);
        if (!preg_match('/^\d{1,9}(?:[.,]\d{1,2})?$/D',$raw)) { throw new DomainException('Проверьте цену товара или доставки.'); }
        [$whole,$fraction]=array_pad(explode('.',str_replace(',','.',$raw),2),2,'');
        return (int)$whole * 100 + (int)str_pad($fraction,2,'0');
    }

    private static function amount(int $cents): string
    {
        if ($cents < 0 || $cents > 999999999999) { throw new DomainException('Сумма заказа вышла за допустимый предел.'); }
        return sprintf('%d.%02d',intdiv($cents,100),$cents%100);
    }

    public static function quantity(mixed $value): int
    {
        $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>99]]);
        if ($n===false) { throw new DomainException('Укажите количество от 1 до 99.'); }
        return $n;
    }

    public function productConfig(array $input): ?array
    {
        $type=(string)($input['product_type'] ?? 'digital');
        if ($type==='digital') { return null; }
        if ($type!=='physical') { throw new DomainException('Неизвестный тип товара.'); }
        $this->requireWritable();
        $stock=filter_var($input['stock_quantity'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
        $mode=(string)($input['shipping_mode'] ?? '');
        $address=self::text($input['pickup_address'] ?? '',500);
        if ($stock===false || !in_array($mode,['pickup','delivery','both'],true)) { throw new DomainException('Укажите остаток и способ получения.'); }
        if ($mode!=='delivery' && $address==='') { throw new DomainException('Укажите адрес самовывоза.'); }
        return ['stock_quantity'=>$stock,'shipping_mode'=>$mode,
            'shipping_price'=>self::amount($mode==='pickup'?0:self::money($input['shipping_price'] ?? '0')),
            'pickup_address'=>$mode==='delivery'?'':$address,
            'physical_delivery_label'=>self::text($input['physical_delivery_label'] ?? '',180),
            'physical_unit'=>self::text($input['physical_unit'] ?? '',80)];
    }

    /** Call within the same transaction as saving the product. Prevent changing an orderable product's historical type. */
    public function saveProductConfig(int $id, ?array $config, ?int $expectedStock=null): void
    {
        $old=$this->product($id);
        if (!$old && $config===null) { return; }
        $this->requireWritable();
        if ((bool)$old !== (bool)$config
            && ($this->db->count('marketplace_order_items',['product_id'=>$id]) || $this->db->count('marketplace_orders',['product_id'=>$id]))) {
            throw new DomainException('У товара уже есть заказы. Для смены типа создайте новую карточку.');
        }
        if ($config===null) { $this->db->delete('marketplace_fulfillment_products',['product_id'=>$id]); return; }
        if ($old) {
            if ($expectedStock !== null && $expectedStock !== (int)$old['stock_quantity']) {
                throw new DomainException('Пока вы редактировали карточку, остаток изменился. Обновите страницу.');
            }
            // Do not overwrite a concurrent reservation with the old stock value.
            $changed=$this->db->update('marketplace_fulfillment_products',$config,['product_id'=>$id,'stock_quantity'=>(int)$old['stock_quantity']]);
            if (!$changed && (int)($this->product($id)['stock_quantity'] ?? -1)!==(int)$config['stock_quantity']) {
                throw new DomainException('Остаток только что изменился. Обновите карточку и повторите.');
            }
        } elseif ($this->db->insert('marketplace_fulfillment_products',['product_id'=>$id]+$config)<=0) {
            throw new RuntimeException('Не удалось сохранить условия получения.');
        }
    }

    public function quote(array $cart,int $sellerId): array
    {
        if (!$cart || count($cart)>50 || $sellerId<0) { throw new DomainException('Выберите физические товары одного продавца.'); }
        $subtotal=0; $shipping=0; $currency=''; $pickup=''; $canPickup=true; $canDeliver=true; $lines=[];
        foreach ($cart as $productId=>$quantity) {
            $quantity=self::quantity($quantity);
            $p=$this->db->findOne('marketplace_products',['id'=>(int)$productId,'status'=>'published','author_id'=>$sellerId]);
            $sku=$this->product((int)$productId);
            if (!$p || !$sku) { throw new DomainException('Один из товаров больше не доступен. Обновите корзину.'); }
            if ($quantity>(int)$sku['stock_quantity']) { throw new DomainException('Недостаточно товара: '.self::text($p['title'] ?? 'Товар',120).'.'); }
            $lineCurrency=strtoupper((string)$p['currency']);
            if (!in_array($lineCurrency,['RUB','USD'],true) || ($currency!=='' && $currency!==$lineCurrency)) {
                throw new DomainException('Оформляйте товары в одной валюте отдельным заказом.');
            }
            $currency=$lineCurrency;
            $mode=$sku['shipping_mode'];
            $address=(string)$sku['pickup_address'];
            $canPickup=$canPickup && $mode!=='delivery' && $address!=='' && ($pickup==='' || $pickup===$address);
            if ($pickup==='') { $pickup=$address; }
            $canDeliver=$canDeliver && $mode!=='pickup';
            $base=self::money(number_format((float)$p['price'],2,'.',''));
            $discount=max(0,min(99,(int)($p['discount_percent'] ?? 0)));
            $unit=intdiv($base*(100-$discount)+50,100);
            $subtotal+=$unit*$quantity;
            if ($mode!=='pickup') { $shipping+=self::money($sku['shipping_price']); }
            $lines[]=['product'=>$p,'sku'=>$sku,'quantity'=>$quantity,'unit'=>$unit];
        }
        if (!$canPickup && !$canDeliver) { throw new DomainException('У товаров нет общего способа получения. Разделите заказ.'); }
        return ['seller_id'=>$sellerId,'currency'=>$currency,'subtotal'=>self::amount($subtotal),
            'shipping_price'=>self::amount($canDeliver?$shipping:0),'total'=>self::amount($subtotal+($canDeliver?$shipping:0)),
            'pickup_address'=>$canPickup?$pickup:'','pickup_allowed'=>$canPickup,'delivery_allowed'=>$canDeliver,'lines'=>$lines];
    }

    public function create(array $cart,int $sellerId,array $buyer,array $input,string $manualDetails=''): array
    {
        $this->requireWritable();
        if ((int)($buyer['id'] ?? 0)<=0 || ($buyer['status'] ?? '')!=='active') { throw new DomainException('Войдите на сайт для оформления заказа.'); }
        $this->expire();
        return $this->transaction(function () use ($cart,$sellerId,$buyer,$input,$manualDetails): array {
            $q=$this->quote($cart,$sellerId);
            $method=(string)($input['fulfillment_method'] ?? '');
            if (!in_array($method,['pickup','delivery'],true) || !$q[$method.'_allowed']) { throw new DomainException('Для этого заказа такой способ получения недоступен.'); }
            $payment=(string)($input['payment_method'] ?? '');
            if ($payment!=='manual_card' && !($payment==='pay_on_pickup' && $method==='pickup')) { throw new DomainException('Выберите доступный способ оплаты.'); }
            $name=self::text($input['recipient_name'] ?? '',150); $phone=self::text($input['recipient_phone'] ?? '',40);
            $address=$method==='delivery'?self::text($input['delivery_address'] ?? '',500):'';
            if ($name==='' || strlen(preg_replace('/\D/','',$phone) ?? '')<7 || ($method==='delivery' && $address==='')) {
                throw new DomainException('Укажите получателя, телефон и, для доставки, адрес.');
            }
            $now=gmdate('Y-m-d H:i:s');
            $shipping=$method==='delivery'?$q['shipping_price']:'0.00';
            $total=self::amount(self::money($q['subtotal'])+self::money($shipping));
            $first=(int)$q['lines'][0]['product']['id'];
            $id=$this->db->insert('marketplace_orders',[
                'order_code'=>'MP-P-'.strtoupper(bin2hex(random_bytes(8))), 'user_id'=>(int)$buyer['id'],'product_id'=>$first,
                'status'=>'pending_payment','amount'=>$total,'currency'=>$q['currency'],'customer_name'=>$name,
                'customer_email'=>(string)($buyer['email'] ?? ''),'payment_method'=>$payment,'payment_status'=>'waiting',
                'download_token'=>'','download_limit'=>0,'download_count'=>0,'created_at'=>$now,'updated_at'=>$now,
            ]);
            if ($id<=0) { throw new RuntimeException('Не создан заказ.'); }
            $details=['order_id'=>$id,'seller_id'=>$sellerId,'method'=>$method,'fulfillment_status'=>'awaiting_payment',
                'subtotal'=>$q['subtotal'],'shipping_amount'=>$shipping,'total'=>$total,'currency'=>$q['currency'],
                'recipient_name'=>$name,'recipient_phone'=>$phone,'delivery_address'=>$address,
                'pickup_address'=>$method==='pickup'?$q['pickup_address']:'','buyer_note'=>self::text($input['buyer_note'] ?? '',500),
                'tracking_code'=>'','created_at'=>$now,'updated_at'=>$now,'reservation_expires_at'=>gmdate('Y-m-d H:i:s',time()+86400)];
            if ($this->db->insert('marketplace_fulfillment_orders',$details)<=0) { throw new RuntimeException('Не сохранены условия получения.'); }
            $lines=$q['lines'];
            usort($lines,static fn($a,$b)=>(int)$a['product']['id']<=>(int)$b['product']['id']);
            foreach ($lines as $line) {
                $pid=(int)$line['product']['id']; $stock=(int)$line['sku']['stock_quantity']; $qty=$line['quantity'];
                if ($this->db->update('marketplace_fulfillment_products',['stock_quantity'=>$stock-$qty],['product_id'=>$pid,'stock_quantity'=>$stock])!==1) {
                    throw new DomainException('Остаток изменился. Обновите корзину.');
                }
                if ($this->db->insert('marketplace_order_items',[
                    'order_id'=>$id,'product_id'=>$pid,'product_title'=>$line['product']['title'],'version'=>'',
                    'price'=>self::amount($line['unit']*$qty),'currency'=>$q['currency'],'created_at'=>$now,
                ])<=0 || $this->db->insert('marketplace_fulfillment_lines',[
                    'order_id'=>$id,'product_id'=>$pid,'quantity'=>$qty,'unit_price'=>self::amount($line['unit']),
                    'physical_unit'=>(string)$line['sku']['physical_unit'],
                ])<=0) { throw new RuntimeException('Не сохранена позиция заказа.'); }
            }
            if ($payment==='manual_card' && $this->db->insert('marketplace_fulfillment_payment_notes',[
                'order_id'=>$id,'payment_details'=>self::text($manualDetails,1000),
            ])<=0) { throw new RuntimeException('Не удалось сохранить условия оплаты.'); }
            $this->event($id,$first,(int)$buyer['id'],'physical_order_created');
            return $this->db->findOne('marketplace_orders',['id'=>$id]) ?? throw new RuntimeException('Заказ не найден.');
        });
    }

    public function actions(array $physical,array $order): array
    {
        return match ($physical['fulfillment_status']) {
            'awaiting_payment' => $order['payment_method']==='pay_on_pickup'?['ready_pickup','cancelled']:['payment_confirmed','cancelled'],
            'processing' => [$physical['method']==='pickup'?'ready_pickup':'shipped','refund_confirmed'],
            'ready_pickup' => $order['status']==='pending_payment'?['completed','cancelled']:['completed','refund_confirmed'],
            'shipped' => ['completed'],
            default => [],
        };
    }

    public function changeStatus(int $orderId,string $status,int $sellerId,string $tracking=''): bool
    {
        return $status==='refund_confirmed'
            ? $this->transition($orderId,'cancelled',$sellerId,'','refunded')
            : $this->transition($orderId,$status,$sellerId,$tracking);
    }

    public function adminStatus(int $orderId,string $status): bool
    {
        return match($status) {
            'paid' => $this->transition($orderId,'payment_confirmed',null),
            'completed' => $this->transition($orderId,'completed',null),
            'cancelled','failed','expired','refunded' => $this->transition($orderId,'cancelled',null,'',$status),
            default => false,
        };
    }

    private function transition(int $id,string $target,?int $seller,string $tracking='',string $cancelledAs='cancelled'): bool
    {
        $this->requireWritable();
        return $this->transaction(function () use($id,$target,$seller,$tracking,$cancelledAs): bool {
            $f=$this->order($id); $o=$this->db->findOne('marketplace_orders',['id'=>$id]);
            if (!$f || !$o || ($seller!==null && (int)$f['seller_id']!==$seller)) { return false; }
            $old=(string)$f['fulfillment_status']; $next=$target;
            $payStatus=(string)$o['status']; $now=gmdate('Y-m-d H:i:s');
            if ($target==='payment_confirmed') {
                if (in_array($payStatus,['paid','completed'],true)) { return true; }
                if (($seller!==null && $o['payment_method']!=='manual_card') || $payStatus!=='pending_payment' || !in_array($old,['awaiting_payment','ready_pickup'],true)
                    || (string)$f['reservation_expires_at']<=$now) { return false; }
                $next=$old==='ready_pickup'?'ready_pickup':'processing'; $payStatus='paid';
            } elseif ($target==='cancelled') {
                if ($old==='cancelled') { return true; }
                $preparing=in_array($old,['awaiting_payment','processing','ready_pickup'],true);
                if (!$preparing || ($cancelledAs==='refunded' ? $payStatus!=='paid' : $payStatus!=='pending_payment')) { return false; }
                $payStatus=$cancelledAs;
            } else {
                if ($target===$old) { return true; }
                if (!in_array($target,$this->actions($f,$o),true) || ($payStatus==='pending_payment' && (string)$f['reservation_expires_at']<=$now)) { return false; }
                if ($target==='completed') { $payStatus='completed'; }
            }
            $fData=['fulfillment_status'=>$next,'updated_at'=>$now];
            if ($next==='shipped') { $fData['tracking_code']=self::text($tracking,100); }
            $changed=$this->db->update('marketplace_fulfillment_orders',$fData,['order_id'=>$id,'fulfillment_status'=>$old]);
            // The sole same-state transition confirms pickup pay; CAS on the payment row below serializes it.
            if (!$changed && $next!==$old) { throw new DomainException('Состояние заказа уже изменилось.'); }
            if ($payStatus!==$o['status']) {
                $paid=in_array($payStatus,['paid','completed'],true);
                $orderUpdate=['status'=>$payStatus,'payment_status'=>$paid?'paid':$payStatus,'updated_at'=>$now];
                if ($paid && empty($o['paid_at'])) { $orderUpdate['paid_at']=$now; }
                if ($payStatus==='refunded') { $orderUpdate['refunded_at']=$now; $orderUpdate['refund_reason']='Ручное подтверждение возврата'; }
                if ($this->db->update('marketplace_orders',$orderUpdate,['id'=>$id,'status'=>$o['status']])!==1) { throw new DomainException('Состояние оплаты уже изменилось.'); }
            }
            if ($payStatus==='completed' && $o['status']!=='completed') {
                foreach ($this->db->findAll('marketplace_fulfillment_lines',['order_id'=>$id]) as $line) {
                    $this->db->query('UPDATE {marketplace_products} SET sales_count = sales_count + ? WHERE id = ?', [(int)$line['quantity'],(int)$line['product_id']]);
                }
            }
            if ($next==='cancelled') {
                foreach ($this->db->findAll('marketplace_fulfillment_lines',['order_id'=>$id],['order'=>'product_id ASC']) as $line) {
                    $pid=(int)$line['product_id']; $sku=$this->product($pid); $stock=(int)($sku['stock_quantity'] ?? -1);
                    if ($stock<0 || $this->db->update('marketplace_fulfillment_products',['stock_quantity'=>$stock+(int)$line['quantity']],['product_id'=>$pid,'stock_quantity'=>$stock])!==1) {
                        throw new DomainException('Не удалось вернуть остаток. Повторите.');
                    }
                }
            }
            $this->event($id,(int)$o['product_id'],(int)$o['user_id'],'physical_'.$target);
            return true;
        });
    }

    public function expire(int $limit=50): int
    {
        if (!$this->writable()) { return 0; }
        $limit=max(1,min($limit,100));
        $expired=0; $now=gmdate('Y-m-d H:i:s');
        foreach (['awaiting_payment','ready_pickup'] as $status) {
            foreach ($this->db->findAll('marketplace_fulfillment_orders',['fulfillment_status'=>$status],['order'=>'reservation_expires_at ASC','limit'=>$limit]) as $row) {
                if ((string)$row['reservation_expires_at']>$now) { break; }
                try { if ($this->transition((int)$row['order_id'],'cancelled',null,'','expired')) { ++$expired; } }
                catch (Throwable) { /* May be retried at a subsequent tick. */ }
            }
        }
        return $expired;
    }

    private function event(int $orderId,int $productId,int $userId,string $key): void
    {
        $this->db->insert('marketplace_order_events',['order_id'=>$orderId,'product_id'=>$productId,'user_id'=>$userId,
            'event_key'=>$key,'message'=>'Физический заказ','created_at'=>gmdate('Y-m-d H:i:s')]);
    }

    private function transaction(callable $work): mixed
    {
        if (!$this->db->beginTransaction()) { throw new RuntimeException('Не удалось открыть транзакцию заказа.'); }
        try {
            $this->requireWritable();
            $value=$work();
            if (!$this->db->commit()) { throw new RuntimeException('Не удалось сохранить физический заказ.'); }
            return $value;
        } catch (Throwable $e) { $this->db->rollback(); throw $e; }
    }
}

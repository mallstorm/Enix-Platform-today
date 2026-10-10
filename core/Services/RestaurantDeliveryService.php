<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/** Enix Platform 2.1.0: restaurant menu, delivery orders and table booking domain. */
final class RestaurantDeliveryService
{
    private DatabaseInterface $db;
    public function __construct(DatabaseInterface $db){$this->db=$db;}

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $today=date('Y-m-d');$orders=$this->safeFindAll('restaurant_orders',[],['order'=>'id DESC']);$revenue=0.0;foreach($orders as $o){if(str_starts_with((string)($o['created_at']??''),$today)&&in_array((string)($o['status']??''),['accepted','cooking','ready','delivering','completed'],true)){$revenue+=(float)($o['total_amount']??0);}}
        return [
            'restaurant_categories'=>$this->safeFindAll('restaurant_menu_categories',[],['order'=>'position ASC, id DESC']),
            'restaurant_dishes'=>$this->decorateDishes($this->safeFindAll('restaurant_dishes',[],['order'=>'position ASC, id DESC'])),
            'restaurant_modifiers'=>$this->safeFindAll('restaurant_dish_modifiers',[],['order'=>'dish_id ASC, position ASC, id ASC']),
            'restaurant_delivery_zones'=>$this->safeFindAll('restaurant_delivery_zones',[],['order'=>'id DESC']),
            'restaurant_tables'=>$this->safeFindAll('restaurant_tables',[],['order'=>'title ASC, id ASC']),
            'restaurant_opening_hours'=>$this->safeFindAll('restaurant_opening_hours',[],['order'=>'weekday ASC, id ASC']),
            'restaurant_orders'=>$this->decorateOrders($orders),
            'restaurant_table_bookings'=>$this->decorateTableBookings($this->safeFindAll('restaurant_table_bookings',[],['order'=>'booking_at DESC, id DESC'])),
            'restaurant_kpi'=>[
                'new_orders'=>count(array_filter($orders,static fn(array $o):bool=>(string)($o['status']??'')==='new')),
                'cooking'=>count(array_filter($orders,static fn(array $o):bool=>(string)($o['status']??'')==='cooking')),
                'delivering'=>count(array_filter($orders,static fn(array $o):bool=>(string)($o['status']??'')==='delivering')),
                'revenue_today'=>round($revenue,2),
                'bookings_today'=>count(array_filter($this->safeFindAll('restaurant_table_bookings'),static fn(array $b):bool=>str_starts_with((string)($b['booking_at']??''),date('Y-m-d'))&&in_array((string)($b['status']??''),['pending','confirmed'],true))),
                'disabled_dishes'=>$this->safeCount('restaurant_dishes',['is_available'=>0]),
            ],
        ];
    }

    /** @param array<string,mixed> $input */
    public function saveCategory(array $input): int{$id=(int)($input['id']??0);$title=$this->required($input['title']??'','Название категории');$now=$this->now();$data=['slug'=>$this->uniqueSlug('restaurant_menu_categories',(string)($input['slug']??$title),$id),'title'=>$title,'description'=>trim((string)($input['description']??'')),'position'=>(int)($input['position']??100),'status'=>$this->enum((string)($input['status']??'active'),['active','archived'],'active'),'updated_at'=>$now];if($id>0&&$this->safeFindOne('restaurant_menu_categories',['id'=>$id])){$this->db->update('restaurant_menu_categories',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('restaurant_menu_categories',$data);}

    /** @param array<string,mixed> $input */
    public function saveDish(array $input): int{$id=(int)($input['id']??0);$categoryId=(int)($input['category_id']??0);$this->requireRow('restaurant_menu_categories',$categoryId,'Категория меню');$title=$this->required($input['title']??'','Название блюда');$now=$this->now();$data=['category_id'=>$categoryId,'slug'=>$this->uniqueSlug('restaurant_dishes',(string)($input['slug']??$title),$id),'title'=>$title,'description'=>trim((string)($input['description']??'')),'price'=>$this->money($input['price']??0),'currency'=>$this->currency((string)($input['currency']??'RUB')),'image_url'=>$this->safeUrl((string)($input['image_url']??''),'Ссылка на изображение'),'weight_text'=>substr(trim((string)($input['weight_text']??'')),0,64),'is_available'=>!empty($input['is_available'])?1:0,'position'=>(int)($input['position']??100),'status'=>$this->enum((string)($input['status']??'active'),['active','archived'],'active'),'updated_at'=>$now];if($id>0&&$this->safeFindOne('restaurant_dishes',['id'=>$id])){$this->db->update('restaurant_dishes',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('restaurant_dishes',$data);}

    /** @param array<string,mixed> $input */
    public function saveModifier(array $input): int{$dishId=(int)($input['dish_id']??0);$this->requireRow('restaurant_dishes',$dishId,'Блюдо');$now=$this->now();return $this->db->insert('restaurant_dish_modifiers',['dish_id'=>$dishId,'title'=>$this->required($input['title']??'','Название модификатора'),'price_delta'=>$this->money($input['price_delta']??0),'position'=>(int)($input['position']??100),'status'=>$this->enum((string)($input['status']??'active'),['active','archived'],'active'),'created_at'=>$now,'updated_at'=>$now]);}

    /** @param array<string,mixed> $input */
    public function saveDeliveryZone(array $input): int{$id=(int)($input['id']??0);$now=$this->now();$data=['title'=>$this->required($input['title']??'','Название зоны'),'description'=>trim((string)($input['description']??'')),'delivery_fee'=>$this->money($input['delivery_fee']??0),'min_order_amount'=>$this->money($input['min_order_amount']??0),'status'=>$this->enum((string)($input['status']??'active'),['active','archived'],'active'),'updated_at'=>$now];if($id>0&&$this->safeFindOne('restaurant_delivery_zones',['id'=>$id])){$this->db->update('restaurant_delivery_zones',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('restaurant_delivery_zones',$data);}

    /** @param array<string,mixed> $input */
    public function saveTable(array $input): int{$id=(int)($input['id']??0);$title=$this->required($input['title']??'','Название стола');$now=$this->now();$data=['title'=>$title,'capacity'=>max(1,(int)($input['capacity']??2)),'status'=>$this->enum((string)($input['status']??'active'),['active','maintenance','archived'],'active'),'updated_at'=>$now];if($id>0&&$this->safeFindOne('restaurant_tables',['id'=>$id])){$this->db->update('restaurant_tables',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('restaurant_tables',$data);}

    /** @param array<string,mixed> $input */
    public function saveOpeningHour(array $input): int{$weekday=max(1,min(7,(int)($input['weekday']??1)));$old=$this->safeFindOne('restaurant_opening_hours',['weekday'=>$weekday]);$now=$this->now();$data=['open_time'=>$this->time((string)($input['open_time']??'09:00')),'close_time'=>$this->time((string)($input['close_time']??'22:00')),'is_closed'=>!empty($input['is_closed'])?1:0,'updated_at'=>$now];if($old){$this->db->update('restaurant_opening_hours',$data,['id'=>(int)$old['id']]);return (int)$old['id'];}$data+=['weekday'=>$weekday,'created_at'=>$now];return $this->db->insert('restaurant_opening_hours',$data);}

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createOrder(array $input): array
    {
        if (empty($input['privacy_consent'])) { throw new RuntimeException('Необходимо согласие на обработку персональных данных.'); }
        $serviceType=$this->enum((string)($input['service_type']??'pickup'),['pickup','delivery'],'pickup');$items=(array)($input['items']??[]);if(!$items){throw new RuntimeException('Корзина пуста.');}$now=$this->now();$token=bin2hex(random_bytes(32));$subtotal=0.0;$prepared=[];
        foreach($items as $dishId=>$qty){$dish=$this->requireRow('restaurant_dishes',(int)$dishId,'Блюдо');$qty=max(0,min(50,(int)$qty));if($qty<1){continue;}if((string)($dish['status']??'')!=='active'||empty($dish['is_available'])){throw new RuntimeException('Блюдо «'.(string)$dish['title'].'» временно недоступно.');}$unit=(float)($dish['price']??0);$line=round($unit*$qty,2);$subtotal+=$line;$prepared[]=['dish'=>$dish,'quantity'=>$qty,'unit_price'=>$unit,'line_total'=>$line];}
        if(!$prepared){throw new RuntimeException('Добавьте хотя бы одно доступное блюдо.');}$zoneId=0;$fee=0.0;if($serviceType==='delivery'){$zoneId=(int)($input['delivery_zone_id']??0);$zone=$this->requireRow('restaurant_delivery_zones',$zoneId,'Зона доставки');if((string)($zone['status']??'')!=='active'){throw new RuntimeException('Зона доставки временно недоступна.');}if($subtotal<(float)($zone['min_order_amount']??0)){throw new RuntimeException('Минимальная сумма заказа для выбранной зоны: '.number_format((float)$zone['min_order_amount'],2,'.','').' RUB.');}$fee=(float)($zone['delivery_fee']??0);}
        $email=strtolower(trim((string)($input['email']??'')));if(!filter_var($email,FILTER_VALIDATE_EMAIL)){throw new RuntimeException('Укажите корректный email.');}$id=$this->db->insert('restaurant_orders',['manage_token_hash'=>hash('sha256',$token),'customer_name'=>$this->required($input['customer_name']??'','Имя клиента'),'email'=>$email,'phone'=>substr(trim((string)($input['phone']??'')),0,64),'service_type'=>$serviceType,'delivery_zone_id'=>$zoneId,'delivery_address'=>substr(trim((string)($input['delivery_address']??'')),0,1000),'comment'=>substr(trim((string)($input['comment']??'')),0,4000),'subtotal'=>round($subtotal,2),'delivery_fee'=>round($fee,2),'total_amount'=>round($subtotal+$fee,2),'currency'=>'RUB','status'=>'new','created_at'=>$now,'updated_at'=>$now]);foreach($prepared as $row){$dish=(array)$row['dish'];$this->db->insert('restaurant_order_items',['order_id'=>$id,'dish_id'=>(int)$dish['id'],'dish_title_snapshot'=>(string)$dish['title'],'unit_price'=>(float)$row['unit_price'],'quantity'=>(int)$row['quantity'],'line_total'=>(float)$row['line_total'],'created_at'=>$now]);}$this->orderEvent($id,'order_created',['service_type'=>$serviceType]);return ['order_id'=>$id,'manage_token'=>$token,'manage_url'=>'/restaurant/order/'.$token,'total_amount'=>round($subtotal+$fee,2),'currency'=>'RUB'];
    }

    public function setOrderStatus(int $id,string $status): void{$this->requireRow('restaurant_orders',$id,'Заказ');$status=$this->enum($status,['new','accepted','cooking','ready','delivering','completed','cancelled'],'new');$this->db->update('restaurant_orders',['status'=>$status,'updated_at'=>$this->now()],['id'=>$id]);$this->orderEvent($id,'status_changed',['status'=>$status]);}

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createTableBooking(array $input): array{if(empty($input['privacy_consent'])){throw new RuntimeException('Необходимо согласие на обработку персональных данных.');}$tableId=(int)($input['table_id']??0);$table=$this->requireRow('restaurant_tables',$tableId,'Стол');if((string)($table['status']??'')!=='active'){throw new RuntimeException('Стол временно недоступен.');}$at=$this->dateTime((string)($input['booking_at']??''),'Дата и время бронирования');if(strtotime($at)<time()){throw new RuntimeException('Нельзя забронировать стол в прошлом.');}$guests=max(1,(int)($input['guests']??1));if($guests>(int)($table['capacity']??1)){throw new RuntimeException('Количество гостей превышает вместимость стола.');}$this->assertTableAvailable($tableId,$at);$email=strtolower(trim((string)($input['email']??'')));if(!filter_var($email,FILTER_VALIDATE_EMAIL)){throw new RuntimeException('Укажите корректный email.');}$token=bin2hex(random_bytes(32));$now=$this->now();$id=$this->db->insert('restaurant_table_bookings',['table_id'=>$tableId,'manage_token_hash'=>hash('sha256',$token),'customer_name'=>$this->required($input['customer_name']??'','Имя клиента'),'email'=>$email,'phone'=>substr(trim((string)($input['phone']??'')),0,64),'booking_at'=>$at,'guests'=>$guests,'status'=>'pending','comment'=>substr(trim((string)($input['comment']??'')),0,4000),'created_at'=>$now,'updated_at'=>$now]);return ['booking_id'=>$id,'manage_token'=>$token,'manage_url'=>'/restaurant/table-booking/'.$token];}

    /** @return array<int,array<string,mixed>> */
    public function publicMenu(): array{$cats=$this->safeFindAll('restaurant_menu_categories',['status'=>'active'],['order'=>'position ASC, id ASC']);foreach($cats as &$cat){$cat['dishes']=$this->decorateDishes($this->safeFindAll('restaurant_dishes',['category_id'=>(int)$cat['id'],'status'=>'active','is_available'=>1],['order'=>'position ASC, id ASC']),true);}unset($cat);return $cats;}
    /** @return array<string,mixed> */ public function orderByToken(string $token): array{$row=$this->recordByToken('restaurant_orders',$token,'Заказ');return $this->decorateOrder($row,true);}
    /** @return array<string,mixed> */ public function tableBookingByToken(string $token): array{$row=$this->recordByToken('restaurant_table_bookings',$token,'Бронирование стола');unset($row['manage_token_hash']);$row['table']=$this->safeFindOne('restaurant_tables',['id'=>(int)($row['table_id']??0)]);return $row;}
    public function cancelTableBookingByToken(string $token): array{$row=$this->recordByToken('restaurant_table_bookings',$token,'Бронирование стола');$this->db->update('restaurant_table_bookings',['status'=>'cancelled','updated_at'=>$this->now()],['id'=>(int)$row['id']]);return $this->tableBookingByToken($token);}

    /** @return array<string,mixed> */
    public function seedDemo(): array{$cat=$this->safeFindOne('restaurant_menu_categories',['slug'=>'osnovnoe-menu']);$catId=(int)($cat['id']??0);if($catId<=0){$catId=$this->saveCategory(['title'=>'Основное меню','slug'=>'osnovnoe-menu']);}$dish=$this->safeFindOne('restaurant_dishes',['slug'=>'pasta-pomodoro']);$dishId=(int)($dish['id']??0);if($dishId<=0){$dishId=$this->saveDish(['category_id'=>$catId,'title'=>'Паста Pomodoro','slug'=>'pasta-pomodoro','description'=>'Томатный соус, базилик и пармезан.','price'=>590,'currency'=>'RUB','is_available'=>1]);}$zone=$this->safeFindOne('restaurant_delivery_zones',['title'=>'Центр']);$zoneId=(int)($zone['id']??0);if($zoneId<=0){$zoneId=$this->saveDeliveryZone(['title'=>'Центр','delivery_fee'=>150,'min_order_amount'=>900]);}$table=$this->safeFindOne('restaurant_tables',['title'=>'Стол 1']);$tableId=(int)($table['id']??0);if($tableId<=0){$tableId=$this->saveTable(['title'=>'Стол 1','capacity'=>4]);}return ['category_id'=>$catId,'dish_id'=>$dishId,'zone_id'=>$zoneId,'table_id'=>$tableId];}

    private function assertTableAvailable(int $tableId,string $at): void{$from=strtotime($at)-5400;$to=strtotime($at)+5400;foreach($this->safeFindAll('restaurant_table_bookings',['table_id'=>$tableId]) as $b){if(!in_array((string)($b['status']??''),['pending','confirmed'],true)){continue;}$ts=strtotime((string)($b['booking_at']??''));if($ts>=$from&&$ts<=$to){throw new RuntimeException('Стол уже забронирован на близкое время.');}}}
    /** @return array<string,mixed> */ private function recordByToken(string $table,string $token,string $label): array{if(!preg_match('/^[a-f0-9]{64}$/',$token)){throw new RuntimeException('Недействительная ссылка.');}$row=$this->safeFindOne($table,['manage_token_hash'=>hash('sha256',$token)]);if(!$row){throw new RuntimeException($label.' не найден.');}return $row;}
    private function orderEvent(int $orderId,string $type,array $details=[]): void{try{$this->db->insert('restaurant_order_events',['order_id'=>$orderId,'event_type'=>$type,'details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$this->now()]);}catch(Throwable $e){}}
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */ private function decorateDishes(array $rows,bool $public=false): array{foreach($rows as &$r){$r['category']=$this->safeFindOne('restaurant_menu_categories',['id'=>(int)($r['category_id']??0)]);$r['modifiers']=$this->safeFindAll('restaurant_dish_modifiers',['dish_id'=>(int)($r['id']??0),'status'=>'active'],['order'=>'position ASC,id ASC']);if($public){unset($r['created_at'],$r['updated_at']);}}unset($r);return $rows;}
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */ private function decorateOrders(array $rows): array{return array_map(fn(array $r):array=>$this->decorateOrder($r,false),$rows);}
    /** @return array<string,mixed> */ private function decorateOrder(array $r,bool $public): array{unset($r['manage_token_hash']);$r['items']=$this->safeFindAll('restaurant_order_items',['order_id'=>(int)($r['id']??0)],['order'=>'id ASC']);if($public){unset($r['delivery_address']);}return $r;}
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */ private function decorateTableBookings(array $rows): array{foreach($rows as &$r){unset($r['manage_token_hash']);$r['table']=$this->safeFindOne('restaurant_tables',['id'=>(int)($r['table_id']??0)]);}unset($r);return $rows;}
    /** @return array<string,mixed> */ private function requireRow(string $table,int $id,string $label): array{$r=$id>0?$this->safeFindOne($table,['id'=>$id]):null;if(!$r){throw new RuntimeException($label.' не найден.');}return $r;}
    private function uniqueSlug(string $table,string $value,int $ignore=0): string{$base=$this->slug($value)?:'item';$slug=$base;$i=2;while(($r=$this->safeFindOne($table,['slug'=>$slug]))&&(int)($r['id']??0)!==$ignore){$slug=$base.'-'.$i++;}return $slug;}
    private function slug(string $v): string{$v=function_exists('mb_strtolower')?mb_strtolower(trim($v),'UTF-8'):strtolower(trim($v));$v=preg_replace('/[^a-z0-9а-яё_-]+/u','-',$v)??'';return trim($v,'-_');}
    private function required(mixed $v,string $label): string{$v=trim((string)$v);if($v===''){throw new RuntimeException($label.' обязательно.');}return $v;}
    private function money(mixed $v): float{if(!is_numeric($v)||(float)$v<0){throw new RuntimeException('Стоимость должна быть неотрицательным числом.');}return round((float)$v,2);}
    private function currency(string $v): string{$v=strtoupper(substr(preg_replace('/[^A-Za-z]/','',$v)??'',0,8));return $v!==''?$v:'RUB';}
    private function safeUrl(string $v,string $label): string{$v=trim($v);if($v!==''&&!preg_match('#^https?://#i',$v)){throw new RuntimeException($label.' должна начинаться с http:// или https://.');}return $v;}
    private function dateTime(string $v,string $label): string{$ts=strtotime(trim($v));if(!$ts){throw new RuntimeException($label.': укажите корректные дату и время.');}return date('Y-m-d H:i:s',$ts);}
    private function time(string $v): string{if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$v)){throw new RuntimeException('Укажите время в формате HH:MM.');}return $v.':00';}
    private function enum(string $v,array $allowed,string $fallback): string{return in_array($v,$allowed,true)?$v:$fallback;}
    private function now(): string{return date('Y-m-d H:i:s');}
    private function safeCount(string $t,array $w=[]): int{try{return $this->db->count($t,$w);}catch(Throwable $e){return 0;}}
    /** @return array<int,array<string,mixed>> */ private function safeFindAll(string $t,array $w=[],array $o=[]): array{try{return $this->db->findAll($t,$w,$o);}catch(Throwable $e){return [];}}
    /** @return array<string,mixed>|null */ private function safeFindOne(string $t,array $w=[]): ?array{try{return $this->db->findOne($t,$w);}catch(Throwable $e){return null;}}
}

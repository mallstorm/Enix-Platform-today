<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/** Enix Platform 2.1.0: hotel and apartments booking domain. */
final class HotelResidenceService
{
    private DatabaseInterface $db;
    public function __construct(DatabaseInterface $db){$this->db=$db;}

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $today=date('Y-m-d'); $month=date('Y-m');
        $bookings=$this->safeFindAll('hotel_bookings',[],['order'=>'id DESC']);
        $rooms=$this->decorateRooms($this->safeFindAll('hotel_rooms',[],['order'=>'position ASC, id DESC']));
        $confirmed=array_values(array_filter($bookings,static fn(array $b):bool=>in_array((string)($b['status']??''),['confirmed','checked_in','checked_out'],true)));
        $occupiedToday=[];$arrivals=[];$departures=[];$monthRevenue=0.0;
        foreach($confirmed as $b){$in=(string)($b['check_in_date']??'');$out=(string)($b['check_out_date']??'');if($in<=$today&&$out>$today){$occupiedToday[(int)($b['room_id']??0)]=true;}if($in>=$today&&$in<=date('Y-m-d',strtotime('+7 day'))){$arrivals[]=$b;}if($out>=$today&&$out<=date('Y-m-d',strtotime('+7 day'))){$departures[]=$b;}if(str_starts_with((string)($b['created_at']??''),$month)){$monthRevenue+=(float)($b['total_amount']??0);}}
        return [
            'hotel_room_types'=>$this->safeFindAll('hotel_room_types',[],['order'=>'position ASC, id DESC']),
            'hotel_rooms'=>$rooms,
            'hotel_amenities'=>$this->safeFindAll('hotel_amenities',[],['order'=>'position ASC, id DESC']),
            'hotel_rates'=>$this->safeFindAll('hotel_rates',[],['order'=>'id DESC']),
            'hotel_rate_periods'=>$this->safeFindAll('hotel_rate_periods',[],['order'=>'date_from DESC, id DESC']),
            'hotel_bookings'=>$this->decorateBookings($bookings),
            'hotel_guests'=>$this->safeFindAll('hotel_guests',[],['order'=>'id DESC']),
            'hotel_kpi'=>[
                'free_today'=>max(0,count($rooms)-count($occupiedToday)),
                'occupied_today'=>count($occupiedToday),
                'arrivals_7d'=>count($arrivals),
                'departures_7d'=>count($departures),
                'bookings_month'=>count(array_filter($bookings,static fn(array $b):bool=>str_starts_with((string)($b['created_at']??''),date('Y-m')))),
                'revenue_month'=>round($monthRevenue,2),
            ],
        ];
    }

    /** @param array<string,mixed> $input */
    public function saveRoomType(array $input): int
    {
        $id=(int)($input['id']??0);$now=$this->now();$title=$this->required($input['title']??'','Название типа номера');$data=[
            'slug'=>$this->uniqueSlug('hotel_room_types',(string)($input['slug']??$title),$id),'title'=>$title,'description'=>trim((string)($input['description']??'')),
            'capacity_adults'=>max(1,(int)($input['capacity_adults']??2)),'capacity_children'=>max(0,(int)($input['capacity_children']??0)),'base_price'=>$this->money($input['base_price']??0),
            'currency'=>$this->currency((string)($input['currency']??'RUB')),'image_url'=>$this->safeUrl((string)($input['image_url']??''),'Ссылка на изображение'),
            'position'=>(int)($input['position']??100),'status'=>$this->enum((string)($input['status']??'draft'),['draft','published','archived'],'draft'),'updated_at'=>$now,
        ];
        if($id>0&&$this->safeFindOne('hotel_room_types',['id'=>$id])){$this->db->update('hotel_room_types',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('hotel_room_types',$data);
    }

    /** @param array<string,mixed> $input */
    public function saveRoom(array $input): int
    {
        $id=(int)($input['id']??0);$typeId=(int)($input['room_type_id']??0);$this->requireRow('hotel_room_types',$typeId,'Тип номера');$number=$this->required($input['room_number']??'','Номер комнаты');$old=$this->safeFindOne('hotel_rooms',['room_number'=>$number]);if($old&&(int)($old['id']??0)!==$id){throw new RuntimeException('Номер комнаты уже существует.');}$now=$this->now();$data=['room_type_id'=>$typeId,'room_number'=>$number,'floor'=>trim((string)($input['floor']??'')),'notes'=>trim((string)($input['notes']??'')),'position'=>(int)($input['position']??100),'status'=>$this->enum((string)($input['status']??'active'),['active','maintenance','archived'],'active'),'updated_at'=>$now];if($id>0&&$this->safeFindOne('hotel_rooms',['id'=>$id])){$this->db->update('hotel_rooms',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('hotel_rooms',$data);
    }

    /** @param array<string,mixed> $input */
    public function saveAmenity(array $input): int
    {
        $id=(int)($input['id']??0);$title=$this->required($input['title']??'','Название удобства');$now=$this->now();$data=['slug'=>$this->uniqueSlug('hotel_amenities',(string)($input['slug']??$title),$id),'title'=>$title,'icon'=>substr(trim((string)($input['icon']??'')),0,64),'position'=>(int)($input['position']??100),'status'=>$this->enum((string)($input['status']??'active'),['active','archived'],'active'),'updated_at'=>$now];if($id>0&&$this->safeFindOne('hotel_amenities',['id'=>$id])){$this->db->update('hotel_amenities',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('hotel_amenities',$data);
    }

    public function linkRoomAmenity(int $roomId,int $amenityId): void
    {
        $this->requireRow('hotel_rooms',$roomId,'Номер');$this->requireRow('hotel_amenities',$amenityId,'Удобство');if($this->safeFindOne('hotel_room_amenities',['room_id'=>$roomId,'amenity_id'=>$amenityId])){return;}$this->db->insert('hotel_room_amenities',['room_id'=>$roomId,'amenity_id'=>$amenityId,'created_at'=>$this->now()]);
    }

    /** @param array<string,mixed> $input */
    public function saveRate(array $input): int
    {
        $id=(int)($input['id']??0);$typeId=(int)($input['room_type_id']??0);$this->requireRow('hotel_room_types',$typeId,'Тип номера');$now=$this->now();$data=['room_type_id'=>$typeId,'title'=>$this->required($input['title']??'','Название тарифа'),'description'=>trim((string)($input['description']??'')),'price_per_night'=>$this->money($input['price_per_night']??0),'currency'=>$this->currency((string)($input['currency']??'RUB')),'min_nights'=>max(1,(int)($input['min_nights']??1)),'status'=>$this->enum((string)($input['status']??'active'),['active','archived'],'active'),'updated_at'=>$now];if($id>0&&$this->safeFindOne('hotel_rates',['id'=>$id])){$this->db->update('hotel_rates',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('hotel_rates',$data);
    }

    /** @param array<string,mixed> $input */
    public function saveRatePeriod(array $input): int
    {
        $rateId=(int)($input['rate_id']??0);$this->requireRow('hotel_rates',$rateId,'Тариф');$from=$this->date((string)($input['date_from']??''),'Дата начала');$to=$this->date((string)($input['date_to']??''),'Дата окончания');if($to<$from){throw new RuntimeException('Дата окончания периода должна быть не раньше даты начала.');}$now=$this->now();return $this->db->insert('hotel_rate_periods',['rate_id'=>$rateId,'date_from'=>$from,'date_to'=>$to,'price_per_night'=>$this->money($input['price_per_night']??0),'created_at'=>$now,'updated_at'=>$now]);
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createBooking(array $input): array
    {
        if (empty($input['privacy_consent'])) { throw new RuntimeException('Необходимо согласие на обработку персональных данных.'); }
        $roomId=(int)($input['room_id']??0);$room=$this->requireRow('hotel_rooms',$roomId,'Номер');if((string)($room['status']??'')!=='active'){throw new RuntimeException('Номер временно недоступен для бронирования.');}$in=$this->date((string)($input['check_in_date']??''),'Дата заезда');$out=$this->date((string)($input['check_out_date']??''),'Дата выезда');if($out<=$in){throw new RuntimeException('Дата выезда должна быть позже даты заезда.');}if($in<date('Y-m-d')){throw new RuntimeException('Дата заезда не может быть в прошлом.');}$adults=max(1,(int)($input['adults']??1));$children=max(0,(int)($input['children']??0));$type=$this->requireRow('hotel_room_types',(int)$room['room_type_id'],'Тип номера');if($adults>(int)($type['capacity_adults']??1)||$children>(int)($type['capacity_children']??0)){throw new RuntimeException('Количество гостей превышает вместимость номера.');}$this->assertRoomAvailable($roomId,$in,$out);
        $quote=$this->quote($roomId,$in,$out);$guestId=$this->upsertGuest($input);$token=bin2hex(random_bytes(32));$now=$this->now();$id=$this->db->insert('hotel_bookings',['room_id'=>$roomId,'room_type_id'=>(int)$room['room_type_id'],'guest_id'=>$guestId,'manage_token_hash'=>hash('sha256',$token),'status'=>'pending','check_in_date'=>$in,'check_out_date'=>$out,'adults'=>$adults,'children'=>$children,'nights'=>(int)$quote['nights'],'price_per_night'=>(float)$quote['price_per_night'],'total_amount'=>(float)$quote['total_amount'],'currency'=>(string)$quote['currency'],'comment'=>substr(trim((string)($input['comment']??'')),0,4000),'confirmed_at'=>null,'cancelled_at'=>null,'created_at'=>$now,'updated_at'=>$now]);$this->event($id,'booking_created',['source'=>(string)($input['source']??'public')]);return ['booking_id'=>$id,'manage_token'=>$token,'manage_url'=>'/hotel/booking/'.$token,'quote'=>$quote];
    }

    /** @return array<string,mixed> */
    public function quote(int $roomId,string $in,string $out): array
    {
        $room=$this->requireRow('hotel_rooms',$roomId,'Номер');$type=$this->requireRow('hotel_room_types',(int)$room['room_type_id'],'Тип номера');$in=$this->date($in,'Дата заезда');$out=$this->date($out,'Дата выезда');$nights=(int)((strtotime($out)-strtotime($in))/86400);if($nights<1){throw new RuntimeException('Минимальная длительность проживания — одна ночь.');}$price=(float)($type['base_price']??0);$currency=(string)($type['currency']??'RUB');$rate=null;foreach($this->safeFindAll('hotel_rates',['room_type_id'=>(int)$type['id'],'status'=>'active'],['order'=>'id ASC']) as $r){$rate=$r;break;}if($rate){$price=(float)($rate['price_per_night']??$price);$currency=(string)($rate['currency']??$currency);if($nights<(int)($rate['min_nights']??1)){throw new RuntimeException('Для выбранного тарифа требуется минимум '.(int)$rate['min_nights'].' ночей.');}foreach($this->safeFindAll('hotel_rate_periods',['rate_id'=>(int)$rate['id']],['order'=>'id DESC']) as $period){if($in>=(string)$period['date_from']&&$in<=(string)$period['date_to']){$price=(float)$period['price_per_night'];break;}}}return ['nights'=>$nights,'price_per_night'=>round($price,2),'total_amount'=>round($price*$nights,2),'currency'=>$currency];
    }

    public function confirmBookingByToken(string $token): array{return $this->changeBookingStatusByToken($token,'confirmed');}
    public function cancelBookingByToken(string $token): array{return $this->changeBookingStatusByToken($token,'cancelled');}
    public function setBookingStatus(int $bookingId,string $status): void
    {
        $row=$this->requireRow('hotel_bookings',$bookingId,'Бронирование');$allowed=['pending','confirmed','checked_in','checked_out','cancelled'];$status=$this->enum($status,$allowed,'pending');if($status==='confirmed'){$this->assertRoomAvailable((int)$row['room_id'],(string)$row['check_in_date'],(string)$row['check_out_date'],$bookingId);}$now=$this->now();$data=['status'=>$status,'updated_at'=>$now];if($status==='confirmed'){$data['confirmed_at']=$now;}if($status==='cancelled'){$data['cancelled_at']=$now;}$this->db->update('hotel_bookings',$data,['id'=>$bookingId]);$this->event($bookingId,'status_changed',['status'=>$status]);
    }

    /** @return array<int,array<string,mixed>> */
    public function publicCatalog(array $filters=[]): array
    {
        $rooms=$this->decorateRooms($this->safeFindAll('hotel_rooms',['status'=>'active'],['order'=>'position ASC, id ASC']),true);$in=trim((string)($filters['check_in_date']??''));$out=trim((string)($filters['check_out_date']??''));$adults=max(0,(int)($filters['adults']??0));$children=max(0,(int)($filters['children']??0));$result=[];foreach($rooms as $room){$type=(array)($room['room_type']??[]);if((string)($type['status']??'')!=='published'){continue;}if($adults>0&&$adults>(int)($type['capacity_adults']??0)){continue;}if($children>0&&$children>(int)($type['capacity_children']??0)){continue;}if($in!==''&&$out!==''){try{$this->assertRoomAvailable((int)$room['id'],$in,$out);$room['quote']=$this->quote((int)$room['id'],$in,$out);}catch(Throwable $e){continue;}}$result[]=$room;}return $result;
    }

    /** @return array<string,mixed>|null */
    public function publicRoomBySlug(string $slug): ?array
    {
        $type=$this->safeFindOne('hotel_room_types',['slug'=>$this->slug($slug),'status'=>'published']);if(!$type){return null;}$rooms=$this->decorateRooms($this->safeFindAll('hotel_rooms',['room_type_id'=>(int)$type['id'],'status'=>'active'],['order'=>'position ASC, id ASC']),true);return ['room_type'=>$type,'rooms'=>$rooms,'amenities'=>$rooms[0]['amenities']??[]];
    }

    /** @return array<string,mixed> */
    public function bookingByToken(string $token): array
    {
        $row=$this->bookingRecordByToken($token);return $this->decorateBooking($row,true);
    }

    /** @return array<string,mixed> */
    public function seedDemo(): array
    {
        $type=$this->safeFindOne('hotel_room_types',['slug'=>'studio-deluxe']);$typeId=(int)($type['id']??0);if($typeId<=0){$typeId=$this->saveRoomType(['title'=>'Studio Deluxe','slug'=>'studio-deluxe','description'=>'Светлая студия с отдельной зоной отдыха.','capacity_adults'=>2,'capacity_children'=>1,'base_price'=>6200,'currency'=>'RUB','status'=>'published']);}
        $room=$this->safeFindOne('hotel_rooms',['room_number'=>'DEMO-101']);$roomId=(int)($room['id']??0);if($roomId<=0){$roomId=$this->saveRoom(['room_type_id'=>$typeId,'room_number'=>'DEMO-101','floor'=>'1','status'=>'active']);}
        $amenity=$this->safeFindOne('hotel_amenities',['slug'=>'wi-fi']);$amenityId=(int)($amenity['id']??0);if($amenityId<=0){$amenityId=$this->saveAmenity(['title'=>'Wi-Fi','slug'=>'wi-fi']);}$this->linkRoomAmenity($roomId,$amenityId);
        $rate=$this->safeFindOne('hotel_rates',['room_type_id'=>$typeId]);$rateId=(int)($rate['id']??0);if($rateId<=0){$rateId=$this->saveRate(['room_type_id'=>$typeId,'title'=>'Основной тариф','price_per_night'=>6200,'currency'=>'RUB']);}
        return ['room_type_id'=>$typeId,'room_id'=>$roomId,'rate_id'=>$rateId];
    }

    private function changeBookingStatusByToken(string $token,string $status): array{$row=$this->bookingRecordByToken($token);$this->setBookingStatus((int)$row['id'],$status);return $this->bookingByToken($token);}
    private function bookingRecordByToken(string $token): array{if(!preg_match('/^[a-f0-9]{64}$/',$token)){throw new RuntimeException('Недействительная ссылка бронирования.');}$row=$this->safeFindOne('hotel_bookings',['manage_token_hash'=>hash('sha256',$token)]);if(!$row){throw new RuntimeException('Бронирование не найдено.');}return $row;}
    private function assertRoomAvailable(int $roomId,string $in,string $out,int $ignore=0): void{$in=$this->date($in,'Дата заезда');$out=$this->date($out,'Дата выезда');foreach($this->safeFindAll('hotel_bookings',['room_id'=>$roomId]) as $b){if((int)($b['id']??0)===$ignore||!in_array((string)($b['status']??''),['pending','confirmed','checked_in'],true)){continue;}if((string)$b['check_in_date']<$out&&(string)$b['check_out_date']>$in){throw new RuntimeException('Номер уже занят на выбранные даты.');}}}
    private function upsertGuest(array $input): int{$email=strtolower(trim((string)($input['email']??'')));if(!filter_var($email,FILTER_VALIDATE_EMAIL)){throw new RuntimeException('Укажите корректный email гостя.');}$phone=substr(trim((string)($input['phone']??'')),0,64);$old=$this->safeFindOne('hotel_guests',['email'=>$email]);$now=$this->now();$data=['display_name'=>$this->required($input['display_name']??'','Имя гостя'),'phone'=>$phone,'updated_at'=>$now];if($old){$this->db->update('hotel_guests',$data,['id'=>(int)$old['id']]);return (int)$old['id'];}$data+=['email'=>$email,'created_at'=>$now];return $this->db->insert('hotel_guests',$data);}
    private function event(int $bookingId,string $type,array $details=[]): void{try{$this->db->insert('hotel_booking_events',['booking_id'=>$bookingId,'event_type'=>$type,'details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$this->now()]);}catch(Throwable $e){}}
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */ private function decorateRooms(array $rows,bool $public=false): array{foreach($rows as &$r){$r['room_type']=$this->safeFindOne('hotel_room_types',['id'=>(int)($r['room_type_id']??0)]);$r['amenities']=[];foreach($this->safeFindAll('hotel_room_amenities',['room_id'=>(int)($r['id']??0)]) as $link){$a=$this->safeFindOne('hotel_amenities',['id'=>(int)($link['amenity_id']??0),'status'=>'active']);if($a){$r['amenities'][]=$a;}}if($public){unset($r['notes'],$r['created_at'],$r['updated_at']);}}unset($r);return $rows;}
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */ private function decorateBookings(array $rows): array{return array_map(fn(array $r):array=>$this->decorateBooking($r,false),$rows);}
    /** @return array<string,mixed> */ private function decorateBooking(array $r,bool $public): array{unset($r['manage_token_hash']);$r['room']=$this->safeFindOne('hotel_rooms',['id'=>(int)($r['room_id']??0)]);$r['room_type']=$this->safeFindOne('hotel_room_types',['id'=>(int)($r['room_type_id']??0)]);$guest=$this->safeFindOne('hotel_guests',['id'=>(int)($r['guest_id']??0)]);$r['guest']=$guest;if($public&&is_array($r['guest'])){$r['guest']=['display_name'=>(string)($r['guest']['display_name']??'')];}return $r;}
    /** @return array<string,mixed> */ private function requireRow(string $table,int $id,string $label): array{$r=$id>0?$this->safeFindOne($table,['id'=>$id]):null;if(!$r){throw new RuntimeException($label.' не найден.');}return $r;}
    private function uniqueSlug(string $table,string $value,int $ignore=0): string{$base=$this->slug($value)?:'item';$slug=$base;$i=2;while(($r=$this->safeFindOne($table,['slug'=>$slug]))&&(int)($r['id']??0)!==$ignore){$slug=$base.'-'.$i++;}return $slug;}
    private function slug(string $v): string{$v=function_exists('mb_strtolower')?mb_strtolower(trim($v),'UTF-8'):strtolower(trim($v));$v=preg_replace('/[^a-z0-9а-яё_-]+/u','-',$v)??'';return trim($v,'-_');}
    private function date(string $v,string $label): string{$ts=strtotime(trim($v));if(!$ts){throw new RuntimeException($label.': укажите корректную дату.');}return date('Y-m-d',$ts);}
    private function money(mixed $v): float{if(!is_numeric($v)||(float)$v<0){throw new RuntimeException('Стоимость должна быть неотрицательным числом.');}return round((float)$v,2);}
    private function currency(string $v): string{$v=strtoupper(substr(preg_replace('/[^A-Za-z]/','',$v)??'',0,8));return $v!==''?$v:'RUB';}
    private function safeUrl(string $v,string $label): string{$v=trim($v);if($v!==''&&!preg_match('#^https?://#i',$v)){throw new RuntimeException($label.' должна начинаться с http:// или https://.');}return $v;}
    private function required(mixed $v,string $label): string{$v=trim((string)$v);if($v===''){throw new RuntimeException($label.' обязательно.');}return $v;}
    private function enum(string $v,array $allowed,string $fallback): string{return in_array($v,$allowed,true)?$v:$fallback;}
    private function now(): string{return date('Y-m-d H:i:s');}
    /** @return array<int,array<string,mixed>> */ private function safeFindAll(string $t,array $w=[],array $o=[]): array{try{return $this->db->findAll($t,$w,$o);}catch(Throwable $e){return [];}}
    /** @return array<string,mixed>|null */ private function safeFindOne(string $t,array $w=[]): ?array{try{return $this->db->findOne($t,$w);}catch(Throwable $e){return null;}}
}

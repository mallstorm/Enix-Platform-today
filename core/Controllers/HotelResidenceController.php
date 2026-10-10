<?php
namespace Enix\Controllers;

use Enix\Services\HotelResidenceService;
use RuntimeException;
use Throwable;

/** Enix Platform 2.1.0 public hotel catalog, availability and privacy-minimized booking flow. */
final class HotelResidenceController extends BaseController
{
    private function service(): HotelResidenceService { return new HotelResidenceService($this->db); }

    public function indexAction(): void
    {
        $filters = [
            'check_in_date'=>(string)($_GET['check_in_date']??''),
            'check_out_date'=>(string)($_GET['check_out_date']??''),
            'adults'=>(int)($_GET['adults']??0),
            'children'=>(int)($_GET['children']??0),
        ];
        $this->render('hotel/index', ['hotel_rooms'=>$this->service()->publicCatalog($filters),'hotel_filters'=>$filters,'hotel_csrf'=>$this->csrfToken(),'hotel_flash'=>$this->pullFlash(),'current_page'=>'hotel','layout_context'=>'hotel','hide_sidebar'=>true]);
    }

    public function roomAction(): void
    {
        $roomType=$this->service()->publicRoomBySlug((string)($this->params['slug']??''));
        if(!$roomType){http_response_code(404);}
        $this->render('hotel/room',['hotel_room_type'=>$roomType,'hotel_csrf'=>$this->csrfToken(),'hotel_flash'=>$this->pullFlash(),'current_page'=>'hotel-room','layout_context'=>'hotel','hide_sidebar'=>true]);
    }

    public function bookAction(): void
    {
        try{$this->assertCsrf();$booking=$this->service()->createBooking($_POST+['source'=>'public']);$this->redirect(url('hotel/booking/'.(string)$booking['manage_token']));}
        catch(Throwable $e){$this->pushFlash('error',$e->getMessage());$this->redirect(url('hotel'));}
    }

    public function bookingAction(): void
    {
        $token=(string)($this->params['token']??'');$this->privateHeaders();$booking=[];$error='';
        try{$booking=$this->service()->bookingByToken($token);}catch(Throwable $e){http_response_code(404);$error=$e->getMessage();}
        $this->render('hotel/booking',['hotel_booking'=>$booking,'hotel_booking_error'=>$error,'hotel_token'=>$token,'hotel_csrf'=>$this->csrfToken(),'hotel_flash'=>$this->pullFlash(),'current_page'=>'hotel-booking','layout_context'=>'hotel','hide_sidebar'=>true]);
    }

    public function confirmAction(): void
    {
        $token=(string)($this->params['token']??'');$this->privateHeaders();
        try{$this->assertCsrf();$this->service()->confirmBookingByToken($token);$this->pushFlash('success','Бронирование подтверждено.');}catch(Throwable $e){$this->pushFlash('error',$e->getMessage());}
        $this->redirect(url('hotel/booking/'.$token));
    }

    public function cancelAction(): void
    {
        $token=(string)($this->params['token']??'');$this->privateHeaders();
        try{$this->assertCsrf();$this->service()->cancelBookingByToken($token);$this->pushFlash('success','Бронирование отменено. Номер снова доступен для выбора.');}catch(Throwable $e){$this->pushFlash('error',$e->getMessage());}
        $this->redirect(url('hotel/booking/'.$token));
    }

    private function csrfToken(): string{if(empty($_SESSION['hotel_csrf'])){$_SESSION['hotel_csrf']=bin2hex(random_bytes(24));}return (string)$_SESSION['hotel_csrf'];}
    private function assertCsrf(): void{$expected=$this->csrfToken();$actual=(string)($_POST['hotel_csrf']??'');if($actual===''||!hash_equals($expected,$actual)){throw new RuntimeException('Сессия формы устарела. Обновите страницу и повторите действие.');}}
    private function pushFlash(string $type,string $message): void{$_SESSION['hotel_flash'][]=['type'=>$type,'message'=>$message];}
    private function pullFlash(): array{$rows=(array)($_SESSION['hotel_flash']??[]);unset($_SESSION['hotel_flash']);return $rows;}
    private function privateHeaders(): void{header('Cache-Control: no-store, private');header('Pragma: no-cache');header('Referrer-Policy: no-referrer');}
}

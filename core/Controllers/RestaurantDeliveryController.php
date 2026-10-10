<?php
namespace Enix\Controllers;

use Enix\Services\RestaurantDeliveryService;
use RuntimeException;
use Throwable;

/** Enix Platform 2.1.0 public restaurant menu, order and table booking flow. */
final class RestaurantDeliveryController extends BaseController
{
    private function service(): RestaurantDeliveryService{return new RestaurantDeliveryService($this->db);}

    public function indexAction(): void
    {
        $dashboard=$this->service()->dashboard();
        $this->render('restaurant/index',['restaurant_menu'=>$this->service()->publicMenu(),'restaurant_zones'=>$dashboard['restaurant_delivery_zones']??[],'restaurant_tables'=>$dashboard['restaurant_tables']??[],'restaurant_csrf'=>$this->csrfToken(),'restaurant_flash'=>$this->pullFlash(),'current_page'=>'restaurant','layout_context'=>'restaurant','hide_sidebar'=>true]);
    }

    public function createOrderAction(): void
    {
        try{$this->assertCsrf();$order=$this->service()->createOrder($_POST+['source'=>'public']);$this->redirect(url('restaurant/order/'.(string)$order['manage_token']));}
        catch(Throwable $e){$this->pushFlash('error',$e->getMessage());$this->redirect(url('restaurant'));}
    }

    public function orderAction(): void
    {
        $token=(string)($this->params['token']??'');$this->privateHeaders();$order=[];$error='';try{$order=$this->service()->orderByToken($token);}catch(Throwable $e){http_response_code(404);$error=$e->getMessage();}
        $this->render('restaurant/order',['restaurant_order'=>$order,'restaurant_order_error'=>$error,'restaurant_token'=>$token,'restaurant_flash'=>$this->pullFlash(),'current_page'=>'restaurant-order','layout_context'=>'restaurant','hide_sidebar'=>true]);
    }

    public function tableBookAction(): void
    {
        try{$this->assertCsrf();$booking=$this->service()->createTableBooking($_POST+['source'=>'public']);$this->redirect(url('restaurant/table-booking/'.(string)$booking['manage_token']));}
        catch(Throwable $e){$this->pushFlash('error',$e->getMessage());$this->redirect(url('restaurant'));}
    }

    public function tableBookingAction(): void
    {
        $token=(string)($this->params['token']??'');$this->privateHeaders();$booking=[];$error='';try{$booking=$this->service()->tableBookingByToken($token);}catch(Throwable $e){http_response_code(404);$error=$e->getMessage();}
        $this->render('restaurant/table-booking',['restaurant_table_booking'=>$booking,'restaurant_table_booking_error'=>$error,'restaurant_token'=>$token,'restaurant_csrf'=>$this->csrfToken(),'restaurant_flash'=>$this->pullFlash(),'current_page'=>'restaurant-table-booking','layout_context'=>'restaurant','hide_sidebar'=>true]);
    }

    public function cancelTableBookingAction(): void
    {
        $token=(string)($this->params['token']??'');$this->privateHeaders();try{$this->assertCsrf();$this->service()->cancelTableBookingByToken($token);$this->pushFlash('success','Бронирование столика отменено.');}catch(Throwable $e){$this->pushFlash('error',$e->getMessage());}$this->redirect(url('restaurant/table-booking/'.$token));
    }

    private function csrfToken(): string{if(empty($_SESSION['restaurant_csrf'])){$_SESSION['restaurant_csrf']=bin2hex(random_bytes(24));}return (string)$_SESSION['restaurant_csrf'];}
    private function assertCsrf(): void{$expected=$this->csrfToken();$actual=(string)($_POST['restaurant_csrf']??'');if($actual===''||!hash_equals($expected,$actual)){throw new RuntimeException('Сессия формы устарела. Обновите страницу и повторите действие.');}}
    private function pushFlash(string $type,string $message): void{$_SESSION['restaurant_flash'][]=['type'=>$type,'message'=>$message];}
    private function pullFlash(): array{$rows=(array)($_SESSION['restaurant_flash']??[]);unset($_SESSION['restaurant_flash']);return $rows;}
    private function privateHeaders(): void{header('Cache-Control: no-store, private');header('Pragma: no-cache');header('Referrer-Policy: no-referrer');}
}

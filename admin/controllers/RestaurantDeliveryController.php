<?php
/** Enix Platform 2.1.0 admin controller for restaurant menu, orders and tables. */
final class RestaurantDeliveryController
{
    private \Enix\Services\RestaurantDeliveryService $service;
    public function __construct(AdminDb $db){$this->service=new \Enix\Services\RestaurantDeliveryService($db->getCoreDb());}
    public function allowedActions(): array{return ['index'];}
    public function index($id=null): array
    {
        $message='';$error='';
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            try{$action=(string)($_POST['restaurant_action']??'');
                if($action==='save_category'){$this->service->saveCategory($_POST);$message='Категория меню сохранена.';}
                elseif($action==='save_dish'){$this->service->saveDish($_POST);$message='Блюдо сохранено.';}
                elseif($action==='save_modifier'){$this->service->saveModifier($_POST);$message='Модификатор сохранён.';}
                elseif($action==='save_zone'){$this->service->saveDeliveryZone($_POST);$message='Зона доставки сохранена.';}
                elseif($action==='save_table'){$this->service->saveTable($_POST);$message='Стол сохранён.';}
                elseif($action==='save_hour'){$this->service->saveOpeningHour($_POST);$message='Часы работы сохранены.';}
                elseif($action==='set_order_status'){$this->service->setOrderStatus((int)($_POST['order_id']??0),(string)($_POST['status']??'new'));$message='Статус заказа изменён.';}
                elseif($action==='seed_demo'){$error='Демо-данные отключены в вертикальном контракте. Создайте реальные записи вручную или через импорт.';}
            }catch(Throwable $e){$error=$e->getMessage();}
        }
        return array_merge($this->service->dashboard(),['section'=>(string)($_GET['section']??'overview'),'message'=>$message,'error'=>$error,'actions'=>[]]);
    }
}

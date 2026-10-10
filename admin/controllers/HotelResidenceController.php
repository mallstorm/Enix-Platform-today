<?php
/** Enix Platform 2.1.0 admin controller for hotel and apartments. */
final class HotelResidenceController
{
    private \Enix\Services\HotelResidenceService $service;
    public function __construct(AdminDb $db){$this->service=new \Enix\Services\HotelResidenceService($db->getCoreDb());}
    public function allowedActions(): array{return ['index'];}
    public function index($id=null): array
    {
        $message='';$error='';
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            try{$action=(string)($_POST['hotel_action']??'');
                if($action==='save_room_type'){$this->service->saveRoomType($_POST);$message='Тип номера сохранён.';}
                elseif($action==='save_room'){$this->service->saveRoom($_POST);$message='Номер сохранён.';}
                elseif($action==='save_amenity'){$this->service->saveAmenity($_POST);$message='Удобство сохранено.';}
                elseif($action==='link_room_amenity'){$this->service->linkRoomAmenity((int)($_POST['room_id']??0),(int)($_POST['amenity_id']??0));$message='Удобство привязано к номеру.';}
                elseif($action==='save_rate'){$this->service->saveRate($_POST);$message='Тариф сохранён.';}
                elseif($action==='save_rate_period'){$this->service->saveRatePeriod($_POST);$message='Сезонная цена сохранена.';}
                elseif($action==='set_booking_status'){$this->service->setBookingStatus((int)($_POST['booking_id']??0),(string)($_POST['status']??'pending'));$message='Статус бронирования изменён.';}
                elseif($action==='seed_demo'){$error='Демо-данные отключены в вертикальном контракте. Создайте реальные записи вручную или через импорт.';}
            }catch(Throwable $e){$error=$e->getMessage();}
        }
        return array_merge($this->service->dashboard(),['section'=>(string)($_GET['section']??'overview'),'message'=>$message,'error'=>$error,'actions'=>[]]);
    }
}

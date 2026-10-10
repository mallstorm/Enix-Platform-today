<?php
/** Enix Platform 2.1.0 admin controller for privacy-minimized clinic booking. */
final class MedicalClinicController
{
    private \Enix\Services\MedicalClinicService $service;
    public function __construct(AdminDb $db) { $this->service = new \Enix\Services\MedicalClinicService($db->getCoreDb()); }
    public function allowedActions(): array { return ['index']; }
    /** @return array<string,mixed> */
    public function index($id = null): array
    {
        $message='';$error='';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $action=(string)($_POST['clinic_action']??'');
                if($action==='save_service'){$this->service->createService($_POST);$message='Услуга сохранена.';}
                elseif($action==='save_doctor'){$this->service->createDoctor($_POST);$message='Карточка врача сохранена.';}
                elseif($action==='link_doctor_service'){$this->service->linkDoctorService((int)($_POST['doctor_id']??0),(int)($_POST['service_id']??0));$message='Услуга привязана к врачу.';}
                elseif($action==='save_slot'){$this->service->createSlot($_POST);$message='Свободный слот добавлен.';}
                elseif($action==='set_appointment_status'){$this->service->updateAppointmentStatus((int)($_POST['appointment_id']??0),(string)($_POST['status']??'booked'));$message='Статус записи обновлён.';}
                elseif($action==='seed_demo'){$error='Демо-данные отключены в вертикальном контракте. Создайте реальные записи вручную или через импорт.';}
            } catch(Throwable $e){$error=$e->getMessage();}
        }
        return array_merge($this->service->dashboard(),['section'=>(string)($_GET['section']??'overview'),'message'=>$message,'error'=>$error,'actions'=>[]]);
    }
}

<?php
namespace Enix\Controllers;

use Enix\Services\StructuredVerticalService;
use RuntimeException;
use Throwable;

/** Enix Platform 2.1.0 public controller shared by typed business modules. */
abstract class StructuredVerticalController extends BaseController
{
    abstract protected function moduleSlug(): string;
    protected function service(): StructuredVerticalService{return new StructuredVerticalService($this->db,$this->moduleSlug());}

    public function indexAction(): void
    {
        $service=$this->service();$snapshot=$service->publicSnapshot();$this->render('structured_vertical/index',['structured_module'=>$service->spec(),'structured_snapshot'=>$snapshot,'structured_flash'=>$this->getFlash(),'current_page'=>$this->moduleSlug(),'layout_context'=>$this->moduleSlug(),'hide_sidebar'=>true]);
    }

    public function detailAction(): void
    {
        $service=$this->service();$slug=(string)($this->params['slug']??'');$detail=$service->publicDetail($slug);if(!$detail){http_response_code(404);}$this->render('structured_vertical/detail',['structured_module'=>$service->spec(),'structured_detail'=>$detail,'structured_flash'=>$this->getFlash(),'current_page'=>$this->moduleSlug().'-detail','layout_context'=>$this->moduleSlug(),'hide_sidebar'=>true]);
    }

    public function submitAction(): void
    {
        try{
            if(!$this->verifyCsrf()){throw new RuntimeException('Сессия формы устарела. Обновите страницу и повторите действие.');}
            $workflow=(string)($this->params['workflow']??$_POST['workflow']??'');$id=(int)($this->params['id']??$_POST['entity_id']??0);$service=$this->service();$result=[];$message='Заявка принята.';
            if($this->moduleSlug()==='auto_dealer'&&in_array($workflow,['lead','test_drive'],true)){$result=$service->createDealerLead($id,$_POST,$workflow);$message=$workflow==='test_drive'?'Заявка на тест-драйв принята.':'Заявка по автомобилю принята.';}
            elseif($this->moduleSlug()==='job_board'&&$workflow==='application'){$result=$service->createJobApplication($id,$_POST);$message='Отклик отправлен работодателю.';}
            elseif($this->moduleSlug()==='company_directory'&&$workflow==='review'){$service->createDirectoryReview($id,$_POST);$message='Отзыв отправлен на модерацию.';}
            elseif($this->moduleSlug()==='knowledge_base'&&$workflow==='feedback'){$service->submitKbFeedback($id,$_POST);$message='Спасибо за обратную связь.';}
            elseif($this->moduleSlug()==='charity_foundation'&&$workflow==='donation'){$result=$service->createDonation($id,$_POST);$message='Пожертвование зарегистрировано. Ожидается подключение платёжного шлюза.';}
            elseif($this->moduleSlug()==='charity_foundation'&&$workflow==='volunteer'){$result=$service->createVolunteerRequest($id,$_POST);$message='Заявка волонтёра принята.';}
            elseif($this->moduleSlug()==='saas_status'&&$workflow==='subscribe'){$result=$service->createStatusSubscription($_POST);$message='Подписка создана. Подтвердите адрес по приватной ссылке.';}
            else{throw new RuntimeException('Неизвестное действие формы.');}
            $this->flash('success',$message);$target=(string)($result['url']??'');if($target!==''){$this->redirect(url(ltrim($target,'/')));} $this->redirect(url((string)$service->spec()['public_path']));
        }catch(Throwable $e){$this->flash('error',$e->getMessage());$service=$this->service();$this->redirect(url((string)$service->spec()['public_path']));}
    }

    public function tokenAction(): void
    {
        $this->privateHeaders();$token=(string)($this->params['token']??'');$service=$this->service();$payload=[];$error='';try{if($this->moduleSlug()==='saas_status'){$payload=['table'=>'status_subscribers','row'=>$service->confirmStatusSubscription($token)];}else{$payload=$service->privateRequestByToken($token);}}catch(Throwable $e){http_response_code(404);$error=$e->getMessage();}$this->render('structured_vertical/token',['structured_module'=>$service->spec(),'structured_private'=>$payload,'structured_error'=>$error,'current_page'=>$this->moduleSlug().'-private','layout_context'=>$this->moduleSlug(),'hide_sidebar'=>true]);
    }

    private function privateHeaders(): void{header('Cache-Control: no-store, private');header('Pragma: no-cache');header('Referrer-Policy: no-referrer');}
}

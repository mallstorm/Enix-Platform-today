<?php
/** Enix Platform 2.1.0 shared admin controller for typed vertical modules. */
abstract class StructuredVerticalAdminController
{
    protected \Enix\Services\StructuredVerticalService $service;
    abstract protected function moduleSlug(): string;
    public function __construct(AdminDb $db){$this->service=new \Enix\Services\StructuredVerticalService($db->getCoreDb(),$this->moduleSlug());}
    public function allowedActions(): array{return ['index'];}
    public function index($id=null): array
    {
        $message='';$error='';
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            try{
                $action=(string)($_POST['vertical_action']??'');
                if($action==='save_entity'){$entity=(string)($_POST['entity']??'');if($this->moduleSlug()==='saas_status'&&$entity==='uptime_checks'&&!empty($_POST['target_url'])){$_POST['target_url']=$this->service->validateUptimeTarget((string)$_POST['target_url']);}$this->service->saveEntity($entity,$_POST);$message='Запись сохранена.';}
                elseif($action==='seed_demo'){$error='Демо-данные отключены в вертикальном контракте. Создайте реальные записи вручную или через импорт.';}
                elseif($action==='recalculate_standings'&&$this->moduleSlug()==='sports_league'){$this->service->recalculateStandings((int)($_POST['season_id']??0));$message='Турнирная таблица пересчитана.';}
                elseif($action==='rebuild_snapshot'&&$this->moduleSlug()==='crypto_portfolio'){$this->service->rebuildCryptoSnapshot((int)($_POST['portfolio_id']??0));$message='Read-only снимок портфеля сформирован.';}
            }catch(Throwable $e){$error=$e->getMessage();}
        }
        return array_merge($this->service->dashboard(),['section'=>(string)($_GET['section']??'overview'),'message'=>$message,'error'=>$error,'actions'=>[]]);
    }
}

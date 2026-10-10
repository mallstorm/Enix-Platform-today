<?php
namespace Enix\Controllers;

use Enix\Services\EduAcademyService;
use RuntimeException;
use Throwable;

/** Enix Platform 2.1.0 public online-school routes. */
final class EduAcademyController extends BaseController
{
    private function service(): EduAcademyService { return new EduAcademyService($this->db); }

    public function indexAction(): void
    {
        $this->render('academy/index',['courses'=>$this->service()->publicCatalog(),'current_page'=>'academy','layout_context'=>'academy','hide_sidebar'=>true]);
    }

    public function courseAction(): void
    {
        $course=$this->service()->publicCourseBySlug((string)($this->params['slug']??''));if(!$course){http_response_code(404);}
        $this->render('academy/course',['course'=>$course,'current_page'=>'academy-course','layout_context'=>'academy','hide_sidebar'=>true]);
    }

    public function studentAction(): void
    {
        $token=(string)($this->params['token']??'');$this->privatePortalHeaders();$portal=[];$error='';try{$portal=$this->service()->studentPortalByToken($token);}catch(Throwable $e){http_response_code(404);$error=$e->getMessage();}
        $this->render('academy/student',['portal'=>$portal,'portal_error'=>$error,'student_token'=>$token,'academy_csrf'=>$this->csrfToken(),'academy_flash'=>$this->pullFlash(),'current_page'=>'academy-student','layout_context'=>'academy','hide_sidebar'=>true]);
    }

    public function completeLessonAction(): void
    {
        $token=(string)($this->params['token']??'');$lessonId=(int)($this->params['id']??0);$this->privatePortalHeaders();try{$this->assertCsrf();$row=$this->service()->markLessonCompleteByToken($token,$lessonId);$this->pushFlash('success','Урок отмечен как завершённый. Прогресс: '.number_format((float)($row['progress_percent']??0),2,'.','').'%.');}catch(Throwable $e){$this->pushFlash('error',$e->getMessage());}$this->redirect(url('academy/student/'.$token));
    }

    public function submitQuizAction(): void
    {
        $token=(string)($this->params['token']??'');$quizId=(int)($this->params['id']??0);$this->privatePortalHeaders();try{$this->assertCsrf();$row=$this->service()->submitQuizByToken($token,$quizId,(array)($_POST['answers']??[]));$this->pushFlash(!empty($row['passed'])?'success':'error','Результат теста: '.number_format((float)($row['score_percent']??0),2,'.','').'%. '.(!empty($row['passed'])?'Тест пройден.':'Нужно повторить материал.'));}catch(Throwable $e){$this->pushFlash('error',$e->getMessage());}$this->redirect(url('academy/student/'.$token));
    }

    public function certificateAction(): void
    {
        $code=(string)($this->params['code']??'');$certificate=$this->service()->publicCertificate($code);if(!$certificate){http_response_code(404);}
        $this->render('academy/certificate',['certificate'=>$certificate,'current_page'=>'academy-certificate','layout_context'=>'academy','hide_sidebar'=>true]);
    }

    private function csrfToken(): string { if(empty($_SESSION['academy_csrf'])){$_SESSION['academy_csrf']=bin2hex(random_bytes(24));}return (string)$_SESSION['academy_csrf']; }
    private function assertCsrf(): void { $expected=$this->csrfToken();$actual=(string)($_POST['academy_csrf']??'');if($actual===''||!hash_equals($expected,$actual)){throw new RuntimeException('Сессия формы устарела. Обновите страницу личного кабинета.');} }
    private function pushFlash(string $type,string $message): void { $_SESSION['academy_flash'][]=['type'=>$type,'message'=>$message]; }
    /** @return array<int,array<string,string>> */ private function pullFlash(): array { $rows=(array)($_SESSION['academy_flash']??[]);unset($_SESSION['academy_flash']);return $rows; }
    private function privatePortalHeaders(): void { header('Cache-Control: no-store, private');header('Pragma: no-cache');header('Referrer-Policy: no-referrer'); }
}

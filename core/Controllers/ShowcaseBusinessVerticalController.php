<?php
namespace Enix\Controllers;

use Enix\Services\ShowcaseBusinessVerticalService;
use RuntimeException;
use Throwable;

final class ShowcaseBusinessVerticalController extends BaseController
{
    private function vertical(): string { return (string)($this->params['vertical'] ?? ''); }
    private function service(): ShowcaseBusinessVerticalService { return new ShowcaseBusinessVerticalService($this->db, $this->vertical()); }

    public function indexAction(): void
    {
        $service = $this->service();
        $spec = $service->spec();
        $snapshot = $service->snapshot();
        $this->setMeta(['title'=>(string)($spec['title'] ?? 'Вертикаль'), 'description'=>'Профильная бизнес-вертикаль ENIX PLATFORM']);
        $this->render('showcase_business/index', ['showcase_business_spec'=>$spec, 'showcase_business_snapshot'=>$snapshot, 'flash'=>$this->getFlash(), 'current_page'=>$this->vertical(), 'layout_context'=>$this->vertical(), 'hide_sidebar'=>true]);
    }

    public function detailAction(): void
    {
        $service = $this->service();
        $spec = $service->spec();
        $detail = $service->detail((string)($this->params['slug'] ?? ''));
        if (!$detail) { http_response_code(404); $this->render('404'); return; }
        $row = (array)($detail['row'] ?? []);
        $title = (string)($row['title'] ?? $row['name'] ?? $row['display_name'] ?? $spec['title']);
        $this->setMeta(['title'=>$title, 'description'=>(string)($row['description'] ?? '')]);
        $this->render('showcase_business/detail', ['showcase_business_spec'=>$spec, 'showcase_business_detail'=>$detail, 'flash'=>$this->getFlash(), 'current_page'=>$this->vertical(), 'layout_context'=>$this->vertical(), 'hide_sidebar'=>true]);
    }

    public function submitAction(): void
    {
        $service = $this->service();
        try {
            if (!$this->verifyCsrf()) { throw new RuntimeException('Сессия формы устарела. Обновите страницу и повторите действие.'); }
            $result = $service->submit((string)($this->params['workflow'] ?? ''), (int)($this->params['id'] ?? 0), $_POST);
            $this->flash('success', (string)($result['message'] ?? 'Заявка принята.'));
        } catch (Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $path = (string)($service->spec()['path'] ?? '');
        $this->redirect(url($path));
    }
}

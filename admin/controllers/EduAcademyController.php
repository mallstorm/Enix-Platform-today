<?php
/** Enix Platform 2.1.0 admin controller for edu_academy. */
final class EduAcademyController
{
    private \Enix\Services\EduAcademyService $service;

    public function __construct(AdminDb $db)
    {
        $this->service = new \Enix\Services\EduAcademyService($db->getCoreDb());
    }

    public function allowedActions(): array { return ['index']; }

    /** @return array<string,mixed> */
    public function index($id = null): array
    {
        $message = '';
        $error = '';
        $credentials = [];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $action = (string)($_POST['edu_action'] ?? '');
                if ($action === 'save_course') { $this->service->createCourse($_POST); $message = 'Курс сохранён.'; }
                elseif ($action === 'save_lesson') { $this->service->createLesson($_POST); $message = 'Урок сохранён.'; }
                elseif ($action === 'save_student') { $this->service->createStudent($_POST); $message = 'Карточка ученика сохранена.'; }
                elseif ($action === 'enroll_student') { $credentials = $this->service->enrollStudent($_POST); $message = 'Ученик зачислен. Сохраните персональную ссылку сейчас: повторно она не отображается.'; }
                elseif ($action === 'save_quiz') { $this->service->createQuiz($_POST); $message = 'Тест создан.'; }
                elseif ($action === 'save_question') { $this->service->createQuestion($_POST); $message = 'Вопрос добавлен.'; }
                elseif ($action === 'issue_certificate') { $row = $this->service->issueCertificate((int)($_POST['enrollment_id'] ?? 0), !empty($_POST['override'])); $message = 'Сертификат выдан: ' . (string)($row['certificate_code'] ?? ''); }
                elseif ($action === 'revoke_certificate') { $this->service->revokeCertificate((int)($_POST['certificate_id'] ?? 0)); $message = 'Сертификат отозван.'; }
                elseif ($action === 'seed_demo') { $error = 'Демо-данные отключены в вертикальном контракте. Создайте реальные записи вручную или через импорт.'; }
            } catch (Throwable $e) { $error = $e->getMessage(); }
        }
        return array_merge($this->service->dashboard(), [
            'section' => (string)($_GET['section'] ?? 'overview'),
            'message' => $message,
            'error' => $error,
            'edu_access_credentials' => $credentials,
            'actions' => [],
        ]);
    }
}

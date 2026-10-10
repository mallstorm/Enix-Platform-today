<?php
namespace Enix\Controllers;

use Enix\Services\MedicalClinicService;
use RuntimeException;
use Throwable;

/** Enix Platform 2.1.0 public clinic catalog and privacy-minimized booking routes. */
final class MedicalClinicController extends BaseController
{
    private function service(): MedicalClinicService { return new MedicalClinicService($this->db); }

    public function indexAction(): void
    {
        $this->render('clinic/index', ['clinic' => $this->service()->publicCatalog(), 'clinic_csrf' => $this->csrfToken(), 'clinic_flash' => $this->pullFlash(), 'current_page' => 'clinic', 'layout_context' => 'clinic', 'hide_sidebar' => true]);
    }

    public function doctorAction(): void
    {
        $doctor = $this->service()->publicDoctorBySlug((string)($this->params['slug'] ?? '')); if (!$doctor) { http_response_code(404); }
        $this->render('clinic/doctor', ['doctor' => $doctor, 'clinic_csrf' => $this->csrfToken(), 'clinic_flash' => $this->pullFlash(), 'current_page' => 'clinic-doctor', 'layout_context' => 'clinic', 'hide_sidebar' => true]);
    }

    public function bookAction(): void
    {
        try { $this->assertCsrf(); $booking = $this->service()->bookAppointment($_POST); $this->redirect(url('clinic/appointment/' . (string)$booking['manage_token'])); }
        catch (Throwable $e) { $this->pushFlash('error', $e->getMessage()); $this->redirect(url('clinic')); }
    }

    public function appointmentAction(): void
    {
        $token = (string)($this->params['token'] ?? ''); $this->privateHeaders(); $appointment = []; $error = '';
        try { $appointment = $this->service()->appointmentByToken($token); } catch (Throwable $e) { http_response_code(404); $error = $e->getMessage(); }
        $this->render('clinic/appointment', ['appointment' => $appointment, 'appointment_error' => $error, 'clinic_token' => $token, 'clinic_csrf' => $this->csrfToken(), 'clinic_flash' => $this->pullFlash(), 'current_page' => 'clinic-appointment', 'layout_context' => 'clinic', 'hide_sidebar' => true]);
    }

    public function cancelAction(): void
    {
        $token = (string)($this->params['token'] ?? ''); $this->privateHeaders();
        try { $this->assertCsrf(); $this->service()->cancelByToken($token); $this->pushFlash('success', 'Запись отменена. Освободившееся время снова доступно в расписании.'); }
        catch (Throwable $e) { $this->pushFlash('error', $e->getMessage()); }
        $this->redirect(url('clinic/appointment/' . $token));
    }

    private function csrfToken(): string { if (empty($_SESSION['clinic_csrf'])) { $_SESSION['clinic_csrf'] = bin2hex(random_bytes(24)); } return (string)$_SESSION['clinic_csrf']; }
    private function assertCsrf(): void { $expected = $this->csrfToken(); $actual = (string)($_POST['clinic_csrf'] ?? ''); if ($actual === '' || !hash_equals($expected, $actual)) { throw new RuntimeException('Сессия формы устарела. Обновите страницу и повторите действие.'); } }
    private function pushFlash(string $type, string $message): void { $_SESSION['clinic_flash'][] = ['type' => $type, 'message' => $message]; }
    /** @return array<int,array<string,string>> */ private function pullFlash(): array { $rows = (array)($_SESSION['clinic_flash'] ?? []); unset($_SESSION['clinic_flash']); return $rows; }
    private function privateHeaders(): void { header('Cache-Control: no-store, private'); header('Pragma: no-cache'); header('Referrer-Policy: no-referrer'); }
}

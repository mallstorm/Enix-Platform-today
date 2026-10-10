<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/** Enix Platform 2.1.0 privacy-minimized clinic scheduling and booking service. */
final class MedicalClinicService
{
    private DatabaseInterface $db;
    public function __construct(DatabaseInterface $db) { $this->db = $db; }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        return [
            'clinic_services' => $this->decorateServices($this->safeFindAll('clinic_services', [], ['order' => 'position ASC, id DESC'])),
            'clinic_doctors' => $this->decorateDoctors($this->safeFindAll('clinic_doctors', [], ['order' => 'position ASC, id DESC'])),
            'clinic_slots' => $this->decorateSlots($this->safeFindAll('clinic_slots', [], ['order' => 'start_at ASC, id ASC'])),
            'clinic_patients' => $this->safeFindAll('clinic_patients', [], ['order' => 'id DESC']),
            'clinic_appointments' => $this->decorateAppointments($this->safeFindAll('clinic_appointments', [], ['order' => 'id DESC'])),
            'clinic_public_url' => '/clinic',
        ];
    }

    /** @param array<string,mixed> $input */
    public function createService(array $input): int
    {
        $id = (int)($input['id'] ?? 0); $now = $this->now(); $title = $this->required($input['title'] ?? '', 'Название услуги');
        $data = [
            'slug' => $this->uniqueSlug('clinic_services', (string)($input['slug'] ?? $title), $id),
            'title' => $title,
            'short_description' => trim((string)($input['short_description'] ?? '')),
            'description' => trim((string)($input['description'] ?? '')),
            'duration_minutes' => max(5, min(480, (int)($input['duration_minutes'] ?? 30))),
            'price' => max(0, (float)($input['price'] ?? 0)),
            'currency' => strtoupper($this->enum(strtoupper((string)($input['currency'] ?? 'EUR')), ['EUR','USD','GBP'], 'EUR')),
            'position' => (int)($input['position'] ?? 100),
            'status' => $this->enum((string)($input['status'] ?? 'draft'), ['draft','published','archived'], 'draft'),
            'updated_at' => $now,
        ];
        if ($id > 0 && $this->safeFindOne('clinic_services', ['id' => $id])) { $this->db->update('clinic_services', $data, ['id' => $id]); return $id; }
        $data['created_at'] = $now; return $this->db->insert('clinic_services', $data);
    }

    /** @param array<string,mixed> $input */
    public function createDoctor(array $input): int
    {
        $id = (int)($input['id'] ?? 0); $now = $this->now(); $name = $this->required($input['display_name'] ?? '', 'Имя врача');
        $data = [
            'slug' => $this->uniqueSlug('clinic_doctors', (string)($input['slug'] ?? $name), $id),
            'display_name' => $name,
            'specialization' => $this->required($input['specialization'] ?? '', 'Специализация'),
            'bio' => trim((string)($input['bio'] ?? '')),
            'photo_url' => $this->safeUrl((string)($input['photo_url'] ?? ''), 'Ссылка на фотографию'),
            'position' => (int)($input['position'] ?? 100),
            'status' => $this->enum((string)($input['status'] ?? 'draft'), ['draft','published','archived'], 'draft'),
            'updated_at' => $now,
        ];
        if ($id > 0 && $this->safeFindOne('clinic_doctors', ['id' => $id])) { $this->db->update('clinic_doctors', $data, ['id' => $id]); return $id; }
        $data['created_at'] = $now; return $this->db->insert('clinic_doctors', $data);
    }

    public function linkDoctorService(int $doctorId, int $serviceId): int
    {
        $this->requireDoctor($doctorId); $this->requireService($serviceId);
        $old = $this->safeFindOne('clinic_doctor_services', ['doctor_id' => $doctorId, 'service_id' => $serviceId]);
        return $old ? (int)$old['id'] : $this->db->insert('clinic_doctor_services', ['doctor_id' => $doctorId, 'service_id' => $serviceId, 'created_at' => $this->now()]);
    }

    /** @param array<string,mixed> $input */
    public function createSlot(array $input): int
    {
        $doctorId = (int)($input['doctor_id'] ?? 0); $serviceId = (int)($input['service_id'] ?? 0); $doctor = $this->requireDoctor($doctorId); $service = $this->requireService($serviceId);
        if (!$this->safeFindOne('clinic_doctor_services', ['doctor_id' => $doctorId, 'service_id' => $serviceId])) { throw new RuntimeException('Сначала привяжите услугу к врачу.'); }
        $start = $this->dateTime((string)($input['start_at'] ?? ''), 'Начало приёма');
        if (strtotime($start) <= time()) { throw new RuntimeException('Слот должен находиться в будущем.'); }
        $endInput = trim((string)($input['end_at'] ?? '')); $end = $endInput !== '' ? $this->dateTime($endInput, 'Окончание приёма') : date('Y-m-d H:i:s', strtotime($start) + max(5, (int)$service['duration_minutes']) * 60);
        if (strtotime($end) <= strtotime($start)) { throw new RuntimeException('Окончание приёма должно быть позже начала.'); }
        $duplicate = $this->safeFindOne('clinic_slots', ['doctor_id' => $doctorId, 'start_at' => $start, 'end_at' => $end]); if ($duplicate) { throw new RuntimeException('Такой слот врача уже существует.'); }
        $now = $this->now(); return $this->db->insert('clinic_slots', ['doctor_id' => $doctorId, 'service_id' => $serviceId, 'start_at' => $start, 'end_at' => $end, 'status' => $this->enum((string)($input['status'] ?? 'available'), ['available','blocked'], 'available'), 'created_at' => $now, 'updated_at' => $now]);
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function bookAppointment(array $input): array
    {
        if (empty($input['privacy_consent'])) { throw new RuntimeException('Для записи подтвердите согласие на обработку контактных данных.'); }
        $slotId = (int)($input['slot_id'] ?? 0); $slot = $this->requireSlot($slotId);
        if ((string)($slot['status'] ?? '') !== 'available' || strtotime((string)$slot['start_at']) <= time()) { throw new RuntimeException('Выбранный слот уже недоступен.'); }
        $doctor = $this->requireDoctor((int)$slot['doctor_id']); $service = $this->requireService((int)$slot['service_id']);
        if ((string)($doctor['status'] ?? '') !== 'published' || (string)($service['status'] ?? '') !== 'published') { throw new RuntimeException('Выбранный приём пока недоступен для записи.'); }
        $token = bin2hex(random_bytes(32)); $now = $this->now(); $this->db->beginTransaction();
        try {
            $reserved = $this->db->update('clinic_slots', ['status' => 'booked', 'updated_at' => $now], ['id' => $slotId, 'status' => 'available']);
            if ($reserved !== 1) { throw new RuntimeException('Этот слот уже успели занять. Выберите другое время.'); }
            $patientId = $this->upsertPatient($input);
            $id = $this->db->insert('clinic_appointments', ['slot_id' => $slotId, 'doctor_id' => (int)$slot['doctor_id'], 'service_id' => (int)$slot['service_id'], 'patient_id' => $patientId, 'manage_token_hash' => hash('sha256', $token), 'status' => 'booked', 'privacy_consent' => 1, 'booked_at' => $now, 'cancelled_at' => null, 'completed_at' => null, 'created_at' => $now, 'updated_at' => $now]);
            $this->db->commit(); return ['appointment_id' => $id, 'manage_token' => $token, 'manage_url' => '/clinic/appointment/' . $token];
        } catch (Throwable $e) { $this->db->rollback(); throw $e; }
    }

    /** @return array<string,mixed> */
    public function appointmentByToken(string $token): array
    {
        $row = $this->appointmentRecordByToken($token); return $this->decoratePublicAppointment($row);
    }

    /** @return array<string,mixed> */
    public function cancelByToken(string $token): array
    {
        $row = $this->appointmentRecordByToken($token); $status = (string)($row['status'] ?? '');
        if (!in_array($status, ['booked','confirmed'], true)) { throw new RuntimeException('Запись уже нельзя отменить через публичную ссылку.'); }
        $now = $this->now(); $this->db->beginTransaction();
        try { $this->db->update('clinic_appointments', ['status' => 'cancelled', 'cancelled_at' => $now, 'updated_at' => $now], ['id' => (int)$row['id']]); $this->db->update('clinic_slots', ['status' => 'available', 'updated_at' => $now], ['id' => (int)$row['slot_id']]); $this->db->commit(); }
        catch (Throwable $e) { $this->db->rollback(); throw $e; }
        return $this->appointmentByToken($token);
    }

    public function updateAppointmentStatus(int $id, string $status): void
    {
        $row = $this->safeFindOne('clinic_appointments', ['id' => $id]); if (!$row) { throw new RuntimeException('Запись не найдена.'); }
        $status = $this->enum($status, ['booked','confirmed','completed','cancelled','no_show'], 'booked'); $current = (string)($row['status'] ?? '');
        if (in_array($current, ['cancelled','no_show'], true) && in_array($status, ['booked','confirmed','completed'], true)) { throw new RuntimeException('Отменённую запись нельзя восстановить. Создайте новую запись пациента.'); }
        if ($current === 'completed' && $status !== 'completed') { throw new RuntimeException('Завершённую запись нельзя изменить.'); }
        $now = $this->now(); $data = ['status' => $status, 'updated_at' => $now];
        if ($status === 'completed') { $data['completed_at'] = $now; }
        if ($status === 'cancelled') { $data['cancelled_at'] = $now; }
        $this->db->update('clinic_appointments', $data, ['id' => $id]);
        $slotStatus = in_array($status, ['cancelled','no_show'], true) ? 'available' : 'booked'; $this->db->update('clinic_slots', ['status' => $slotStatus, 'updated_at' => $now], ['id' => (int)$row['slot_id']]);
    }

    /** @return array<string,mixed> */
    public function publicCatalog(): array
    {
        return ['services' => $this->decorateServices($this->safeFindAll('clinic_services', ['status' => 'published'], ['order' => 'position ASC, id ASC']), true), 'doctors' => $this->decorateDoctors($this->safeFindAll('clinic_doctors', ['status' => 'published'], ['order' => 'position ASC, id ASC']), true), 'slots' => $this->publicSlots()];
    }

    /** @return array<string,mixed>|null */
    public function publicDoctorBySlug(string $slug): ?array
    {
        $row = $this->safeFindOne('clinic_doctors', ['slug' => $this->slug($slug), 'status' => 'published']); if (!$row) { return null; }
        $doctor = $this->decorateDoctor($row, true); $doctor['slots'] = array_values(array_filter($this->publicSlots(), static fn(array $slot): bool => (int)$slot['doctor_id'] === (int)$row['id'])); return $doctor;
    }

    /** @return array<string,mixed> */
    public function seedDemo(): array
    {
        $service = $this->safeFindOne('clinic_services', ['slug' => 'pervichnaya-konsultaciya']); $serviceId = (int)($service['id'] ?? 0);
        if ($serviceId <= 0) { $serviceId = $this->createService(['title' => 'Первичная консультация', 'slug' => 'pervichnaya-konsultaciya', 'short_description' => 'Знакомство со специалистом и план дальнейших действий.', 'duration_minutes' => 30, 'price' => 65, 'currency' => 'EUR', 'status' => 'published']); }
        $doctor = $this->safeFindOne('clinic_doctors', ['slug' => 'anna-petrova']); $doctorId = (int)($doctor['id'] ?? 0);
        if ($doctorId <= 0) { $doctorId = $this->createDoctor(['display_name' => 'Анна Петрова', 'slug' => 'anna-petrova', 'specialization' => 'Врач общей практики', 'bio' => 'Демонстрационная карточка специалиста клиники.', 'status' => 'published']); }
        $this->linkDoctorService($doctorId, $serviceId); $slotIds = [];
        foreach ([1,2,3] as $days) { $start = date('Y-m-d 10:00:00', strtotime('+' . $days . ' day')); $old = $this->safeFindOne('clinic_slots', ['doctor_id' => $doctorId, 'start_at' => $start]); $slotIds[] = (int)($old['id'] ?? $this->createSlot(['doctor_id' => $doctorId, 'service_id' => $serviceId, 'start_at' => $start])); }
        return ['service_id' => $serviceId, 'doctor_id' => $doctorId, 'slot_ids' => $slotIds];
    }

    /** @return array<int,array<string,mixed>> */
    private function publicSlots(): array
    {
        $rows = $this->decorateSlots($this->safeFindAll('clinic_slots', ['status' => 'available'], ['order' => 'start_at ASC, id ASC']), true); return array_values(array_filter($rows, static fn(array $row): bool => strtotime((string)($row['start_at'] ?? '')) > time()));
    }
    /** @param array<string,mixed> $input */
    private function upsertPatient(array $input): int
    {
        $email = strtolower(trim((string)($input['email'] ?? ''))); if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Укажите корректный email для управления записью.'); }
        $phone = trim((string)($input['phone'] ?? '')); if ($phone !== '' && !preg_match('/^[0-9+() .-]{5,64}$/', $phone)) { throw new RuntimeException('Укажите корректный номер телефона.'); }
        $name = $this->required($input['display_name'] ?? '', 'Имя пациента'); $now = $this->now(); $old = $this->safeFindOne('clinic_patients', ['email' => $email]); $data = ['display_name' => $name, 'phone' => $phone, 'status' => 'active', 'updated_at' => $now];
        if ($old) { $this->db->update('clinic_patients', $data, ['id' => (int)$old['id']]); return (int)$old['id']; }
        $data += ['email' => $email, 'created_at' => $now]; return $this->db->insert('clinic_patients', $data);
    }
    /** @return array<string,mixed> */
    private function appointmentRecordByToken(string $token): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) { throw new RuntimeException('Недействительная ссылка управления записью.'); }
        $row = $this->safeFindOne('clinic_appointments', ['manage_token_hash' => hash('sha256', $token)]); if (!$row) { throw new RuntimeException('Запись не найдена.'); } return $row;
    }
    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decoratePublicAppointment(array $row): array
    {
        $slot = $this->requireSlot((int)$row['slot_id']); $doctor = $this->requireDoctor((int)$row['doctor_id']); $service = $this->requireService((int)$row['service_id']); $patient = $this->safeFindOne('clinic_patients', ['id' => (int)$row['patient_id']]);
        return ['id' => (int)$row['id'], 'status' => (string)$row['status'], 'patient_name' => (string)($patient['display_name'] ?? ''), 'doctor' => ['display_name' => (string)$doctor['display_name'], 'specialization' => (string)$doctor['specialization']], 'service' => ['title' => (string)$service['title']], 'slot' => ['start_at' => (string)$slot['start_at'], 'end_at' => (string)$slot['end_at']], 'cancelled_at' => $row['cancelled_at'] ?? null];
    }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateServices(array $rows, bool $public = false): array { foreach ($rows as &$row) { $row['doctors_count'] = $this->safeCount('clinic_doctor_services', ['service_id' => (int)($row['id'] ?? 0)]); if ($public) { unset($row['created_at'], $row['updated_at']); } } unset($row); return $rows; }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateDoctors(array $rows, bool $public = false): array { foreach ($rows as &$row) { $row = $this->decorateDoctor($row, $public); } unset($row); return $rows; }
    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decorateDoctor(array $row, bool $public = false): array { $links = $this->safeFindAll('clinic_doctor_services', ['doctor_id' => (int)($row['id'] ?? 0)]); $row['services'] = []; foreach ($links as $link) { $service = $this->safeFindOne('clinic_services', ['id' => (int)$link['service_id']]); if ($service && (!$public || (string)($service['status'] ?? '') === 'published')) { $row['services'][] = $service; } } $row['available_slots_count'] = count(array_filter($this->safeFindAll('clinic_slots', ['doctor_id' => (int)($row['id'] ?? 0), 'status' => 'available']), static fn(array $slot): bool => strtotime((string)($slot['start_at'] ?? '')) > time())); if ($public) { unset($row['created_at'], $row['updated_at']); } return $row; }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateSlots(array $rows, bool $public = false): array { foreach ($rows as &$row) { $row['doctor'] = $this->safeFindOne('clinic_doctors', ['id' => (int)($row['doctor_id'] ?? 0)]); $row['service'] = $this->safeFindOne('clinic_services', ['id' => (int)($row['service_id'] ?? 0)]); if ($public) { unset($row['created_at'], $row['updated_at']); } } unset($row); return $rows; }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateAppointments(array $rows): array { foreach ($rows as &$row) { unset($row['manage_token_hash']); $row['doctor'] = $this->safeFindOne('clinic_doctors', ['id' => (int)($row['doctor_id'] ?? 0)]); $row['service'] = $this->safeFindOne('clinic_services', ['id' => (int)($row['service_id'] ?? 0)]); $row['patient'] = $this->safeFindOne('clinic_patients', ['id' => (int)($row['patient_id'] ?? 0)]); $row['slot'] = $this->safeFindOne('clinic_slots', ['id' => (int)($row['slot_id'] ?? 0)]); } unset($row); return $rows; }
    /** @return array<string,mixed> */ private function requireService(int $id): array { $row = $this->safeFindOne('clinic_services', ['id' => $id]); if (!$row) { throw new RuntimeException('Услуга не найдена.'); } return $row; }
    /** @return array<string,mixed> */ private function requireDoctor(int $id): array { $row = $this->safeFindOne('clinic_doctors', ['id' => $id]); if (!$row) { throw new RuntimeException('Врач не найден.'); } return $row; }
    /** @return array<string,mixed> */ private function requireSlot(int $id): array { $row = $this->safeFindOne('clinic_slots', ['id' => $id]); if (!$row) { throw new RuntimeException('Слот не найден.'); } return $row; }
    private function uniqueSlug(string $table, string $value, int $ignore = 0): string { $base = $this->slug($value) ?: 'item'; $slug = $base; $i = 2; while (($row = $this->safeFindOne($table, ['slug' => $slug])) && (int)($row['id'] ?? 0) !== $ignore) { $slug = $base . '-' . $i++; } return $slug; }
    private function slug(string $value): string { $value = function_exists('mb_strtolower') ? mb_strtolower(trim($value), 'UTF-8') : strtolower(trim($value)); $value = preg_replace('/[^a-z0-9а-яё_-]+/u', '-', $value) ?? ''; return trim($value, '-_'); }
    private function safeUrl(string $value, string $label): string { $value = trim($value); if ($value !== '' && !preg_match('#^https?://#i', $value)) { throw new RuntimeException($label . ' должна начинаться с http:// или https://.'); } return $value; }
    private function dateTime(string $value, string $label): string { $value = trim($value); $ts = strtotime($value); if ($value === '' || $ts === false) { throw new RuntimeException($label . ': укажите корректные дату и время.'); } return date('Y-m-d H:i:s', $ts); }
    private function required(mixed $value, string $label): string { $value = trim((string)$value); if ($value === '') { throw new RuntimeException($label . ' обязательно.'); } return $value; }
    private function enum(string $value, array $allowed, string $fallback): string { return in_array($value, $allowed, true) ? $value : $fallback; }
    private function now(): string { return date('Y-m-d H:i:s'); }
    private function safeCount(string $table, array $where = []): int { try { return $this->db->count($table, $where); } catch (Throwable $e) { return 0; } }
    /** @return array<int,array<string,mixed>> */ private function safeFindAll(string $table, array $where = [], array $options = []): array { try { return $this->db->findAll($table, $where, $options); } catch (Throwable $e) { return []; } }
    /** @return array<string,mixed>|null */ private function safeFindOne(string $table, array $where = []): ?array { try { return $this->db->findOne($table, $where); } catch (Throwable $e) { return null; } }
}

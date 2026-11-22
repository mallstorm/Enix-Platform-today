<?php
try {
    $clinic = (new \Enix\Services\MedicalClinicService(($app ?? app())->getDatabase()))->publicCatalog();
} catch (\Throwable $e) {
    error_log('[profile-home:medical_clinic] ' . $e->getMessage());
    $clinic = ['services' => [], 'doctors' => [], 'slots' => []];
}
require dirname(__DIR__, 2) . '/_clinic/landing.php';

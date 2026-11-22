<?php
try {
    $courses = (new \Enix\Services\EduAcademyService(($app ?? app())->getDatabase()))->publicCatalog();
} catch (\Throwable $e) {
    error_log('[profile-home:edu_academy] ' . $e->getMessage());
    $courses = [];
}
require dirname(__DIR__, 2) . '/_academy/landing.php';

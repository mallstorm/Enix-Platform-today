<?php
try {
    $hotel_rooms = (new \Enix\Services\HotelResidenceService(($app ?? app())->getDatabase()))->publicCatalog([]);
} catch (\Throwable $e) {
    error_log('[profile-home:hotel_residence] ' . $e->getMessage());
    $hotel_rooms = [];
}
require dirname(__DIR__, 2) . '/_hotel/landing.php';

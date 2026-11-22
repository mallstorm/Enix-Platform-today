<?php
try {
    $restaurant_menu = (new \Enix\Services\RestaurantDeliveryService(($app ?? app())->getDatabase()))->publicMenu();
} catch (\Throwable $e) {
    error_log('[profile-home:restaurant_delivery] ' . $e->getMessage());
    $restaurant_menu = ['categories' => [], 'dishes' => [], 'zones' => [], 'tables' => []];
}
require dirname(__DIR__, 2) . '/_restaurant/landing.php';

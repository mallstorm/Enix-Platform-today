<?php
$application = $app ?? (function_exists('app') ? app() : null);
$m3u_snapshot = is_array($m3u_snapshot ?? null) ? $m3u_snapshot : [];

if (empty($m3u_snapshot) && $application instanceof \Enix\Core\Application) {
    try {
        $m3u_snapshot = (new \Enix\Services\M3uPortalService(
            $application->getDatabase(),
            (array)$application->getConfig()
        ))->publicSnapshot();
    } catch (\Throwable $e) {
        $m3u_snapshot = [
            'playlists' => [],
            'groups' => [],
            'counts' => ['playlists' => 0, 'channels' => 0, 'online' => 0],
            'error' => $e->getMessage(),
        ];
    }
}

require dirname(__DIR__) . '/m3u_portal/index.php';

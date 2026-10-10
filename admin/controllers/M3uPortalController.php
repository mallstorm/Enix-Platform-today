<?php
/** Enix Platform 2.1.0 admin controller for M3U-портал workspace. */
final class M3uPortalController
{
    private \Enix\Services\M3uPortalService $service;

    public function __construct(AdminDb $db)
    {
        global $config;
        $this->service = new \Enix\Services\M3uPortalService($db->getCoreDb(), (array)$config);
    }

    public function allowedActions(): array { return ['index', 'download_playlist']; }

    public function index($id = null): array
    {
        $message = ''; $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                admin_require_post_with_csrf();
                $action = (string)($_POST['m3u_action'] ?? '');
                if ($action === 'save_playlist') {
                    $isNewRemote = empty($_POST['id']) && strtolower(trim((string)($_POST['source_type'] ?? 'remote'))) === 'remote';
                    $row = $this->service->savePlaylist($_POST);
                    $message = 'Плейлист сохранён: ' . (string)($row['title'] ?? '') . '.';
                    if ($isNewRemote) {
                        $threshold = max(0, min(9999, (int)($_POST['initial_latency_limit_ms'] ?? 0)));
                        $scan = $this->service->scanPlaylist((int)($row['id'] ?? 0), true, $threshold);
                        $message .= ' Первичный импорт и checker завершены. Проверено: ' . (int)($scan['checked_count'] ?? 0) . ', исключено по задержке: ' . (int)($scan['excluded_count'] ?? 0) . '.';
                        if (!empty($_POST['sync_epg_logos'])) {
                            try {
                                $logos = $this->service->syncPlaylistLogosFromEpg((int)($row['id'] ?? 0));
                                $message .= ' Иконки из EPG обновлены: ' . (int)($logos['updated_count'] ?? 0) . '.';
                            } catch (Throwable $logoError) {
                                $message .= ' Иконки из EPG не обновлены: ' . $logoError->getMessage();
                            }
                        }
                    }
                    if (!empty($_POST['publish_after_import'])) {
                        $row = $this->service->publishPlaylist((int)($row['id'] ?? 0));
                        $message .= ' Плейлист опубликован на главной и доступен для просмотра: /iptv/' . (string)($row['slug'] ?? '') . '.';
                    }
                } elseif ($action === 'upload_playlist') {
                    $result = $this->service->importUploadedPlaylist((array)($_FILES['playlist_file'] ?? []), $_POST);
                    $playlist = (array)($result['playlist'] ?? []);
                    $message = 'M3U-файл импортирован: ' . (string)($playlist['title'] ?? '') . '. Найдено каналов: ' . (int)($result['imported_count'] ?? 0) . '.';
                    if (!empty($_POST['scan_after_upload'])) {
                        $threshold = max(0, min(9999, (int)($_POST['initial_latency_limit_ms'] ?? 0)));
                        $scan = $this->service->scanPlaylist((int)($playlist['id'] ?? 0), true, $threshold);
                        $message .= ' Checker обработал каналов: ' . (int)($scan['checked_count'] ?? 0) . ', исключено по задержке: ' . (int)($scan['excluded_count'] ?? 0) . '.';
                    }
                    if (!empty($_POST['sync_epg_logos'])) {
                        try {
                            $logos = $this->service->syncPlaylistLogosFromEpg((int)($playlist['id'] ?? 0));
                            $message .= ' Иконки из EPG обновлены: ' . (int)($logos['updated_count'] ?? 0) . '.';
                        } catch (Throwable $logoError) {
                            $message .= ' Иконки из EPG не обновлены: ' . $logoError->getMessage();
                        }
                    }
                    if (!empty($_POST['publish_after_import'])) {
                        $playlist = $this->service->publishPlaylist((int)($playlist['id'] ?? 0));
                        $message .= ' Плейлист опубликован на главной и доступен для просмотра: /iptv/' . (string)($playlist['slug'] ?? '') . '.';
                    }
                } elseif ($action === 'scan_playlist') {
                    $result = $this->service->scanPlaylist((int)($_POST['playlist_id'] ?? 0), !empty($_POST['full_scan']));
                    $message = 'Проверка завершена. Импортировано: ' . (int)($result['imported_count'] ?? 0) . ', проверено: ' . (int)($result['checked_count'] ?? 0) . '.';
                } elseif ($action === 'sync_epg_logos') {
                    $result = $this->service->syncPlaylistLogosFromEpg((int)($_POST['playlist_id'] ?? 0));
                    $message = 'Иконки каналов из EPG обработаны. Найдено иконок в EPG: ' . (int)($result['epg_icons'] ?? 0) . ', обновлено каналов: ' . (int)($result['updated_count'] ?? 0) . ', уже имели логотип: ' . (int)($result['skipped_existing_count'] ?? 0) . '.';
                } elseif ($action === 'scan_due') {
                    $result = $this->service->scanDue(max(1, min(30, (int)($_POST['limit'] ?? 5))));
                    $message = 'Плановая проверка завершена. Обработано плейлистов: ' . (int)($result['processed_count'] ?? count((array)($result['processed'] ?? []))) . '.';
                } elseif ($action === 'publish_playlist') {
                    $row = $this->service->publishPlaylist((int)($_POST['playlist_id'] ?? 0));
                    $message = 'Плейлист опубликован на главной. Публичный просмотр: /iptv/' . (string)($row['slug'] ?? '') . '. Онлайн-плеер включён.';
                } elseif ($action === 'unpublish_playlist') {
                    $this->service->unpublishPlaylist((int)($_POST['playlist_id'] ?? 0));
                    $message = 'Плейлист снят с главной и возвращён в черновики. Каналы и настройки сохранены.';
                } elseif ($action === 'archive_playlist') {
                    $this->service->archivePlaylist((int)($_POST['playlist_id'] ?? 0));
                    $message = 'Плейлист перемещён в архив. Открыть его можно в разделе «Плейлисты» → «Архив».';
                } elseif ($action === 'restore_playlist') {
                    $this->service->restorePlaylist((int)($_POST['playlist_id'] ?? 0));
                    $message = 'Плейлист восстановлен из архива как черновик.';
                } elseif ($action === 'delete_playlist') {
                    $this->service->deletePlaylist((int)($_POST['playlist_id'] ?? 0));
                    $message = 'Плейлист и его каналы удалены безвозвратно.';
                } elseif ($action === 'save_channel') {
                    $row = $this->service->saveChannel($_POST);
                    $message = 'Канал сохранён: ' . (string)($row['title'] ?? '');
                } elseif ($action === 'hide_channel') {
                    $this->service->hideChannel((int)($_POST['channel_id'] ?? 0));
                    $message = 'Канал скрыт.';
                } elseif ($action === 'delete_channel') {
                    $this->service->deleteChannel((int)($_POST['channel_id'] ?? 0));
                    $message = 'Канал удалён безвозвратно.';
                } elseif ($action === 'purge_latency') {
                    $result = $this->service->purgeChannelsByLatency((int)($_POST['playlist_id'] ?? 0), (int)($_POST['latency_from_ms'] ?? 0));
                    $message = 'Очистка по задержке завершена. Удалено каналов с задержкой от ' . (int)($result['threshold_ms'] ?? 0) . ' мс: ' . (int)($result['deleted_count'] ?? 0) . '.';
                } elseif ($action === 'restore_channel') {
                    $this->service->restoreChannel((int)($_POST['channel_id'] ?? 0));
                    $message = 'Канал возвращён в рабочий каталог.';
                } elseif ($action === 'reset_channel') {
                    $this->service->resetChannelCustomization((int)($_POST['channel_id'] ?? 0));
                    $message = 'Название, группа, логотип и порядок восстановлены из источника.';
                } elseif ($action === 'scan_channel') {
                    $result = $this->service->scanChannel((int)($_POST['channel_id'] ?? 0));
                    $message = 'Канал проверен: ' . (string)($result['status'] ?? 'unknown') . ', HTTP ' . (int)($result['http_status'] ?? 0) . ', ' . (int)($result['latency_ms'] ?? 0) . ' мс.';
                } elseif ($action === 'build_playlist') {
                    $result = $this->service->buildPlaylistFromChannels((array)($_POST['channel_ids'] ?? []), $_POST);
                    $playlist = (array)($result['playlist'] ?? []);
                    $message = 'Рабочий плейлист создан: ' . (string)($playlist['title'] ?? '') . '. Скопировано каналов: ' . (int)($result['copied_count'] ?? 0) . '.';
                } elseif ($action === 'cleanup_custom') {
                    $count = $this->service->cleanupExpiredCustomPlaylists();
                    $message = 'Просроченные пользовательские подборки удалены: ' . $count . '.';
                } else {
                    throw new RuntimeException('Неизвестное действие M3U-портал.');
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $filters = [
            'playlist_id' => (int)($_GET['playlist_id'] ?? 0),
            'online_status' => (string)($_GET['online_status'] ?? 'all'),
            'visibility' => (string)($_GET['visibility'] ?? 'active'),
            'q' => (string)($_GET['q'] ?? ''),
            'playlist_scope' => (string)($_GET['playlist_scope'] ?? 'active'),
            'edit_playlist' => (int)($_GET['edit_playlist'] ?? 0),
            'edit_channel' => (int)($_GET['edit_channel'] ?? 0),
        ];

        return array_merge($this->service->dashboard($filters), [
            'message' => $message,
            'error' => $error,
            'actions' => [],
            'section' => (string)($_GET['section'] ?? 'overview'),
        ]);
    }

    public function download_playlist($id = null): void
    {
        $playlistId = max(0, (int)$id);
        if ($playlistId <= 0) { throw new RuntimeException('Плейлист не найден.'); }
        $body = $this->service->renderAdminPlaylist($playlistId);
        header('Content-Type: application/x-mpegURL; charset=UTF-8');
        header('Content-Disposition: attachment; filename="playlist-' . $playlistId . '.m3u"');
        header('X-Content-Type-Options: nosniff');
        echo $body;
        exit;
    }
}

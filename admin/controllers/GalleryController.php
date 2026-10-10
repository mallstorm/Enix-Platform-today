<?php

class GalleryController
{
    private $db;
    private \Enix\Services\GalleryService $service;

    public function __construct($db)
    {
        $this->db = $db;
        $this->service = new \Enix\Services\GalleryService($db, ROOT_DIR);
    }

    public function index($id = null): array
    {
        $error = '';
        $success = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $galleryAction = (string)($_POST['gallery_action'] ?? 'upload');
            if ($galleryAction === 'upload') {
                $uploadFiles = isset($_FILES['gallery_images']) ? (array)$_FILES['gallery_images'] : (array)($_FILES['gallery_image'] ?? []);
                $result = $this->service->createManyFromUpload($uploadFiles, array_merge($_POST, $this->currentAuthor()), \Enix\Services\GalleryService::MAX_BATCH_UPLOADS);

                if ($this->isAjaxRequest()) {
                    $this->jsonResponse([
                        'success' => !empty($result['success']),
                        'uploaded' => (int)($result['uploaded'] ?? 0),
                        'failed' => (int)($result['failed'] ?? 0),
                        'total' => (int)($result['total'] ?? 0),
                        'errors' => array_values((array)($result['errors'] ?? [])),
                        'message' => $this->uploadResultMessage($result),
                    ], !empty($result['success']) ? 200 : 422);
                }

                if (!empty($result['success'])) {
                    $success = $this->uploadResultMessage($result);
                    $errors = array_values((array)($result['errors'] ?? []));
                    if (!empty($errors)) {
                        $error = implode("\n", array_slice($errors, 0, 6));
                        if (count($errors) > 6) {
                            $error .= "\n…и ещё " . (count($errors) - 6) . ' ошибок.';
                        }
                    }
                } else {
                    $error = (string)($result['error'] ?? 'Не удалось добавить изображения.');
                }
            } elseif ($galleryAction === 'update') {
                $itemId = (int)($_POST['id'] ?? 0);
                $success = $this->service->updateItem($itemId, $_POST)
                    ? 'Карточка галереи обновлена.'
                    : '';
                if ($success === '') {
                    $error = 'Не удалось обновить карточку галереи.';
                }
            } elseif ($galleryAction === 'delete') {
                $itemId = (int)($_POST['id'] ?? 0);
                $success = $this->service->deleteItem($itemId)
                    ? 'Изображение удалено из галереи.'
                    : '';
                if ($success === '') {
                    $error = 'Не удалось удалить изображение.';
                }
            }
        }

        return [
            'items' => $this->service->listAll(),
            'stats' => $this->service->stats(),
            'error' => $error,
            'success' => $success,
            'actions' => [],
        ];
    }

    private function uploadResultMessage(array $result): string
    {
        $uploaded = (int)($result['uploaded'] ?? 0);
        $failed = (int)($result['failed'] ?? 0);

        if ($uploaded > 0 && $failed > 0) {
            return 'Загружено изображений: ' . $uploaded . '. С ошибками: ' . $failed . '.';
        }

        if ($uploaded > 1) {
            return 'Загружено изображений: ' . $uploaded . '.';
        }

        if ($uploaded === 1) {
            return 'Изображение добавлено в галерею.';
        }

        return 'Изображения не загружены.';
    }

    private function isAjaxRequest(): bool
    {
        $requestedWith = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        return $requestedWith === 'xmlhttprequest' || (string)($_POST['ajax'] ?? '') === '1';
    }

    private function jsonResponse(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function currentAuthor(): array
    {
        $user = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : [];
        $name = trim((string)($user['name'] ?? $user['username'] ?? $user['login'] ?? 'Администратор'));
        $avatar = trim((string)($user['avatar'] ?? $user['photo'] ?? $user['social_avatar'] ?? ''));

        return [
            'author_id' => (int)($user['id'] ?? 0),
            'author_name' => $name !== '' ? $name : 'Администратор',
            'author_avatar' => $avatar,
        ];
    }
}

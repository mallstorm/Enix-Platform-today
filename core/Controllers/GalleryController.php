<?php

namespace Enix\Controllers;

use Enix\Services\GalleryService;

class GalleryController extends BaseController
{
    public function indexAction(): void
    {
        $service = new GalleryService($this->db, ROOT_DIR);
        $items = $service->listPublic(120);

        $this->render('gallery/index', [
            'items' => $items,
            'current_page' => 'gallery',
            'layout_context' => 'gallery',
            'hide_sidebar' => false,
            'meta_title' => 'Галерея',
            'meta_description' => 'Галерея изображений сайта',
        ]);
    }

    public function downloadAction(): void
    {
        $id = (int)$this->param('id', 0);
        $token = (string)$this->param('token', '');

        if ($id <= 0 || $token === '') {
            http_response_code(404);
            exit;
        }

        $service = new GalleryService($this->db, ROOT_DIR);
        $item = $service->findPublic($id);

        if (!$item || !$service->verifyDownloadToken($item, $token)) {
            http_response_code(404);
            exit;
        }

        $file = $service->resolveOriginalPath($item);
        if (!$file || !is_file($file)) {
            http_response_code(404);
            exit;
        }

        $filename = basename((string)($item['original_name'] ?? ''));
        if ($filename === '') {
            $filename = basename($file);
        }
        $mimeType = (string)($item['mime_type'] ?? 'application/octet-stream');
        if ($mimeType === '') {
            $mimeType = 'application/octet-stream';
        }

        if (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $asciiFilename = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $filename) ?: 'gallery-image';
        $encodedFilename = rawurlencode($filename);

        header('X-Robots-Tag: noindex,nofollow,noarchive', true);
        header('Content-Type: ' . $mimeType);
        header('Content-Length: ' . filesize($file));
        header("Content-Disposition: attachment; filename=\"" . str_replace('\"', '', $asciiFilename) . "\"; filename*=UTF-8''" . $encodedFilename);
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        header('X-Content-Type-Options: nosniff');

        readfile($file);
        exit;
    }

    public function commentsAction(): void
    {
        $id = (int)$this->param('id', 0);
        $service = new GalleryService($this->db, ROOT_DIR);
        $item = $service->findPublic($id);
        if (!$item) {
            $this->json(['success' => false, 'error' => 'Скрин не найден'], 404);
        }

        $this->json(['success' => true, 'comments' => $service->listComments($id)]);
    }

    public function addCommentAction(): void
    {
        if (!$this->verifyCsrf()) {
            $this->json(['success' => false, 'error' => 'CSRF token mismatch'], 403);
        }

        $user = $this->getCurrentUser();
        
        // Проверка rate limiting для комментариев к галереи
        if ($user) {
            $rateLimiter = new \Enix\Security\RateLimitingService($this->db);
            $commentCheckResult = $rateLimiter->checkCommentCreation((int)$user['id']);
            if (!$commentCheckResult['allowed']) {
                $this->json(['success' => false, 'error' => 'Слишком много комментариев. Повторите попытку через ' . $commentCheckResult['reset_in'] . ' сек.'], 429);
            }
        }

        $id = (int)$this->param('id', 0);
        $service = new GalleryService($this->db, ROOT_DIR);
        $item = $service->findPublic($id);
        if (!$item) {
            $this->json(['success' => false, 'error' => 'Скрин не найден'], 404);
        }

        $author = [
            'id' => (int)($user['id'] ?? 0),
            'name' => trim((string)($user['name'] ?? $user['username'] ?? 'Гость')),
            'avatar' => trim((string)($user['avatar'] ?? $user['social_avatar'] ?? '')),
        ];

        $result = $service->addComment($id, (string)post('content', ''), $author);
        if (empty($result['success'])) {
            $this->json($result, 422);
        }

        $this->json($result);
    }

    public function deleteCommentAction(): void
    {
        if (!$this->verifyCsrf()) {
            $this->json(['success' => false, 'error' => 'CSRF token mismatch'], 403);
        }

        $commentId = (int)$this->param('id', 0);
        $user = $this->getCurrentUser();
        $adminUser = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : [];
        $actor = [
            'id' => (int)($user['id'] ?? $adminUser['id'] ?? 0),
            'group_id' => (int)($user['group_id'] ?? $adminUser['group_id'] ?? 999),
            'is_admin' => !empty($_SESSION['admin_logged_in']),
        ];

        $service = new GalleryService($this->db, ROOT_DIR);
        if (!$service->deleteComment($commentId, $actor)) {
            $this->json(['success' => false, 'error' => 'Комментарий не удален'], 403);
        }

        $this->json(['success' => true]);
    }
}

<?php

use Enix\Services\Forum\ForumModerationService;
use Enix\Services\Forum\ForumSchemaService;

class ForumAttachmentsController
{
    private $db;
    private ForumModerationService $moderation;

    public function __construct($db)
    {
        $this->db = $db;
        (new ForumSchemaService($this->db))->ensure();
        $this->moderation = new ForumModerationService($this->db);
    }

    public function index($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['forum_attachment_action'] ?? '');
            if ($action === 'cleanup') {
                $result = $this->cleanupOrphans();
                $_SESSION['forum_attachment_cleanup'] = $result;
            } elseif ($action === 'save_type') {
                $this->saveAttachmentType();
            } elseif ($action === 'delete_type') {
                $this->db->delete('forum_attachment_types', ['id' => (int)($_POST['id'] ?? 0)]);
            } elseif (in_array($action, ['publish', 'hide', 'delete_soft', 'restore', 'hard_delete'], true)) {
                $this->moderation->moderateAttachment((int)($_POST['id'] ?? 0), (array)($_SESSION['admin_user'] ?? []), $action);
            }
            header('Location: ?page=forum_attachments&saved=1');
            exit;
        }

        $status = trim((string)($_GET['status'] ?? ''));
        $conditions = [];
        if ($status !== '') {
            $conditions['status'] = $status;
        }
        $rows = $this->db->findAll('forum_attachments', $conditions, ['order' => 'id DESC', 'limit' => 300]);
        foreach ($rows as &$row) {
            $topic = $this->db->findOne('forum_topics', ['id' => (int)($row['topic_id'] ?? 0)]) ?: [];
            $section = $this->db->findOne('forum_sections', ['id' => (int)($row['section_id'] ?? 0)]) ?: [];
            $user = $this->db->findOne('users', ['id' => (int)($row['user_id'] ?? 0)]) ?: [];
            $row['topic_title'] = (string)($topic['title'] ?? '');
            $row['section_name'] = (string)($section['name'] ?? '');
            $row['user_name'] = (string)($user['username'] ?? $user['name'] ?? '');
            $row['file_exists'] = is_file($this->absolutePath((string)($row['stored_path'] ?? '')));
        }
        unset($row);

        $cleanup = $_SESSION['forum_attachment_cleanup'] ?? null;
        unset($_SESSION['forum_attachment_cleanup']);

        return [
            'attachments' => $rows,
            'status' => $status,
            'cleanup' => $cleanup,
            'attachment_types' => $this->db->findAll('forum_attachment_types', [], ['order' => 'extension ASC']),
        ];
    }

    private function saveAttachmentType(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $extension = strtolower(trim((string)($_POST['extension'] ?? '')));
        $extension = preg_replace('/[^a-z0-9]+/i', '', $extension) ?? '';
        if ($extension === '') {
            return;
        }

        $data = [
            'extension' => $extension,
            'mime_mask' => trim((string)($_POST['mime_mask'] ?? '')) ?: null,
            'max_size' => max(0, (int)($_POST['max_size'] ?? 0)),
            'is_image' => !empty($_POST['is_image']) ? 1 : 0,
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
        ];

        if ($id > 0) {
            $this->db->update('forum_attachment_types', $data, ['id' => $id]);
        } else {
            $existing = $this->db->findOne('forum_attachment_types', ['extension' => $extension]);
            if ($existing) {
                $this->db->update('forum_attachment_types', $data, ['id' => (int)$existing['id']]);
            } else {
                $this->db->insert('forum_attachment_types', $data + ['created_at' => date('Y-m-d H:i:s')]);
            }
        }
    }

    private function cleanupOrphans(): array
    {
        $known = [];
        foreach ($this->db->findAll('forum_attachments') as $row) {
            $known[str_replace('\\', '/', (string)($row['stored_path'] ?? ''))] = true;
        }

        $dir = rtrim((string)(defined('UPLOADS_DIR') ? UPLOADS_DIR : ROOT_DIR . '/uploads'), '/\\') . '/forum';
        $deletedFiles = 0;
        if (is_dir($dir)) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                if (!is_file($file)) {
                    continue;
                }
                $relative = 'uploads/forum/' . basename($file);
                if (empty($known[$relative]) && @unlink($file)) {
                    $deletedFiles++;
                }
            }
        }

        $deletedRows = 0;
        foreach ($this->db->findAll('forum_attachments') as $row) {
            $path = $this->absolutePath((string)($row['stored_path'] ?? ''));
            if ($path !== '' && !is_file($path)) {
                $deletedRows += $this->db->delete('forum_attachments', ['id' => (int)$row['id']]);
            }
        }

        return ['files' => $deletedFiles, 'rows' => $deletedRows];
    }

    private function absolutePath(string $path): string
    {
        $path = trim(str_replace(['..', '\\'], ['', '/'], $path));
        return $path !== '' ? rtrim((string)(defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\') . '/' . ltrim($path, '/') : '';
    }
}

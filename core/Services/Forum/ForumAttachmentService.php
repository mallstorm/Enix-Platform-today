<?php

namespace Enix\Services\Forum;

class ForumAttachmentService
{
    private $db;
    private array $config;

    public function __construct($db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
    }

    public function attachUploadedFiles(array $files, int $postId, int $topicId, int $sectionId, ?array $user): void
    {
        if ($postId <= 0 || $topicId <= 0 || $sectionId <= 0 || empty($files['name'])) {
            return;
        }

        $normalized = $this->normalizeFilesArray($files);
        $maxFiles = max(1, (int)($this->config['forum_attachment_max_files'] ?? 5));
        $normalized = array_slice($normalized, 0, $maxFiles);

        $uploadDir = rtrim((string)(defined('DATA_DIR') ? DATA_DIR : ROOT_DIR . '/data'), '/\\') . '/forum_attachments';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0750, true);
        }

        foreach ($normalized as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
                continue;
            }

            $originalName = $this->cleanFileName((string)$file['name']);
            $extension = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
            if ($this->isDangerousExtension($extension)) {
                continue;
            }

            $typeRule = $this->attachmentTypeRule($extension);
            if ($typeRule === null) {
                continue;
            }

            $maxSize = (int)($typeRule['max_size'] ?? 0);
            if ($maxSize <= 0) {
                $maxSize = max(1024, (int)($this->config['forum_attachment_max_size'] ?? 5 * 1024 * 1024));
            }
            if ((int)$file['size'] > $maxSize) {
                continue;
            }

            $realMime = $this->detectMime((string)$file['tmp_name'], (string)($file['type'] ?? ''));
            $mimeMask = trim((string)($typeRule['mime_mask'] ?? ''));
            if ($mimeMask !== '' && !$this->mimeMatches($realMime, $mimeMask)) {
                continue;
            }

            $storedName = date('YmdHis') . '_' . bin2hex(random_bytes(8)) . ($extension !== '' ? '.' . $extension : '');
            $target = $uploadDir . '/' . $storedName;
            if (!@move_uploaded_file((string)$file['tmp_name'], $target)) {
                continue;
            }

            $this->db->insert('forum_attachments', [
                'post_id' => $postId,
                'topic_id' => $topicId,
                'section_id' => $sectionId,
                'user_id' => (int)($user['id'] ?? 0) ?: null,
                'original_name' => $originalName,
                'stored_path' => 'data/forum_attachments/' . $storedName,
                'mime_type' => $realMime,
                'file_size' => (int)($file['size'] ?? 0),
                'downloads_count' => 0,
                'status' => 'published',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public function listForPosts(array $postIds): array
    {
        $postIds = array_values(array_filter(array_map('intval', $postIds), static fn(int $id): bool => $id > 0));
        if (empty($postIds)) {
            return [];
        }

        $byPost = [];
        if (method_exists($this->db, 'getType') && $this->db->getType() === 'mysql') {
            $result = $this->db->query(
                'SELECT * FROM {forum_attachments} WHERE status = ? AND post_id IN (' . implode(',', $postIds) . ') ORDER BY id ASC',
                ['published']
            );
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                while ($row = $result->fetch_assoc()) {
                    $byPost[(int)$row['post_id']][] = $row;
                }
            }
            return $byPost;
        }

        foreach ($this->db->findAll('forum_attachments', ['status' => 'published'], ['order' => 'id ASC']) as $row) {
            $postId = (int)($row['post_id'] ?? 0);
            if (in_array($postId, $postIds, true)) {
                $byPost[$postId][] = $row;
            }
        }

        return $byPost;
    }

    public function getAttachment(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $attachment = $this->db->findOne('forum_attachments', ['id' => $id]);
        return is_array($attachment) && !empty($attachment) ? $attachment : null;
    }

    public function incrementDownloads(int $id): void
    {
        if ($id <= 0 || !method_exists($this->db, 'query')) {
            return;
        }

        try {
            $this->db->query('UPDATE {forum_attachments} SET downloads_count = downloads_count + 1 WHERE id = ?', [$id]);
        } catch (\Throwable $e) {
        }
    }

    public function absolutePath(array $attachment): string
    {
        $path = trim((string)($attachment['stored_path'] ?? ''));
        if (!preg_match('#^(data/forum_attachments|uploads/forum)/([a-zA-Z0-9._-]+)$#D', $path, $m)
            || $m[2] === '.' || $m[2] === '..') { return ''; }
        $root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 3);
        $directory = $m[1] === 'data/forum_attachments'
            ? (defined('DATA_DIR') ? DATA_DIR : $root . '/data') . '/forum_attachments'
            : (defined('UPLOADS_DIR') ? UPLOADS_DIR : $root . '/uploads') . '/forum';
        $realDirectory = realpath($directory);
        $realFile = $realDirectory === false ? false : realpath($directory . '/' . $m[2]);
        return $realFile !== false && dirname($realFile) === $realDirectory ? $realFile : '';
    }


    public function logDownload(array $attachment, ?array $user, string $status, string $errorMessage = ''): void
    {
        try {
            $this->db->insert('forum_attachment_download_logs', [
                'attachment_id' => (int)($attachment['id'] ?? 0),
                'post_id' => (int)($attachment['post_id'] ?? 0),
                'topic_id' => (int)($attachment['topic_id'] ?? 0),
                'section_id' => (int)($attachment['section_id'] ?? 0),
                'user_id' => !empty($user['id']) ? (int)$user['id'] : null,
                'ip_address' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1000),
                'status' => in_array($status, ['success','denied','file_not_found'], true) ? $status : 'denied',
                'error_message' => $errorMessage !== '' ? mb_substr($errorMessage, 0, 500) : null,
            ]);
        } catch (\Throwable $e) {
        }
    }

    private function detectMime(string $tmpPath, string $fallback = ''): string
    {
        if ($tmpPath !== '' && is_file($tmpPath) && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string)finfo_file($finfo, $tmpPath);
                finfo_close($finfo);
                if ($mime !== '') {
                    return $mime;
                }
            }
        }

        return trim($fallback) !== '' ? trim($fallback) : 'application/octet-stream';
    }

    private function isDangerousExtension(string $extension): bool
    {
        $dangerous = ['php','phtml','phar','cgi','pl','py','rb','sh','bash','bat','cmd','com','exe','dll','js','mjs','html','htm','shtml','svg'];
        return in_array(strtolower(trim($extension)), $dangerous, true);
    }

    private function normalizeFilesArray(array $files): array
    {
        if (!is_array($files['name'] ?? null)) {
            return [$files];
        }

        $normalized = [];
        foreach ($files['name'] as $index => $name) {
            $normalized[] = [
                'name' => $name,
                'type' => $files['type'][$index] ?? '',
                'tmp_name' => $files['tmp_name'][$index] ?? '',
                'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$index] ?? 0,
            ];
        }

        return $normalized;
    }

    private function cleanFileName(string $name): string
    {
        $name = trim(basename(str_replace('\\', '/', $name)));
        $name = preg_replace('/[^\pL\pN._ -]+/u', '_', $name) ?? 'file';
        return $name !== '' ? $name : 'file';
    }

    private function isAllowedExtension(string $extension): bool
    {
        $allowed = (array)($this->config['forum_attachment_extensions'] ?? ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'zip', 'txt', 'doc', 'docx', 'xls', 'xlsx']);
        $allowed = array_map(static fn($item): string => strtolower(trim((string)$item)), $allowed);
        return $extension !== '' && in_array($extension, $allowed, true);
    }

    private function attachmentTypeRule(string $extension): ?array
    {
        if ($extension === '') {
            return null;
        }

        if (method_exists($this->db, 'findOne')) {
            try {
                $row = $this->db->findOne('forum_attachment_types', [
                    'extension' => $extension,
                    'is_active' => 1,
                ]);
                if (is_array($row) && !empty($row)) {
                    return $row;
                }
            } catch (\Throwable $e) {
            }
        }

        return $this->isAllowedExtension($extension) ? ['extension' => $extension, 'max_size' => 0, 'mime_mask' => ''] : null;
    }

    private function mimeMatches(string $mime, string $mask): bool
    {
        $mime = strtolower(trim($mime));
        $mask = strtolower(trim($mask));
        if ($mime === '' || $mask === '') {
            return true;
        }
        if (str_ends_with($mask, '/*')) {
            return str_starts_with($mime, substr($mask, 0, -1));
        }
        return $mime === $mask;
    }
}

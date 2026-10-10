<?php
/**
 * Enix Platform - personal messages admin controller.
 */

class MessagesController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->ensureSchema();
    }

    public function index($id = null): array
    {
        $search = trim((string)($_GET['search'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $fromUserId = max(0, (int)($_GET['from_user_id'] ?? 0));
        $toUserId = max(0, (int)($_GET['to_user_id'] ?? 0));
        $rows = $this->getMessages($search, $status, $fromUserId, $toUserId);

        return [
            'messages' => $rows,
            'threads' => $this->buildThreads($rows),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'from_user_id' => $fromUserId,
                'to_user_id' => $toUserId,
            ],
            'users' => $this->db->select('users', [], 'username ASC'),
            'summary' => $this->buildSummary($rows),
            'actions' => [
                ['url' => '?page=messages&action=create', 'title' => 'Новое сообщение', 'icon' => '+', 'class' => 'btn-primary']
            ]
        ];
    }

    public function view($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        $message = $this->db->selectOne('messages', 'id', $id);
        if (!$message) {
            return [
                'error' => 'Сообщение не найдено.',
                'message' => null,
                'thread' => [],
            ];
        }

        $users = $this->db->select('users', [], 'id ASC');
        $userMap = [];
        foreach ($users as $user) {
            $userMap[(int)$user['id']] = $user;
        }

        $message = $this->hydrateMessage($message, $userMap);
        $thread = $this->loadThread((int)($message['from_user_id'] ?? 0), (int)($message['to_user_id'] ?? 0), $userMap);

        if (empty($message['is_read'])) {
            $this->db->update('messages', ['is_read' => 1], 'id', $id);
            $message['is_read'] = 1;
        }

        return [
            'message' => $message,
            'thread' => $thread,
            'actions' => [
                ['url' => '?page=messages', 'title' => 'К списку', 'icon' => '←', 'class' => 'btn-secondary'],
                ['url' => '?page=messages&action=create&reply_to=' . $id, 'title' => 'Ответить', 'icon' => '↩', 'class' => 'btn-primary'],
            ],
        ];
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        $replyTo = max(0, (int)($_GET['reply_to'] ?? 0));
        $messageRow = [];
        if ($replyTo > 0) {
            $source = $this->db->selectOne('messages', 'id', $replyTo);
            if ($source) {
                $messageRow = [
                    'to_user_id' => (int)($source['from_user_id'] ?? 0),
                    'subject' => $this->buildReplySubject((string)($source['subject'] ?? '')),
                    'content' => '',
                ];
            }
        }

        return ['users' => $this->db->select('users', [], 'username ASC'), 'messageRow' => $messageRow];
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id > 0) {
            $this->db->delete('messages', 'id', $id);
        }
        header('Location: ?page=messages&deleted=1');
        exit;
    }

    private function save(): array
    {
        $toUserId = max(1, (int)($_POST['to_user_id'] ?? 0));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $content = trim((string)($_POST['content'] ?? ''));
        if ($toUserId <= 0 || $content === '') {
            return ['error' => 'Заполните получателя и текст сообщения.', 'users' => $this->db->select('users', [], 'username ASC'), 'messageRow' => $_POST];
        }

        $fromId = (int)($_SESSION['admin_user']['id'] ?? $_SESSION['user_id'] ?? 1);
        if ($fromId === $toUserId) {
            return ['error' => 'Нельзя отправить сообщение самому себе.', 'users' => $this->db->select('users', [], 'username ASC'), 'messageRow' => $_POST];
        }

        $this->db->insert('messages', [
            'from_user_id' => $fromId,
            'to_user_id' => $toUserId,
            'subject' => $subject !== '' ? $subject : null,
            'content' => $content,
            'is_read' => 0,
            'deleted_by_sender' => 0,
            'deleted_by_recipient' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if (function_exists('admin_log_action')) {
            admin_log_action([], 'private_message_sent', ['to_user_id' => $toUserId]);
        }

        header('Location: ?page=messages&saved=1');
        exit;
    }

    private function getMessages(string $search, string $status, int $fromUserId, int $toUserId): array
    {
        $rows = $this->db->select('messages', [], 'id DESC');
        $users = $this->db->select('users', [], 'id ASC');
        $userMap = [];
        foreach ($users as $user) {
            $userMap[(int)$user['id']] = $user;
        }

        foreach ($rows as &$row) {
            $row = $this->hydrateMessage($row, $userMap);
        }
        unset($row);

        return array_values(array_filter($rows, static function (array $row) use ($search, $status, $fromUserId, $toUserId): bool {
            if ($status !== '') {
                $isRead = !empty($row['is_read']);
                if ($status === 'read' && !$isRead) {
                    return false;
                }
                if ($status === 'unread' && $isRead) {
                    return false;
                }
            }

            if ($fromUserId > 0 && (int)($row['from_user_id'] ?? 0) !== $fromUserId) {
                return false;
            }
            if ($toUserId > 0 && (int)($row['to_user_id'] ?? 0) !== $toUserId) {
                return false;
            }

            if ($search === '') {
                return true;
            }

            $haystack = mb_strtolower((string)(($row['from_name'] ?? '') . ' ' . ($row['to_name'] ?? '') . ' ' . ($row['subject'] ?? '') . ' ' . ($row['content'] ?? '')));
            return mb_strpos($haystack, mb_strtolower($search)) !== false;
        }));
    }

    private function buildSummary(array $rows): array
    {
        $summary = ['total' => count($rows), 'read' => 0, 'unread' => 0, 'today' => 0];
        $today = date('Y-m-d');
        foreach ($rows as $row) {
            if (!empty($row['is_read'])) {
                $summary['read']++;
            } else {
                $summary['unread']++;
            }
            $createdAt = (string)($row['created_at'] ?? '');
            if ($createdAt !== '' && str_starts_with($createdAt, $today)) {
                $summary['today']++;
            }
        }
        return $summary;
    }

    private function buildThreads(array $rows): array
    {
        $threads = [];
        foreach ($rows as $row) {
            $fromId = (int)($row['from_user_id'] ?? 0);
            $toId = (int)($row['to_user_id'] ?? 0);
            $pair = [$fromId, $toId];
            sort($pair);
            $key = implode(':', $pair);

            if (!isset($threads[$key])) {
                $threads[$key] = [
                    'thread_key' => $key,
                    'participants' => trim((string)($row['from_name'] ?? '')) . ' ↔ ' . trim((string)($row['to_name'] ?? '')),
                    'last_message_id' => (int)($row['id'] ?? 0),
                    'last_subject' => (string)($row['subject_label'] ?? 'Без темы'),
                    'last_excerpt' => (string)($row['excerpt'] ?? ''),
                    'last_created_at' => (string)($row['created_at'] ?? ''),
                    'messages_count' => 0,
                    'unread_count' => 0,
                ];
            }

            $threads[$key]['messages_count']++;
            if (empty($row['is_read'])) {
                $threads[$key]['unread_count']++;
            }
        }

        return array_slice(array_values($threads), 0, 12);
    }

    private function loadThread(int $userA, int $userB, array $userMap): array
    {
        $rows = $this->db->select('messages', [], 'id DESC');
        $thread = [];
        foreach ($rows as $row) {
            $from = (int)($row['from_user_id'] ?? 0);
            $to = (int)($row['to_user_id'] ?? 0);
            if (($from === $userA && $to === $userB) || ($from === $userB && $to === $userA)) {
                $thread[] = $this->hydrateMessage($row, $userMap);
                if (count($thread) >= 50) {
                    break;
                }
            }
        }

        return array_reverse($thread);
    }

    private function hydrateMessage(array $row, array $userMap): array
    {
        $fromId = (int)($row['from_user_id'] ?? 0);
        $toId = (int)($row['to_user_id'] ?? 0);
        $row['from_user'] = $userMap[$fromId] ?? null;
        $row['to_user'] = $userMap[$toId] ?? null;
        $row['from_name'] = (string)(($row['from_user']['name'] ?? $row['from_user']['username'] ?? 'Система'));
        $row['to_name'] = (string)(($row['to_user']['name'] ?? $row['to_user']['username'] ?? 'Пользователь'));
        $row['subject_label'] = trim((string)($row['subject'] ?? '')) !== '' ? (string)$row['subject'] : 'Без темы';
        $row['excerpt'] = mb_strimwidth(trim((string)($row['content'] ?? '')), 0, 160, '...');
        return $row;
    }

    private function buildReplySubject(string $subject): string
    {
        $subject = trim($subject);
        if ($subject === '') {
            return 'Re: сообщение';
        }
        return str_starts_with(mb_strtolower($subject), 're:') ? $subject : 'Re: ' . $subject;
    }

    private function ensureSchema(): void
    {
        if (strtolower($this->db->getType()) !== 'mysql') {
            return;
        }

        try {
            $this->db->query(
                "CREATE TABLE IF NOT EXISTS {messages} (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    from_user_id INT UNSIGNED NOT NULL,
                    to_user_id INT UNSIGNED NOT NULL,
                    subject VARCHAR(255) DEFAULT NULL,
                    content TEXT NOT NULL,
                    is_read TINYINT(1) DEFAULT 0,
                    deleted_by_sender TINYINT(1) DEFAULT 0,
                    deleted_by_recipient TINYINT(1) DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_to (to_user_id),
                    INDEX idx_from (from_user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Throwable $e) {
        }
    }
}

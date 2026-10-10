<?php
use Enix\Core\ConfigVault;
use Enix\Services\SupportCenterService;

class SupportController
{
    private AdminDb $db;
    private array $config;
    private SupportCenterService $service;

    public function __construct($db)
    {
        $this->db = $db;
        $this->config = (array)($GLOBALS['config'] ?? []);
        $this->service = new SupportCenterService($db->getCoreDb(), $this->config);
    }

    public function index($id = null): array
    {
        $scope = (string)($_GET['scope'] ?? 'active');
        if (!in_array($scope, ['new', 'active', 'closed', 'all'], true)) { $scope = 'active'; }
        return [
            'conversations' => $this->service->listConversations(['scope' => $scope]),
            'support_counts' => $this->service->conversationCounts(),
            'support_scope' => $scope,
            'support_retention_days' => $this->service->retentionDays(),
            'support_poll_interval_ms' => max(2000, (int)(($this->config['support_center'] ?? [])['poll_interval_ms'] ?? 4000)),
        ];
    }

    public function view($id = null): array
    {
        $conversation = $this->service->getConversationById((int)$id);
        return [
            'conversation' => $conversation,
            'messages' => $conversation ? $this->service->messages((int)$conversation['id']) : [],
            'support_retention_days' => $this->service->retentionDays(),
            'support_poll_interval_ms' => max(2000, (int)(($this->config['support_center'] ?? [])['poll_interval_ms'] ?? 4000)),
        ];
    }

    public function reply($id = null): array
    {
        $user = (array)($_SESSION['admin_user'] ?? []);
        $this->service->operatorReply((int)$id, (int)($user['id'] ?? 0), (string)($user['name'] ?? $user['username'] ?? 'Оператор'), (string)($_POST['message'] ?? ''));
        header('Location: ?page=support&action=view&id=' . (int)$id);
        exit;
    }

    public function assign($id = null): array
    {
        $user = (array)($_SESSION['admin_user'] ?? []);
        $this->service->assign((int)$id, (int)($user['id'] ?? 0), (string)($user['name'] ?? $user['username'] ?? 'Оператор'));
        header('Location: ?page=support&action=view&id=' . (int)$id);
        exit;
    }

    public function close($id = null): array
    {
        $this->service->close((int)$id);
        header('Location: ?page=support&scope=closed');
        exit;
    }

    public function delete($id = null): array
    {
        $this->service->deleteConversationPermanently((int)$id);
        header('Location: ?page=support&scope=closed&deleted=1');
        exit;
    }

    public function attachment($id = null): array
    {
        try {
            $payload = $this->service->adminAttachment((int)$id);
            $path = (string)($payload['path'] ?? '');
            if ($path === '' || !is_file($path)) { throw new RuntimeException('Скриншот не найден.'); }
            header('Content-Type: ' . (string)($payload['mime'] ?? 'image/jpeg'));
            header('Content-Length: ' . (string)filesize($path));
            header('Cache-Control: private, max-age=300');
            header('X-Content-Type-Options: nosniff');
            readfile($path);
            exit;
        } catch (Throwable $e) {
            http_response_code(404);
            echo 'Скриншот не найден.';
            exit;
        }
    }

    public function queuePoll($id = null): array
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        try {
            $scope = (string)($_GET['scope'] ?? 'active');
            if (!in_array($scope, ['new', 'active', 'closed', 'all'], true)) { $scope = 'active'; }
            $conversations = $this->service->listConversations(['scope' => $scope]);
            $signatureRows = [];
            foreach ($conversations as $conversation) {
                $signatureRows[] = [
                    'id' => (int)($conversation['id'] ?? 0),
                    'status' => (string)($conversation['status'] ?? ''),
                    'updated_at' => (string)($conversation['updated_at'] ?? ''),
                    'last_message_at' => (string)($conversation['last_message_at'] ?? ''),
                    'assigned_operator_id' => (int)($conversation['assigned_operator_id'] ?? 0),
                ];
            }
            echo json_encode([
                'ok' => true,
                'scope' => $scope,
                'signature' => hash('sha256', (string)json_encode($signatureRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                'counts' => $this->service->conversationCounts(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Не удалось обновить очередь обращений.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    public function poll($id = null): array
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        try {
            $conversation = $this->service->getConversationById((int)$id);
            if (!$conversation) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Обращение не найдено.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $afterId = max(0, (int)($_GET['after_id'] ?? 0));
            $messages = $this->service->messages((int)$conversation['id'], $afterId);
            $lastId = $afterId;
            foreach ($messages as $message) { $lastId = max($lastId, (int)($message['id'] ?? 0)); }
            $status = (string)($conversation['status'] ?? '');
            echo json_encode([
                'ok' => true,
                'conversation_id' => (int)$conversation['id'],
                'status' => $status,
                'closed' => in_array($status, ['closed', 'archived', 'spam'], true),
                'last_id' => $lastId,
                'messages' => $messages,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Не удалось обновить переписку.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    public function settings($id = null): array
    {
        $message = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $new = $this->config;
            $new['modules']['support_center']['enabled'] = !empty($_POST['enabled']);
            $retentionDays = (int)($_POST['closed_retention_days'] ?? 30);
            if (!in_array($retentionDays, [0, 1, 7, 30, 90], true)) { $retentionDays = 30; }
            $new['support_center'] = [
                'enabled' => !empty($_POST['enabled']),
                'title' => trim((string)($_POST['title'] ?? 'Поддержка')),
                'button_text' => trim((string)($_POST['button_text'] ?? 'Написать нам')),
                'operators_online' => !empty($_POST['operators_online']),
                'greeting' => trim((string)($_POST['greeting'] ?? '')),
                'offline_text' => trim((string)($_POST['offline_text'] ?? '')),
                'require_name' => true,
                'require_phone' => false,
                'require_email' => true,
                'phone' => trim((string)($_POST['phone'] ?? '')),
                'email' => trim((string)($_POST['email'] ?? '')),
                'notify_email' => !empty($_POST['notify_email']),
                'notification_email' => trim((string)($_POST['notification_email'] ?? '')),
                'notify_cms_messages' => !empty($_POST['notify_cms_messages']),
                'operator_user_ids' => trim((string)($_POST['operator_user_ids'] ?? '')),
                'poll_interval_ms' => max(2000, (int)($_POST['poll_interval_ms'] ?? 4000)),
                'closed_retention_days' => $retentionDays,
            ];
            ConfigVault::save($new, dirname(__DIR__, 2) . '/data');
            $GLOBALS['config'] = $new;
            $this->config = $new;
            $this->service = new SupportCenterService($this->db->getCoreDb(), $new);
            $purge = $this->service->purgeExpiredClosed();
            $message = 'Настройки центра поддержки сохранены.';
            if ((int)($purge['deleted'] ?? 0) > 0) {
                $message .= ' Удалено просроченных диалогов: ' . (int)$purge['deleted'] . '.';
            }
        }
        return [
            'support_settings' => (array)($this->config['support_center'] ?? []),
            'support_enabled' => !empty($this->config['modules']['support_center']['enabled']),
            'message' => $message,
        ];
    }
}

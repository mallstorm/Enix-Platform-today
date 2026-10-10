<?php
/**
 * ENIX PLATFORM — единый Email-центр.
 *
 * Email-центр является основной точкой управления почтовой системой:
 * SMTP/отправитель, системные шаблоны, рассылки, подписчики, очередь и логи.
 */
class EmailCenterController
{
    private $db;
    private array $config;
    private string $dataDir;
    private string $emailTemplatesFile;

    public function __construct($db)
    {
        $this->db = $db;
        $this->dataDir = defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data';
        $this->emailTemplatesFile = $this->dataDir . '/email_templates.php';
        $this->config = \Enix\Core\ConfigVault::load($this->dataDir);
    }

    public function allowedActions(): array
    {
        return ['index', 'process'];
    }

    public function index($id = null): array
    {
        $section = $this->normalizeSection((string)($_GET['section'] ?? 'overview'));
        $message = '';
        $error = '';

        $newsletterData = [];
        if (in_array($section, ['mailings', 'queue', 'logs'], true)) {
            $newsletterData = $this->newsletterPayload($id);
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['email_center_action'] ?? '');

            if ($action === 'save_smtp_settings') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $save = $this->saveSmtpSettings($_POST);
                $message = $save ? 'Настройки отправки почты сохранены.' : '';
                $error = $save ? '' : 'Не удалось сохранить настройки почты.';
                $section = 'smtp';
                $this->config = \Enix\Core\ConfigVault::load($this->dataDir);
            } elseif ($action === 'send_test_email') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $test = $this->sendTestEmail($_POST);
                $message = !empty($test['success']) ? (string)$test['message'] : '';
                $error = !empty($test['success']) ? '' : (string)$test['message'];
                $section = 'smtp';
            } elseif ($action === 'save_email_templates') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->saveEmailTemplates($_POST);
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'templates';
            } elseif ($action === 'reset_email_templates') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->resetEmailTemplates();
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'templates';
            } elseif ($action === 'save_subscriber') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->saveSubscriber($_POST);
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'subscribers';
            } elseif ($action === 'delete_subscriber') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->deleteSubscriber($_POST);
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'subscribers';
            } elseif ($action === 'import_subscribers') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->importSubscribers($_POST);
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'subscribers';
            } elseif ($action === 'queue_system_test_email') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->queueSystemTestEmail($_POST);
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'queue';
            } elseif ($action === 'process_email_queue') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->processEmailQueue($_POST);
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'queue';
            } elseif ($action === 'retry_email_queue') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->retryEmailQueue($_POST);
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'queue';
            } elseif ($action === 'delete_email_queue') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->deleteEmailQueueItem($_POST);
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'queue';
            } elseif ($action === 'clear_sent_email_queue') {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $result = $this->clearSentEmailQueue();
                $message = !empty($result['success']) ? (string)$result['message'] : '';
                $error = !empty($result['success']) ? '' : (string)$result['message'];
                $section = 'queue';
            }
        }

        $emailTemplates = $this->loadEmailTemplates();
        $mailLog = $this->readMailLog(80);
        $mailConfig = $this->mailConfig();
        $subscriberSummary = $this->subscriberSummary();
        $subscribers = $this->listSubscribers(200);
        $emailQueue = $this->emailQueue();
        $emailQueueStats = $emailQueue->stats();
        $emailQueueItems = $emailQueue->list(120);

        return [
            'section' => $section,
            'emailCenterTabs' => $this->tabs(),
            'emailCenterSummary' => $this->summary($emailTemplates, $newsletterData, $mailLog, $subscriberSummary, $emailQueueStats),
            'mailConfig' => $mailConfig,
            'subscriberSummary' => $subscriberSummary,
            'subscribers' => $subscribers,
            'emailQueueStats' => $emailQueueStats,
            'emailQueueItems' => $emailQueueItems,
            'emailTemplates' => $emailTemplates,
            'emailBlocks' => $this->getEmailTemplateBlocks(),
            'mailLog' => $mailLog,
            'newsletterData' => $newsletterData,
            'message' => $message,
            'error' => $error,
        ];
    }

    public function process($id = null): void
    {
        $file = __DIR__ . '/NewsletterController.php';
        if (is_file($file)) { require_once $file; }
        $controller = new NewsletterController($this->db);
        $controller->process($id);
    }

    private function newsletterPayload($id = null): array
    {
        $file = __DIR__ . '/NewsletterController.php';
        if (is_file($file)) { require_once $file; }
        $controller = new NewsletterController($this->db);
        $_GET['page'] = 'email_center';
        if (empty($_GET['section'])) { $_GET['section'] = 'mailings'; }
        return $controller->index($id);
    }

    private function normalizeSection(string $section): string
    {
        $allowed = ['overview', 'smtp', 'templates', 'mailings', 'subscribers', 'queue', 'logs'];
        return in_array($section, $allowed, true) ? $section : 'overview';
    }

    private function tabs(): array
    {
        return [
            'overview' => ['Обзор', 'Что за что отвечает'],
            'smtp' => ['SMTP', 'Отправитель и тест'],
            'templates' => ['Шаблоны', 'Системные письма'],
            'mailings' => ['Рассылки', 'Кампании'],
            'subscribers' => ['Подписчики', 'Аудитория'],
            'queue' => ['Очередь', 'Задачи отправки'],
            'logs' => ['Логи', 'Журнал писем'],
        ];
    }

    private function mailConfig(): array
    {
        return [
            'mail_driver' => (string)($this->config['mail_driver'] ?? 'mail'),
            'mail_host' => (string)($this->config['mail_host'] ?? ''),
            'mail_port' => (int)($this->config['mail_port'] ?? 25),
            'mail_encryption' => (string)($this->config['mail_encryption'] ?? 'none'),
            'mail_username' => (string)($this->config['mail_username'] ?? ''),
            'mail_from_email' => (string)($this->config['mail_from_email'] ?? ''),
            'mail_from_name' => (string)($this->config['mail_from_name'] ?? ''),
            'mail_reply_to' => (string)($this->config['mail_reply_to'] ?? ''),
            'mail_admin_bcc' => (string)($this->config['mail_admin_bcc'] ?? ''),
        ];
    }

    private function saveSmtpSettings(array $post): bool
    {
        $new = $this->config;
        $new['mail_driver'] = in_array((string)($post['mail_driver'] ?? 'mail'), ['mail', 'smtp'], true) ? (string)$post['mail_driver'] : 'mail';
        $new['mail_host'] = trim((string)($post['mail_host'] ?? ''));
        $new['mail_port'] = max(1, min(65535, (int)($post['mail_port'] ?? 25)));
        $new['mail_encryption'] = in_array((string)($post['mail_encryption'] ?? 'none'), ['none', 'ssl', 'tls', 'starttls'], true) ? (string)$post['mail_encryption'] : 'none';
        $new['mail_username'] = trim((string)($post['mail_username'] ?? ''));
        if (!empty($post['clear_mail_password'])) {
            $new['mail_password'] = '';
        } else {
            $password = (string)($post['mail_password'] ?? '');
            if ($password !== '') { $new['mail_password'] = $password; }
        }
        $new['mail_from_email'] = trim((string)($post['mail_from_email'] ?? ''));
        $new['mail_from_name'] = trim((string)($post['mail_from_name'] ?? ''));
        $new['mail_reply_to'] = trim((string)($post['mail_reply_to'] ?? ''));
        $new['mail_admin_bcc'] = trim((string)($post['mail_admin_bcc'] ?? ''));

        try {
            \Enix\Core\ConfigVault::save($new, $this->dataDir);
            $this->config = $new;
            $GLOBALS['config'] = $new;
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function sendTestEmail(array $post): array
    {
        $to = trim((string)($post['test_email'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Укажите корректный email для тестовой отправки.'];
        }
        if (!class_exists('\Enix\Services\MailService')) {
            $file = dirname(__DIR__, 2) . '/core/Services/MailService.php';
            if (is_file($file)) { require_once $file; }
        }
        if (!class_exists('\Enix\Services\MailService')) {
            return ['success' => false, 'message' => 'MailService не найден.'];
        }
        $service = new \Enix\Services\MailService($this->config);
        $result = $service->send([
            'to' => $to,
            'subject' => 'Тестовое письмо ENIX PLATFORM',
            'body' => "Это тестовая отправка из Email-центра.\nДата: " . date('Y-m-d H:i:s'),
            'is_html' => false,
        ]);
        return !empty($result['success'])
            ? ['success' => true, 'message' => 'Тестовое письмо отправлено.']
            : ['success' => false, 'message' => 'Ошибка тестовой отправки: ' . (string)($result['error'] ?? '')];
    }

    private function summary(array $emailTemplates, array $newsletterData, array $mailLog, array $subscriberSummary = [], array $emailQueueStats = []): array
    {
        $newsletterSummary = (array)($newsletterData['summary'] ?? []);
        return [
            'templates_total' => count($emailTemplates),
            'mail_driver' => (string)($this->config['mail_driver'] ?? 'mail'),
            'mail_from' => (string)($this->config['mail_from_email'] ?? ''),
            'newsletter_jobs' => (int)($newsletterSummary['jobs_total'] ?? 0),
            'newsletter_queued' => (int)($newsletterSummary['queued_total'] ?? 0),
            'newsletter_sent' => (int)($newsletterSummary['sent_total'] ?? 0),
            'email_queue_total' => (int)($emailQueueStats['total'] ?? 0),
            'email_queue_queued' => (int)($emailQueueStats['queued'] ?? 0),
            'email_queue_failed' => (int)($emailQueueStats['failed'] ?? 0),
            'subscribers_total' => (int)($subscriberSummary['total'] ?? 0),
            'subscribers_active' => (int)($subscriberSummary['active'] ?? 0),
            'mail_log_rows' => count($mailLog),
        ];
    }

    private function emailQueue(): \Enix\Services\EmailQueueService
    {
        if (!class_exists('\Enix\Services\EmailQueueService')) {
            $file = dirname(__DIR__, 2) . '/core/Services/EmailQueueService.php';
            if (is_file($file)) { require_once $file; }
        }
        return new \Enix\Services\EmailQueueService($this->db, $this->config);
    }

    private function queueSystemTestEmail(array $post): array
    {
        $to = trim((string)($post['queue_test_email'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Укажите корректный email для постановки теста в очередь.'];
        }
        $result = $this->emailQueue()->enqueue([
            'to' => $to,
            'message_type' => 'manual_test',
            'subject' => 'Тест системной очереди ENIX PLATFORM',
            'body' => "Это тестовое письмо поставлено в системную очередь Email-центра.\nДата: " . date('Y-m-d H:i:s'),
            'is_html' => false,
        ]);
        return !empty($result['ok'])
            ? ['success' => true, 'message' => (string)$result['message'] . ' ID: ' . (int)($result['id'] ?? 0)]
            : ['success' => false, 'message' => (string)($result['message'] ?? 'Не удалось поставить письмо в очередь.')];
    }

    private function processEmailQueue(array $post): array
    {
        $limit = max(1, min(250, (int)($post['queue_batch_size'] ?? 20)));
        $result = $this->emailQueue()->process($limit);
        return !empty($result['ok'])
            ? ['success' => true, 'message' => (string)$result['message']]
            : ['success' => false, 'message' => (string)$result['message'] . (!empty($result['errors']) ? ' ' . implode(' ', array_slice((array)$result['errors'], 0, 3)) : '')];
    }

    private function retryEmailQueue(array $post): array
    {
        $result = $this->emailQueue()->retry(max(0, (int)($post['queue_id'] ?? 0)));
        return !empty($result['ok'])
            ? ['success' => true, 'message' => (string)$result['message']]
            : ['success' => false, 'message' => (string)$result['message']];
    }

    private function deleteEmailQueueItem(array $post): array
    {
        $result = $this->emailQueue()->delete(max(0, (int)($post['queue_id'] ?? 0)));
        return !empty($result['ok'])
            ? ['success' => true, 'message' => (string)$result['message']]
            : ['success' => false, 'message' => (string)$result['message']];
    }

    private function clearSentEmailQueue(): array
    {
        $result = $this->emailQueue()->clearSent();
        return !empty($result['ok'])
            ? ['success' => true, 'message' => (string)$result['message']]
            : ['success' => false, 'message' => (string)$result['message']];
    }

    private function ensureSubscriberSchema(): bool
    {
        if (!is_object($this->db) || !method_exists($this->db, 'getType') || strtolower((string)$this->db->getType()) !== 'mysql') {
            return false;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS {email_subscribers} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(255) NOT NULL,
                name VARCHAR(190) NOT NULL DEFAULT '',
                status VARCHAR(32) NOT NULL DEFAULT 'pending',
                source VARCHAR(80) NOT NULL DEFAULT 'manual',
                group_key VARCHAR(120) NOT NULL DEFAULT '',
                confirm_token CHAR(64) NULL,
                unsubscribe_token CHAR(64) NULL,
                confirmed_at DATETIME NULL,
                unsubscribed_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_email_subscribers_email (email),
                INDEX idx_email_subscribers_status (status),
                INDEX idx_email_subscribers_group (group_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function subscriberSummary(): array
    {
        $summary = ['total' => 0, 'active' => 0, 'pending' => 0, 'unsubscribed' => 0, 'table_ready' => false];
        if (!$this->ensureSubscriberSchema()) {
            return $summary;
        }
        $summary['table_ready'] = true;
        try {
            foreach ($this->db->select('email_subscribers', [], 'id DESC') as $row) {
                $summary['total']++;
                $status = (string)($row['status'] ?? 'pending');
                if (isset($summary[$status])) { $summary[$status]++; }
            }
        } catch (\Throwable $e) {
            $summary['table_ready'] = false;
        }
        return $summary;
    }

    private function listSubscribers(int $limit = 200): array
    {
        if (!$this->ensureSubscriberSchema()) {
            return [];
        }
        try {
            return array_slice($this->db->select('email_subscribers', [], 'id DESC'), 0, max(1, $limit));
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function saveSubscriber(array $post): array
    {
        if (!$this->ensureSubscriberSchema()) {
            return ['success' => false, 'message' => 'Таблица email_subscribers недоступна. Проверьте подключение к MySQL.'];
        }
        $id = max(0, (int)($post['subscriber_id'] ?? 0));
        $email = mb_strtolower(trim((string)($post['subscriber_email'] ?? '')));
        $name = trim((string)($post['subscriber_name'] ?? ''));
        $group = trim((string)($post['subscriber_group'] ?? ''));
        $status = (string)($post['subscriber_status'] ?? 'active');
        if (!in_array($status, ['active', 'pending', 'unsubscribed'], true)) { $status = 'active'; }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Укажите корректный email подписчика.'];
        }

        $now = date('Y-m-d H:i:s');
        $payload = [
            'email' => $email,
            'name' => $name,
            'status' => $status,
            'source' => 'manual',
            'group_key' => $group,
            'unsubscribe_token' => hash('sha256', $email . '|' . microtime(true) . '|' . random_int(1, PHP_INT_MAX)),
            'confirmed_at' => $status === 'active' ? $now : null,
            'unsubscribed_at' => $status === 'unsubscribed' ? $now : null,
        ];
        try {
            $existing = $this->db->findOne('email_subscribers', ['email' => $email]);
            if ($id > 0) {
                unset($payload['unsubscribe_token']);
                $this->db->update('email_subscribers', $payload, 'id', $id);
                return ['success' => true, 'message' => 'Подписчик обновлён.'];
            }
            if ($existing) {
                unset($payload['unsubscribe_token']);
                $this->db->update('email_subscribers', $payload, 'id', (int)$existing['id']);
                return ['success' => true, 'message' => 'Подписчик уже был в базе — запись обновлена.'];
            }
            $this->db->insert('email_subscribers', $payload);
            return ['success' => true, 'message' => 'Подписчик добавлен.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Не удалось сохранить подписчика: ' . $e->getMessage()];
        }
    }

    private function deleteSubscriber(array $post): array
    {
        if (!$this->ensureSubscriberSchema()) {
            return ['success' => false, 'message' => 'Таблица email_subscribers недоступна.'];
        }
        $id = max(0, (int)($post['subscriber_id'] ?? 0));
        if ($id <= 0) {
            return ['success' => false, 'message' => 'Подписчик не выбран.'];
        }
        try {
            $this->db->delete('email_subscribers', ['id' => $id]);
            return ['success' => true, 'message' => 'Подписчик удалён.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Не удалось удалить подписчика: ' . $e->getMessage()];
        }
    }

    private function importSubscribers(array $post): array
    {
        if (!$this->ensureSubscriberSchema()) {
            return ['success' => false, 'message' => 'Таблица email_subscribers недоступна.'];
        }
        $raw = (string)($post['subscribers_import'] ?? '');
        $defaultStatus = (string)($post['import_status'] ?? 'active');
        if (!in_array($defaultStatus, ['active', 'pending'], true)) { $defaultStatus = 'active'; }
        $defaultGroup = trim((string)($post['import_group'] ?? ''));
        $lines = preg_split('/\R+/', $raw) ?: [];
        $added = 0; $updated = 0; $skipped = 0;
        foreach ($lines as $line) {
            $line = trim((string)$line);
            if ($line === '') { continue; }
            $email = '';
            $name = '';
            if (preg_match('/^(.*?)<([^>]+)>$/', $line, $m)) {
                $name = trim((string)$m[1], " \t\"'");
                $email = mb_strtolower(trim((string)$m[2]));
            } else {
                $parts = array_map('trim', preg_split('/[;,]/', $line) ?: []);
                $email = mb_strtolower((string)($parts[0] ?? ''));
                $name = (string)($parts[1] ?? '');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $skipped++; continue; }
            $now = date('Y-m-d H:i:s');
            $payload = [
                'email' => $email,
                'name' => $name,
                'status' => $defaultStatus,
                'source' => 'import',
                'group_key' => $defaultGroup,
                'confirmed_at' => $defaultStatus === 'active' ? $now : null,
                'unsubscribed_at' => null,
            ];
            try {
                $existing = $this->db->findOne('email_subscribers', ['email' => $email]);
                if ($existing) {
                    $this->db->update('email_subscribers', $payload, 'id', (int)$existing['id']);
                    $updated++;
                } else {
                    $payload['unsubscribe_token'] = hash('sha256', $email . '|' . microtime(true) . '|' . random_int(1, PHP_INT_MAX));
                    $this->db->insert('email_subscribers', $payload);
                    $added++;
                }
            } catch (\Throwable $e) {
                $skipped++;
            }
        }
        return ['success' => true, 'message' => 'Импорт завершён: добавлено ' . $added . ', обновлено ' . $updated . ', пропущено ' . $skipped . '.'];
    }

    private function loadEmailTemplates(): array
    {
        $defaults = $this->getDefaultEmailTemplates();
        $loaded = [];
        if (is_file($this->emailTemplatesFile)) {
            $data = require $this->emailTemplatesFile;
            if (is_array($data)) { $loaded = $data; }
        }
        foreach ($defaults as $key => $default) {
            if (!isset($loaded[$key]) || !is_array($loaded[$key])) {
                $loaded[$key] = $default;
                continue;
            }
            $loaded[$key]['title'] = (string)($loaded[$key]['title'] ?? $default['title']);
            $loaded[$key]['subject'] = (string)($loaded[$key]['subject'] ?? $default['subject']);
            $loaded[$key]['body'] = (string)($loaded[$key]['body'] ?? $default['body']);
            $loaded[$key]['variables'] = is_array($loaded[$key]['variables'] ?? null) ? $loaded[$key]['variables'] : $default['variables'];
        }
        return $loaded;
    }

    private function saveEmailTemplates(array $post): array
    {
        $templates = $this->loadEmailTemplates();
        $subjects = (array)($post['email_subject'] ?? []);
        $bodies = (array)($post['email_body'] ?? []);
        $updated = [];
        foreach ($templates as $key => $row) {
            $subject = trim((string)($subjects[$key] ?? ''));
            $body = trim((string)($bodies[$key] ?? ''));
            if ($subject === '' || $body === '') {
                return ['success' => false, 'message' => 'Заполните тему и текст для каждого email-шаблона.'];
            }
            $updated[$key] = [
                'title' => (string)($row['title'] ?? $key),
                'subject' => $subject,
                'body' => $body,
                'variables' => $row['variables'] ?? [],
            ];
        }
        return $this->savePhpArrayFile($this->emailTemplatesFile, $updated, 'Enix Platform - E-Mail шаблоны')
            ? ['success' => true, 'message' => 'Системные email-шаблоны сохранены.']
            : ['success' => false, 'message' => 'Не удалось сохранить файл email-шаблонов.'];
    }

    private function resetEmailTemplates(): array
    {
        return $this->savePhpArrayFile($this->emailTemplatesFile, $this->getDefaultEmailTemplates(), 'Enix Platform - E-Mail шаблоны')
            ? ['success' => true, 'message' => 'Email-шаблоны сброшены к значениям по умолчанию.']
            : ['success' => false, 'message' => 'Не удалось сбросить email-шаблоны.'];
    }

    private function getDefaultEmailTemplates(): array
    {
        return [
            'welcome_user' => ['title' => 'Регистрация пользователя', 'subject' => 'Добро пожаловать на {site_title}', 'body' => "Здравствуйте, {name}!\n\nВы успешно зарегистрированы на сайте {site_title}.\n\nЛогин: {username}\nСсылка для входа: {login_url}\n\nС уважением,\nКоманда {site_title}", 'variables' => ['{name}', '{username}', '{site_title}', '{login_url}']],
            'password_reset' => ['title' => 'Сброс пароля', 'subject' => 'Восстановление доступа к {site_title}', 'body' => "Здравствуйте, {name}!\n\nПоступил запрос на сброс пароля.\nПерейдите по ссылке: {reset_url}\n\nЕсли это были не вы, проигнорируйте письмо.", 'variables' => ['{name}', '{site_title}', '{reset_url}']],
            'comment_reply' => ['title' => 'Ответ на комментарий', 'subject' => 'Новый ответ на ваш комментарий', 'body' => "Здравствуйте, {name}!\n\nНа ваш комментарий к публикации \"{post_title}\" поступил ответ.\n\nПосмотреть: {post_url}", 'variables' => ['{name}', '{post_title}', '{post_url}']],
            'order_created' => ['title' => 'Создание заказа', 'subject' => 'Заказ #{order_id} успешно создан', 'body' => "Здравствуйте, {name}!\n\nЗаказ #{order_id} создан.\nТовар: {product_title}\nСумма: {amount} {currency}\n\nОплатить: {payment_url}", 'variables' => ['{name}', '{order_id}', '{product_title}', '{amount}', '{currency}', '{payment_url}']],
            'order_paid' => ['title' => 'Оплата подтверждена', 'subject' => 'Оплата заказа #{order_id} подтверждена', 'body' => "Здравствуйте, {name}!\n\nПлатёж по заказу #{order_id} получен.\nСкачать товар: {download_url}\n\nСпасибо за покупку!", 'variables' => ['{name}', '{order_id}', '{download_url}']],
        ];
    }

    private function getEmailTemplateBlocks(): array
    {
        return [
            '{site_title}' => 'Название сайта',
            '{name}' => 'Имя пользователя',
            '{username}' => 'Логин пользователя',
            '{login_url}' => 'URL формы входа',
            '{reset_url}' => 'URL сброса пароля',
            '{post_title}' => 'Название публикации',
            '{post_url}' => 'Ссылка на публикацию',
            '{order_id}' => 'Номер заказа',
            '{product_title}' => 'Название товара',
            '{amount}' => 'Сумма',
            '{currency}' => 'Валюта',
            '{payment_url}' => 'Ссылка оплаты',
            '{download_url}' => 'Ссылка скачивания',
        ];
    }

    private function readMailLog(int $limit = 80): array
    {
        $file = $this->dataDir . '/logs/mail.log';
        if (!is_file($file)) { return []; }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $lines = array_slice(array_reverse($lines), 0, max(1, $limit));
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = ['line' => (string)$line];
        }
        return $rows;
    }

    private function savePhpArrayFile(string $path, array $data, string $title): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { return false; }
        $content = "<?php\n/**\n * {$title}\n * Изменено: " . date('Y-m-d H:i:s') . "\n */\n\nreturn " . var_export($data, true) . ";\n";
        return file_put_contents($path, $content) !== false;
    }
}

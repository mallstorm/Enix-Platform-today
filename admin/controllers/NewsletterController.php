<?php
/**
 * Enix Platform - newsletter admin controller.
 */

class NewsletterController
{
    private $db;
    private array $config;

    public function __construct($db)
    {
        $this->db = $db;
        $this->config = \Enix\Core\ConfigVault::load(DATA_DIR);
        $this->ensureSchema();
    }

    public function index($id = null): array
    {
        $groups = $this->db->select('user_groups', [], 'id ASC');
        $jobs = $this->db->select('newsletter_jobs', [], 'id DESC');
        $logs = $this->db->select('newsletter_logs', [], 'id DESC');
        $templates = (array)($this->config['newsletter_templates'] ?? []);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $actionType = (string)($_POST['action_type'] ?? 'send');
            if ($actionType === 'save_template') {
                $this->saveTemplate();
            }
            if ($actionType === 'delete_template') {
                $this->deleteTemplate();
            }
            if ($actionType === 'send') {
                return $this->send($groups, $jobs, $logs, $templates);
            }
            if ($actionType === 'process_queue') {
                $this->processNextQueuedJob();
            }
        }

        return $this->buildIndexPayload($groups, $jobs, $logs, $templates, $this->buildDraft(), null);
    }

    public function process($id = null): void
    {
        $jobId = max(0, (int)($id ?? ($_GET['id'] ?? $_POST['job_id'] ?? 0)));
        $mode = trim((string)($_POST['mode'] ?? ''));
        if ($jobId <= 0) {
            header('Location: ' . $this->baseUrl() . '&queue_error=' . urlencode('Задача не найдена.'));
            exit;
        }

        $retryFailed = ($mode === 'retry_failed');
        $result = $this->processJob($jobId, $retryFailed);
        $query = $result['ok'] ? 'processed=1' : ('queue_error=' . urlencode((string)($result['message'] ?? 'Ошибка обработки очереди.')));
        header('Location: ' . $this->baseUrl() . '&' . $query . ($jobId > 0 ? '&job_id=' . $jobId : ''));
        exit;
    }

    private function send(array $groups, array $jobs, array $logs, array $templates): array
    {
        $draft = $this->buildDraft();
        $subject = trim((string)$draft['subject']);
        $body = trim((string)$draft['body']);
        $groupId = (int)$draft['group_id'];
        $status = (string)$draft['user_status'];
        $testEmail = trim((string)$draft['test_email']);
        $batchSize = max(1, min(250, (int)$draft['batch_size']));
        $previewMode = !empty($_POST['preview_mode']);

        if ($subject === '' || $body === '') {
            return $this->buildIndexPayload(
                $groups,
                $jobs,
                $logs,
                $templates,
                $draft,
                null,
                'Заполните тему и текст письма.'
            );
        }

        $recipients = $this->resolveRecipients($groupId, $status, $testEmail);
        $preview = [
            'subject' => $subject,
            'body' => $this->renderTemplateBody($body, ['name' => 'Тестовый пользователь', 'email' => 'user@example.com', 'username' => 'demo']),
            'recipients_count' => count($recipients),
            'sample_recipients' => array_slice($recipients, 0, 5),
            'batch_size' => $batchSize,
        ];

        if ($previewMode) {
            return $this->buildIndexPayload($groups, $jobs, $logs, $templates, $draft, $preview);
        }

        if (empty($recipients)) {
            return $this->buildIndexPayload(
                $groups,
                $jobs,
                $logs,
                $templates,
                $draft,
                $preview,
                'По текущему фильтру не найдено ни одного получателя.'
            );
        }

        $jobId = $this->db->insert('newsletter_jobs', [
            'subject' => $subject,
            'body' => $body,
            'filter_group_id' => $groupId > 0 ? $groupId : null,
            'filter_status' => $status,
            'test_email' => $testEmail !== '' ? $testEmail : null,
            'status' => 'queued',
            'batch_size' => $batchSize,
            'audience_total' => count($recipients),
            'attempts' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if (function_exists('admin_log_action')) {
            admin_log_action([], 'newsletter_job_queued', [
                'job_id' => $jobId,
                'recipients' => count($recipients),
                'batch_size' => $batchSize,
                'test_email' => $testEmail,
            ]);
        }

        header('Location: ' . $this->baseUrl() . '&queued=1&job_id=' . $jobId);
        exit;
    }

    private function processNextQueuedJob(): void
    {
        $jobs = $this->db->select('newsletter_jobs', [], 'id ASC');
        foreach ($jobs as $job) {
            $status = (string)($job['status'] ?? '');
            if (in_array($status, ['queued', 'processing'], true)) {
                $result = $this->processJob((int)$job['id']);
                $query = $result['ok'] ? 'processed=1' : ('queue_error=' . urlencode((string)($result['message'] ?? 'Ошибка обработки очереди.')));
                header('Location: ' . $this->baseUrl() . '&' . $query . '&job_id=' . (int)$job['id']);
                exit;
            }
        }

        header('Location: ' . $this->baseUrl() . '&queue_error=' . urlencode('В очереди нет задач для обработки.'));
        exit;
    }

    private function processJob(int $jobId, bool $retryFailed = false): array
    {
        $job = $this->db->selectOne('newsletter_jobs', 'id', $jobId);
        if (!$job) {
            return ['ok' => false, 'message' => 'Задача рассылки не найдена.'];
        }

        $recipients = $retryFailed
            ? $this->failedRecipientsForJob($jobId)
            : $this->pendingRecipientsForJob($job);

        if (empty($recipients)) {
            $status = ((int)($job['failed_count'] ?? 0) > 0) ? 'completed_with_errors' : 'completed';
            $this->db->update('newsletter_jobs', [
                'status' => $status,
                'processed_at' => date('Y-m-d H:i:s'),
                'finished_at' => date('Y-m-d H:i:s'),
            ], 'id', $jobId);
            return ['ok' => true, 'message' => 'Задача уже обработана.'];
        }

        $batchSize = max(1, min(250, (int)($job['batch_size'] ?? 50)));
        $chunk = array_slice($recipients, 0, $batchSize);

        $mail = new \Enix\Services\MailService($this->config);
        $sent = 0;
        $failed = 0;
        $lastError = '';
        $now = date('Y-m-d H:i:s');

        $this->db->update('newsletter_jobs', [
            'status' => 'processing',
            'started_at' => (string)($job['started_at'] ?? '') !== '' ? $job['started_at'] : $now,
            'attempts' => (int)($job['attempts'] ?? 0) + 1,
        ], 'id', $jobId);

        foreach ($chunk as $recipient) {
            $result = $mail->send([
                'to' => (string)$recipient['email'],
                'subject' => (string)($job['subject'] ?? ''),
                'body' => $this->renderTemplateBody((string)($job['body'] ?? ''), $recipient),
                'is_html' => false,
            ]);

            $ok = !empty($result['success']);
            $error = $ok ? null : (string)($result['error'] ?? 'Send failed');
            $this->db->insert('newsletter_logs', [
                'job_id' => $jobId,
                'recipient_email' => (string)$recipient['email'],
                'status' => $ok ? 'sent' : 'failed',
                'error_text' => $error,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            if ($ok) {
                $sent++;
            } else {
                $failed++;
                $lastError = $error ?? '';
            }
        }

        $totals = $this->jobLogTotals($jobId);
        $remaining = $retryFailed ? 0 : max(0, count($recipients) - count($chunk));
        $status = $remaining > 0
            ? 'processing'
            : ($totals['failed'] > 0 ? 'completed_with_errors' : 'completed');

        $payload = [
            'status' => $status,
            'sent_count' => $totals['sent'],
            'failed_count' => $totals['failed'],
            'processed_at' => $remaining > 0 ? null : date('Y-m-d H:i:s'),
            'finished_at' => $remaining > 0 ? null : date('Y-m-d H:i:s'),
            'last_error' => $lastError !== '' ? $lastError : (string)($job['last_error'] ?? ''),
        ];
        $this->db->update('newsletter_jobs', $payload, 'id', $jobId);

        if (function_exists('admin_log_action')) {
            admin_log_action([], $retryFailed ? 'newsletter_retry_batch_processed' : 'newsletter_batch_processed', [
                'job_id' => $jobId,
                'batch_size' => count($chunk),
                'sent' => $sent,
                'failed' => $failed,
                'remaining' => $remaining,
            ]);
        }

        return ['ok' => true, 'message' => 'Задача обработана.'];
    }

    private function pendingRecipientsForJob(array $job): array
    {
        $groupId = max(0, (int)($job['filter_group_id'] ?? 0));
        $status = trim((string)($job['filter_status'] ?? ''));
        $testEmail = trim((string)($job['test_email'] ?? ''));
        $all = $this->resolveRecipients($groupId, $status, $testEmail);
        $processed = [];
        foreach ($this->db->select('newsletter_logs', ['job_id' => (int)$job['id']], 'id ASC') as $log) {
            $email = mb_strtolower(trim((string)($log['recipient_email'] ?? '')));
            if ($email !== '') {
                $processed[$email] = true;
            }
        }

        return array_values(array_filter($all, static function (array $recipient) use ($processed): bool {
            $email = mb_strtolower(trim((string)($recipient['email'] ?? '')));
            return $email !== '' && !isset($processed[$email]);
        }));
    }

    private function failedRecipientsForJob(int $jobId): array
    {
        $job = $this->db->selectOne('newsletter_jobs', 'id', $jobId);
        if (!$job) {
            return [];
        }

        $failedEmails = [];
        foreach ($this->db->select('newsletter_logs', ['job_id' => $jobId], 'id DESC') as $log) {
            if ((string)($log['status'] ?? '') !== 'failed') {
                continue;
            }
            $email = mb_strtolower(trim((string)($log['recipient_email'] ?? '')));
            if ($email === '' || isset($failedEmails[$email])) {
                continue;
            }
            $failedEmails[$email] = true;
        }

        if (empty($failedEmails)) {
            return [];
        }

        $recipients = $this->resolveRecipients(
            max(0, (int)($job['filter_group_id'] ?? 0)),
            trim((string)($job['filter_status'] ?? '')),
            trim((string)($job['test_email'] ?? ''))
        );

        return array_values(array_filter($recipients, static function (array $recipient) use ($failedEmails): bool {
            $email = mb_strtolower(trim((string)($recipient['email'] ?? '')));
            return isset($failedEmails[$email]);
        }));
    }

    private function jobLogTotals(int $jobId): array
    {
        $sent = 0;
        $failed = 0;
        foreach ($this->db->select('newsletter_logs', ['job_id' => $jobId], 'id ASC') as $log) {
            if ((string)($log['status'] ?? '') === 'sent') {
                $sent++;
            } elseif ((string)($log['status'] ?? '') === 'failed') {
                $failed++;
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    private function saveTemplate(): void
    {
        $name = trim((string)($_POST['template_name'] ?? ''));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if ($name === '' || $subject === '' || $body === '') {
            header('Location: ' . $this->baseUrl() . '&template_error=' . urlencode('Для шаблона нужны имя, тема и текст.'));
            exit;
        }

        $templates = (array)($this->config['newsletter_templates'] ?? []);
        $templates[$name] = ['subject' => $subject, 'body' => $body, 'updated_at' => date('Y-m-d H:i:s')];
        $new = $this->config;
        $new['newsletter_templates'] = $templates;
        \Enix\Core\ConfigVault::save($new, DATA_DIR);
        if (function_exists('admin_log_action')) {
            admin_log_action([], 'newsletter_template_saved', ['template' => $name]);
        }
        header('Location: ' . $this->baseUrl() . '&template_saved=1');
        exit;
    }

    private function deleteTemplate(): void
    {
        $name = trim((string)($_POST['template_name'] ?? ''));
        $templates = (array)($this->config['newsletter_templates'] ?? []);
        if ($name !== '' && array_key_exists($name, $templates)) {
            unset($templates[$name]);
            $new = $this->config;
            $new['newsletter_templates'] = $templates;
            \Enix\Core\ConfigVault::save($new, DATA_DIR);
            if (function_exists('admin_log_action')) {
                admin_log_action([], 'newsletter_template_deleted', ['template' => $name]);
            }
        }
        header('Location: ' . $this->baseUrl() . '&template_deleted=1');
        exit;
    }

    private function buildDraft(): array
    {
        $templates = (array)($this->config['newsletter_templates'] ?? []);
        $selectedTemplate = trim((string)($_REQUEST['template_key'] ?? ''));
        $template = (array)($templates[$selectedTemplate] ?? []);

        return [
            'template_key' => $selectedTemplate,
            'template_name' => trim((string)($_POST['template_name'] ?? '')),
            'subject' => (string)($_POST['subject'] ?? ($template['subject'] ?? '')),
            'body' => (string)($_POST['body'] ?? ($template['body'] ?? '')),
            'group_id' => max(0, (int)($_POST['group_id'] ?? 0)),
            'user_status' => trim((string)($_POST['user_status'] ?? 'active')),
            'test_email' => trim((string)($_POST['test_email'] ?? '')),
            'batch_size' => max(1, (int)($_POST['batch_size'] ?? 50)),
        ];
    }

    private function resolveRecipients(int $groupId, string $status, string $testEmail): array
    {
        if ($testEmail !== '') {
            return [[
                'email' => $testEmail,
                'name' => 'Тестовый пользователь',
                'username' => 'test',
            ]];
        }

        $conditions = [];
        if ($groupId > 0) {
            $conditions['group_id'] = $groupId;
        }
        if ($status !== '') {
            $conditions['status'] = $status;
        }

        $emails = [];
        $recipients = [];
        foreach ($this->db->select('users', $conditions, 'id DESC') as $user) {
            $email = mb_strtolower(trim((string)($user['email'] ?? '')));
            if ($email === '' || isset($emails[$email])) {
                continue;
            }
            $emails[$email] = true;
            $recipients[] = [
                'email' => (string)$user['email'],
                'name' => (string)($user['name'] ?? $user['username'] ?? ''),
                'username' => (string)($user['username'] ?? ''),
            ];
        }

        // Подписчики Email-центра — отдельная аудитория поверх пользователей CMS.
        // В рассылку попадают только active-подписчики. Pending/unsubscribed не трогаем,
        // даже если фильтр пользователей выбран как «любой статус».
        if ($groupId <= 0) {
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
                foreach ($this->db->select('email_subscribers', ['status' => 'active'], 'id DESC') as $subscriber) {
                    $email = mb_strtolower(trim((string)($subscriber['email'] ?? '')));
                    if ($email === '' || isset($emails[$email])) {
                        continue;
                    }
                    $emails[$email] = true;
                    $recipients[] = [
                        'email' => (string)$subscriber['email'],
                        'name' => (string)($subscriber['name'] ?? ''),
                        'username' => '',
                    ];
                }
            } catch (Throwable $e) {
                // Если таблицы подписчиков ещё нет или БД недоступна, старая рассылка по users продолжает работать.
            }
        }

        return $recipients;
    }

    private function renderTemplateBody(string $body, array $recipient): string
    {
        return strtr($body, [
            '{name}' => (string)($recipient['name'] ?? ''),
            '{email}' => (string)($recipient['email'] ?? ''),
            '{username}' => (string)($recipient['username'] ?? ''),
        ]);
    }

    private function applyFilters(array $jobs, array $logs): array
    {
        $jobId = max(0, (int)($_GET['job_id'] ?? 0));
        $logStatus = trim((string)($_GET['log_status'] ?? ''));
        $jobStatus = trim((string)($_GET['job_status'] ?? ''));

        if ($jobStatus !== '') {
            $jobs = array_values(array_filter($jobs, static fn(array $row): bool => (string)($row['status'] ?? '') === $jobStatus));
        }
        if ($jobId > 0) {
            $logs = array_values(array_filter($logs, static fn(array $row): bool => (int)($row['job_id'] ?? 0) === $jobId));
        }
        if ($logStatus !== '') {
            $logs = array_values(array_filter($logs, static fn(array $row): bool => (string)($row['status'] ?? '') === $logStatus));
        }

        return [$jobs, $logs, [
            'job_id' => $jobId,
            'log_status' => $logStatus,
            'job_status' => $jobStatus,
        ]];
    }


    private function baseUrl(): string
    {
        $page = (string)($_GET['page'] ?? '');
        if ($page === 'email_center') {
            $section = (string)($_GET['section'] ?? 'mailings');
            if (!in_array($section, ['mailings', 'queue', 'logs'], true)) {
                $section = 'mailings';
            }
            return '?page=email_center&section=' . rawurlencode($section);
        }
        return '?page=newsletter';
    }

    private function buildIndexPayload(array $groups, array $jobs, array $logs, array $templates, array $draft, ?array $preview, string $error = ''): array
    {
        [$jobs, $logs, $filters] = $this->applyFilters($jobs, $logs);
        $jobMeta = $this->buildJobMeta($jobs, $logs);

        return [
            'groups' => $groups,
            'jobs' => $jobs,
            'logs' => $logs,
            'filters' => $filters,
            'summary' => $this->buildSummary($jobs, $logs, $templates),
            'templates' => $templates,
            'draft' => $draft,
            'preview' => $preview,
            'error' => $error,
            'jobMeta' => $jobMeta,
            'newsletterBaseUrl' => $this->baseUrl(),
            'newsletterPage' => ((string)($_GET['page'] ?? '') === 'email_center') ? 'email_center' : 'newsletter',
        ];
    }

    private function buildJobMeta(array $jobs, array $logs): array
    {
        $meta = [];
        $logGroups = [];
        foreach ($logs as $log) {
            $jobId = (int)($log['job_id'] ?? 0);
            if ($jobId <= 0) {
                continue;
            }
            $logGroups[$jobId][] = $log;
        }

        foreach ($jobs as $job) {
            $jobId = (int)($job['id'] ?? 0);
            $audienceTotal = (int)($job['audience_total'] ?? 0);
            if ($audienceTotal <= 0) {
                $audienceTotal = count($this->resolveRecipients(
                    max(0, (int)($job['filter_group_id'] ?? 0)),
                    trim((string)($job['filter_status'] ?? '')),
                    trim((string)($job['test_email'] ?? ''))
                ));
            }

            $sent = 0;
            $failed = 0;
            foreach ($logGroups[$jobId] ?? [] as $log) {
                if ((string)($log['status'] ?? '') === 'sent') {
                    $sent++;
                } elseif ((string)($log['status'] ?? '') === 'failed') {
                    $failed++;
                }
            }

            $meta[$jobId] = [
                'audience_total' => $audienceTotal,
                'remaining' => max(0, $audienceTotal - $sent - $failed),
                'batch_size' => max(1, (int)($job['batch_size'] ?? 50)),
            ];
        }

        return $meta;
    }

    private function ensureSchema(): void
    {
        if (!method_exists($this->db, 'getType') || strtolower((string)$this->db->getType()) !== 'mysql') {
            return;
        }

        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS {newsletter_jobs} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                subject VARCHAR(255) NOT NULL,
                body LONGTEXT NOT NULL,
                filter_group_id INT UNSIGNED NULL,
                filter_status VARCHAR(40) NULL,
                test_email VARCHAR(255) NULL,
                status VARCHAR(50) NOT NULL DEFAULT 'draft',
                sent_count INT UNSIGNED NOT NULL DEFAULT 0,
                failed_count INT UNSIGNED NOT NULL DEFAULT 0,
                batch_size INT UNSIGNED NOT NULL DEFAULT 50,
                audience_total INT UNSIGNED NOT NULL DEFAULT 0,
                attempts INT UNSIGNED NOT NULL DEFAULT 0,
                last_error TEXT NULL,
                started_at DATETIME NULL,
                finished_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                processed_at DATETIME NULL,
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->query("CREATE TABLE IF NOT EXISTS {newsletter_logs} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                job_id INT UNSIGNED NOT NULL,
                recipient_email VARCHAR(255) NOT NULL,
                status VARCHAR(50) NOT NULL,
                error_text TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_job (job_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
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
            $this->db->query("CREATE TABLE IF NOT EXISTS {email_queue} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                message_type VARCHAR(80) NOT NULL DEFAULT 'system',
                recipient_email VARCHAR(255) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                body LONGTEXT NOT NULL,
                is_html TINYINT(1) NOT NULL DEFAULT 0,
                status VARCHAR(32) NOT NULL DEFAULT 'queued',
                attempts INT UNSIGNED NOT NULL DEFAULT 0,
                last_error TEXT NULL,
                scheduled_at DATETIME NULL,
                sent_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_email_queue_status (status, scheduled_at),
                INDEX idx_email_queue_recipient (recipient_email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $columns = [
                'batch_size' => 'ALTER TABLE {newsletter_jobs} ADD COLUMN batch_size INT UNSIGNED NOT NULL DEFAULT 50',
                'audience_total' => 'ALTER TABLE {newsletter_jobs} ADD COLUMN audience_total INT UNSIGNED NOT NULL DEFAULT 0',
                'attempts' => 'ALTER TABLE {newsletter_jobs} ADD COLUMN attempts INT UNSIGNED NOT NULL DEFAULT 0',
                'last_error' => 'ALTER TABLE {newsletter_jobs} ADD COLUMN last_error TEXT NULL',
                'started_at' => 'ALTER TABLE {newsletter_jobs} ADD COLUMN started_at DATETIME NULL',
                'finished_at' => 'ALTER TABLE {newsletter_jobs} ADD COLUMN finished_at DATETIME NULL',
            ];
            foreach ($columns as $column => $sql) {
                if (!$this->columnExists('newsletter_jobs', $column)) {
                    $this->db->query($sql);
                }
            }
        } catch (Throwable $e) {
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        try {
            $row = $this->db->query("SHOW COLUMNS FROM {" . $table . "} LIKE ?", [$column])->fetch();
            return !empty($row);
        } catch (Throwable $e) {
            return false;
        }
    }

    private function buildSummary(array $jobs, array $logs, array $templates): array
    {
        $summary = [
            'jobs_total' => count($jobs),
            'logs_total' => count($logs),
            'sent_total' => 0,
            'failed_total' => 0,
            'templates_total' => count($templates),
            'queued_total' => 0,
            'processing_total' => 0,
            'completed_total' => 0,
        ];

        foreach ($jobs as $job) {
            $summary['sent_total'] += (int)($job['sent_count'] ?? 0);
            $summary['failed_total'] += (int)($job['failed_count'] ?? 0);
            $status = (string)($job['status'] ?? '');
            if ($status === 'queued') {
                $summary['queued_total']++;
            } elseif ($status === 'processing') {
                $summary['processing_total']++;
            } elseif (in_array($status, ['completed', 'completed_with_errors'], true)) {
                $summary['completed_total']++;
            }
        }

        return $summary;
    }
}

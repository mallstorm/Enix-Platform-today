<?php
/**
 * Enix Platform - anti-spam questions admin controller.
 */

class AntispamController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->ensureSchema();
    }

    public function index($id = null): array
    {
        $message = '';
        if (isset($_GET['saved'])) {
            $message = 'Антиспам-вопрос сохранён.';
        } elseif (isset($_GET['deleted'])) {
            $message = 'Антиспам-вопрос удалён.';
        } elseif (isset($_GET['bulk'])) {
            $message = 'Массовая операция выполнена.';
        }

        $scope = $this->normalizeScope((string)($_GET['scope'] ?? ''));
        $status = $this->normalizeStatus((string)($_GET['status'] ?? ''));

        return [
            'questions' => $this->getQuestions($scope, $status),
            'scopeOptions' => $this->getScopeOptions(),
            'filters' => ['scope' => $scope, 'status' => $status],
            'message' => $message,
            'actions' => [
                ['url' => '?page=antispam&action=create', 'title' => 'Добавить вопрос', 'icon' => '+', 'class' => 'btn-primary'],
            ],
        ];
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        return [
            'question' => [
                'question' => '',
                'answers' => '',
                'scope' => 'all',
                'status' => 'active',
                'sort_order' => 0,
            ],
            'scopeOptions' => $this->getScopeOptions(),
        ];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $question = $this->db->selectOne('anti_spam_questions', 'id', $id);
        if (!$question) {
            return ['error' => 'Антиспам-вопрос не найден.'];
        }

        return [
            'question' => $question,
            'scopeOptions' => $this->getScopeOptions(),
        ];
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id > 0) {
            $this->db->delete('anti_spam_questions', 'id', $id);
            if (function_exists('admin_log_action')) {
                admin_log_action([], 'antispam_question_deleted', ['id' => $id]);
            }
        }

        header('Location: ?page=antispam&deleted=1');
        exit;
    }

    public function bulk($id = null): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $action = trim((string)($_POST['bulk_action'] ?? ''));
        if (empty($ids) || !in_array($action, ['enable', 'disable', 'delete'], true)) {
            header('Location: ?page=antispam');
            exit;
        }

        foreach ($ids as $rowId) {
            if ($action === 'delete') {
                $this->db->delete('anti_spam_questions', 'id', $rowId);
                continue;
            }

            $this->db->update('anti_spam_questions', [
                'status' => $action === 'enable' ? 'active' : 'disabled',
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id', $rowId);
        }

        if (function_exists('admin_log_action')) {
            admin_log_action([], 'antispam_bulk', ['action' => $action, 'ids' => $ids]);
        }

        header('Location: ?page=antispam&bulk=1');
        exit;
    }

    private function save(?int $id = null): array
    {
        $data = [
            'question' => trim((string)($_POST['question'] ?? '')),
            'answers' => trim((string)($_POST['answers'] ?? '')),
            'scope' => $this->normalizeScope((string)($_POST['scope'] ?? 'all')) ?: 'all',
            'status' => $this->normalizeStatus((string)($_POST['status'] ?? 'active')) ?: 'active',
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($data['question'] === '') {
            return ['error' => 'Введите текст вопроса.', 'question' => $data, 'scopeOptions' => $this->getScopeOptions()];
        }
        if ($data['answers'] === '') {
            return ['error' => 'Введите один или несколько правильных ответов.', 'question' => $data, 'scopeOptions' => $this->getScopeOptions()];
        }

        if ($id) {
            $this->db->update('anti_spam_questions', $data, 'id', $id);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = (int)$this->db->insert('anti_spam_questions', $data);
        }

        if (function_exists('admin_log_action')) {
            admin_log_action([], 'antispam_question_saved', ['id' => $id, 'scope' => $data['scope'], 'status' => $data['status']]);
        }

        header('Location: ?page=antispam&saved=1');
        exit;
    }

    private function getQuestions(string $scope, string $status): array
    {
        if (method_exists($this->db, 'query')) {
            $sql = 'SELECT * FROM {anti_spam_questions} WHERE 1=1';
            $params = [];
            if ($scope !== '') {
                $sql .= ' AND scope = ?';
                $params[] = $scope;
            }
            if ($status !== '') {
                $sql .= ' AND status = ?';
                $params[] = $status;
            }
            $sql .= ' ORDER BY sort_order ASC, id DESC';
            return $this->db->query($sql, $params)->fetchAll();
        }

        $conditions = [];
        if ($scope !== '') {
            $conditions['scope'] = $scope;
        }
        if ($status !== '') {
            $conditions['status'] = $status;
        }
        return $this->db->select('anti_spam_questions', $conditions, 'sort_order ASC');
    }

    private function getScopeOptions(): array
    {
        return [
            'all' => 'Комментарии и регистрация',
            'comments' => 'Комментарии',
            'registration' => 'Регистрация',
        ];
    }

    private function normalizeScope(string $scope): string
    {
        $scope = strtolower(trim($scope));
        return in_array($scope, ['comments', 'registration', 'all'], true) ? $scope : '';
    }

    private function normalizeStatus(string $status): string
    {
        $status = strtolower(trim($status));
        return in_array($status, ['active', 'disabled'], true) ? $status : '';
    }

    private function ensureSchema(): void
    {
        if (!method_exists($this->db, 'query')) {
            return;
        }

        try {
            $this->db->query(
                "CREATE TABLE IF NOT EXISTS {anti_spam_questions} (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    question VARCHAR(255) NOT NULL,
                    answers TEXT NOT NULL,
                    scope ENUM('comments','registration','all') NOT NULL DEFAULT 'all',
                    status ENUM('active','disabled') NOT NULL DEFAULT 'active',
                    sort_order INT NOT NULL DEFAULT 0,
                    correct_count INT UNSIGNED NOT NULL DEFAULT 0,
                    wrong_count INT UNSIGNED NOT NULL DEFAULT 0,
                    last_used_at TIMESTAMP NULL DEFAULT NULL,
                    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_status_scope (status, scope),
                    INDEX idx_sort_order (sort_order)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Throwable $e) {
            // Keep admin available on partial installations.
        }
    }
}

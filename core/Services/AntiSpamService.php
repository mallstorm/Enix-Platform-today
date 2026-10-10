<?php
/**
 * Enix Platform - anti-spam questions service.
 */

namespace Enix\Services;

use Enix\Database\DatabaseInterface;

class AntiSpamService
{
    private DatabaseInterface $db;

    public function __construct(DatabaseInterface $db)
    {
        $this->db = $db;
        $this->ensureSchema();
    }

    public function getQuestionForScope(string $scope): ?array
    {
        $scope = $this->normalizeScope($scope);
        if ($scope === '') {
            return null;
        }

        $sessionKey = $this->getSessionKey($scope);
        $selectedId = (int)($_SESSION[$sessionKey] ?? 0);
        if ($selectedId > 0) {
            $existing = $this->findQuestionById($selectedId, $scope);
            if ($existing) {
                return $this->exposeQuestion($existing);
            }
        }

        $questions = $this->findActiveQuestions($scope);
        if (empty($questions)) {
            unset($_SESSION[$sessionKey]);
            return null;
        }

        $question = $questions[array_rand($questions)];
        $_SESSION[$sessionKey] = (int)($question['id'] ?? 0);

        return $this->exposeQuestion($question);
    }

    /**
     * @return array{ok:bool,error:string}
     */
    public function validateAnswer(string $scope, int $questionId, string $answer): array
    {
        $scope = $this->normalizeScope($scope);
        if ($scope === '') {
            return ['ok' => true, 'error' => ''];
        }

        if (empty($this->findActiveQuestions($scope))) {
            return ['ok' => true, 'error' => ''];
        }

        $question = $this->findQuestionById($questionId, $scope);
        if (!$question) {
            return ['ok' => false, 'error' => 'Антиспам-вопрос не найден для проверки.'];
        }

        $normalizedAnswer = $this->normalizeAnswer($answer);
        if ($normalizedAnswer === '') {
            $this->registerAttempt((int)$question['id'], false);
            return ['ok' => false, 'error' => 'Пожалуйста, введите ответ на спам-вопрос.'];
        }

        $validAnswers = $this->extractAnswers((string)($question['answers'] ?? ''));
        if (empty($validAnswers) || !in_array($normalizedAnswer, $validAnswers, true)) {
            $this->registerAttempt((int)$question['id'], false);
            return ['ok' => false, 'error' => 'Неверный ответ на антиспам-вопрос.'];
        }

        $this->registerAttempt((int)$question['id'], true);
        unset($_SESSION[$this->getSessionKey($scope)]);

        return ['ok' => true, 'error' => ''];
    }

    public function getScopeOptions(): array
    {
        return [
            'comments' => 'Комментарии',
            'registration' => 'Регистрация',
            'all' => 'Комментарии и регистрация',
        ];
    }

    private function exposeQuestion(array $question): array
    {
        return [
            'id' => (int)($question['id'] ?? 0),
            'question' => (string)($question['question'] ?? ''),
            'scope' => (string)($question['scope'] ?? 'all'),
        ];
    }

    private function normalizeScope(string $scope): string
    {
        $scope = strtolower(trim($scope));
        return in_array($scope, ['comments', 'registration', 'all'], true) ? $scope : '';
    }

    /**
     * @return array<int,string>
     */
    private function extractAnswers(string $answers): array
    {
        $parts = preg_split('/[\r\n|;]+/', $answers) ?: [];
        $normalized = [];

        foreach ($parts as $part) {
            $value = $this->normalizeAnswer($part);
            if ($value !== '') {
                $normalized[] = $value;
            }
        }

        return array_values(array_unique($normalized));
    }

    private function normalizeAnswer(string $answer): string
    {
        $answer = trim(mb_strtolower($answer));
        $answer = preg_replace('/\s+/u', ' ', $answer) ?? $answer;
        return trim($answer);
    }

    private function getSessionKey(string $scope): string
    {
        return 'anti_spam_question_' . $scope;
    }

    private function findQuestionById(int $id, string $scope): ?array
    {
        if ($id <= 0) {
            return null;
        }

        if ($this->useSqlQueries()) {
            $result = $this->db->query(
                "SELECT * FROM {anti_spam_questions} WHERE id = ? AND status = 'active' AND (scope = ? OR scope = 'all') LIMIT 1",
                [$id, $scope]
            );

            return $this->fetchRow($result);
        }

        $row = $this->db->findOne('anti_spam_questions', ['id' => $id, 'status' => 'active']);
        if (!$row) {
            return null;
        }

        $rowScope = (string)($row['scope'] ?? 'all');
        if ($rowScope !== 'all' && $rowScope !== $scope) {
            return null;
        }

        return $row;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function findActiveQuestions(string $scope): array
    {
        if ($this->useSqlQueries()) {
            $result = $this->db->query(
                "SELECT * FROM {anti_spam_questions} WHERE status = 'active' AND (scope = ? OR scope = 'all') ORDER BY sort_order ASC, id DESC",
                [$scope]
            );

            return $this->fetchRows($result);
        }

        $rows = $this->db->findAll('anti_spam_questions', ['status' => 'active'], ['order' => 'sort_order ASC']);
        return array_values(array_filter($rows, static function (array $row) use ($scope): bool {
            $rowScope = (string)($row['scope'] ?? 'all');
            return $rowScope === 'all' || $rowScope === $scope;
        }));
    }

    private function registerAttempt(int $questionId, bool $success): void
    {
        if ($questionId <= 0 || !$this->useSqlQueries()) {
            return;
        }

        $column = $success ? 'correct_count' : 'wrong_count';
        try {
            $this->db->query(
                "UPDATE {anti_spam_questions}
                 SET {$column} = {$column} + 1, last_used_at = ?
                 WHERE id = ?",
                [date('Y-m-d H:i:s'), $questionId]
            );
        } catch (\Throwable $e) {
            // Ignore stats update errors.
        }
    }

    private function fetchRow(mixed $result): ?array
    {
        if (is_array($result)) {
            return $result;
        }

        if (!is_object($result)) {
            return null;
        }

        if (method_exists($result, 'fetch_assoc')) {
            $row = $result->fetch_assoc();
            return is_array($row) ? $row : null;
        }

        if (method_exists($result, 'fetch')) {
            $row = $result->fetch();
            return is_array($row) ? $row : null;
        }

        return null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function fetchRows(mixed $result): array
    {
        if (is_array($result)) {
            return array_values(array_filter($result, static fn (mixed $row): bool => is_array($row)));
        }

        if (!is_object($result)) {
            return [];
        }

        if (method_exists($result, 'fetchAll')) {
            $rows = $result->fetchAll();
            return is_array($rows) ? array_values(array_filter($rows, static fn (mixed $row): bool => is_array($row))) : [];
        }

        if (method_exists($result, 'fetch_assoc')) {
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            return $rows;
        }

        return [];
    }

    private function useSqlQueries(): bool
    {
        return strtolower($this->db->getType()) === 'mysql';
    }

    private function ensureSchema(): void
    {
        if (!$this->useSqlQueries()) {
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
        } catch (\Throwable $e) {
            // Compatibility with older installations.
        }
    }
}

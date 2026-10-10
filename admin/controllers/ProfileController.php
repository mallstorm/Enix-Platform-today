<?php
/**
 * Enix Platform - Profile Admin Controller
 */

class ProfileController {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    public function index($id = null): array {
        $userId = (int)($_SESSION['admin_user']['id'] ?? 0);
        if ($userId <= 0) {
            return ['error' => 'Пользователь не авторизован'];
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($userId);
        }

        $user = $this->db->selectOne('users', 'id', $userId) ?: ($_SESSION['admin_user'] ?? []);
        return ['profile' => $user];
    }

    private function save(int $userId): array {
        $name = trim((string)($_POST['name'] ?? $_POST['full_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));

        if ($name === '') {
            $name = trim((string)($_SESSION['admin_user']['name'] ?? ''));
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $profile = $this->db->selectOne('users', 'id', $userId) ?: [];
            return ['error' => 'Укажите корректный email', 'profile' => $profile];
        }

        $data = [
            'updated_at' => date('Y-m-d H:i:s')
        ];
        if ($name !== '') {
            $data['name'] = $name;
        }
        if ($email !== '') {
            $data['email'] = $email;
        }
        if ($username !== '') {
            $data['username'] = $username;
        }

        $newPass = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['new_password_confirm'] ?? '');
        if ($newPass !== '' || $confirm !== '') {
            if (mb_strlen($newPass) < 12) {
                $profile = $this->db->selectOne('users', 'id', $userId) ?: [];
                return ['error' => 'Новый пароль должен быть не короче 12 символов', 'profile' => $profile];
            }
            if ($newPass !== $confirm) {
                $profile = $this->db->selectOne('users', 'id', $userId) ?: [];
                return ['error' => 'Пароли не совпадают', 'profile' => $profile];
            }
            $data['password'] = password_hash($newPass, PASSWORD_DEFAULT);
        }

        try {
            $this->db->update('users', $data, 'id', $userId);
        } catch (Throwable $e) {
            $profile = $this->db->selectOne('users', 'id', $userId) ?: [];
            error_log('[admin:profile] ' . get_class($e) . ': ' . $e->getMessage());
            return ['error' => 'Не удалось сохранить профиль. Ошибка зарегистрирована в журнале.', 'profile' => $profile];
        }

        $fresh = $this->db->selectOne('users', 'id', $userId) ?: [];
        $_SESSION['admin_user']['name'] = $fresh['name'] ?? ($_SESSION['admin_user']['name'] ?? '');
        $_SESSION['admin_user']['username'] = $fresh['username'] ?? ($_SESSION['admin_user']['username'] ?? '');
        $_SESSION['admin_user']['email'] = $fresh['email'] ?? ($_SESSION['admin_user']['email'] ?? '');

        return [
            'profile' => $fresh,
            'success' => 'Профиль сохранен'
        ];
    }
}


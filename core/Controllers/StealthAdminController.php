<?php
/**
 * ENIX PLATFORM - скрытый gateway входа администратора.
 */

namespace Enix\Controllers;

class StealthAdminController extends BaseController
{
    public function gatewayAction(): void
    {
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex', true);

        if (!$this->isEnabled()) {
            $this->json(['ok' => false, 'error' => 'disabled'], 404);
        }

        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            $this->json([
                'ok' => true,
                'enabled' => true,
                'csrf_token' => $this->app->getCsrfToken(),
            ]);
        }

        if (!$this->verifyCsrf()) {
            $this->audit('stealth_admin_csrf_failed', []);
            $this->json(['ok' => false, 'error' => 'Ошибка безопасности. Обновите страницу и попробуйте снова.'], 403);
        }

        $login = trim((string)($_POST['login'] ?? $_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($login === '' || $password === '') {
            $this->json(['ok' => false, 'error' => 'Введите логин и пароль.'], 422);
        }

        $ip = $this->currentIp();
        if (!$this->isAdminIpAllowed($ip)) {
            $this->recordFailedAttempt($ip, $login);
            $this->audit('stealth_admin_denied_ip', ['login' => $login, 'ip' => $ip]);
            $this->json(['ok' => false, 'error' => 'Доступ в административную зону с этого IP запрещён.'], 403);
        }

        $maxAttempts = max(1, (int)$this->app->getConfig('login_max_attempts', 5));
        $lockoutTime = max(60, (int)$this->app->getConfig('login_lockout_time', 1800));
        if ($this->getRecentFailedAttempts($ip, $lockoutTime) >= $maxAttempts) {
            $this->audit('stealth_admin_rate_limited', ['login' => $login, 'ip' => $ip]);
            $this->json(['ok' => false, 'error' => 'Слишком много неудачных попыток входа. Повторите позже.'], 429);
        }

        $user = $this->findUser($login);
        if (!$user || !password_verify($password, (string)($user['password'] ?? ''))) {
            $this->recordFailedAttempt($ip, $login);
            $this->audit('stealth_admin_login_failed', ['login' => $login, 'ip' => $ip]);
            $this->json(['ok' => false, 'error' => 'Неверный логин или пароль.'], 401);
        }

        $groupId = (int)($user['group_id'] ?? 999);
        if ($groupId > 3 || (string)($user['status'] ?? '') !== 'active') {
            $this->recordFailedAttempt($ip, $login);
            $this->audit('stealth_admin_access_denied', ['user_id' => (int)($user['id'] ?? 0), 'group_id' => $groupId, 'ip' => $ip]);
            $this->json(['ok' => false, 'error' => 'У пользователя нет прав для входа в админку.'], 403);
        }

        if ($this->twoFactorRequired($groupId)) {
            $_SESSION['return_url'] = '/admin/';
            $this->audit('stealth_admin_requires_2fa', ['user_id' => (int)($user['id'] ?? 0), 'ip' => $ip]);
            $this->json([
                'ok' => false,
                'requires_redirect' => true,
                'redirect' => url('login', ['redirect' => '/admin/']),
                'error' => 'Для этого администратора включена 2FA. Откройте штатную форму входа для подтверждения кода.',
            ], 409);
        }

        $this->clearFailedAttempts($ip);
        $this->createFrontendAndAdminSession($user, $ip);
        $this->touchUser($user, $ip);
        $this->recordSuccessAttempt($ip, (string)($user['username'] ?? $login));
        $this->audit('stealth_admin_login_success', [
            'user_id' => (int)($user['id'] ?? 0),
            'username' => (string)($user['username'] ?? ''),
            'ip' => $ip,
        ]);

        $adminUrl = url('/admin/index.php');
        $this->json(['ok' => true, 'redirect' => $adminUrl]);
    }

    private function isEnabled(): bool
    {
        return $this->truthy($this->app->getConfig('stealth_admin_enabled', false));
    }

    private function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int)$value === 1;
        }
        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on', 'enabled'], true);
    }

    private function currentIp(): string
    {
        if (function_exists('get_user_ip')) {
            return (string)get_user_ip();
        }
        return filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ? (string)$_SERVER['REMOTE_ADDR'] : '0.0.0.0';
    }

    private function findUser(string $login): ?array
    {
        $user = $this->db->findOne('users', ['email' => $login, 'status' => 'active']);
        if (is_array($user)) {
            return $user;
        }
        $user = $this->db->findOne('users', ['username' => $login, 'status' => 'active']);
        return is_array($user) ? $user : null;
    }

    private function isAdminIpAllowed(string $ip): bool
    {
        $raw = trim((string)$this->app->getConfig('admin_allowed_ips', ''));
        if ($raw === '') {
            return true;
        }
        $items = preg_split('/[\r\n,;]+/', $raw) ?: [];
        foreach ($items as $item) {
            $candidate = trim($item);
            if ($candidate !== '' && $candidate === $ip) {
                return true;
            }
        }
        return false;
    }

    private function twoFactorRequired(int $groupId): bool
    {
        if (!$this->truthy($this->app->getConfig('two_factor_enabled', false))) {
            return false;
        }
        $scope = strtolower(trim((string)$this->app->getConfig('two_factor_scope', 'admins')));
        return $scope === 'all' || ($scope === 'admins' && $groupId <= 2);
    }

    private function createFrontendAndAdminSession(array $user, string $ip): void
    {
        session_regenerate_id(true);
        $hash = md5((string)($user['password'] ?? '') . (string)($user['email'] ?? ''));
        $installId = (string)$this->app->getConfig('install_id', '');
        $groupId = (int)($user['group_id'] ?? 999);

        $_SESSION['user_id'] = (int)($user['id'] ?? 0);
        $_SESSION['user_hash'] = $hash;
        $_SESSION['session_last_activity'] = time();
        $_SESSION['session_ip_lock'] = $ip;
        $_SESSION['session_install_id'] = $installId;

        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_session_last_activity'] = time();
        $_SESSION['admin_ip_lock'] = $ip;
        $_SESSION['admin_hash'] = $hash;
        $_SESSION['admin_install_id'] = $installId;
        $_SESSION['stealth_admin_gateway_passed'] = time();
        $_SESSION['admin_user'] = [
            'id' => (int)($user['id'] ?? 0),
            'name' => (string)($user['name'] ?? ''),
            'username' => (string)($user['username'] ?? ''),
            'email' => (string)($user['email'] ?? ''),
            'group_id' => $groupId,
            'avatar' => $user['avatar'] ?? ($user['social_avatar'] ?? null),
        ];
    }

    private function touchUser(array $user, string $ip): void
    {
        try {
            $this->db->update('users', [
                'last_login' => date('Y-m-d H:i:s'),
                'last_seen_at' => date('Y-m-d H:i:s'),
                'ip_address' => $ip,
            ], ['id' => (int)($user['id'] ?? 0)]);
        } catch (\Throwable $e) {
            // Не блокируем вход из-за необязательного last_login.
        }
    }

    private function recordFailedAttempt(string $ip, string $username): void
    {
        try {
            $this->db->insert('login_attempts', [
                'ip_address' => $ip,
                'username' => $username !== '' ? $username : null,
                'success' => 0,
                'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            ]);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function recordSuccessAttempt(string $ip, string $username): void
    {
        try {
            $this->db->insert('login_attempts', [
                'ip_address' => $ip,
                'username' => $username,
                'success' => 1,
                'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            ]);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function getRecentFailedAttempts(string $ip, int $lockoutTime): int
    {
        $threshold = time() - max(60, $lockoutTime);
        try {
            if (method_exists($this->db, 'getType') && $this->db->getType() === 'mysql') {
                $result = $this->db->query(
                    "SELECT COUNT(*) AS cnt FROM {login_attempts} WHERE ip_address = ? AND success = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL {$lockoutTime} SECOND)",
                    [$ip]
                );
                $row = is_object($result) && method_exists($result, 'fetch_assoc') ? $result->fetch_assoc() : null;
                return (int)($row['cnt'] ?? 0);
            }
            $rows = $this->db->findAll('login_attempts', ['ip_address' => $ip, 'success' => 0], ['limit' => 500, 'order' => 'attempted_at DESC']);
            $count = 0;
            foreach ($rows as $row) {
                $ts = strtotime((string)($row['attempted_at'] ?? '')) ?: 0;
                if ($ts >= $threshold) {
                    $count++;
                }
            }
            return $count;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function clearFailedAttempts(string $ip): void
    {
        try {
            $this->db->delete('login_attempts', ['ip_address' => $ip]);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function audit(string $action, array $context): void
    {
        if (!$this->truthy($this->app->getConfig('stealth_admin_log_attempts', true))) {
            return;
        }
        $context['ip'] = $context['ip'] ?? $this->currentIp();
        $line = sprintf("[%s] [INFO] action=%s context=%s\n", date('Y-m-d H:i:s'), $action, json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $dir = defined('DATA_DIR') ? DATA_DIR . '/logs' : dirname(__DIR__, 2) . '/data/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/actions.log', $line, FILE_APPEND | LOCK_EX);

        if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
            security_log_action($action, $context);
        }
    }
}

<?php
/**
 * Enix Platform - Auth controller
 */

namespace Enix\Controllers;

class AuthController extends BaseController
{
    private const MULTI_ACCOUNT_LIMIT = 3;

    private bool $userSchemaChecked = false;

    public function loginAction(): void
    {
        $this->ensureUserAuthSchema();
        $currentUser = $this->getCurrentUser();
        if (!is_post()) {
            $this->rememberReturnUrlFromRequest();
        }
        if (!$this->isMultiAccountSwitchEnabled() && $currentUser && !is_post()) {
            $this->redirect(url('/'));
        }

        if (is_post()) {
            $authAction = trim((string)post('auth_action', 'login'));
            if ($authAction === 'switch_account') {
                $this->handleAccountSwitch();
                return;
            }

            if (!empty($_SESSION['two_factor_pending'])) {
                $this->handleTwoFactorVerification();
            } else {
                $this->handleLogin();
            }
            return;
        }

        $this->setMeta(['title' => 'Вход на сайт']);
        $rememberedAccounts = $this->buildRememberedAccounts($currentUser);
        $canAddAccount = count($rememberedAccounts) < self::MULTI_ACCOUNT_LIMIT;
        $showLoginForm = !$currentUser
            || ((!empty($_GET['form']) || !empty($_GET['add'])) && $canAddAccount)
            || !empty($_SESSION['two_factor_pending']);

        $this->render('login', [
            'flash' => $this->getFlash(),
            'two_factor_pending' => !empty($_SESSION['two_factor_pending']),
            'two_factor_user_label' => (string)($_SESSION['two_factor_user_label'] ?? ''),
            'current_account' => $currentUser,
            'remembered_accounts' => $rememberedAccounts,
            'multi_account_limit' => self::MULTI_ACCOUNT_LIMIT,
            'can_add_account' => $canAddAccount,
            'show_login_form' => $showLoginForm,
            'hide_sidebar' => true,
            'layout_context' => 'auth',
            'skip_layout_builder' => true,
            'current_page' => 'login'
        ]);
    }

    private function handleAccountSwitch(): void
    {
        if (!$this->isMultiAccountSwitchEnabled()) {
            unset($_SESSION['auth_accounts']);
            $this->flash('error', 'Быстрое переключение аккаунтов отключено администратором.');
            $this->redirect(url('login'));
        }

        if (!$this->verifyCsrf()) {
            $this->flash('error', 'Ошибка безопасности. Обновите страницу и попробуйте еще раз.');
            $this->redirect(url('login'));
        }

        $userId = max(0, (int)post('account_id', 0));
        $accounts = (array)($_SESSION['auth_accounts'] ?? []);
        $known = (array)($accounts[$userId] ?? []);
        if ($userId <= 0 || empty($known)) {
            $this->flash('error', 'Этот аккаунт нужно сначала авторизовать паролем.');
            $this->redirect(url('login', ['form' => 1]));
        }

        $user = $this->db->findOne('users', ['id' => $userId]);
        if (!$this->isSwitchableAccount($user, $known)) {
            unset($_SESSION['auth_accounts'][$userId]);
            $this->flash('error', 'Аккаунт изменился или недоступен. Войдите заново.');
            $this->redirect(url('login', ['form' => 1]));
        }

        $ip = get_user_ip();
        if ((int)($user['group_id'] ?? 999) <= 3 && !$this->isAdminIpAllowed($ip)) {
            $this->flash('error', 'Вход в привилегированный аккаунт с этого IP запрещен.');
            $this->redirect(url('login'));
        }

        if ((bool)$this->app->getConfig('site_offline', false) && (int)($user['group_id'] ?? 999) !== 1) {
            $this->flash('error', 'Сайт на реконструкции: вход временно доступен только администратору.');
            $this->redirect(url('login'));
        }

        $this->createSession($user);
        $this->syncAdminSessionForPrivilegedUser($user);
        $this->db->update('users', [
            'last_seen_at' => date('Y-m-d H:i:s'),
            'ip_address' => $ip,
        ], ['id' => $userId]);

        if (!empty($this->app->getConfig('security_full_audit'))) {
            security_log_action('account_switch_success', ['user_id' => $userId]);
        }

        $this->redirect(url('/'));
    }

    private function handleLogin(): void
    {
        if (!$this->verifyCsrf()) {
            $this->flash('error', 'Ошибка безопасности. Попробуйте ещё раз.');
            $this->redirect(url('login'));
        }

        $login = trim(post('login', ''));
        $password = post('password', '');

        if (function_exists('should_use_turnstile') && should_use_turnstile('login')) {
            $turnstileResponse = trim((string)post('cf-turnstile-response', ''));
            $turnstileSettings = function_exists('cloudflare_turnstile_settings') ? cloudflare_turnstile_settings() : [];
            $turnstileSecret = trim((string)($turnstileSettings['turnstile_secret_key'] ?? ''));
            if (!function_exists('verify_turnstile') || !verify_turnstile($turnstileResponse, $turnstileSecret)) {
                if (!empty($this->app->getConfig('security_full_audit'))) {
                    security_log_action('login_failed_turnstile', ['login' => $login]);
                }
                $this->flash('error', 'Подтвердите защиту Turnstile.');
                $this->redirect(url('login'));
            }
        }

        if (should_use_recaptcha('login')) {
            $captchaResponse = trim((string)post('g-recaptcha-response', ''));
            $captchaSecret = trim((string)$this->app->getConfig('recaptcha_secret_key', ''));
            if (!verify_recaptcha($captchaResponse, $captchaSecret)) {
                if (!empty($this->app->getConfig('security_full_audit'))) {
                    security_log_action('login_failed_recaptcha', ['login' => $login]);
                }
                $this->flash('error', 'Подтвердите, что вы не робот.');
                $this->redirect(url('login'));
            }
        }

        if ($login === '' || $password === '') {
            $this->flash('error', 'Введите логин и пароль');
            $this->redirect(url('login'));
        }

        $ip = get_user_ip();
        
        // Rate limiting: per (ip, login) pair so one victim account cannot be locked out from anywhere,
        // plus a per-IP ceiling against password spraying across many accounts.
        $rateLimiter = new \Enix\Security\RateLimitingService($this->db);
        $loginKey = hash('sha256', $ip . '|' . mb_strtolower($login));
        $result = $rateLimiter->checkLoginAttempts($loginKey);
        $ipResult = $result['allowed'] ? $rateLimiter->checkLimit('login_ip', $ip, 30, 900) : $result;
        if (!$result['allowed'] || !$ipResult['allowed']) {
            $retry = (int)max($result['reset_in'] ?? 0, $ipResult['reset_in'] ?? 0);
            $this->flash('error', 'Слишком много попыток входа. Повторите попытку через ' . $retry . ' сек.');
            if (!empty($this->app->getConfig('security_full_audit'))) {
                security_log_action('login_rate_limit_exceeded', ['login' => $login, 'ip' => $ip]);
            }
            $this->redirect(url('login'));
        }

        // Резервная проверка (старая система для совместимости)
        $maxAttempts = (int)$this->app->getConfig('login_max_attempts', 5);
        $lockoutTime = (int)$this->app->getConfig('login_lockout_time', 1800);

        $failedAttempts = $this->getRecentFailedAttempts($ip, $lockoutTime);
        if ($failedAttempts >= $maxAttempts) {
            $remaining = $this->getRemainingLockoutSeconds($ip, $lockoutTime);
            $this->flash('error', $remaining > 0 ? 'Слишком много неудачных попыток входа. Повторите через ' . $remaining . ' сек.' : 'Слишком много неудачных попыток. Попробуйте позже.');
            $this->redirect(url('login'));
        }

        $user = $this->db->findOne('users', ['email' => $login]);
        if (!$user) {
            $user = $this->db->findOne('users', ['username' => $login]);
        }

        if (!$user || !password_verify($password, $user['password'])) {
            $fallbackActive = method_exists($this->db, 'isFallbackActive') && (bool)$this->db->isFallbackActive();
            if ($fallbackActive && (int)$this->db->count('users') === 0) {
                $this->flash('error', 'Аварийный вход недоступен: SQLite-зеркало пользователей пусто. Восстановите MySQL и выполните первичную синхронизацию через Центр отказоустойчивости или failover worker.');
                $this->redirect(url('login'));
            }
            $this->recordFailedAttempt($ip, $login);
            if (!empty($this->app->getConfig('security_full_audit'))) {
                security_log_action('login_failed_credentials', ['login' => $login]);
            }
            $this->flash('error', 'Неверный логин или пароль');
            $this->redirect(url('login'));
        }

        if ((int)($user['group_id'] ?? 999) <= 3 && !$this->isAdminIpAllowed($ip)) {
            $this->recordFailedAttempt($ip, $login);
            $this->flash('error', 'Вход в административную зону с этого IP запрещён.');
            $this->redirect(url('login'));
        }

        if ((bool)$this->app->getConfig('site_offline', false) && (int)($user['group_id'] ?? 999) !== 1) {
            $this->flash('error', 'Сайт на реконструкции: вход временно доступен только администратору.');
            $this->redirect(url('login'));
        }

        if (($user['status'] ?? '') === 'banned') {
            $this->flash('error', 'Ваш аккаунт заблокирован');
            $this->redirect(url('login'));
        }

        if (($user['status'] ?? '') === 'pending') {
            $this->flash('error', 'Подтвердите email перед входом');
            $this->redirect(url('login'));
        }

        if ($this->isTwoFactorRequiredForUser($user)) {
            $this->startTwoFactorChallenge($user);
            return;
        }

        if (!$this->ensureAccountSlotAvailable($user)) {
            $this->redirect(url('login'));
        }

        $this->clearFailedAttempts($ip, $login);
        $rateLimiter->reset('login_attempt', $loginKey);
        $this->createSession($user);
        $this->syncAdminSessionForPrivilegedUser($user);

        $this->db->update('users', [
            'last_login' => date('Y-m-d H:i:s'),
            'last_seen_at' => date('Y-m-d H:i:s'),
            'ip_address' => $ip
        ], ['id' => $user['id']]);

        $this->db->insert('login_attempts', [
            'ip_address' => $ip,
            'username' => $user['username'] ?? $user['email'],
            'success' => 1,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
        if (!empty($this->app->getConfig('security_full_audit'))) {
            security_log_action('login_success', ['user_id' => (int)$user['id'], 'username' => (string)($user['username'] ?? '')]);
        }

        $returnUrl = $this->consumePostLoginReturnUrl();
        $this->redirect($returnUrl);
    }

    private function handleTwoFactorVerification(): void
    {
        if (!$this->verifyCsrf()) {
            $this->flash('error', 'Ошибка безопасности. Попробуйте ещё раз.');
            $this->redirect(url('login'));
        }

        $pending = (array)($_SESSION['two_factor_pending'] ?? []);
        $code = trim((string)post('two_factor_code', ''));
        if ($code === '' || empty($pending['user_id']) || empty($pending['code_hash'])) {
            $this->flash('error', 'Код подтверждения не найден.');
            $this->redirect(url('login'));
        }

        if ((int)($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['two_factor_pending'], $_SESSION['two_factor_user_label']);
            $this->flash('error', 'Срок действия кода 2FA истёк.');
            $this->redirect(url('login'));
        }

        // The code is short-lived but low-entropy: cap guesses per challenge and per user/IP.
        $twoFaLimiter = new \Enix\Security\RateLimitingService($this->db);
        $twoFaKey = hash('sha256', (int)$pending['user_id'] . '|' . get_user_ip());
        $twoFaState = $twoFaLimiter->checkLimit('two_factor_verify', $twoFaKey, 5, 900);
        if (!$twoFaState['allowed']) {
            unset($_SESSION['two_factor_pending'], $_SESSION['two_factor_user_label']);
            $this->flash('error', 'Слишком много попыток ввода кода. Войдите заново позже.');
            $this->redirect(url('login'));
        }

        if (!password_verify($code, (string)$pending['code_hash'])) {
            if (!empty($this->app->getConfig('security_full_audit'))) {
                security_log_action('two_factor_failed', ['user_id' => (int)$pending['user_id']]);
            }
            $this->flash('error', 'Неверный код подтверждения.');
            $this->redirect(url('login'));
        }
        $twoFaLimiter->reset('two_factor_verify', $twoFaKey);

        $user = $this->db->findOne('users', ['id' => (int)$pending['user_id']]);
        if (!$user) {
            unset($_SESSION['two_factor_pending'], $_SESSION['two_factor_user_label']);
            $this->flash('error', 'Пользователь не найден.');
            $this->redirect(url('login'));
        }

        unset($_SESSION['two_factor_pending'], $_SESSION['two_factor_user_label']);
        $ip = get_user_ip();
        if (!$this->ensureAccountSlotAvailable($user)) {
            $this->redirect(url('login'));
        }

        $this->clearFailedAttempts($ip, (string)($user['username'] ?? ''));
        $this->createSession($user);
        $this->syncAdminSessionForPrivilegedUser($user);
        $this->db->update('users', [
            'last_login' => date('Y-m-d H:i:s'),
            'last_seen_at' => date('Y-m-d H:i:s'),
            'ip_address' => $ip
        ], ['id' => $user['id']]);
        $this->db->insert('login_attempts', [
            'ip_address' => $ip,
            'username' => $user['username'] ?? $user['email'],
            'success' => 1,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
        if (!empty($this->app->getConfig('security_full_audit'))) {
            security_log_action('two_factor_success', ['user_id' => (int)$user['id'], 'username' => (string)($user['username'] ?? '')]);
        }

        $returnUrl = $this->consumePostLoginReturnUrl();
        $this->redirect($returnUrl);
    }

    private function isTwoFactorRequiredForUser(array $user): bool
    {
        if (empty($this->app->getConfig('two_factor_enabled'))) {
            return false;
        }

        $scope = (string)$this->app->getConfig('two_factor_scope', 'admins');
        if ($scope === 'all') {
            return true;
        }

        return (int)($user['group_id'] ?? 999) <= 2;
    }

    private function startTwoFactorChallenge(array $user): void
    {
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', 'Для 2FA у пользователя должен быть указан корректный email.');
            $this->redirect(url('login'));
        }

        $ttlMinutes = max(1, (int)$this->app->getConfig('two_factor_code_ttl_minutes', 10));
        $code = (string)random_int(100000, 999999);
        $_SESSION['two_factor_pending'] = [
            'user_id' => (int)($user['id'] ?? 0),
            'code_hash' => password_hash($code, PASSWORD_DEFAULT),
            'expires_at' => time() + ($ttlMinutes * 60),
        ];
        $_SESSION['two_factor_user_label'] = (string)($user['email'] ?? $user['username'] ?? '');

        $mail = $this->app->getService('mail');
        $sent = false;
        if (is_object($mail) && method_exists($mail, 'send')) {
            $result = $mail->send([
                'to' => $email,
                'subject' => 'Код подтверждения входа',
                'body' => "Ваш код подтверждения: {$code}\nСрок действия: {$ttlMinutes} мин.",
                'is_html' => false,
            ]);
            $sent = !empty($result['success']);
        }

        if (!empty($this->app->getConfig('security_full_audit'))) {
            security_log_action('two_factor_requested', ['user_id' => (int)($user['id'] ?? 0), 'sent' => $sent]);
        }

        if (!$sent) {
            $this->flash('error', 'Не удалось отправить код подтверждения на email.');
            unset($_SESSION['two_factor_pending'], $_SESSION['two_factor_user_label']);
            $this->redirect(url('login'));
        }

        $this->flash('success', 'Код подтверждения отправлен на email.');
        $this->redirect(url('login'));
    }

    public function logoutAction(): void
    {
        if (!empty($this->app->getConfig('security_full_audit'))) {
            security_log_action('logout', []);
        }
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
        }

        setcookie('remember_token', '', time() - 3600, '/');
        session_destroy();

        $this->redirect(url('/'));
    }

    public function registerAction(): void
    {
        $this->ensureUserAuthSchema();

        if ((bool)$this->app->getConfig('site_offline', false)) {
            $this->flash('error', 'Регистрация временно недоступна: сайт находится на реконструкции.');
            $this->redirect(url('login'));
        }

        if (!$this->app->getConfig('registration_enabled', true)) {
            $this->flash('error', 'Регистрация на сайте отключена');
            $this->redirect(url('/'));
        }

        if ($this->getCurrentUser()) {
            $this->redirect(url('/'));
        }

        if (is_post()) {
            $postedStep = (string)post('register_step', '');
            if ($postedStep === 'agreement') {
                $this->handleRegisterAgreement();
                return;
            }
            $this->handleRegistration();
            return;
        }

        $old = $_SESSION['register_old'] ?? [];
        unset($_SESSION['register_old']);

        $step = !empty($_SESSION['register_agreement_accepted']) ? 'form' : 'agreement';

        $this->setMeta(['title' => 'Регистрация']);
        $this->render('register', [
            'flash' => $this->getFlash(),
            'old' => $old,
            'step' => $step,
            'agreement' => $this->getUserAgreementText(),
            'anti_spam_question' => $step === 'form' ? $this->getAntiSpamQuestion('registration') : null,
            'hide_sidebar' => true,
            'layout_context' => 'auth',
            'skip_layout_builder' => true,
            'current_page' => 'register'
        ]);
    }

    private function handleRegisterAgreement(): void
    {
        if (!$this->verifyCsrf()) {
            $this->flash('error', 'Ошибка безопасности. Обновите страницу и попробуйте снова.');
            $this->redirect(url('register'));
        }

        if (!post('agree_terms')) {
            $this->flash('error', 'Для продолжения необходимо принять пользовательское соглашение.');
            $this->redirect(url('register'));
        }

        $_SESSION['register_agreement_accepted'] = true;
        $this->redirect(url('register') . '?step=form');
    }
    private function handleRegistration(): void
    {
        if (empty($_SESSION['register_agreement_accepted'])) {
            $this->flash('error', 'Сначала примите пользовательское соглашение.');
            $this->redirect(url('register'));
        }

        if (!$this->verifyCsrf()) {
            $this->flash('error', 'Ошибка безопасности');
            $this->redirect(url('register') . '?step=form');
        }

        $this->ensureUserAuthSchema();

        $name = trim(post('full_name', post('name', '')));
        $email = trim(post('email', ''));
        $username = trim(post('username', ''));
        $password = post('password', '');
        $passwordConfirm = post('password_confirm', '');
        $birthYearRaw = trim((string)post('birth_year', ''));

        $errors = [];
        $antiSpamCheck = $this->validateAntiSpamAnswer('registration');
        if (!$antiSpamCheck['ok']) {
            $errors[] = $antiSpamCheck['error'];
        }
        if (function_exists('should_use_turnstile') && should_use_turnstile('register')) {
            $turnstileResponse = trim((string)post('cf-turnstile-response', ''));
            $turnstileSettings = function_exists('cloudflare_turnstile_settings') ? cloudflare_turnstile_settings() : [];
            $turnstileSecret = trim((string)($turnstileSettings['turnstile_secret_key'] ?? ''));
            if (!function_exists('verify_turnstile') || !verify_turnstile($turnstileResponse, $turnstileSecret)) {
                $errors[] = 'Подтвердите защиту Turnstile.';
            }
        }

        if (should_use_recaptcha('register')) {
            $captchaResponse = trim((string)post('g-recaptcha-response', ''));
            $captchaSecret = trim((string)$this->app->getConfig('recaptcha_secret_key', ''));
            if (!verify_recaptcha($captchaResponse, $captchaSecret)) {
                $errors[] = 'Подтвердите, что вы не робот.';
            }
        }

        $birthYear = null;
        $currentYear = (int)date('Y');

        if ($name === '') {
            $name = $username;
        }
        if (mb_strlen($name) < 2) {
            $errors[] = 'Имя должно содержать минимум 2 символа';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Введите корректный email';
        }
        if (mb_strlen($username) < 3 || !preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            $errors[] = 'Логин может содержать только латинские буквы, цифры и _';
        }
        if (mb_strlen($password) < 12) {
            $errors[] = 'Пароль должен содержать минимум 12 символов';
        }
        if ($password !== $passwordConfirm) {
            $errors[] = 'Пароли не совпадают';
        }

        if ($birthYearRaw !== '') {
            if (!preg_match('/^\d{4}$/', $birthYearRaw)) {
                $errors[] = 'Год рождения укажите в формате YYYY';
            } else {
                $birthYear = (int)$birthYearRaw;
                if ($birthYear < 1900 || $birthYear > $currentYear) {
                    $errors[] = 'Некорректный год рождения';
                }
            }
        }

        if ($this->db->findOne('users', ['email' => $email])) {
            $errors[] = 'Этот email уже зарегистрирован';
        }
        if ($this->db->findOne('users', ['username' => $username])) {
            $errors[] = 'Этот логин уже занят';
        }

        $registrationMode = $this->getRegistrationMode();
        $accountsPerIpLimit = max(0, (int)$this->app->getConfig('max_accounts_per_ip', 0));
        $sameIpAllowed = !empty($this->app->getConfig('allow_multiple_accounts_per_ip', true));
        $ip = get_user_ip();

        if (!$sameIpAllowed && $accountsPerIpLimit === 0) {
            $accountsPerIpLimit = 1;
        }
        if ($accountsPerIpLimit > 0 && $this->countUsersByIp($ip) >= $accountsPerIpLimit) {
            $errors[] = 'Превышен лимит регистраций с одного IP.';
        }

        if (!empty($errors)) {
            $_SESSION['register_old'] = [
                'username' => $username,
                'email' => $email,
                'full_name' => $name,
                'birth_year' => $birthYearRaw
            ];
            foreach ($errors as $error) {
                $this->flash('error', $error);
            }
            $this->redirect(url('register') . '?step=form');
        }

        $activationRequired = $registrationMode === 'email';
        $manualModeration = $registrationMode === 'manual';
        $token = $activationRequired ? bin2hex(random_bytes(32)) : null;
        $preferredTheme = !empty($this->app->getConfig('users_allow_theme_switch'))
            ? trim((string)post('preferred_theme', ''))
            : '';

        $this->db->insert('users', [
            'name' => $name,
            'email' => $email,
            'username' => $username,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'group_id' => (int)$this->app->getConfig('default_user_group', 4),
            'status' => ($activationRequired || $manualModeration) ? 'pending' : 'active',
            'auth_provider' => 'local',
            'birth_year' => $birthYear,
            'email_verify_token' => $token,
            'preferred_theme' => $preferredTheme !== '' ? $preferredTheme : null,
            'ip_address' => $ip,
            'registered_at' => date('Y-m-d H:i:s')
        ]);
        if (!empty($this->app->getConfig('security_full_audit'))) {
            security_log_action('registration_created', ['username' => $username, 'email' => $email]);
        }

        if ($activationRequired && $token !== null) {
            if ($this->sendVerificationEmail($email, $name, $token)) {
                $this->flash('success', 'Регистрация успешна. Проверьте почту и подтвердите email.');
            } else {
                $this->flash('error', 'Не удалось отправить email. Ссылка активации: ' . url('verify-email', ['token' => $token]));
            }
        } else {
            $this->flash('success', 'Регистрация успешна. Теперь вы можете войти.');
        }

        if (!$activationRequired) {
            $this->notifyAdminAboutRegistration($email, $name, $username);
            if ($manualModeration) {
                $this->flash('success', 'Заявка на регистрацию отправлена. Аккаунт будет активирован после проверки администратором.');
            }
        }

        unset($_SESSION['register_agreement_accepted'], $_SESSION['register_old']);
        $this->redirect(url('login'));
    }


    private function getAntiSpamQuestion(string $scope): ?array
    {
        $service = $this->app->getService('anti_spam');
        if (!($service instanceof \Enix\Services\AntiSpamService)) {
            return null;
        }

        return $service->getQuestionForScope($scope);
    }

    private function validateAntiSpamAnswer(string $scope): array
    {
        $service = $this->app->getService('anti_spam');
        if (!($service instanceof \Enix\Services\AntiSpamService)) {
            return ['ok' => true, 'error' => ''];
        }

        return $service->validateAnswer(
            $scope,
            (int)post('anti_spam_question_id', 0),
            trim((string)post('anti_spam_answer', ''))
        );
    }
    private function getUserAgreementText(): string
    {
        $agreementPath = ROOT_DIR . '/templates/default/user_agreement.php';
        if (is_file($agreementPath)) {
            $text = require $agreementPath;
            if (is_string($text) && trim($text) !== '') {
                return $text;
            }
        }

        return "Пользовательское соглашение временно недоступно. Повторите попытку позже.";
    }
    public function verifyEmailAction(): void
    {
        $this->ensureUserAuthSchema();

        $token = trim((string)get('token', ''));
        if ($token === '') {
            $this->flash('error', 'Некорректная ссылка подтверждения');
            $this->redirect(url('login'));
        }

        $user = $this->db->findOne('users', ['email_verify_token' => $token]);
        if (!$user) {
            $this->flash('error', 'Ссылка подтверждения недействительна или устарела');
            $this->redirect(url('login'));
        }

        $this->db->update('users', [
            'status' => 'active',
            'email_verified_at' => date('Y-m-d H:i:s'),
            'email_verify_token' => null
        ], ['id' => $user['id']]);

        $this->flash('success', 'Email успешно подтверждён. Теперь можно войти.');
        $this->redirect(url('login'));
    }

    public function oauthAction(): void
    {
        if ($this->getCurrentUser()) {
            $this->redirect(url('/'));
        }

        $provider = $this->normalizeProvider((string)$this->param('provider', ''));
        if ($provider === '') {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_start_invalid_provider', []);
            }
            $this->flash('error', 'Неизвестный провайдер авторизации');
            $this->redirect(url('login'));
        }

        if ($provider === 'telegram') {
            $this->startTelegramAuth();
            return;
        }

        $cfg = $this->getProviderConfig($provider);
        if (empty($cfg['enabled'])) {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_start_disabled', ['provider' => $provider]);
            }
            $this->flash('error', 'Выбранный провайдер авторизации отключён.');
            $this->redirect(url('login'));
        }
        if (($cfg['client_id'] ?? '') === '' || ($cfg['client_secret'] ?? '') === '') {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_start_misconfigured', ['provider' => $provider]);
            }
            $this->flash('error', 'Провайдер ' . strtoupper($provider) . ' не настроен в config.php');
            $this->redirect(url('login'));
        }

        $state = bin2hex(random_bytes(16));
        $_SESSION['oauth_state_' . $provider] = $state;
        $redirectUri = $this->getProviderRedirectUri($provider, $cfg);
        $authUrl = $this->buildProviderAuthUrl($provider, $cfg, $redirectUri, $state);

        if ($authUrl === null) {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_start_build_failed', ['provider' => $provider]);
            }
            $this->flash('error', 'Не удалось сформировать URL авторизации');
            $this->redirect(url('login'));
        }

        if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
            security_log_action('oauth_start', ['provider' => $provider]);
        }

        $this->redirect($authUrl);
    }

    public function oauthCallbackAction(): void
    {
        $provider = $this->normalizeProvider((string)$this->param('provider', ''));
        if ($provider === '') {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_invalid_provider', []);
            }
            $this->flash('error', 'Неизвестный провайдер авторизации');
            $this->redirect(url('login'));
        }

        if ($provider === 'telegram') {
            $this->handleTelegramCallback();
            return;
        }

        $cfg = $this->getProviderConfig($provider);
        if (empty($cfg['enabled'])) {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_disabled', ['provider' => $provider]);
            }
            $this->flash('error', 'Выбранный провайдер авторизации отключён.');
            $this->redirect(url('login'));
        }
        $state = (string)get('state', '');
        $expected = (string)($_SESSION['oauth_state_' . $provider] ?? '');
        unset($_SESSION['oauth_state_' . $provider]);

        if ($state === '' || $expected === '' || !hash_equals($expected, $state)) {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_invalid_state', ['provider' => $provider]);
            }
            $this->flash('error', 'Неверный state OAuth');
            $this->redirect(url('login'));
        }

        $code = trim((string)get('code', ''));
        if ($code === '') {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_missing_code', ['provider' => $provider]);
            }
            $this->flash('error', 'Код авторизации не получен');
            $this->redirect(url('login'));
        }

        $redirectUri = $this->getProviderRedirectUri($provider, $cfg);
        $token = $this->fetchProviderAccessToken($provider, $cfg, $code, $redirectUri);
        if ($token === '') {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_token_failed', ['provider' => $provider]);
            }
            $this->flash('error', 'Не удалось получить токен доступа');
            $this->redirect(url('login'));
        }

        $profile = $this->fetchProviderProfile($provider, $token);
        if (($profile['provider_id'] ?? '') === '') {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_profile_failed', ['provider' => $provider]);
            }
            $this->flash('error', 'Не удалось получить профиль пользователя');
            $this->redirect(url('login'));
        }

        $user = $this->loginOrCreateSocialUser($provider, $profile);
        if (!$user) {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_user_failed', ['provider' => $provider, 'provider_id' => (string)($profile['provider_id'] ?? '')]);
            }
            $this->flash('error', 'Ошибка создания пользователя через соцсеть');
            $this->redirect(url('login'));
        }

        if (!$this->ensureAccountSlotAvailable($user)) {
            $this->redirect(url('login'));
        }

        $this->createSession($user);
        $this->syncAdminSessionForPrivilegedUser($user);

        $this->db->update('users', [
            'last_login' => date('Y-m-d H:i:s'),
            'last_seen_at' => date('Y-m-d H:i:s'),
            'ip_address' => get_user_ip()
        ], ['id' => $user['id']]);

        if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
            security_log_action('oauth_callback_success', [
                'provider' => $provider,
                'user_id' => (int)$user['id'],
            ]);
        }

        $this->flash('success', 'Вход через ' . strtoupper($provider) . ' выполнен');
        $returnUrl = $this->consumePostLoginReturnUrl();
        $this->redirect($returnUrl);
    }

    private function startTelegramAuth(): void
    {
        $cfg = $this->getProviderConfig('telegram');
        $botName = trim((string)($cfg['bot_username'] ?? ''));
        if ($botName === '') {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_start_misconfigured', ['provider' => 'telegram']);
            }
            $this->flash('error', 'Telegram авторизация не настроена (bot_username)');
            $this->redirect(url('login'));
        }

        $callbackUrl = $this->getProviderRedirectUri('telegram', $cfg);
        if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
            security_log_action('oauth_start', ['provider' => 'telegram']);
        }
        $this->setMeta(['title' => 'Авторизация через Telegram']);
        $this->render('auth_telegram', [
            'flash' => $this->getFlash(),
            'bot_username' => $botName,
            'callback_url' => $callbackUrl
        ]);
    }

    private function handleTelegramCallback(): void
    {
        $cfg = $this->getProviderConfig('telegram');
        $botToken = trim((string)($cfg['bot_token'] ?? ''));
        if ($botToken === '') {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_misconfigured', ['provider' => 'telegram']);
            }
            $this->flash('error', 'Telegram авторизация не настроена (bot_token)');
            $this->redirect(url('login'));
        }

        $payload = $_GET;
        if (!is_array($payload) || empty($payload['id']) || empty($payload['hash'])) {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_invalid_payload', ['provider' => 'telegram']);
            }
            $this->flash('error', 'Некорректный ответ Telegram');
            $this->redirect(url('login'));
        }

        $hash = (string)$payload['hash'];
        unset($payload['hash']);
        ksort($payload);

        $parts = [];
        foreach ($payload as $key => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            $parts[] = $key . '=' . $value;
        }

        $checkString = implode("\n", $parts);
        $secret = hash('sha256', $botToken, true);
        $checkHash = hash_hmac('sha256', $checkString, $secret);
        if (!hash_equals($checkHash, $hash)) {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_invalid_signature', ['provider' => 'telegram']);
            }
            $this->flash('error', 'Проверка Telegram подписи не пройдена');
            $this->redirect(url('login'));
        }

        $authDate = (int)($payload['auth_date'] ?? 0);
        if ($authDate > 0 && (time() - $authDate) > 86400) {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_expired', ['provider' => 'telegram']);
            }
            $this->flash('error', 'Telegram авторизация устарела, повторите вход');
            $this->redirect(url('login'));
        }

        $profile = [
            'provider_id' => (string)$payload['id'],
            'email' => '',
            'username' => trim((string)($payload['username'] ?? '')),
            'name' => trim((string)(($payload['first_name'] ?? '') . ' ' . ($payload['last_name'] ?? ''))),
            'avatar' => trim((string)($payload['photo_url'] ?? ''))
        ];

        $user = $this->loginOrCreateSocialUser('telegram', $profile);
        if (!$user) {
            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('oauth_callback_user_failed', ['provider' => 'telegram', 'provider_id' => (string)$payload['id']]);
            }
            $this->flash('error', 'Не удалось создать пользователя Telegram');
            $this->redirect(url('login'));
        }

        if (!$this->ensureAccountSlotAvailable($user)) {
            $this->redirect(url('login'));
        }

        $this->createSession($user);
        $this->syncAdminSessionForPrivilegedUser($user);
        $this->db->update('users', [
            'last_login' => date('Y-m-d H:i:s'),
            'last_seen_at' => date('Y-m-d H:i:s'),
            'ip_address' => get_user_ip()
        ], ['id' => $user['id']]);

        if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
            security_log_action('oauth_callback_success', [
                'provider' => 'telegram',
                'user_id' => (int)$user['id'],
            ]);
        }

        $this->flash('success', 'Вход через Telegram выполнен');
        $returnUrl = $this->consumePostLoginReturnUrl();
        $this->redirect($returnUrl);
    }

    private function loginOrCreateSocialUser(string $provider, array $profile): ?array
    {
        $this->ensureUserAuthSchema();

        $providerId = trim((string)($profile['provider_id'] ?? ''));
        if ($providerId === '') {
            return null;
        }

        $user = $this->db->findOne('users', [
            'auth_provider' => $provider,
            'auth_provider_id' => $providerId
        ]);
        if (!$user) {
            $email = trim((string)($profile['email'] ?? ''));
            if ($email !== '') {
                $user = $this->db->findOne('users', ['email' => $email]);
            }
        }

        if ($user) {
            $update = [
                'auth_provider' => $provider,
                'auth_provider_id' => $providerId,
                'social_avatar' => trim((string)($profile['avatar'] ?? '')),
                'email_verified_at' => date('Y-m-d H:i:s'),
                'status' => 'active'
            ];

            if (!empty($profile['name'])) {
                $update['name'] = trim((string)$profile['name']);
            }
            if (($user['avatar'] ?? '') === '' && ($update['social_avatar'] ?? '') !== '') {
                $update['avatar'] = $update['social_avatar'];
            }

            $this->db->update('users', $update, ['id' => $user['id']]);
            return $this->db->findOne('users', ['id' => $user['id']]);
        }

        $username = $this->buildUniqueUsername((string)($profile['username'] ?? ''), $provider, $providerId);
        $email = trim((string)($profile['email'] ?? ''));
        if ($email === '') {
            $email = $provider . '_' . $providerId . '@social.local';
        }
        $name = trim((string)($profile['name'] ?? ''));
        if ($name === '') {
            $name = $username;
        }

        $userId = $this->db->insert('users', [
            'name' => $name,
            'email' => $email,
            'username' => $username,
            'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            'group_id' => (int)$this->app->getConfig('default_user_group', 4),
            'status' => 'active',
            'auth_provider' => $provider,
            'auth_provider_id' => $providerId,
            'social_avatar' => trim((string)($profile['avatar'] ?? '')),
            'avatar' => trim((string)($profile['avatar'] ?? '')),
            'email_verified_at' => date('Y-m-d H:i:s'),
            'ip_address' => get_user_ip(),
            'registered_at' => date('Y-m-d H:i:s')
        ]);

        return $this->db->findOne('users', ['id' => $userId]);
    }

    private function buildUniqueUsername(string $preferred, string $provider, string $providerId): string
    {
        $preferred = trim($preferred);
        if ($preferred !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $preferred)) {
            $base = $preferred;
        } else {
            $base = $provider . '_' . preg_replace('/[^0-9a-z]/i', '', $providerId);
        }
        if ($base === '') {
            $base = $provider . '_user';
        }

        $base = mb_substr($base, 0, 30);
        $candidate = $base;
        $suffix = 1;
        while ($this->db->findOne('users', ['username' => $candidate])) {
            $candidate = mb_substr($base, 0, max(1, 30 - mb_strlen((string)$suffix) - 1)) . '_' . $suffix;
            $suffix++;
        }
        return $candidate;
    }

    private function getProviderConfig(string $provider): array
    {
        $all = (array)$this->app->getConfig('oauth', []);
        $cfg = (array)($all[$provider] ?? []);
        $cfg['enabled'] = !empty($cfg['enabled']);
        if (!isset($cfg['redirect_uri']) || trim((string)$cfg['redirect_uri']) === '') {
            $cfg['redirect_uri'] = url('auth/' . $provider . '/callback');
        }
        return $cfg;
    }

    private function getProviderRedirectUri(string $provider, array $cfg): string
    {
        $value = trim((string)($cfg['redirect_uri'] ?? ''));
        if ($value !== '') {
            return $value;
        }
        return url('auth/' . $provider . '/callback');
    }

    private function buildProviderAuthUrl(string $provider, array $cfg, string $redirectUri, string $state): ?string
    {
        $clientId = trim((string)($cfg['client_id'] ?? ''));
        if ($clientId === '') {
            return null;
        }

        return match ($provider) {
            'vk' => 'https://oauth.vk.com/authorize?' . http_build_query(['client_id' => $clientId,'redirect_uri' => $redirectUri,'display' => 'page','scope' => 'email','response_type' => 'code','state' => $state,'v' => '5.199']),
            'google' => 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(['client_id' => $clientId,'redirect_uri' => $redirectUri,'response_type' => 'code','scope' => 'openid email profile','access_type' => 'online','include_granted_scopes' => 'true','state' => $state,'prompt' => 'select_account']),
            'yandex' => 'https://oauth.yandex.ru/authorize?' . http_build_query(['response_type' => 'code','client_id' => $clientId,'redirect_uri' => $redirectUri,'state' => $state]),
            'facebook' => 'https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query(['client_id' => $clientId,'redirect_uri' => $redirectUri,'state' => $state,'scope' => 'email,public_profile','response_type' => 'code']),
            'mailru' => 'https://oauth.mail.ru/login?' . http_build_query(['client_id' => $clientId,'response_type' => 'code','redirect_uri' => $redirectUri,'state' => $state]),
            'ok' => 'https://connect.ok.ru/oauth/authorize?' . http_build_query(['client_id' => $clientId,'response_type' => 'code','scope' => 'VALUABLE_ACCESS;GET_EMAIL','redirect_uri' => $redirectUri,'state' => $state]),
            default => null,
        };
    }

    private function fetchProviderAccessToken(string $provider, array $cfg, string $code, string $redirectUri): string
    {
        $clientId = (string)($cfg['client_id'] ?? '');
        $clientSecret = (string)($cfg['client_secret'] ?? '');
        if ($clientId === '' || $clientSecret === '') {
            return '';
        }
        if ($provider === 'vk') {
            $resp = $this->httpRequest('https://oauth.vk.com/access_token?' . http_build_query(['client_id' => $clientId, 'client_secret' => $clientSecret, 'redirect_uri' => $redirectUri, 'code' => $code]));
            $json = $resp['json'] ?? null;
            if (!is_array($json) || empty($json['access_token'])) { return ''; }
            $_SESSION['oauth_vk_email'] = (string)($json['email'] ?? '');
            return (string)$json['access_token'];
        }
        if ($provider === 'google') {
            $resp = $this->httpRequest('https://oauth2.googleapis.com/token', 'POST', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['code' => $code, 'client_id' => $clientId, 'client_secret' => $clientSecret, 'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code']));
            $json = $resp['json'] ?? null;
            return is_array($json) && !empty($json['access_token']) ? (string)$json['access_token'] : '';
        }
        if ($provider === 'yandex') {
            $resp = $this->httpRequest('https://oauth.yandex.ru/token', 'POST', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $clientId, 'client_secret' => $clientSecret]));
            $json = $resp['json'] ?? null;
            return is_array($json) && !empty($json['access_token']) ? (string)$json['access_token'] : '';
        }
        if ($provider === 'facebook') {
            $resp = $this->httpRequest('https://graph.facebook.com/v19.0/oauth/access_token?' . http_build_query(['client_id' => $clientId, 'client_secret' => $clientSecret, 'redirect_uri' => $redirectUri, 'code' => $code]));
            $json = $resp['json'] ?? null;
            return is_array($json) && !empty($json['access_token']) ? (string)$json['access_token'] : '';
        }
        if ($provider === 'mailru') {
            $resp = $this->httpRequest('https://oauth.mail.ru/token', 'POST', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['grant_type' => 'authorization_code', 'client_id' => $clientId, 'client_secret' => $clientSecret, 'code' => $code, 'redirect_uri' => $redirectUri]));
            $json = $resp['json'] ?? null;
            if (!is_array($json) || empty($json['access_token'])) { return ''; }
            $_SESSION['oauth_mailru_vid'] = (string)($json['x_mailru_vid'] ?? '');
            return (string)$json['access_token'];
        }
        if ($provider === 'ok') {
            $resp = $this->httpRequest('https://api.ok.ru/oauth/token.do', 'POST', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['code' => $code, 'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code', 'client_id' => $clientId, 'client_secret' => $clientSecret]));
            $json = $resp['json'] ?? null;
            return is_array($json) && !empty($json['access_token']) ? (string)$json['access_token'] : '';
        }
        return '';
    }

    private function fetchProviderProfile(string $provider, string $token): array
    {
        if ($provider === 'vk') {
            $resp = $this->httpRequest('https://api.vk.com/method/users.get?' . http_build_query(['fields' => 'photo_200,screen_name', 'access_token' => $token, 'v' => '5.199']));
            $json = $resp['json'] ?? [];
            $user = $json['response'][0] ?? [];
            return ['provider_id' => (string)($user['id'] ?? ''), 'email' => (string)($_SESSION['oauth_vk_email'] ?? ''), 'username' => (string)($user['screen_name'] ?? ''), 'name' => trim((string)(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))), 'avatar' => (string)($user['photo_200'] ?? '')];
        }
        if ($provider === 'google') {
            $resp = $this->httpRequest('https://www.googleapis.com/oauth2/v3/userinfo', 'GET', ['Authorization: Bearer ' . $token]);
            $json = $resp['json'] ?? [];
            return ['provider_id' => (string)($json['sub'] ?? ''), 'email' => (string)($json['email'] ?? ''), 'username' => (string)($json['given_name'] ?? ''), 'name' => (string)($json['name'] ?? ''), 'avatar' => (string)($json['picture'] ?? '')];
        }
        if ($provider === 'yandex') {
            $resp = $this->httpRequest('https://login.yandex.ru/info?format=json', 'GET', ['Authorization: OAuth ' . $token]);
            $json = $resp['json'] ?? [];
            $avatarId = (string)($json['default_avatar_id'] ?? '');
            $avatar = $avatarId !== '' ? ('https://avatars.yandex.net/get-yapic/' . $avatarId . '/islands-200') : '';
            return ['provider_id' => (string)($json['id'] ?? ''), 'email' => (string)($json['default_email'] ?? ''), 'username' => (string)($json['login'] ?? ''), 'name' => trim((string)($json['real_name'] ?? $json['display_name'] ?? '')), 'avatar' => $avatar];
        }
        if ($provider === 'facebook') {
            $resp = $this->httpRequest('https://graph.facebook.com/me?' . http_build_query(['fields' => 'id,name,email,picture.width(200).height(200)', 'access_token' => $token]));
            $json = $resp['json'] ?? [];
            return ['provider_id' => (string)($json['id'] ?? ''), 'email' => (string)($json['email'] ?? ''), 'username' => slugify((string)($json['name'] ?? 'facebook_user')), 'name' => (string)($json['name'] ?? ''), 'avatar' => (string)($json['picture']['data']['url'] ?? '')];
        }
        if ($provider === 'mailru') {
            $cfg = $this->getProviderConfig('mailru');
            $clientId = (string)($cfg['client_id'] ?? '');
            $clientSecret = (string)($cfg['client_secret'] ?? '');
            $sig = md5('app_id=' . $clientId . 'method=users.getInfosession_key=' . $token . $clientSecret);
            $resp = $this->httpRequest('https://www.appsmail.ru/platform/api?' . http_build_query(['method' => 'users.getInfo', 'app_id' => $clientId, 'session_key' => $token, 'sig' => $sig]));
            $json = $resp['json'] ?? [];
            $user = is_array($json) && isset($json[0]) && is_array($json[0]) ? $json[0] : [];
            return ['provider_id' => (string)(($user['uid'] ?? '') ?: ($_SESSION['oauth_mailru_vid'] ?? '')), 'email' => (string)($user['email'] ?? ''), 'username' => (string)($user['nick'] ?? $user['name'] ?? ''), 'name' => (string)($user['name'] ?? ''), 'avatar' => (string)($user['pic_180'] ?? $user['pic_big'] ?? '')];
        }
        if ($provider === 'ok') {
            $cfg = $this->getProviderConfig('ok');
            $appKey = (string)($cfg['app_key'] ?? '');
            $clientSecret = (string)($cfg['client_secret'] ?? '');
            $sessionSecret = md5($token . $clientSecret);
            $sig = md5('application_key=' . $appKey . 'fields=uid,name,email,pic_2method=users.getCurrentUser' . $sessionSecret);
            $resp = $this->httpRequest('https://api.ok.ru/fb.do?' . http_build_query(['method' => 'users.getCurrentUser', 'application_key' => $appKey, 'fields' => 'uid,name,email,pic_2', 'access_token' => $token, 'sig' => $sig]));
            $json = $resp['json'] ?? [];
            return ['provider_id' => (string)($json['uid'] ?? ''), 'email' => (string)($json['email'] ?? ''), 'username' => slugify((string)($json['name'] ?? 'ok_user')), 'name' => (string)($json['name'] ?? ''), 'avatar' => (string)($json['pic_2'] ?? '')];
        }
        return [];
    }

    private function httpRequest(string $url, string $method = 'GET', array $headers = [], string $body = ''): array
    {
        $method = strtoupper($method);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            if (!empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            if ($method !== 'GET') {
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $raw = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $json = is_string($raw) ? json_decode($raw, true) : null;
            return ['status' => $status, 'body' => is_string($raw) ? $raw : '', 'json' => is_array($json) ? $json : null];
        }

        $opts = [
            'http' => [
                'method' => $method,
                'ignore_errors' => true,
                'timeout' => 20,
                'header' => implode("\r\n", $headers)
            ]
        ];
        if ($method !== 'GET') {
            $opts['http']['content'] = $body;
        }

        $raw = @file_get_contents($url, false, stream_context_create($opts));
        $status = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $status = (int)$m[1];
        }
        $json = is_string($raw) ? json_decode($raw, true) : null;
        return ['status' => $status, 'body' => is_string($raw) ? $raw : '', 'json' => is_array($json) ? $json : null];
    }

    private function normalizeProvider(string $provider): string
    {
        $provider = mb_strtolower(trim($provider));
        if (in_array($provider, ['vk', 'google', 'yandex', 'telegram', 'facebook', 'mailru', 'ok'], true)) {
            return $provider;
        }
        if ($provider === 'g') { return 'google'; }
        if (in_array($provider, ['ya', 'y'], true)) { return 'yandex'; }
        if (in_array($provider, ['tg', 'telegram_login'], true)) { return 'telegram'; }
        if (in_array($provider, ['fb', 'facebook_login'], true)) { return 'facebook'; }
        if (in_array($provider, ['mail', 'mail_ru', 'mail-ru'], true)) { return 'mailru'; }
        if (in_array($provider, ['odnoklassniki'], true)) { return 'ok'; }
        return '';
    }

    private function sendVerificationEmail(string $email, string $name, string $token): bool
    {
        $verifyUrl = url('verify-email', ['token' => $token]);
        $siteName = (string)$this->app->getConfig('site_title', 'Enix Platform');

        $subject = 'Подтверждение email на сайте ' . $siteName;
        $body = "Здравствуйте, {$name}!\n\n";
        $body .= "Для активации аккаунта перейдите по ссылке:\n{$verifyUrl}\n\n";
        $body .= "Если вы не регистрировались, просто проигнорируйте это письмо.\n";

        $mail = $this->app->getService('mail');
        if (is_object($mail) && method_exists($mail, 'send')) {
            $result = $mail->send([
                'to' => $email,
                'subject' => $subject,
                'body' => $body,
                'is_html' => false,
            ]);
            return !empty($result['success']);
        }

        return false;
    }

    private function ensureUserAuthSchema(): void
    {
        if ($this->userSchemaChecked || $this->db->getType() !== 'mysql') {
            $this->userSchemaChecked = true;
            return;
        }

        try {
            $columns = [];
            $result = $this->db->query("SHOW COLUMNS FROM {users}");
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                while ($row = $result->fetch_assoc()) {
                    $columns[(string)($row['Field'] ?? '')] = true;
                }
            }

            $alters = [];
            if (!isset($columns['last_seen_at'])) {
                $alters[] = "ADD COLUMN last_seen_at DATETIME NULL";
            }
            if (!isset($columns['birth_year'])) {
                $alters[] = "ADD COLUMN birth_year INT NULL";
            }
            if (!isset($columns['auth_provider'])) {
                $alters[] = "ADD COLUMN auth_provider VARCHAR(32) NULL";
            }
            if (!isset($columns['auth_provider_id'])) {
                $alters[] = "ADD COLUMN auth_provider_id VARCHAR(191) NULL";
            }
            if (!isset($columns['social_avatar'])) {
                $alters[] = "ADD COLUMN social_avatar VARCHAR(500) NULL";
            }
            if (!isset($columns['email_verify_token'])) {
                $alters[] = "ADD COLUMN email_verify_token VARCHAR(128) NULL";
            }
            if (!isset($columns['email_verified_at'])) {
                $alters[] = "ADD COLUMN email_verified_at DATETIME NULL";
            }
            if (!isset($columns['preferred_theme'])) {
                $alters[] = "ADD COLUMN preferred_theme VARCHAR(120) NULL";
            }
            if (!isset($columns['ban_reason'])) {
                $alters[] = "ADD COLUMN ban_reason VARCHAR(500) NULL";
            }
            if (!isset($columns['ban_expires_at'])) {
                $alters[] = "ADD COLUMN ban_expires_at DATETIME NULL";
            }

            foreach ($alters as $sql) {
                $this->db->query("ALTER TABLE {users} " . $sql);
            }
        } catch (\Throwable $e) {
            log_message('Auth schema sync error: ' . $e->getMessage(), 'error');
        } finally {
            $this->userSchemaChecked = true;
        }
    }

    private function buildRememberedAccounts(?array $currentUser = null): array
    {
        if (!$this->isMultiAccountSwitchEnabled()) {
            unset($_SESSION['auth_accounts']);
            return [];
        }

        if ($currentUser) {
            $this->rememberAccount($currentUser);
        }

        $accounts = (array)($_SESSION['auth_accounts'] ?? []);
        $result = [];
        foreach ($accounts as $userId => $known) {
            $userId = (int)$userId;
            if ($userId <= 0 || !is_array($known)) {
                unset($_SESSION['auth_accounts'][$userId]);
                continue;
            }

            $user = $this->db->findOne('users', ['id' => $userId]);
            if (!$this->isSwitchableAccount($user, $known)) {
                unset($_SESSION['auth_accounts'][$userId]);
                continue;
            }

            $result[] = $this->formatAccountForChooser($user, $currentUser);
        }

        usort($result, static function (array $a, array $b): int {
            if (!empty($a['is_current']) !== !empty($b['is_current'])) {
                return !empty($a['is_current']) ? -1 : 1;
            }
            return strcasecmp((string)$a['name'], (string)$b['name']);
        });

        return $result;
    }

    private function rememberAccount(array $user): void
    {
        if (!$this->isMultiAccountSwitchEnabled()) {
            unset($_SESSION['auth_accounts']);
            return;
        }

        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        $accounts = (array)($_SESSION['auth_accounts'] ?? []);
        $accounts[$userId] = [
            'id' => $userId,
            'stamp' => $this->accountSessionStamp($user),
            'added_at' => time(),
        ];

        uasort($accounts, static fn(array $a, array $b): int => (int)($b['added_at'] ?? 0) <=> (int)($a['added_at'] ?? 0));
        $_SESSION['auth_accounts'] = array_slice($accounts, 0, self::MULTI_ACCOUNT_LIMIT, true);
    }

    private function ensureAccountSlotAvailable(array $user): bool
    {
        if (!$this->isMultiAccountSwitchEnabled()) {
            unset($_SESSION['auth_accounts']);
            return true;
        }

        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return true;
        }

        $accounts = (array)($_SESSION['auth_accounts'] ?? []);
        $validAccounts = [];
        foreach ($accounts as $knownId => $known) {
            $knownId = (int)$knownId;
            if ($knownId <= 0 || !is_array($known)) {
                continue;
            }
            $knownUser = $this->db->findOne('users', ['id' => $knownId]);
            if ($this->isSwitchableAccount($knownUser, $known)) {
                $validAccounts[$knownId] = $known;
            }
        }
        $_SESSION['auth_accounts'] = $validAccounts;

        if (isset($validAccounts[$userId]) || count($validAccounts) < self::MULTI_ACCOUNT_LIMIT) {
            return true;
        }

        $this->flash('error', 'Лимит быстрого переключения: не более ' . self::MULTI_ACCOUNT_LIMIT . ' аккаунтов в одной сессии. Выйдите из всех аккаунтов или используйте другой браузер.');
        return false;
    }

    private function isMultiAccountSwitchEnabled(): bool
    {
        return !array_key_exists('users_multi_account_switch_enabled', $this->app->getConfig())
            || !empty($this->app->getConfig('users_multi_account_switch_enabled'));
    }

    private function isSwitchableAccount(?array $user, array $known): bool
    {
        if (!$user || (string)($user['status'] ?? '') !== 'active') {
            return false;
        }

        $knownStamp = (string)($known['stamp'] ?? '');
        return $knownStamp !== '' && hash_equals($knownStamp, $this->accountSessionStamp($user));
    }

    private function accountSessionStamp(array $user): string
    {
        return hash('sha256', implode('|', [
            (int)($user['id'] ?? 0),
            (string)($user['password'] ?? ''),
            (string)($user['email'] ?? ''),
            (string)($user['status'] ?? ''),
        ]));
    }

    private function formatAccountForChooser(array $user, ?array $currentUser): array
    {
        $name = trim((string)($user['name'] ?? $user['username'] ?? ''));
        if ($name === '') {
            $name = 'Пользователь';
        }

        $avatar = trim((string)($user['avatar'] ?? ''));
        if ($avatar === '' && !empty($user['social_avatar'])) {
            $avatar = trim((string)$user['social_avatar']);
        }

        return [
            'id' => (int)($user['id'] ?? 0),
            'name' => $name,
            'username' => (string)($user['username'] ?? ''),
            'email' => (string)($user['email'] ?? ''),
            'avatar' => $avatar,
            'group_id' => (int)($user['group_id'] ?? 999),
            'is_current' => $currentUser && (int)($currentUser['id'] ?? 0) === (int)($user['id'] ?? 0),
        ];
    }

    private function createSession(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_hash'] = md5(($user['password'] ?? '') . ($user['email'] ?? ''));
        $_SESSION['session_last_activity'] = time();
        $_SESSION['session_ip_lock'] = get_user_ip();
        $_SESSION['session_install_id'] = (string)$this->app->getConfig('install_id', '');
        $this->rememberAccount($user);
    }

    private function syncAdminSessionForPrivilegedUser(array $user): void
    {
        $groupId = (int)($user['group_id'] ?? 999);
        if ($groupId <= 3) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_session_last_activity'] = time();
            $_SESSION['admin_ip_lock'] = get_user_ip();
            $_SESSION['admin_hash'] = md5((string)($user['password'] ?? '') . (string)($user['email'] ?? ''));
            $_SESSION['admin_install_id'] = (string)$this->app->getConfig('install_id', '');
            $_SESSION['admin_user'] = [
                'id' => (int)($user['id'] ?? 0),
                'name' => (string)($user['name'] ?? ''),
                'username' => (string)($user['username'] ?? ''),
                'email' => (string)($user['email'] ?? ''),
                'group_id' => $groupId,
                'avatar' => $user['avatar'] ?? ($user['social_avatar'] ?? null)
            ];
            return;
        }
        unset($_SESSION['admin_logged_in'], $_SESSION['admin_user']);
    }

    private function recordFailedAttempt(string $ip, string $username = ''): void
    {
        $this->db->insert('login_attempts', [
            'ip_address' => $ip,
            'username' => $username !== '' ? $username : null,
            'success' => 0,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }

    private function getRecentFailedAttempts(string $ip, int $lockoutTime): int
    {
        $lockoutTime = max(60, $lockoutTime);
        if ($this->db->getType() === 'mysql') {
            $result = $this->db->query(
                "SELECT COUNT(*) AS cnt FROM {login_attempts} WHERE ip_address = ? AND success = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL {$lockoutTime} SECOND)",
                [$ip]
            );
            $row = is_object($result) && method_exists($result, 'fetch_assoc') ? $result->fetch_assoc() : null;
            return (int)($row['cnt'] ?? 0);
        }

        $rows = $this->db->findAll('login_attempts', ['ip_address' => $ip, 'success' => 0], ['limit' => 500, 'order' => 'attempted_at DESC']);
        $threshold = time() - $lockoutTime;
        $count = 0;
        foreach ($rows as $row) {
            $ts = strtotime((string)($row['attempted_at'] ?? '')) ?: 0;
            if ($ts >= $threshold) {
                $count++;
            }
        }

        return $count;
    }

    private function getRemainingLockoutSeconds(string $ip, int $lockoutTime): int
    {
        $lockoutTime = max(60, $lockoutTime);
        if ($this->db->getType() === 'mysql') {
            $result = $this->db->query(
                "SELECT attempted_at FROM {login_attempts} WHERE ip_address = ? AND success = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL {$lockoutTime} SECOND) ORDER BY attempted_at DESC LIMIT 1",
                [$ip]
            );
            $row = is_object($result) && method_exists($result, 'fetch_assoc') ? $result->fetch_assoc() : null;
            $ts = strtotime((string)($row['attempted_at'] ?? '')) ?: 0;
            return $ts > 0 ? max(0, ($ts + $lockoutTime) - time()) : 0;
        }

        $rows = $this->db->findAll('login_attempts', ['ip_address' => $ip, 'success' => 0], ['limit' => 1, 'order' => 'attempted_at DESC']);
        $row = $rows[0] ?? [];
        $ts = strtotime((string)($row['attempted_at'] ?? '')) ?: 0;
        return $ts > 0 ? max(0, ($ts + $lockoutTime) - time()) : 0;
    }

    private function clearFailedAttempts(string $ip, string $username = ''): void
    {
        // Only forget failures for the account that actually authenticated; failures against other
        // accounts from the same IP must keep counting toward the IP lockout.
        if ($username === '') {
            return;
        }
        $this->db->delete('login_attempts', ['ip_address' => $ip, 'username' => $username]);
    }

    private function getRegistrationMode(): string
    {
        $mode = strtolower(trim((string)$this->app->getConfig('registration_mode', '')));
        if (in_array($mode, ['open', 'email', 'manual'], true)) {
            return $mode;
        }

        return $this->app->getConfig('email_activation', true) ? 'email' : 'open';
    }

    private function countUsersByIp(string $ip): int
    {
        if ($ip === '') {
            return 0;
        }

        if ($this->db->getType() === 'mysql') {
            $result = $this->db->query("SELECT COUNT(*) AS cnt FROM {users} WHERE ip_address = ?", [$ip]);
            $row = is_object($result) && method_exists($result, 'fetch_assoc') ? $result->fetch_assoc() : null;
            return (int)($row['cnt'] ?? 0);
        }

        return $this->db->count('users', ['ip_address' => $ip]);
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

    private function rememberReturnUrlFromRequest(): void
    {
        $redirect = trim((string)($_GET['redirect'] ?? ''));
        if ($redirect === '') {
            return;
        }

        $safe = $this->sanitizeReturnUrl($redirect);
        if ($safe !== '') {
            $_SESSION['return_url'] = $safe;
        }
    }

    private function consumePostLoginReturnUrl(): string
    {
        $raw = (string)($_SESSION['return_url'] ?? '');
        unset($_SESSION['return_url']);

        $safe = $this->sanitizeReturnUrl($raw);
        return $safe !== '' ? $safe : url('/');
    }

    private function sanitizeReturnUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        $siteUrl = rtrim(url('/'), '/');

        if (preg_match('#^https?://#i', $url)) {
            $siteHost = parse_url($siteUrl, PHP_URL_HOST);
            $targetHost = parse_url($url, PHP_URL_HOST);
            if (!$siteHost || !$targetHost || strcasecmp((string)$siteHost, (string)$targetHost) !== 0) {
                return '';
            }
            $path = (string)(parse_url($url, PHP_URL_PATH) ?: '/');
            $query = (string)(parse_url($url, PHP_URL_QUERY) ?: '');
            $url = $path . ($query !== '' ? '?' . $query : '');
        }

        // Block protocol-relative redirects and normalize accidental //login to /login.
        if (str_starts_with($url, '//')) {
            $url = '/' . ltrim($url, '/');
        }

        if ($url[0] !== '/') {
            $url = '/' . ltrim($url, '/');
        }

        $path = '/' . trim((string)(parse_url($url, PHP_URL_PATH) ?: '/'), '/');
        if ($path === '//') {
            $path = '/';
        }
        $pathKey = trim($path, '/');

        // Never return the user back to auth pages after a successful login.
        if ($pathKey === 'login' || $pathKey === 'user/login' || $pathKey === 'register' || str_starts_with($pathKey, 'auth/')) {
            return '';
        }

        $query = (string)(parse_url($url, PHP_URL_QUERY) ?: '');
        return url($path . ($query !== '' ? '?' . $query : ''));
    }

    private function notifyAdminAboutRegistration(string $email, string $name, string $username): void
    {
        if (!$this->app->getConfig('users_notify_admin_on_register', true)) {
            return;
        }

        $adminEmail = trim((string)$this->app->getConfig('admin_email', ''));
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $mail = $this->app->getService('mail');
        if (!is_object($mail) || !method_exists($mail, 'send')) {
            return;
        }

        $siteName = (string)$this->app->getConfig('site_title', 'Enix Platform');
        $body = "Новая регистрация на сайте {$siteName}\n\n";
        $body .= "Имя: {$name}\n";
        $body .= "Логин: {$username}\n";
        $body .= "Email: {$email}\n";
        $body .= "IP: " . get_user_ip() . "\n";

        $mail->send([
            'to' => $adminEmail,
            'subject' => 'Новая регистрация на сайте',
            'body' => $body,
            'is_html' => false,
        ]);
    }
}





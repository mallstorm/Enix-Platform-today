<?php
/**
 * Enix Platform - social auth admin controller.
 */

class SocialController
{
    private $db;
    private array $config;
    private string $dataDir;

    public function __construct($db)
    {
        $this->db = $db;
        $this->dataDir = DATA_DIR;
        $this->config = \Enix\Core\ConfigVault::load($this->dataDir);
    }

    public function index($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        $providers = $this->getProviders();
        $values = (array)($this->config['oauth'] ?? []);
        $providerStates = $this->buildProviderStates($providers, $values);

        return [
            'providers' => $providers,
            'values' => $values,
            'providerStates' => $providerStates,
            'summary' => [
                'total' => count($providers),
                'enabled' => count(array_filter($providerStates, static fn(array $state): bool => !empty($state['enabled']))),
                'ready' => count(array_filter($providerStates, static fn(array $state): bool => !empty($state['ready']))),
                'linked_users' => array_sum(array_map(static fn(array $state): int => (int)($state['linked_users'] ?? 0), $providerStates)),
            ],
        ];
    }

    private function save(): array
    {
        $providers = $this->getProviders();
        $oauth = (array)($this->config['oauth'] ?? []);

        foreach (array_keys($providers) as $key) {
            $posted = (array)($_POST['oauth'][$key] ?? []);
            $redirectUri = trim((string)($posted['redirect_uri'] ?? ''));
            if ($redirectUri !== '' && !filter_var($redirectUri, FILTER_VALIDATE_URL)) {
                header('Location: ?page=social&save_error=' . urlencode('Некорректный Redirect URI для ' . $key));
                exit;
            }

            $oauth[$key] = [
                'enabled' => !empty($posted['enabled']),
                'client_id' => trim((string)($posted['client_id'] ?? '')),
                'client_secret' => trim((string)($posted['client_secret'] ?? '')),
                'redirect_uri' => $redirectUri !== '' ? $redirectUri : $this->buildAppUrl('auth/' . $key . '/callback'),
                'app_key' => trim((string)($posted['app_key'] ?? '')),
                'bot_username' => trim((string)($posted['bot_username'] ?? '')),
                'bot_token' => trim((string)($posted['bot_token'] ?? '')),
            ];
        }

        $newConfig = $this->config;
        $newConfig['oauth'] = $oauth;
        \Enix\Core\ConfigVault::save($newConfig, $this->dataDir);
        if (function_exists('admin_log_action')) {
            admin_log_action([], 'social_oauth_saved', ['providers' => array_keys($providers)]);
        }
        header('Location: ?page=social&saved=1');
        exit;
    }

    private function getProviders(): array
    {
        return [
            'vk' => ['title' => 'VK', 'required' => ['client_id', 'client_secret'], 'notes' => 'OAuth code flow и callback URL сайта.'],
            'google' => ['title' => 'Google', 'required' => ['client_id', 'client_secret'], 'notes' => 'Нужен Web OAuth Client с redirect URI проекта.'],
            'yandex' => ['title' => 'Yandex', 'required' => ['client_id', 'client_secret'], 'notes' => 'Callback URI должен совпадать с настройкой приложения.'],
            'telegram' => ['title' => 'Telegram', 'required' => ['bot_username', 'bot_token'], 'notes' => 'Используется Telegram Login Widget и callback `/auth/telegram/callback`.'],
            'facebook' => ['title' => 'Facebook', 'required' => ['client_id', 'client_secret'], 'notes' => 'Нужны scope email/public_profile и web redirect URI.'],
            'mailru' => ['title' => 'Mail.ru', 'required' => ['client_id', 'client_secret'], 'notes' => 'Client ID используется как app_id Mail.ru.'],
            'ok' => ['title' => 'Одноклассники', 'required' => ['client_id', 'client_secret', 'app_key'], 'notes' => 'Для OK обязателен Public/App Key и redirect URI.'],
        ];
    }

    private function buildProviderStates(array $providers, array $values): array
    {
        $states = [];
        foreach ($providers as $key => $provider) {
            $row = (array)($values[$key] ?? []);
            $required = (array)($provider['required'] ?? []);
            $missing = [];
            foreach ($required as $field) {
                if (trim((string)($row[$field] ?? '')) === '') {
                    $missing[] = $field;
                }
            }

            $recommendedCallback = $this->buildAppUrl('auth/' . $key . '/callback');
            $callback = trim((string)($row['redirect_uri'] ?? ''));
            if ($callback === '') {
                $callback = $recommendedCallback;
            }

            $linkedUsers = 0;
            try {
                $linkedUsers = count((array)$this->db->select('users', ['auth_provider' => $key], 'id ASC'));
            } catch (\Throwable $e) {
                $linkedUsers = 0;
            }

            $states[$key] = [
                'title' => (string)($provider['title'] ?? strtoupper($key)),
                'required' => $required,
                'missing' => $missing,
                'callback_url' => $callback,
                'recommended_callback' => $recommendedCallback,
                'callback_matches' => $callback === $recommendedCallback,
                'enabled' => !empty($row['enabled']),
                'ready' => empty($missing),
                'notes' => (string)($provider['notes'] ?? ''),
                'auth_entry_url' => $this->buildAppUrl('auth/' . $key),
                'linked_users' => $linkedUsers,
            ];
        }

        return $states;
    }

    private function buildAppUrl(string $path): string
    {
        $base = trim((string)($this->config['site_url'] ?? ''));
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
            $base = $scheme . '://' . $host;
        }

        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}

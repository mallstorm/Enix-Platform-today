<?php
/**
 * Enix Platform 2.1.0 — базовые зависимости административных инструментов.
 * Содержит только общую инфраструктуру, не реализует предметные сценарии.
 */
abstract class AdminToolBaseService
{
    protected array $config;
    protected string $configFile;
    protected string $dataDir;
    protected string $rootDir;
    protected ?\Enix\Database\DatabaseInterface $coreDb = null;

    public function __construct($config)
    {
        $this->config = is_array($config) ? $config : [];
        $this->rootDir = dirname(__DIR__, 2);
        $this->dataDir = $this->rootDir . '/data';
        $this->configFile = $this->dataDir . '/config.php';
    }

    protected function getModuleDefinitions(): array {
        return \Enix\Modules\FeatureRegistry::adminTools();
    }

    protected function getModulesForView(): array {
        $definitions = $this->getModuleDefinitions();
        $modulesConfig = (array)($this->config['modules'] ?? []);
        $result = [];

        foreach ($definitions as $key => $definition) {
            $enabledDefault = ($definition['toggleable'] ?? false)
                ? (bool)($definition['enabled_by_default'] ?? false)
                : true;
            $enabled = (bool)($modulesConfig[$key]['enabled'] ?? $enabledDefault);
            $result[] = array_merge($definition, [
                'key' => $key,
                'enabled' => $enabled
            ]);
        }

        return $result;
    }

    protected function isModuleEnabled(string $key): bool {
        $modules = (array)($this->config['modules'] ?? []);
        return (bool)($modules[$key]['enabled'] ?? false);
    }

    protected function toggleModule(string $moduleKey, bool $enabled): array {
        $definitions = $this->getModuleDefinitions();
        if (!isset($definitions[$moduleKey])) {
            return ['success' => false, 'error' => 'Неизвестный модуль.'];
        }

        if (empty($definitions[$moduleKey]['toggleable'])) {
            return ['success' => false, 'error' => 'Этот модуль не поддерживает ручное переключение.'];
        }

        $newConfig = $this->config;
        if (!isset($newConfig['modules']) || !is_array($newConfig['modules'])) {
            $newConfig['modules'] = [];
        }
        if (!isset($newConfig['modules'][$moduleKey]) || !is_array($newConfig['modules'][$moduleKey])) {
            $newConfig['modules'][$moduleKey] = [];
        }

        $newConfig['modules'][$moduleKey]['enabled'] = $enabled;
        $newConfig['modules'][$moduleKey]['updated_at'] = date('Y-m-d H:i:s');

        try {
            \Enix\Core\ConfigVault::save($newConfig, $this->dataDir);
            $this->config = $newConfig;
            $GLOBALS['config'] = $newConfig;
            return ['success' => true];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Не удалось сохранить шифрованный конфиг модулей: ' . $e->getMessage()];
        }
    }

    protected function getCoreDb(): \Enix\Database\DatabaseInterface {
        if ($this->coreDb instanceof \Enix\Database\DatabaseInterface) {
            return $this->coreDb;
        }

        $this->coreDb = \Enix\Database\ActiveDatabaseRegistry::has()
            ? \Enix\Database\ActiveDatabaseRegistry::get()
            : \Enix\Database\DatabaseFactory::create((array)($this->config['database'] ?? []));
        return $this->coreDb;
    }

    protected function marketplaceStorage(): \Enix\Services\Marketplace\MarketplaceStorageService {
        $storage = new \Enix\Services\Marketplace\MarketplaceStorageService($this->getCoreDb(), $this->rootDir);
        $storage->ensureSchema();
        return $storage;
    }

    protected function httpRequest(
        string $url,
        string $method = 'GET',
        array $headers = [],
        ?string $body = null,
        int $timeout = 15
    ): array {
        $method = strtoupper($method);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['success' => false, 'status' => 0, 'body' => '', 'error' => 'Не удалось инициализировать cURL.'];
            }

            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(10, $timeout));
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            if (!empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            if ($body !== null && $body !== '') {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }

            $responseBody = curl_exec($ch);
            $curlError = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($responseBody === false) {
                return ['success' => false, 'status' => $status, 'body' => '', 'error' => $curlError !== '' ? $curlError : 'Ошибка выполнения cURL запроса.'];
            }

            return ['success' => true, 'status' => $status, 'body' => (string)$responseBody, 'error' => ''];
        }

        $headerText = implode("\r\n", $headers);
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => $headerText,
                'content' => $body ?? '',
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ]);

        $responseBody = @file_get_contents($url, false, $context);
        $status = 0;
        $responseHeaders = $http_response_header ?? [];
        if (is_array($responseHeaders) && !empty($responseHeaders[0]) && preg_match('/\s(\d{3})\s/', (string)$responseHeaders[0], $m)) {
            $status = (int)$m[1];
        }

        if ($responseBody === false) {
            return ['success' => false, 'status' => $status, 'body' => '', 'error' => 'Ошибка HTTP-запроса (stream).'];
        }

        return ['success' => true, 'status' => $status, 'body' => (string)$responseBody, 'error' => ''];
    }

    protected function formatBytes(int $bytes): string {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        $kb = $bytes / 1024;
        if ($kb < 1024) {
            return number_format($kb, 1) . ' KB';
        }
        $mb = $kb / 1024;
        return number_format($mb, 2) . ' MB';
    }

    protected function slugify(string $value): string {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9а-яё\s-]/iu', '', $value);
        $value = preg_replace('/\s+/u', '-', $value);
        $value = preg_replace('/-+/u', '-', $value);
        return trim((string)$value, '-');
    }

    protected function savePhpArrayFile(string $path, array $data, string $title): bool {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }

        $content = "<?php\n/**\n * {$title}\n * Дата: " . date('Y-m-d H:i:s') . "\n */\n\nreturn " . var_export($data, true) . ";\n";
        return file_put_contents($path, $content) !== false;
    }

}

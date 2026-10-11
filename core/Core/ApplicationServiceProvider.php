<?php
namespace Enix\Core;

use Enix\Database\DatabaseInterface;
use Enix\Services\AntiSpamService;
use Enix\Services\DatabaseRuntimeNotificationService;
use Enix\Services\MailService;
use Enix\Services\RssWidgetService;
use Enix\Services\TagService;
use Enix\Services\TelegramNotificationService;

/**
 * Собирает штатные сервисы приложения вне HTTP bootstrap-класса.
 * Application остаётся фасадом жизненного цикла, а зависимости core-сервисов
 * централизованы здесь и могут дальше дробиться на профильные providers.
 */
final class ApplicationServiceProvider
{
    private array $config;
    private DatabaseInterface $db;

    public function __construct(array $config, DatabaseInterface $db)
    {
        $this->config = $config;
        $this->db = $db;
    }

    /** @return array<string,mixed> */
    public function boot(): array
    {
        $cacheEnabled = (bool)($this->config['cache_enabled'] ?? false);
        $dataCacheEnabled = (bool)($this->config['cache_data'] ?? $cacheEnabled);
        $ttl = (int)($this->config['cache_data_lifetime'] ?? ($this->config['cache_lifetime'] ?? 300));

        $telegram = new TelegramNotificationService($this->db, $this->config);
        (new DatabaseRuntimeNotificationService($this->db, $this->config))->notifyIfChanged($telegram);

        return [
            'cache' => new Cache(
                CACHE_DIR . '/data',
                max(60, $ttl),
                $cacheEnabled && $dataCacheEnabled
            ),
            'mail' => new MailService($this->config),
            'anti_spam' => new AntiSpamService($this->db),
            'rss_widgets' => new RssWidgetService($this->db),
            'tag' => new TagService($this->db),
            'telegram_notifications' => $telegram,
        ];
    }
}

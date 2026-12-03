<?php
namespace Enix\Services;

use Enix\Core\ConfigVault;
use Enix\Database\DatabaseInterface;
use Enix\Modules\SiteModeIsolation;
use RuntimeException;
use Throwable;

/**
 * Единая точка выбора и вызова Business Pack для активной вертикали.
 *
 * Знание о различиях Pack 1/2/3 (класс сервиса и legacy dashboard keys)
 * изолировано здесь. Принадлежность конкретной вертикали к pack остаётся в
 * SiteModeIsolation::activePack(), поэтому параллельных карт не создаётся.
 */
final class VerticalBusinessCoordinatorService
{
    private DatabaseInterface $db;
    private string $rootDir;
    /** @var array<string,mixed> */
    private array $config = [];
    private ?string $activeVertical = null;
    private ?string $activePack = null;
    private ?object $service = null;

    public function __construct(DatabaseInterface $db, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        try {
            $this->config = ConfigVault::load($this->rootDir . '/data');
        } catch (Throwable $e) {
            $this->config = (array)($GLOBALS['config'] ?? []);
        }

        $this->activeVertical = SiteModeIsolation::activeVertical($this->config);
        $this->activePack = SiteModeIsolation::activePack($this->config);
        if ($this->activePack !== null) {
            $definition = self::definitions()[$this->activePack] ?? null;
            if (is_array($definition)) {
                $class = (string)($definition['service_class'] ?? '');
                if ($class !== '') {
                    $this->service = new $class($this->db, $this->rootDir);
                }
            }
        }
    }

    /** @return array<string,array<string,string>> */
    public static function definitions(): array
    {
        return [
            'pack1' => [
                'id' => 'pack1',
                'title' => 'Business Pack 1',
                'subtitle' => 'Активная профильная вертикаль',
                'vertical_key' => 'business_pack1_verticals',
                'summary_key' => 'business_pack1_summary',
                'reports_key' => 'business_pack1_recent_reports',
                'service_class' => VerticalBusinessPack1Service::class,
            ],
            'pack2' => [
                'id' => 'pack2',
                'title' => 'Business Pack 2',
                'subtitle' => 'Активная профильная вертикаль',
                'vertical_key' => 'business_pack2_verticals',
                'summary_key' => 'business_pack2_summary',
                'reports_key' => 'business_pack2_recent_reports',
                'service_class' => VerticalBusinessPack2Service::class,
            ],
            'pack3' => [
                'id' => 'pack3',
                'title' => 'Business Pack 3',
                'subtitle' => 'Активная профильная вертикаль',
                'vertical_key' => 'business_pack3_verticals',
                'summary_key' => 'business_pack3_summary',
                'reports_key' => 'business_pack3_recent_reports',
                'service_class' => VerticalBusinessPack3Service::class,
            ],
        ];
    }

    public function activeVertical(): ?string
    {
        return $this->activeVertical;
    }

    public function activePack(): ?string
    {
        return $this->activePack;
    }

    public function isActive(): bool
    {
        return $this->activeVertical !== null && $this->activePack !== null && $this->service !== null;
    }

    /** @return array<string,string> */
    public function descriptor(): array
    {
        if ($this->activePack === null) {
            return [];
        }
        return (array)(self::definitions()[$this->activePack] ?? []);
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        return $this->isActive() ? (array)$this->service->dashboard() : [];
    }

    /** @return array<string,mixed> */
    public function runHealthScan(?string $verticalKey = null): array
    {
        $vertical = $this->assertTarget($verticalKey);
        return (array)$this->service->runHealthScan($vertical);
    }

    /** @return array<string,mixed> */
    public function enqueueDigest(?string $verticalKey = null): array
    {
        $vertical = $this->assertTarget($verticalKey);
        return (array)$this->service->enqueueDigest($vertical);
    }

    /** @return array<string,mixed> */
    public function createPackJsonReport(): array
    {
        if (!$this->isActive()) {
            throw new RuntimeException('Активной профильной вертикали нет.');
        }
        return (array)$this->service->createJsonReport();
    }

    private function assertTarget(?string $verticalKey): string
    {
        if (!$this->isActive() || $this->activeVertical === null) {
            throw new RuntimeException('Активной профильной вертикали нет. Фоновый мониторинг не запускается.');
        }
        $verticalKey = trim((string)$verticalKey);
        if ($verticalKey !== '' && $verticalKey !== $this->activeVertical) {
            throw new RuntimeException('Эта вертикаль не активна и не может быть запущена в фоне.');
        }
        return $this->activeVertical;
    }
}

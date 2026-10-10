<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;

/**
 * Единый центр мониторинга профильных вертикалей.
 *
 * Сервис объединяет Business Pack 1/2/3 в одну операционную панель: общий
 * health-scan, сводка по 20 вертикалям, очередь админских уведомлений и единый
 * JSON-отчёт. Демо-данные не создаёт и не требует.
 */
final class VerticalMonitorService
{
    private DatabaseInterface $db;
    private string $rootDir;
    private string $exportDir;
    /** @var array<string,mixed> */
    private array $config = [];
    private ?string $activeVertical = null;
    private ?string $activePack = null;

    /** @var array<string,array<string,mixed>> */
    private array $packs = [];

    public function __construct(DatabaseInterface $db, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->exportDir = $this->rootDir . '/data/exports/verticals';
        if (!is_dir($this->exportDir)) {
            @mkdir($this->exportDir, 0755, true);
        }
        try {
            $this->config = \Enix\Core\ConfigVault::load($this->rootDir . '/data');
        } catch (\Throwable $e) {
            $this->config = (array)($GLOBALS['config'] ?? []);
        }
        $this->activeVertical = \Enix\Modules\SiteModeIsolation::activeVertical($this->config);
        $this->activePack = \Enix\Modules\SiteModeIsolation::activePack($this->config);

        $this->packs = match ($this->activePack) {
            'pack1' => ['pack1' => [
                'id' => 'pack1',
                'title' => 'Business Pack 1',
                'subtitle' => 'Активная профильная вертикаль',
                'vertical_key' => 'business_pack1_verticals',
                'summary_key' => 'business_pack1_summary',
                'reports_key' => 'business_pack1_recent_reports',
                'service' => new VerticalBusinessPack1Service($this->db, $this->rootDir),
            ]],
            'pack2' => ['pack2' => [
                'id' => 'pack2',
                'title' => 'Business Pack 2',
                'subtitle' => 'Активная профильная вертикаль',
                'vertical_key' => 'business_pack2_verticals',
                'summary_key' => 'business_pack2_summary',
                'reports_key' => 'business_pack2_recent_reports',
                'service' => new VerticalBusinessPack2Service($this->db, $this->rootDir),
            ]],
            'pack3' => ['pack3' => [
                'id' => 'pack3',
                'title' => 'Business Pack 3',
                'subtitle' => 'Активная профильная вертикаль',
                'vertical_key' => 'business_pack3_verticals',
                'summary_key' => 'business_pack3_summary',
                'reports_key' => 'business_pack3_recent_reports',
                'service' => new VerticalBusinessPack3Service($this->db, $this->rootDir),
            ]],
            default => [],
        };
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $packs = [];
        $verticals = [];
        $reports = [];
        $events = [];
        $summary = [
            'packs' => count($this->packs),
            'verticals' => 0,
            'stable' => 0,
            'attention' => 0,
            'critical_status' => 0,
            'warnings' => 0,
            'critical' => 0,
            'actions' => 0,
            'avg_score' => 0,
            'pending_notifications' => 0,
        ];

        $scoreSum = 0;
        $notificationMax = 0;

        foreach ($this->packs as $packId => $pack) {
            $service = $pack['service'];
            $data = $service->dashboard();
            $packVerticals = (array)($data[$pack['vertical_key']] ?? []);
            if ($this->activeVertical !== null && isset($packVerticals[$this->activeVertical])) {
                $packVerticals = [$this->activeVertical => $packVerticals[$this->activeVertical]];
            } else {
                $packVerticals = [];
            }
            $packSummary = (array)($data[$pack['summary_key']] ?? []);
            $packReports = (array)($data[$pack['reports_key']] ?? []);

            foreach ($packVerticals as $key => $vertical) {
                $vertical = (array)$vertical;
                $vertical['pack_id'] = $packId;
                $vertical['pack_title'] = (string)$pack['title'];
                $verticals[$key] = $vertical;

                $status = (string)($vertical['status'] ?? 'stable');
                if ($status === 'critical') {
                    $summary['critical_status']++;
                } elseif ($status === 'attention') {
                    $summary['attention']++;
                } else {
                    $summary['stable']++;
                }
                $scoreSum += (int)($vertical['score'] ?? 0);
            }

            foreach ($packReports as $report) {
                $report = (array)$report;
                $report['pack_title'] = (string)$pack['title'];
                if (!empty($report['filename'])) {
                    $report['url'] = '?page=vertical_monitor&action=download&file=' . rawurlencode((string)$report['filename']);
                }
                $reports[] = $report;
            }

            foreach ((array)($packSummary['last_events'] ?? []) as $event) {
                $event = (array)$event;
                $event['pack_title'] = (string)$pack['title'];
                $events[] = $event;
            }

            $packs[$packId] = [
                'id' => $packId,
                'title' => (string)$pack['title'],
                'subtitle' => (string)$pack['subtitle'],
                'verticals' => $packVerticals,
                'summary' => $packSummary,
            ];

            $summary['verticals'] += count($packVerticals);
            $summary['warnings'] += (int)($packSummary['warnings'] ?? 0);
            $summary['critical'] += (int)($packSummary['critical'] ?? 0);
            $summary['actions'] += (int)($packSummary['actions'] ?? 0);
            $notificationMax = max($notificationMax, (int)($packSummary['pending_notifications'] ?? 0));
        }

        $summary['pending_notifications'] = $notificationMax;
        $summary['avg_score'] = $summary['verticals'] > 0 ? (int)round($scoreSum / $summary['verticals']) : 0;

        usort($events, static function (array $a, array $b): int {
            return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        });
        usort($reports, static function (array $a, array $b): int {
            return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        });

        return [
            'vertical_monitor_packs' => $packs,
            'vertical_monitor_verticals' => $verticals,
            'vertical_monitor_summary' => $summary,
            'vertical_monitor_events' => array_slice($events, 0, 18),
            'vertical_monitor_recent_reports' => array_merge($this->recentReports(), array_slice($reports, 0, 8)),
            'vertical_monitor_note' => $this->activeVertical !== null ? 'Мониторинг запущен только для активной вертикали ' . $this->activeVertical . '. Остальные профили не опрашиваются.' : 'Активен стандартный шаблон. Мониторинг вертикалей остановлен.',
        ];
    }

    /** @return array<string,mixed> */
    public function runHealthScan(?string $packId = null, ?string $verticalKey = null): array
    {
        $targets = $this->resolveTargets($packId, $verticalKey);
        $result = [];
        $scanned = 0;

        foreach ($targets as $id => $targetVertical) {
            $service = $this->packs[$id]['service'];
            $result[$id] = $service->runHealthScan($targetVertical);
            $scanned += (int)($result[$id]['scanned'] ?? 0);
        }

        return [
            'message' => 'Проверка активной вертикали выполнена.',
            'scanned' => $scanned,
            'packs' => $result,
        ];
    }

    /** @return array<string,mixed> */
    public function enqueueDigest(?string $packId = null, ?string $verticalKey = null): array
    {
        $targets = $this->resolveTargets($packId, $verticalKey);
        $result = [];
        $created = 0;

        foreach ($targets as $id => $targetVertical) {
            $service = $this->packs[$id]['service'];
            $result[$id] = $service->enqueueDigest($targetVertical);
            $created += (int)($result[$id]['created'] ?? 0);
        }

        return [
            'message' => $created > 0 ? ('Создано уведомлений: ' . $created) : 'Предупреждений нет, уведомления не создавались.',
            'created' => $created,
            'packs' => $result,
        ];
    }

    /** @return array<string,mixed> */
    public function createJsonReport(): array
    {
        $payload = $this->dashboard();
        $payload['generated_at'] = $this->now();
        $filename = 'vertical_monitor_' . (string)($this->activeVertical ?? 'inactive') . '_report_' . date('Ymd_His') . '_' . substr(hash('sha256', microtime(true) . random_bytes(4)), 0, 8) . '.json';
        $path = $this->exportDir . '/' . $filename;
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return [
            'message' => 'JSON-отчёт активной вертикали создан.',
            'filename' => $filename,
            'url' => '?page=vertical_monitor&action=download&file=' . rawurlencode($filename),
        ];
    }

    /** @return array<string,string|null> pack id => vertical key */
    private function resolveTargets(?string $packId, ?string $verticalKey): array
    {
        if ($this->activeVertical === null || $this->activePack === null || !isset($this->packs[$this->activePack])) {
            throw new RuntimeException('Активной профильной вертикали нет. Фоновый мониторинг не запускается.');
        }

        $packId = trim((string)$packId);
        $verticalKey = trim((string)$verticalKey);
        if ($packId !== '' && $packId !== $this->activePack) {
            throw new RuntimeException('Этот пакет не относится к активной вертикали.');
        }
        if ($verticalKey !== '' && $verticalKey !== $this->activeVertical) {
            throw new RuntimeException('Эта вертикаль не активна и не может быть запущена в фоне.');
        }

        return [$this->activePack => $this->activeVertical];
    }

    /** @return array<int,array<string,mixed>> */
    private function recentReports(): array
    {
        $files = $this->activeVertical !== null ? (glob($this->exportDir . '/vertical_monitor_' . $this->activeVertical . '_report_*.json') ?: []) : [];
        rsort($files);
        $items = [];
        foreach (array_slice($files, 0, 8) as $path) {
            $name = basename($path);
            $items[] = [
                'filename' => $name,
                'created_at' => date('Y-m-d H:i:s', (int)filemtime($path)),
                'size' => (int)filesize($path),
                'pack_title' => 'Единый мониторинг',
                'url' => '?page=vertical_monitor&action=download&file=' . rawurlencode($name),
            ];
        }
        return $items;
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

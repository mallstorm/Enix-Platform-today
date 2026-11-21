<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;

/**
 * Единый центр мониторинга профильных вертикалей.
 *
 * Выбор Business Pack и legacy-ключей ответа делегирован
 * VerticalBusinessCoordinatorService. Этот сервис отвечает только за
 * представление единой панели, отчёт и валидацию admin-target.
 */
final class VerticalMonitorService
{
    private string $rootDir;
    private string $exportDir;
    private VerticalBusinessCoordinatorService $coordinator;
    private ?string $activeVertical = null;
    private ?string $activePack = null;

    public function __construct(DatabaseInterface $db, ?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->exportDir = $this->rootDir . '/data/exports/verticals';
        if (!is_dir($this->exportDir)) {
            @mkdir($this->exportDir, 0755, true);
        }

        $this->coordinator = new VerticalBusinessCoordinatorService($db, $this->rootDir);
        $this->activeVertical = $this->coordinator->activeVertical();
        $this->activePack = $this->coordinator->activePack();
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $packs = [];
        $verticals = [];
        $reports = [];
        $events = [];
        $summary = [
            'packs' => $this->coordinator->isActive() ? 1 : 0,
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

        if ($this->coordinator->isActive() && $this->activePack !== null && $this->activeVertical !== null) {
            $packId = $this->activePack;
            $pack = $this->coordinator->descriptor();
            $data = $this->coordinator->dashboard();
            $packVerticals = (array)($data[(string)($pack['vertical_key'] ?? '')] ?? []);
            $packVerticals = isset($packVerticals[$this->activeVertical])
                ? [$this->activeVertical => $packVerticals[$this->activeVertical]]
                : [];
            $packSummary = (array)($data[(string)($pack['summary_key'] ?? '')] ?? []);
            $packReports = (array)($data[(string)($pack['reports_key'] ?? '')] ?? []);
            $scoreSum = 0;

            foreach ($packVerticals as $key => $vertical) {
                $vertical = (array)$vertical;
                $vertical['pack_id'] = $packId;
                $vertical['pack_title'] = (string)($pack['title'] ?? $packId);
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
                $report['pack_title'] = (string)($pack['title'] ?? $packId);
                if (!empty($report['filename'])) {
                    $report['url'] = '?page=vertical_monitor&action=download&file=' . rawurlencode((string)$report['filename']);
                }
                $reports[] = $report;
            }

            foreach ((array)($packSummary['last_events'] ?? []) as $event) {
                $event = (array)$event;
                $event['pack_title'] = (string)($pack['title'] ?? $packId);
                $events[] = $event;
            }

            $packs[$packId] = [
                'id' => $packId,
                'title' => (string)($pack['title'] ?? $packId),
                'subtitle' => (string)($pack['subtitle'] ?? 'Активная профильная вертикаль'),
                'verticals' => $packVerticals,
                'summary' => $packSummary,
            ];

            $summary['verticals'] = count($packVerticals);
            $summary['warnings'] = (int)($packSummary['warnings'] ?? 0);
            $summary['critical'] = (int)($packSummary['critical'] ?? 0);
            $summary['actions'] = (int)($packSummary['actions'] ?? 0);
            $summary['pending_notifications'] = (int)($packSummary['pending_notifications'] ?? 0);
            $summary['avg_score'] = $summary['verticals'] > 0 ? (int)round($scoreSum / $summary['verticals']) : 0;
        }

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
            'vertical_monitor_note' => $this->activeVertical !== null
                ? 'Мониторинг запущен только для активной вертикали ' . $this->activeVertical . '. Остальные профили не опрашиваются.'
                : 'Активен стандартный шаблон. Мониторинг вертикалей остановлен.',
        ];
    }

    /** @return array<string,mixed> */
    public function runHealthScan(?string $packId = null, ?string $verticalKey = null): array
    {
        $this->assertPackTarget($packId);
        $result = $this->coordinator->runHealthScan($verticalKey);

        return [
            'message' => 'Проверка активной вертикали выполнена.',
            'scanned' => (int)($result['scanned'] ?? 0),
            'packs' => [$this->activePack => $result],
        ];
    }

    /** @return array<string,mixed> */
    public function enqueueDigest(?string $packId = null, ?string $verticalKey = null): array
    {
        $this->assertPackTarget($packId);
        $result = $this->coordinator->enqueueDigest($verticalKey);
        $created = (int)($result['created'] ?? 0);

        return [
            'message' => $created > 0 ? ('Создано уведомлений: ' . $created) : 'Предупреждений нет, уведомления не создавались.',
            'created' => $created,
            'packs' => [$this->activePack => $result],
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

    private function assertPackTarget(?string $packId): void
    {
        if (!$this->coordinator->isActive() || $this->activePack === null) {
            throw new RuntimeException('Активной профильной вертикали нет. Фоновый мониторинг не запускается.');
        }
        $packId = trim((string)$packId);
        if ($packId !== '' && $packId !== $this->activePack) {
            throw new RuntimeException('Этот пакет не относится к активной вертикали.');
        }
    }

    /** @return array<int,array<string,mixed>> */
    private function recentReports(): array
    {
        $files = $this->activeVertical !== null
            ? (glob($this->exportDir . '/vertical_monitor_' . $this->activeVertical . '_report_*.json') ?: [])
            : [];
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

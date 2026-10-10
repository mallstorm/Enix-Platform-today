<?php
namespace Enix\Diagnostics;

class DiagnosticsStorage
{
    private string $root;
    private string $baseDir;
    private string $reportsDir;
    private string $plansDir;
    private string $quarantineDir;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?? (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->baseDir = $this->root . '/data/diagnostics';
        $this->reportsDir = $this->baseDir . '/reports';
        $this->plansDir = $this->baseDir . '/cleanup-plans';
        $this->quarantineDir = $this->root . '/data/quarantine';
        $this->ensureDir($this->reportsDir);
        $this->ensureDir($this->plansDir);
        $this->ensureDir($this->quarantineDir);
    }

    public function saveReport(array $report): array
    {
        $id = $this->sanitizeId((string)($report['id'] ?? '')) ?: ('diag-' . date('Ymd-His'));
        $report['id'] = $id;
        $path = $this->reportsDir . '/' . $id . '.json';
        file_put_contents($path, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        $this->writeLatest($id);
        return ['id' => $id, 'path' => $path, 'report' => $report];
    }

    public function readReport(string $id): ?array
    {
        $id = $this->sanitizeId($id);
        if ($id === '') {
            return null;
        }
        $path = $this->reportsDir . '/' . $id . '.json';
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }

    public function latestReport(): ?array
    {
        $latest = $this->baseDir . '/latest-report.txt';
        if (is_file($latest)) {
            $id = trim((string)file_get_contents($latest));
            $report = $this->readReport($id);
            if ($report) {
                return $report;
            }
        }
        $items = $this->listReports(1);
        return !empty($items[0]['id']) ? $this->readReport((string)$items[0]['id']) : null;
    }

    public function listReports(int $limit = 20): array
    {
        $files = glob($this->reportsDir . '/*.json') ?: [];
        usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
        $out = [];
        foreach (array_slice($files, 0, $limit) as $file) {
            $data = json_decode((string)file_get_contents($file), true);
            $out[] = [
                'id' => basename($file, '.json'),
                'created_at' => is_array($data) ? (string)($data['created_at'] ?? date('c', filemtime($file))) : date('c', filemtime($file)),
                'score' => is_array($data) ? (int)($data['score'] ?? 0) : 0,
                'summary' => is_array($data) ? (array)($data['summary'] ?? []) : [],
                'size' => filesize($file),
            ];
        }
        return $out;
    }



    public function deleteReport(string $id): array
    {
        $id = $this->sanitizeId($id);
        if ($id === '') {
            return ['ok' => false, 'message' => 'Некорректный идентификатор отчёта.'];
        }
        $path = $this->reportsDir . '/' . $id . '.json';
        if (!is_file($path)) {
            return ['ok' => false, 'message' => 'Отчёт не найден.'];
        }
        if (!@unlink($path)) {
            return ['ok' => false, 'message' => 'Не удалось удалить файл отчёта. Проверь права записи data/diagnostics/reports.'];
        }
        $latestPath = $this->baseDir . '/latest-report.txt';
        $latestId = is_file($latestPath) ? trim((string)file_get_contents($latestPath)) : '';
        if ($latestId === $id) {
            $this->refreshLatestReportPointer();
        }
        return ['ok' => true, 'message' => 'Отчёт удалён: ' . $id];
    }

    private function refreshLatestReportPointer(): void
    {
        $items = $this->listReports(1);
        $latestPath = $this->baseDir . '/latest-report.txt';
        if (!empty($items[0]['id'])) {
            $this->writeLatest((string)$items[0]['id']);
            return;
        }
        if (is_file($latestPath)) {
            @unlink($latestPath);
        }
    }

    public function saveCleanupPlan(array $plan): array
    {
        $id = $this->sanitizeId((string)($plan['id'] ?? '')) ?: ('plan-' . date('Ymd-His'));
        $plan['id'] = $id;
        $path = $this->plansDir . '/' . $id . '.json';
        file_put_contents($path, json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        return ['id' => $id, 'path' => $path, 'plan' => $plan];
    }

    public function readCleanupPlan(string $id): ?array
    {
        $id = $this->sanitizeId($id);
        if ($id === '') {
            return null;
        }
        $path = $this->plansDir . '/' . $id . '.json';
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }

    public function updateCleanupPlan(array $plan): void
    {
        $id = $this->sanitizeId((string)($plan['id'] ?? ''));
        if ($id === '') {
            return;
        }
        file_put_contents($this->plansDir . '/' . $id . '.json', json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    }

    public function listCleanupPlans(int $limit = 20): array
    {
        $files = glob($this->plansDir . '/*.json') ?: [];
        usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
        $out = [];
        foreach (array_slice($files, 0, $limit) as $file) {
            $data = json_decode((string)file_get_contents($file), true);
            $out[] = [
                'id' => basename($file, '.json'),
                'created_at' => is_array($data) ? (string)($data['created_at'] ?? date('c', filemtime($file))) : date('c', filemtime($file)),
                'report_id' => is_array($data) ? (string)($data['report_id'] ?? '') : '',
                'summary' => is_array($data) ? (array)($data['summary'] ?? []) : [],
                'executed_at' => is_array($data) ? (string)($data['executed_at'] ?? '') : '',
            ];
        }
        return $out;
    }

    public function listQuarantineBatches(int $limit = 20): array
    {
        $dirs = array_filter(glob($this->quarantineDir . '/*') ?: [], 'is_dir');
        usort($dirs, static fn($a, $b) => filemtime($b) <=> filemtime($a));
        $out = [];
        foreach (array_slice($dirs, 0, $limit) as $dir) {
            $manifest = $dir . '/manifest.json';
            $data = is_file($manifest) ? json_decode((string)file_get_contents($manifest), true) : [];
            $out[] = [
                'id' => basename($dir),
                'created_at' => is_array($data) ? (string)($data['created_at'] ?? date('c', filemtime($dir))) : date('c', filemtime($dir)),
                'reason' => is_array($data) ? (string)($data['reason'] ?? '') : '',
                'items' => is_array($data) ? (array)($data['items'] ?? []) : [],
            ];
        }
        return $out;
    }

    public function quarantineDir(): string
    {
        return $this->quarantineDir;
    }

    private function writeLatest(string $id): void
    {
        $this->ensureDir($this->baseDir);
        file_put_contents($this->baseDir . '/latest-report.txt', $id, LOCK_EX);
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }
    }

    private function sanitizeId(string $id): string
    {
        return preg_match('/^[A-Za-z0-9_.-]+$/', $id) ? $id : '';
    }
}

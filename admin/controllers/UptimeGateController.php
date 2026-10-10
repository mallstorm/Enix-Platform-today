<?php
/**
 * ENIX Uptime Gate Monitor — системная панель ядра.
 * UI больше не является EX-расширением.
 */

class UptimeGateController
{
    private array $config;

    public function __construct($config = [])
    {
        $this->config = is_array($config) ? $config : [];
    }

    public function allowedActions(): array
    {
        return ['index'];
    }

    public function index($id = null): array
    {
        $root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
        $gate = $root . '/core/UptimeGate/UptimeGate.php';
        $panelFile = $root . '/core/UptimeGate/UptimeGateMonitorPanel.php';
        if (is_file($gate)) { require_once $gate; }
        if (!is_file($panelFile)) {
            return ['content' => '<div class="alert alert-danger">ENIX Uptime Gate Monitor не найден в ядре: core/UptimeGate/UptimeGateMonitorPanel.php</div>'];
        }
        require_once $panelFile;
        $panel = new \Enix\UptimeGate\UptimeGateMonitorPanel([], $this->config, $root);
        return ['content' => $panel->renderPage(['config' => $this->config])];
    }
}

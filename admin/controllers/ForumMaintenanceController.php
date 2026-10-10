<?php

use Enix\Services\Forum\ForumMaintenanceService;
use Enix\Services\Forum\ForumSchemaService;

class ForumMaintenanceController
{
    private $db;
    private ForumMaintenanceService $maintenance;

    public function __construct($db)
    {
        $this->db = $db;
        (new ForumSchemaService($this->db))->ensure();
        $this->maintenance = new ForumMaintenanceService(is_object($db) && method_exists($db, 'getCoreDb') ? $db->getCoreDb() : $db);
    }

    public function index($id = null): array
    {
        $report = null;
        $rebuild = null;
        $searchIndex = null;
        $cleanup = null;
        $promotions = null;
        $mailQueue = null;
        $expiredBans = null;
        $closedTopics = null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['maintenance_action'] ?? '');
            if ($action === 'diagnose') {
                $report = $this->maintenance->diagnose();
            } elseif ($action === 'rebuild_stats') {
                $rebuild = $this->maintenance->rebuildStats();
                $report = $this->maintenance->diagnose();
            } elseif ($action === 'rebuild_search') {
                $searchIndex = $this->maintenance->rebuildSearchIndex();
            } elseif ($action === 'cleanup_attachments') {
                $cleanup = $this->maintenance->cleanupOrphanAttachments(!empty($_POST['delete_orphans']));
                $report = $this->maintenance->diagnose();
            } elseif ($action === 'run_promotions') {
                $promotions = $this->maintenance->runPromotions();
            } elseif ($action === 'process_mail_queue') {
                $mailQueue = $this->maintenance->processEmailQueue((array)$this->config(), (int)($_POST['mail_limit'] ?? 50));
            } elseif ($action === 'expire_bans') {
                $expiredBans = $this->maintenance->expireBans();
            } elseif ($action === 'close_old_topics') {
                $closedTopics = $this->maintenance->closeOldTopics((int)($this->config()['forum_auto_close_days'] ?? 0));
            }
        }

        return [
            'report' => $report,
            'rebuild' => $rebuild,
            'search_index' => $searchIndex,
            'cleanup' => $cleanup,
            'promotions' => $promotions,
            'mail_queue' => $mailQueue,
            'expired_bans' => $expiredBans,
            'closed_topics' => $closedTopics,
        ];
    }

    private function config(): array
    {
        return is_array($GLOBALS['config'] ?? null) ? (array)$GLOBALS['config'] : [];
    }
}

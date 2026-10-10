<?php
/**
 * Enix Platform - dashboard controller.
 */

use Enix\Database\DatabaseFactory;
use Enix\Database\DatabaseInterface;

class DashboardController
{
    private array $config;
    private DatabaseInterface $db;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->db = \Enix\Database\ActiveDatabaseRegistry::has()
            ? \Enix\Database\ActiveDatabaseRegistry::get()
            : DatabaseFactory::create((array)($config['database'] ?? []));
    }

    public function allowedActions(): array
    {
        return ['index', 'heartbeat'];
    }

    /**
     * Bounded asynchronous maintenance pass. This endpoint never renders a
     * page and is safe to call from the stable admin shell heartbeat.
     */
    public function heartbeat($id = null): array
    {
        header('Content-Type: application/json; charset=UTF-8');
        $sync = $this->runFailoverPulse();
        $diagnostics = $this->getDbDiagnostics();
        $sync['recovery_status'] = $this->buildRecoveryPipelineStatus($diagnostics, $sync);
        $sync['dashboard_queue'] = $this->buildDashboardFailoverQueueStatus($diagnostics, $sync, true);
        echo json_encode(['ok' => true, 'failover_sync' => $sync], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** @return array<string,mixed> */
    private function runFailoverPulse(): array
    {
        if (!method_exists($this->db, 'runAsyncWorker')) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'database_has_no_failover_worker'];
        }

        $databaseConfig = (array)($this->config['database'] ?? []);
        if (array_key_exists('failover_enabled', $databaseConfig) && !$databaseConfig['failover_enabled']) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'failover_disabled'];
        }

        $interval = max(15, min(600, (int)($databaseConfig['failover_pulse_interval'] ?? $this->config['failover_pulse_interval'] ?? 60)));
        $failoverDir = (string)($databaseConfig['failover_dir'] ?? ((defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data') . '/failover'));
        if (!is_dir($failoverDir) && !@mkdir($failoverDir, 0750, true) && !is_dir($failoverDir)) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'pulse_dir_unavailable'];
        }

        $gateFile = rtrim($failoverDir, '/\\') . '/http-pulse.gate';
        $handle = @fopen($gateFile, 'c+');
        if (!is_resource($handle)) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'pulse_gate_unavailable'];
        }
        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            return ['ok' => true, 'skipped' => true, 'reason' => 'pulse_already_running'];
        }

        try {
            @rewind($handle);
            $lastRun = (int)trim((string)stream_get_contents($handle));
            $now = time();
            if ($lastRun > 0 && ($now - $lastRun) < $interval) {
                return ['ok' => true, 'skipped' => true, 'reason' => 'pulse_interval', 'next_at' => $lastRun + $interval];
            }

            @ftruncate($handle, 0);
            @rewind($handle);
            @fwrite($handle, (string)$now);
            @fflush($handle);

            $started = microtime(true);
            try {
                $result = (array)$this->db->runAsyncWorker('automatic_http_pulse');
                $result['pulse_duration_ms'] = (int)round((microtime(true) - $started) * 1000);
                $result['pulse_interval'] = $interval;
                return $result;
            } catch (Throwable $e) {
                return [
                    'ok' => false,
                    'skipped' => false,
                    'reason' => 'pulse_worker_error',
                    'error' => 'bounded_worker_failed',
                    'pulse_duration_ms' => (int)round((microtime(true) - $started) * 1000),
                ];
            }
        } finally {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    public function index($id = null): array
    {
        $feedProfile = \Enix\Modules\TemplateContentRegistry::dashboardFeedProfile($this->config);
        $isStandardFeed = (string)($feedProfile['mode'] ?? 'standard') === 'standard';

        return [
            // Старый stats оставлен для локальных расширений, но штатный view использует профильные statCards.
            'stats' => $this->getStats(),
            'statCards' => $this->getDashboardStatCards(),
            'recentPosts' => $isStandardFeed ? $this->getRecentPosts(8) : [],
            'recentComments' => $isStandardFeed ? $this->getRecentComments(8) : [],
            'recentTemplateItems' => $isStandardFeed ? [] : $this->getRecentTemplateItems($feedProfile, 10),
            'dashboardFeedProfile' => $feedProfile,
            'activity' => $this->getRecentActivity(8),
            'serviceStatus' => $this->getServiceStatus(),
            'systemAlerts' => $this->getSystemAlerts(),
            'systemProfile' => $this->getSystemProfile(),
            'db_runtime_mode' => $this->getDbRuntimeMode(),
            'db_runtime_label' => $this->getDbRuntimeLabel(),
            'db_runtime_last_error' => $this->getDbRuntimeLastError(),
            'quickActions' => \Enix\Modules\TemplateContentRegistry::dashboardQuickActions($this->config),
            'activeTemplateTitle' => \Enix\Modules\TemplateContentRegistry::profileTitle($this->config),
        ];
    }

    private function getDashboardStatCards(): array
    {
        $cards = [];
        foreach (\Enix\Modules\TemplateContentRegistry::dashboardStatDefinitions($this->config) as $definition) {
            $aggregate = (string)($definition['aggregate'] ?? 'count');
            $table = trim((string)($definition['table'] ?? ''));
            $column = trim((string)($definition['column'] ?? ''));
            $conditions = (array)($definition['conditions'] ?? []);

            $value = 0;
            if ($aggregate === 'cinema_metric') {
                $value = $this->getCinemaDashboardMetric($column);
            } elseif ($table !== '') {
                $value = $aggregate === 'sum'
                    ? $this->safeDashboardSum($table, $column)
                    : $this->safeDashboardCount($table, $conditions);
            }

            $cards[] = [
                'label' => (string)($definition['label'] ?? 'Показатель'),
                'icon' => (string)($definition['icon'] ?? 'default'),
                'tone' => (string)($definition['tone'] ?? 'violet'),
                'value' => $value,
            ];
        }

        return $cards;
    }

    private function getCinemaDashboardMetric(string $key): int
    {
        $summary = $this->getCinemaDashboardSummary();
        return (int)($summary[$key] ?? 0);
    }

    private function getCinemaDashboardSummary(): array
    {
        $service = $this->createCinemaCatalogService();
        if (!$service) {
            return [];
        }

        try {
            $data = $service->load();
            return $service->dashboard($data);
        } catch (Throwable $e) {
            return [];
        }
    }

    private function createCinemaCatalogService(): ?\Enix\Services\CinemaCatalogContentService
    {
        if (!class_exists('\\Enix\\Services\\CinemaCatalogContentService')) {
            $file = (defined('CORE_DIR') ? CORE_DIR : dirname(__DIR__, 2) . '/core') . '/Services/CinemaCatalogContentService.php';
            if (is_file($file)) {
                require_once $file;
            }
        }

        if (!class_exists('\\Enix\\Services\\CinemaCatalogContentService')) {
            return null;
        }

        try {
            return new \Enix\Services\CinemaCatalogContentService(defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2));
        } catch (Throwable $e) {
            return null;
        }
    }

    private function safeDashboardCount(string $table, array $conditions = []): int
    {
        try {
            return (int)$this->db->count($table, $conditions);
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function safeDashboardSum(string $table, string $column): int
    {
        if ($column === '' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)) {
            return 0;
        }

        try {
            $row = $this->db->findOne($table, [], [
                'select' => 'COALESCE(SUM(' . $column . '), 0) as total_value',
            ]);
            return (int)($row['total_value'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function getRecentTemplateItems(array $profile, int $limit): array
    {
        $mode = (string)($profile['mode'] ?? 'standard');
        if ($mode === 'marketplace') {
            return $this->getRecentMarketplaceItems($limit);
        }
        if ($mode === 'trading') {
            return $this->getRecentTradingItems($limit);
        }
        if ($mode === 'edu_academy') {
            return $this->getRecentEduAcademyItems($limit);
        }
        if ($mode === 'medical_clinic') {
            return $this->getRecentMedicalClinicItems($limit);
        }
        if ($mode === 'hotel_residence') {
            return $this->getRecentHotelResidenceItems($limit);
        }
        if ($mode === 'restaurant_delivery') {
            return $this->getRecentRestaurantDeliveryItems($limit);
        }
        if ($mode === 'cinema_catalog') {
            return $this->getRecentCinemaCatalogItems($limit);
        }
        if ($mode === 'structured_vertical') {
            return $this->getRecentStructuredVerticalItems($profile, $limit);
        }
        if ($mode !== 'showcase') {
            return [];
        }

        $template = trim((string)($profile['template'] ?? ''));
        $page = trim((string)($profile['page'] ?? ''));
        $labels = (array)($profile['labels'] ?? []);
        if ($template === '' || $page === '') {
            return [];
        }

        try {
            $rows = $this->db->findAll('showcase_items', ['template_slug' => $template], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]);
        } catch (Throwable $e) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            $type = trim((string)($row['item_type'] ?? ''));
            $items[] = [
                'title' => trim((string)($row['title'] ?? '')) ?: 'Без названия',
                'type_label' => (string)($labels[$type] ?? $type ?: 'Материал'),
                'excerpt' => $this->buildPlainExcerpt((string)($row['description'] ?? $row['subtitle'] ?? ''), 190),
                'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
                'url' => (string)($profile['url'] ?? ('?page=' . rawurlencode($page))) . '&action=edit&id=' . $id,
            ];
        }

        return $items;
    }

    private function getRecentCinemaCatalogItems(int $limit): array
    {
        $service = $this->createCinemaCatalogService();
        if (!$service) {
            return [];
        }

        try {
            $data = $service->load();
        } catch (Throwable $e) {
            return [];
        }

        $movies = is_array($data['movies'] ?? null) ? array_values($data['movies']) : [];
        $items = [];
        foreach (array_slice($movies, 0, max(0, $limit)) as $movie) {
            $id = trim((string)($movie['id'] ?? ''));
            $title = trim((string)($movie['title'] ?? '')) ?: 'Без названия';
            $category = trim((string)($movie['category'] ?? 'Материал'));
            $year = trim((string)($movie['year'] ?? ''));
            $rating = trim((string)($movie['rating'] ?? ''));
            $meta = array_filter([$category, $year !== '' ? $year : null, $rating !== '' ? '★ ' . $rating : null]);
            $items[] = [
                'title' => $title,
                'type_label' => implode(' · ', $meta) ?: 'КиноМатериал',
                'excerpt' => $this->buildPlainExcerpt((string)($movie['description'] ?? ''), 190),
                'updated_at' => (string)($data['updated_at'] ?? ''),
                'url' => '?page=cinema_catalog&section=movies' . ($id !== '' ? '#movie-' . rawurlencode($id) : ''),
            ];
        }

        return $items;
    }

    private function getRecentStructuredVerticalItems(array $profile, int $limit): array
    {
        $table = trim((string)($profile['table'] ?? ''));
        $primary = trim((string)($profile['primary'] ?? 'title'));
        if ($table === '' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $primary)) { return []; }
        try { $rows = $this->db->findAll($table, [], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]); }
        catch (Throwable $e) { return []; }
        $items=[];
        foreach($rows as $row){$items[]=['title'=>trim((string)($row[$primary]??''))?:('Запись #'.(int)($row['id']??0)),'type_label'=>(string)($profile['type_label']??'Материал'),'excerpt'=>$this->buildPlainExcerpt((string)($row['description']??$row['summary']??$row['content']??''),190),'updated_at'=>(string)($row['updated_at']??$row['created_at']??''),'url'=>(string)($profile['url']??'#')];}
        return $items;
    }

    private function getRecentTradingItems(int $limit): array
    {
        try { $rows = $this->db->findAll('trading_accounts', [], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]); }
        catch (Throwable $e) { return []; }
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'title' => trim((string)($row['title'] ?? '')) ?: 'Торговый счёт',
                'type_label' => strtoupper((string)($row['platform'] ?? '')) . ' · ' . (string)($row['sync_status'] ?? ''),
                'excerpt' => 'Счёт ' . (string)($row['account_login_masked'] ?? '') . ', видимость: ' . (string)($row['visibility'] ?? 'public'),
                'updated_at' => (string)($row['last_sync_at'] ?? $row['updated_at'] ?? ''),
                'url' => '?page=trading_portfolio&section=accounts',
            ];
        }
        return $items;
    }


    private function getRecentEduAcademyItems(int $limit): array
    {
        try { $rows = $this->db->findAll('edu_enrollments', [], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]); }
        catch (Throwable $e) { return []; }
        $items = [];
        foreach ($rows as $row) {
            try { $student = $this->db->findOne('edu_students', ['id' => (int)($row['student_id'] ?? 0)]); } catch (Throwable $e) { $student = null; }
            try { $course = $this->db->findOne('edu_courses', ['id' => (int)($row['course_id'] ?? 0)]); } catch (Throwable $e) { $course = null; }
            $progress = (float)($row['progress_percent'] ?? 0);
            $items[] = [
                'title' => trim((string)($student['display_name'] ?? '')) ?: 'Ученик',
                'type_label' => 'Зачисление · ' . number_format($progress, 0, '.', '') . '%',
                'excerpt' => 'Курс: ' . ((string)($course['title'] ?? '') ?: 'без названия') . '. Статус: ' . (string)($row['status'] ?? 'active'),
                'updated_at' => (string)($row['last_activity_at'] ?? $row['updated_at'] ?? ''),
                'url' => '?page=edu_academy&section=enrollments',
            ];
        }
        return $items;
    }


    private function getRecentMedicalClinicItems(int $limit): array
    {
        try { $rows = $this->db->findAll('clinic_appointments', [], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]); }
        catch (Throwable $e) { return []; }
        $items = [];
        foreach ($rows as $row) {
            try { $patient = $this->db->findOne('clinic_patients', ['id' => (int)($row['patient_id'] ?? 0)]); } catch (Throwable $e) { $patient = null; }
            try { $doctor = $this->db->findOne('clinic_doctors', ['id' => (int)($row['doctor_id'] ?? 0)]); } catch (Throwable $e) { $doctor = null; }
            try { $service = $this->db->findOne('clinic_services', ['id' => (int)($row['service_id'] ?? 0)]); } catch (Throwable $e) { $service = null; }
            try { $slot = $this->db->findOne('clinic_slots', ['id' => (int)($row['slot_id'] ?? 0)]); } catch (Throwable $e) { $slot = null; }
            $items[] = [
                'title' => trim((string)($patient['display_name'] ?? '')) ?: 'Пациент',
                'type_label' => 'Запись · ' . (string)($row['status'] ?? 'booked'),
                'excerpt' => ((string)($doctor['display_name'] ?? '') ?: 'Врач') . ' · ' . ((string)($service['title'] ?? '') ?: 'Услуга') . ' · ' . (string)($slot['start_at'] ?? ''),
                'updated_at' => (string)($row['updated_at'] ?? $row['booked_at'] ?? ''),
                'url' => '?page=medical_clinic&section=appointments',
            ];
        }
        return $items;
    }

    private function getRecentHotelResidenceItems(int $limit): array
    {
        try { $rows = $this->db->findAll('hotel_bookings', [], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]); }
        catch (Throwable $e) { return []; }
        $items = [];
        foreach ($rows as $row) {
            try { $guest = $this->db->findOne('hotel_guests', ['id' => (int)($row['guest_id'] ?? 0)]); } catch (Throwable $e) { $guest = null; }
            try { $room = $this->db->findOne('hotel_rooms', ['id' => (int)($row['room_id'] ?? 0)]); } catch (Throwable $e) { $room = null; }
            $items[] = [
                'title' => trim((string)($guest['display_name'] ?? '')) ?: 'Гость',
                'type_label' => 'Бронирование · ' . (string)($row['status'] ?? 'pending'),
                'excerpt' => 'Номер ' . ((string)($room['room_number'] ?? '') ?: '—') . ' · ' . (string)($row['check_in_date'] ?? '') . ' — ' . (string)($row['check_out_date'] ?? ''),
                'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
                'url' => '?page=hotel_residence&section=bookings',
            ];
        }
        return $items;
    }

    private function getRecentRestaurantDeliveryItems(int $limit): array
    {
        try { $rows = $this->db->findAll('restaurant_orders', [], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]); }
        catch (Throwable $e) { return []; }
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'title' => trim((string)($row['customer_name'] ?? '')) ?: 'Клиент',
                'type_label' => 'Заказ #' . (int)($row['id'] ?? 0) . ' · ' . (string)($row['status'] ?? 'new'),
                'excerpt' => (string)($row['service_type'] ?? 'pickup') . ' · ' . number_format((float)($row['total_amount'] ?? 0), 2, '.', ' ') . ' ' . (string)($row['currency'] ?? 'RUB'),
                'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
                'url' => '?page=restaurant_delivery&section=orders',
            ];
        }
        return $items;
    }

    private function getRecentMarketplaceItems(int $limit): array
    {
        try {
            $rows = $this->db->findAll('marketplace_products', [], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]);
        } catch (Throwable $e) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'title' => trim((string)($row['title'] ?? '')) ?: 'Товар без названия',
                'type_label' => 'Товар Marketplace',
                'excerpt' => $this->buildPlainExcerpt((string)($row['short_description'] ?? $row['description'] ?? ''), 190),
                'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
                'url' => '?page=components&action=marketplace#marketplace-products',
            ];
        }

        return $items;
    }

    private function getStats(): array
    {
        try {
            $posts = $this->db->count('posts', ['status' => 'published']);
            $comments = $this->db->count('comments');
            $users = $this->db->count('users', ['status' => 'active']);

            // ИСПРАВЛЕНО: используем SUM в SQL вместо загрузки 100K строк в PHP
            $viewsResult = $this->db->findOne('posts', [], [
                'select' => 'COALESCE(SUM(views), 0) as total_views',
            ]);
            $views = (int)($viewsResult['total_views'] ?? 0);

            // ИСПРАВЛЕНО: аналогично для скачиваний
            $downloadsResult = $this->db->findOne('file_download_stats', [], [
                'select' => 'COALESCE(SUM(downloads), 0) as total_downloads',
            ]);
            $downloads = (int)($downloadsResult['total_downloads'] ?? 0);

            return [
                'posts' => $posts,
                'comments' => $comments,
                'users' => $users,
                'views' => $views,
                'downloads' => $downloads,
            ];
        } catch (Throwable $e) {
            return ['posts' => 0, 'comments' => 0, 'users' => 0, 'views' => 0, 'downloads' => 0];
        }
    }

    private function getRecentPosts(int $limit = 5): array
    {
        try {
            $posts = $this->db->findAll('posts', [], ['order' => 'created_at DESC', 'limit' => $limit]);
            foreach ($posts as &$post) {
                $post['id'] = (int)($post['id'] ?? 0);
                $post['views'] = (int)($post['views'] ?? 0);
                $post['title'] = (string)($post['title'] ?? 'Без названия');
                $post['author_name'] = $this->resolveDashboardAuthorName((array)$post);
                $post['category_name'] = $this->resolveDashboardCategoryName((array)$post);
                $post['preview_text'] = $this->buildDashboardPostHoverPreview((array)$post, 8, 1600);
                $post['preview_excerpt'] = $this->buildDashboardPostPreview((array)$post, 180);
            }
            unset($post);
            return $posts;
        } catch (Throwable $e) {
            return [];
        }
    }

    private function getRecentComments(int $limit = 5): array
    {
        try {
            $comments = $this->db->findAll('comments', [], ['order' => 'created_at DESC', 'limit' => $limit]);
            foreach ($comments as &$comment) {
                $postId = (int)($comment['post_id'] ?? 0);
                $post = $postId > 0 ? $this->db->findOne('posts', ['id' => $postId]) : null;
                if (is_array($post)) {
                    $comment['post_title'] = (string)($post['title'] ?? '');
                }
                $comment['author_name'] = trim((string)($comment['author_name'] ?? $comment['name'] ?? '')) ?: 'Гость';
                $comment['preview_excerpt'] = $this->buildPlainExcerpt((string)($comment['content'] ?? ''), 120);
            }
            unset($comment);
            return $comments;
        } catch (Throwable $e) {
            return [];
        }
    }

    private function getRecentActivity(int $limit = 10): array
    {
        $items = [];

        foreach ($this->safeFindAll('admin_audit_log', ['order' => 'created_at DESC', 'limit' => $limit]) as $row) {
            $items[] = $this->normalizeActivityItem([
                'type' => 'admin',
                'title' => $this->humanizeAdminActionKey((string)($row['action_key'] ?? 'admin_action')),
                'actor' => (string)($row['admin_username'] ?? ''),
                'ip_address' => (string)($row['ip_address'] ?? ''),
                'created_at' => (string)($row['created_at'] ?? ''),
                'context_preview' => $this->contextPreview((string)($row['context_json'] ?? '')),
                'badge' => 'Админка',
                'level' => 'info',
            ]);
        }

        foreach ($this->safeFindAll('security_audit_log', ['order' => 'created_at DESC', 'limit' => $limit]) as $row) {
            $eventKey = (string)($row['event_key'] ?? 'security_event');
            $items[] = $this->normalizeActivityItem([
                'type' => 'security',
                'title' => $this->humanizeSecurityEventKey($eventKey),
                'actor' => (string)($row['username'] ?? ''),
                'ip_address' => (string)($row['ip_address'] ?? ''),
                'created_at' => (string)($row['created_at'] ?? ''),
                'context_preview' => $this->contextPreview((string)($row['context_json'] ?? '')),
                'badge' => 'Безопасность',
                'level' => $this->securityEventLevel($eventKey),
            ]);
        }

        foreach ($this->safeFindAll('login_attempts', ['order' => 'attempted_at DESC', 'limit' => $limit]) as $row) {
            if (!empty($row['success'])) {
                continue;
            }
            $items[] = $this->normalizeActivityItem([
                'type' => 'security',
                'title' => 'Неудачный вход в админку',
                'actor' => (string)($row['username'] ?? ''),
                'ip_address' => (string)($row['ip_address'] ?? ''),
                'created_at' => (string)($row['attempted_at'] ?? ''),
                'context_preview' => '',
                'badge' => 'Защита',
                'level' => 'warning',
            ]);
        }

        foreach ($this->safeFindAll('newsletter_jobs', ['order' => 'id DESC', 'limit' => $limit]) as $row) {
            $status = (string)($row['status'] ?? 'queued');
            $items[] = $this->normalizeActivityItem([
                'type' => 'newsletter',
                'title' => 'Рассылка: ' . $this->humanizeNewsletterStatus($status),
                'actor' => 'Планировщик',
                'ip_address' => '',
                'created_at' => (string)($row['finished_at'] ?? $row['started_at'] ?? $row['created_at'] ?? ''),
                'context_preview' => trim((string)($row['subject'] ?? '')),
                'badge' => 'Рассылка',
                'level' => in_array($status, ['failed', 'completed_with_errors'], true) ? 'danger' : ($status === 'processing' ? 'warning' : 'info'),
            ]);
        }

        foreach ($this->safeFindAll('rss_widgets', ['order' => 'updated_at DESC', 'limit' => $limit]) as $row) {
            $updatedAt = (string)($row['updated_at'] ?? $row['last_fetched_at'] ?? '');
            if ($updatedAt === '') {
                continue;
            }

            $lastError = trim((string)($row['last_error'] ?? ''));
            $items[] = $this->normalizeActivityItem([
                'type' => 'rss',
                'title' => $lastError !== '' ? 'RSS-информер: ошибка обновления' : 'RSS-информер: обновление ленты',
                'actor' => 'RSS-сервис',
                'ip_address' => '',
                'created_at' => $updatedAt,
                'context_preview' => trim((string)($row['title'] ?? '')),
                'badge' => 'RSS',
                'level' => $lastError !== '' ? 'warning' : 'info',
            ]);
        }

        $items = array_values(array_filter($items, static fn(array $item): bool => trim((string)($item['created_at'] ?? '')) !== ''));

        usort($items, static function (array $a, array $b): int {
            return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        });

        if (!empty($items)) {
            return array_slice($items, 0, $limit);
        }

        try {
            $legacy = $this->db->findAll('action_logs', [], ['order' => 'created_at DESC', 'limit' => $limit]);
            return array_map(fn(array $row): array => $this->normalizeActivityItem([
                'type' => 'legacy',
                'title' => (string)($row['action'] ?? $row['title'] ?? 'Событие'),
                'actor' => (string)($row['username'] ?? ''),
                'ip_address' => (string)($row['ip_address'] ?? ''),
                'created_at' => (string)($row['created_at'] ?? ''),
                'context_preview' => (string)($row['details'] ?? ''),
                'badge' => 'Журнал',
                'level' => 'info',
            ]), $legacy);
        } catch (Throwable $e) {
            return [];
        }
    }

    private function getServiceStatus(): array
    {
        return [
            $this->buildDatabaseServiceStatus(),
            $this->buildMailServiceStatus(),
            $this->buildOauthServiceStatus(),
            $this->buildRssWidgetsServiceStatus(),
            $this->buildNewsletterServiceStatus(),
            $this->buildCloudflareServiceStatus(),
            $this->buildCloudBackupServiceStatus(),
            $this->buildCacheServiceStatus(),
        ];
    }

    private function buildDatabaseServiceStatus(): array
    {
        $runtimeMode = $this->getDbRuntimeMode();
        $runtimeLabel = $this->getDbRuntimeLabel();
        $lastError = trim($this->getDbRuntimeLastError());

        if (in_array($runtimeMode, ['sqlite', 'recovery'], true)) {
            return $this->makeServiceStatus(
                'База данных',
                $runtimeLabel,
                'warning',
                $runtimeMode === 'recovery'
                    ? 'SQLite продолжает обслуживать CMS до завершения replay и сверки MySQL.'
                    : 'Полный SQLite failover активен; сайт и админка продолжают работу.'
            );
        }
        if ($runtimeMode !== 'mysql') {
            return $this->makeServiceStatus('База данных', $runtimeLabel, 'error', $lastError !== '' ? $lastError : 'Активная база данных недоступна.');
        }

        return $this->makeServiceStatus(
            'База данных',
            $runtimeLabel,
            'ok',
            'Основной контур базы данных активен.'
        );
    }

    private function buildMailServiceStatus(): array
    {
        $driver = strtolower(trim((string)($this->config['mail_driver'] ?? 'mail')));
        $fromEmail = trim((string)($this->config['mail_from_email'] ?? ''));
        $mailLog = $this->getMailLogSummary();

        if ($driver === 'smtp') {
            $host = trim((string)($this->config['mail_host'] ?? ''));
            $port = (int)($this->config['mail_port'] ?? 0);
            $username = trim((string)($this->config['mail_username'] ?? ''));
            $password = (string)($this->config['mail_password'] ?? '');
            $issues = [];

            if ($host === '') {
                $issues[] = 'не указан SMTP host';
            }
            if ($port <= 0 || $port > 65535) {
                $issues[] = 'некорректный SMTP port';
            }
            if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                $issues[] = 'не задан валидный email отправителя';
            }
            if ($username !== '' && $password === '') {
                $issues[] = 'указан логин без пароля';
            }

            if (!empty($issues)) {
                return $this->makeServiceStatus(
                    'Почта',
                    'SMTP',
                    'error',
                    'Конфигурация SMTP неполная: ' . implode(', ', $issues) . '.'
                );
            }

            $smtpCheck = $this->getSmtpHealthCheck();
            if (($smtpCheck['state'] ?? '') === 'error') {
                return $this->makeServiceStatus(
                    'Почта',
                    'SMTP',
                    'error',
                    (string)($smtpCheck['message'] ?? 'SMTP handshake завершился ошибкой.')
                );
            }
            if (($smtpCheck['state'] ?? '') === 'warning') {
                return $this->makeServiceStatus(
                    'Почта',
                    'SMTP',
                    'warning',
                    (string)($smtpCheck['message'] ?? 'SMTP частично отвечает, но есть проблемы в handshake.')
                );
            }
            if (($mailLog['last_level'] ?? '') === 'ERROR') {
                return $this->makeServiceStatus(
                    'Почта',
                    'SMTP',
                    'warning',
                    'SMTP настроен, но последняя отправка завершилась ошибкой: ' . ($mailLog['last_message'] ?? 'неизвестная ошибка') . '.'
                );
            }

            return $this->makeServiceStatus(
                'Почта',
                'SMTP',
                'ok',
                $mailLog['last_level'] === 'INFO'
                    ? 'SMTP handshake пройден, последняя отправка зафиксирована успешно.'
                    : ((string)($smtpCheck['message'] ?? '') !== '' ? (string)$smtpCheck['message'] : 'SMTP-профиль заполнен и handshake пройден.')
            );
        }

        if (!function_exists('mail')) {
            return $this->makeServiceStatus(
                'Почта',
                strtoupper($driver),
                'error',
                'PHP mail() недоступна на сервере.'
            );
        }

        if (($mailLog['last_level'] ?? '') === 'ERROR') {
            return $this->makeServiceStatus(
                'Почта',
                strtoupper($driver),
                'warning',
                'Используется PHP mail(); последняя отправка завершилась ошибкой.'
            );
        }

        return $this->makeServiceStatus(
            'Почта',
            strtoupper($driver),
            $fromEmail !== '' ? 'info' : 'warning',
            $fromEmail !== ''
                ? 'Используется PHP mail(); активен базовый режим доставки.'
                : 'Используется PHP mail(); желательно заполнить email отправителя.'
        );
    }

    private function buildOauthServiceStatus(): array
    {
        $diagnostics = $this->collectOauthDiagnostics();
        $enabled = (int)($diagnostics['enabled'] ?? 0);
        $ready = (int)($diagnostics['ready'] ?? 0);
        $invalid = (int)($diagnostics['invalid'] ?? 0);
        $callbackMismatch = (int)($diagnostics['callback_mismatch'] ?? 0);
        $siteIssues = (int)($diagnostics['site_url_issues'] ?? 0);
        $hints = (array)($diagnostics['hints'] ?? []);

        if ($enabled === 0) {
            return $this->makeServiceStatus(
                'OAuth',
                '0 провайдеров',
                'info',
                'Ни один провайдер не включён.'
            );
        }

        if ($invalid > 0) {
            return $this->makeServiceStatus(
                'OAuth',
                $ready . ' / ' . $enabled,
                'error',
                $this->implodeLimitedHints($hints, 'Есть включённые провайдеры без обязательных ключей: ' . $invalid . '.')
            );
        }

        if ($callbackMismatch > 0 || $siteIssues > 0) {
            return $this->makeServiceStatus(
                'OAuth',
                $ready . ' / ' . $enabled,
                'warning',
                $this->implodeLimitedHints($hints, 'Есть замечания по callback URL и конфигурации сайта.')
            );
        }

        return $this->makeServiceStatus(
            'OAuth',
            $ready . ' / ' . $enabled,
            'ok',
            !empty($hints) ? $this->implodeLimitedHints($hints, 'Все включённые провайдеры выглядят готовыми по конфигурации.') : 'Все включённые провайдеры выглядят готовыми по конфигурации.'
        );
    }

    private function buildRssWidgetsServiceStatus(): array
    {
        $widgetsEnabled = !empty($this->config['rss_widgets_enabled']);
        $rssWidgets = $this->safeFindAll('rss_widgets', ['order' => 'sort_order ASC', 'limit' => 200]);
        $activeWidgets = array_values(array_filter($rssWidgets, static fn(array $row): bool => (string)($row['status'] ?? '') === 'active'));
        $activeCount = count($activeWidgets);
        $errorCount = 0;
        $staleCount = 0;

        foreach ($activeWidgets as $widget) {
            if (trim((string)($widget['last_error'] ?? '')) !== '') {
                $errorCount++;
            }
            $cacheMinutes = max(1, (int)($widget['cache_minutes'] ?? 30));
            $lastFetched = strtotime((string)($widget['last_fetched_at'] ?? '')) ?: 0;
            if ($lastFetched === 0 || $lastFetched < (time() - ($cacheMinutes * 120))) {
                $staleCount++;
            }
        }

        if (!$widgetsEnabled) {
            return $this->makeServiceStatus(
                'RSS-информеры',
                'выключены',
                'info',
                'Глобальный вывод RSS-информеров отключён в настройках.'
            );
        }

        if ($activeCount === 0) {
            return $this->makeServiceStatus(
                'RSS-информеры',
                '0 активных',
                'info',
                'Активные RSS-виджеты не настроены.'
            );
        }

        if ($errorCount > 0) {
            return $this->makeServiceStatus(
                'RSS-информеры',
                (string)$activeCount,
                'error',
                'У активных RSS-виджетов есть ошибки обновления: ' . $errorCount . '.'
            );
        }

        if ($staleCount > 0) {
            return $this->makeServiceStatus(
                'RSS-информеры',
                (string)$activeCount,
                'warning',
                'Есть RSS-виджеты с устаревшим или отсутствующим обновлением: ' . $staleCount . '.'
            );
        }

        return $this->makeServiceStatus(
            'RSS-информеры',
            (string)$activeCount,
            'ok',
            'Активные RSS-виджеты обновляются без видимых ошибок.'
        );
    }

    private function buildNewsletterServiceStatus(): array
    {
        $jobs = $this->safeFindAll('newsletter_jobs', ['order' => 'id DESC', 'limit' => 200]);
        $queued = 0;
        $processing = 0;
        $failed = 0;
        $stuck = 0;

        foreach ($jobs as $job) {
            $status = (string)($job['status'] ?? '');
            if ($status === 'queued') {
                $queued++;
                continue;
            }
            if ($status === 'processing') {
                $processing++;
                $startedAt = strtotime((string)($job['started_at'] ?? '')) ?: 0;
                if ($startedAt > 0 && $startedAt < (time() - 1800)) {
                    $stuck++;
                }
                continue;
            }
            if (in_array($status, ['failed', 'completed_with_errors'], true)) {
                $failed++;
            }
        }

        if ($failed > 0) {
            return $this->makeServiceStatus(
                'Очередь рассылки',
                'ошибок: ' . $failed,
                'error',
                'Есть задачи рассылки с ошибками или частичными сбоями.'
            );
        }

        if ($stuck > 0) {
            return $this->makeServiceStatus(
                'Очередь рассылки',
                'processing: ' . $processing,
                'warning',
                'Есть зависшие задачи в processing дольше 30 минут: ' . $stuck . '.'
            );
        }

        if ($queued > 0 || $processing > 0) {
            return $this->makeServiceStatus(
                'Очередь рассылки',
                'queued: ' . $queued . ', processing: ' . $processing,
                'info',
                'Очередь активна и не содержит явных ошибок.'
            );
        }

        return $this->makeServiceStatus(
            'Очередь рассылки',
            'пусто',
            'ok',
            'Задач в очереди нет, критичных ошибок не обнаружено.'
        );
    }

    private function buildCloudflareServiceStatus(): array
    {
        $module = (array)(($this->config['modules'] ?? [])['cloudflare_cdn'] ?? []);
        if (empty($module['enabled'])) {
            return $this->makeServiceStatus(
                'Cloudflare',
                'выключен',
                'info',
                'CDN-модуль отключён в настройках.'
            );
        }

        $apiToken = trim((string)($module['api_token'] ?? ''));
        $zoneId = trim((string)($module['zone_id'] ?? ''));
        if ($apiToken === '' || $zoneId === '') {
            return $this->makeServiceStatus(
                'Cloudflare',
                'неполная конфигурация',
                'error',
                'Для live-check нужен API Token и Zone ID.'
            );
        }

        $check = $this->getCloudflareHealthCheck();
        return $this->makeServiceStatus(
            'Cloudflare',
            (string)($check['value'] ?? 'неизвестно'),
            (string)($check['state'] ?? 'warning'),
            (string)($check['message'] ?? 'Не удалось определить состояние Cloudflare.')
        );
    }

    private function buildCloudBackupServiceStatus(): array
    {
        $module = (array)(($this->config['modules'] ?? [])['cloud_backup'] ?? []);
        $provider = trim((string)($module['provider'] ?? 'none'));

        if (empty($module['enabled']) || $provider === '' || $provider === 'none') {
            return $this->makeServiceStatus(
                'Cloud backup',
                'выключен',
                'info',
                'Облачное резервное копирование не настроено.'
            );
        }

        $check = $this->getCloudBackupHealthCheck();
        return $this->makeServiceStatus(
            'Cloud backup',
            (string)($check['value'] ?? $provider),
            (string)($check['state'] ?? 'warning'),
            (string)($check['message'] ?? 'Не удалось определить состояние Cloud backup.')
        );
    }

    private function buildCacheServiceStatus(): array
    {
        $cacheRoot = ROOT_DIR . '/cache';
        $templatesCache = $cacheRoot . '/templates';
        $dataCache = $cacheRoot . '/data';
        $templateEnabled = !empty($this->config['cache_templates']);
        $dataEnabled = !empty($this->config['cache_data']);
        $templateFiles = $this->countCacheFiles($templatesCache, ['html', 'php', 'cache']);
        $dataFiles = $this->countCacheFiles($dataCache, ['cache']);
        $problems = [];

        if ($templateEnabled && !$this->isCacheDirectoryHealthy($templatesCache)) {
            $problems[] = 'директория шаблонного кэша недоступна для записи';
        }
        if ($dataEnabled && !$this->isCacheDirectoryHealthy($dataCache)) {
            $problems[] = 'директория кэша данных недоступна для записи';
        }

        if (!empty($problems)) {
            return $this->makeServiceStatus(
                'Кэш',
                'T:' . ($templateEnabled ? 'on' : 'off') . ' / D:' . ($dataEnabled ? 'on' : 'off'),
                'error',
                implode('; ', $problems) . '.'
            );
        }

        if (!$templateEnabled && !$dataEnabled) {
            return $this->makeServiceStatus(
                'Кэш',
                'выключен',
                'info',
                'Шаблонный и дата-кэш отключены в настройках.'
            );
        }

        if (!$templateEnabled || !$dataEnabled) {
            return $this->makeServiceStatus(
                'Кэш',
                'T:' . ($templateEnabled ? 'on' : 'off') . ' / D:' . ($dataEnabled ? 'on' : 'off'),
                'warning',
                'Кэш включён частично. Файлов: шаблоны ' . $templateFiles . ', данные ' . $dataFiles . '.'
            );
        }

        return $this->makeServiceStatus(
            'Кэш',
            'T:' . $templateFiles . ' / D:' . $dataFiles,
            'ok',
            'Обе директории кэша доступны для записи.'
        );
    }

    private function makeServiceStatus(string $label, string $value, string $state, string $hint = '', string $url = ''): array
    {
        $state = in_array($state, ['ok', 'info', 'warning', 'error'], true) ? $state : 'info';
        $stateLabels = [
            'ok' => 'Норма',
            'info' => 'Инфо',
            'warning' => 'Внимание',
            'error' => 'Ошибка',
        ];

        return [
            'label' => $label,
            'value' => $value,
            'state' => $state,
            'ok' => $state === 'ok',
            'state_label' => $stateLabels[$state] ?? 'Инфо',
            'hint' => $hint,
            'url' => $url !== '' ? $url : $this->getServiceActionUrl($label),
        ];
    }

    private function getMailLogSummary(): array
    {
        if (!defined('DATA_DIR')) {
            return ['last_level' => '', 'last_message' => ''];
        }

        $path = DATA_DIR . '/logs/mail.log';
        if (!is_file($path)) {
            return ['last_level' => '', 'last_message' => ''];
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines) || empty($lines)) {
            return ['last_level' => '', 'last_message' => ''];
        }

        $line = trim((string)end($lines));
        if ($line === '') {
            return ['last_level' => '', 'last_message' => ''];
        }

        if (preg_match('/^\[[^\]]+\]\s+\[([A-Z]+)\]\s+(.+)$/', $line, $matches)) {
            return [
                'last_level' => strtoupper((string)($matches[1] ?? '')),
                'last_message' => trim((string)($matches[2] ?? '')),
            ];
        }

        return ['last_level' => '', 'last_message' => $line];
    }

    private function isCacheDirectoryHealthy(string $dir): bool
    {
        return is_dir($dir) && is_writable($dir);
    }

    private function getSystemAlerts(): array
    {
        $alerts = [];
        $mode = $this->getDbRuntimeMode();
        $diagnostics = $this->getDbDiagnostics();
        $lastError = trim($this->getDbRuntimeLastError());
        $pending = (int)($diagnostics['pending_events'] ?? 0);
        $conflicts = (int)($diagnostics['conflicts'] ?? 0);
        $nextPingAt = (int)($diagnostics['next_ping_at'] ?? 0);
        $nextPing = $nextPingAt > 0 ? date('d.m.Y H:i:s', $nextPingAt) : 'не запланирована';

        if ($mode === 'sqlite') {
            $message = 'Основная база MySQL недоступна. CMS временно работает через локальную SQLite-базу в режиме read/write. Новые изменения сохраняются в SQLite и append-only outbox. Ожидающих операций: ' . $pending . '. Следующая проверка MySQL: ' . $nextPing . '.';
            if ($lastError !== '') {
                $message .= ' Последняя ошибка: ' . $lastError;
            }
            $alerts[] = $this->makeAlert('danger', 'Активирован аварийный SQLite-режим', $message);
        } elseif ($mode === 'recovery') {
            $phase = (string)($diagnostics['recovery_phase'] ?? 'replay');
            $reason = trim((string)($diagnostics['recovery_pending_reason'] ?? ''));
            $mirrorPending = max(0, (int)($diagnostics['mirror_queue_unresolved'] ?? $diagnostics['mirror_queue_pending'] ?? 0));
            if ($phase === 'rebuild') {
                $title = 'Строится новое аварийное зеркало';
                $message = 'Аварийные изменения уже возвращены в MySQL. CMS пока обслуживается через SQLite, а новое зеркало строится из итоговой MySQL. В очереди зеркала: ' . $mirrorPending . '.';
            } elseif ($phase === 'cutover') {
                $title = 'Финальная сверка перед возвратом на MySQL';
                $message = 'Новое зеркало готово. Система ждёт короткое окно без активной SQLite-записи, переносит поздний хвост и после проверки автоматически переключится на MySQL. Поздних событий: ' . $pending . '.';
            } else {
                $title = 'Возвращаются аварийные изменения в MySQL';
                $message = 'MySQL снова доступна. CMS продолжает работать через SQLite, пока только изменения аварийного периода переносятся в MySQL. Ожидающих операций: ' . $pending . ', конфликтов: ' . $conflicts . '.';
            }
            if ($reason !== '') {
                $message .= ' Текущий этап: ' . $reason;
            }
            $alerts[] = $this->makeAlert('warning', $title, $message);
        } elseif ($mode === 'degraded') {
            $alerts[] = $this->makeAlert(
                'danger',
                'Недоступны основная и аварийная базы данных',
                'MySQL и SQLite failover не могут обслуживать запросы. Запись данных должна считаться заблокированной. Проверьте MySQL, расширение pdo_sqlite и права на data/failover/. ' . ($lastError !== '' ? 'Ошибка: ' . $lastError : '')
            );
        } elseif ($mode === 'sqlite_standalone') {
            $alerts[] = $this->makeAlert(
                'info',
                'SQLite работает как основная автономная база',
                'Это штатный режим без MySQL. Данные сохраняются в локальной SQLite-базе с транзакциями и WAL-журналом.'
            );
        } elseif ($mode === 'file') {
            $alerts[] = $this->makeAlert(
                'warning',
                'Активен JSON legacy-режим',
                'CMS работает через JSON-файлы для обратной совместимости. Для новой установки рекомендуется SQLite standalone или MySQL + SQLite failover.'
            );
        }

        if ($conflicts > 0) {
            $alerts[] = $this->makeAlert(
                'danger',
                'Обнаружены конфликты обратной репликации',
                'Автоматический replay пока не смог завершить восстановление. Необработанных конфликтов: ' . $conflicts . '. Повторные DDL, уже применённые в MySQL, закрываются автоматически; ручной разбор нужен только для действительно нестандартных или повреждённых событий.'
            );
        }

        $mailAlerts = $this->getMailAlerts();
        $alerts = array_merge($alerts, $mailAlerts);

        $oauthAlerts = $this->getOauthAlerts();
        $alerts = array_merge($alerts, $oauthAlerts);

        $jobs = $this->safeFindAll('newsletter_jobs', ['order' => 'id DESC', 'limit' => 50]);
        $failedJobs = count(array_filter($jobs, static fn(array $row): bool => in_array((string)($row['status'] ?? ''), ['failed', 'completed_with_errors'], true)));
        $stuckJobs = count(array_filter($jobs, static function (array $row): bool {
            if ((string)($row['status'] ?? '') !== 'processing') {
                return false;
            }
            $startedAt = strtotime((string)($row['started_at'] ?? '')) ?: 0;
            return $startedAt > 0 && $startedAt < (time() - 1800);
        }));
        if ($failedJobs > 0) {
            $alerts[] = $this->makeAlert(
                'warning',
                'Есть проблемные задачи рассылки',
                'В очереди рассылки найдено задач с ошибками: ' . $failedJobs . '.'
            );
        }
        if ($stuckJobs > 0) {
            $alerts[] = $this->makeAlert(
                'warning',
                'Есть зависшие задачи рассылки',
                'Задачи в processing висят дольше 30 минут: ' . $stuckJobs . '.'
            );
        }

        $rssWidgets = $this->safeFindAll('rss_widgets', ['order' => 'id DESC', 'limit' => 50]);
        $brokenWidgets = array_filter($rssWidgets, static fn(array $row): bool => trim((string)($row['last_error'] ?? '')) !== '');
        $staleWidgets = array_filter($rssWidgets, static function (array $row): bool {
            if ((string)($row['status'] ?? 'active') !== 'active') {
                return false;
            }
            $lastFetchedAt = strtotime((string)($row['last_fetched_at'] ?? '')) ?: 0;
            return $lastFetchedAt > 0 && $lastFetchedAt < (time() - 86400 * 2);
        });
        if (!empty($brokenWidgets)) {
            $alerts[] = $this->makeAlert(
                'warning',
                'Есть RSS-информеры с ошибками',
                'Ошибки обновления есть у виджетов: ' . count($brokenWidgets) . '.'
            );
        }
        if (!empty($staleWidgets)) {
            $alerts[] = $this->makeAlert(
                'info',
                'Часть RSS-информеров давно не обновлялась',
                'Просроченных по обновлению RSS-виджетов: ' . count($staleWidgets) . '.'
            );
        }

        $cacheRoot = ROOT_DIR . '/cache';
        $templatesCache = $cacheRoot . '/templates';
        $dataCache = $cacheRoot . '/data';
        if (!empty($this->config['cache_templates']) && !$this->isCacheDirectoryHealthy($templatesCache)) {
            $alerts[] = $this->makeAlert(
                'danger',
                'Каталог шаблонного кэша недоступен',
                'CMS попыталась автоматически создать папку cache/templates, но каталог отсутствует или PHP-процесс не может записывать в него файлы. Проверьте владельца и права доступа.'
            );
        }
        if (!empty($this->config['cache_data']) && !$this->isCacheDirectoryHealthy($dataCache)) {
            $alerts[] = $this->makeAlert(
                'danger',
                'Каталог кэша данных недоступен',
                'CMS попыталась автоматически создать папку cache/data, но каталог отсутствует или PHP-процесс не может записывать в него файлы. Проверьте владельца и права доступа.'
            );
        }

        $recentFailedLogins = $this->countRecentFailedLogins(3600);
        if ($recentFailedLogins >= 5) {
            $alerts[] = $this->makeAlert(
                'warning',
                'Зафиксирована повышенная активность неудачных входов',
                'Неудачных попыток входа за последний час: ' . $recentFailedLogins . '.'
            );
        }

        $cloudflareAlert = $this->getCloudflareAlert();
        if ($cloudflareAlert !== null) {
            $alerts[] = $cloudflareAlert;
        }

        $cloudBackupAlert = $this->getCloudBackupAlert();
        if ($cloudBackupAlert !== null) {
            $alerts[] = $cloudBackupAlert;
        }

        try {
            $migrationStatus = (new \Enix\Database\MigrationRunner($this->db))->inspect();
            $pendingMigrations = (int)($migrationStatus['pending_count'] ?? 0);
            $changedMigrations = (int)($migrationStatus['changed_count'] ?? 0);
            if ($pendingMigrations > 0) {
                $alerts[] = $this->makeAlert(
                    'warning',
                    'Обнаружены неприменённые миграции базы данных',
                    'Ожидают применения: ' . $pendingMigrations . '. Нажмите на уведомление, чтобы перейти в центр миграций и применить обновления базы данных.',
                    '?page=migrations'
                );
            }
            if ($changedMigrations > 0) {
                $alerts[] = $this->makeAlert(
                    'danger',
                    'Изменены файлы уже применённых миграций',
                    'Изменённых файлов: ' . $changedMigrations . '. Нажмите на уведомление, чтобы перейти в центр миграций и проверить контрольные суммы.',
                    '?page=migrations'
                );
            }
        } catch (\Throwable $e) {
            // Dashboard не должен падать из-за необязательной диагностики миграций.
        }

        if (empty($alerts)) {
            $alerts[] = $this->makeAlert(
                'success',
                'Критичных предупреждений нет',
                'Ключевые сервисы панели прошли экспресс-проверку без явных проблем.'
            );
        }

        $priority = ['danger' => 0, 'warning' => 1, 'info' => 2, 'success' => 3];
        usort($alerts, static function (array $a, array $b) use ($priority): int {
            return ($priority[$a['level']] ?? 9) <=> ($priority[$b['level']] ?? 9);
        });

        return array_slice($alerts, 0, 6);
    }

    private function makeAlert(string $level, string $title, string $message, string $url = ''): array
    {
        $level = in_array($level, ['success', 'info', 'warning', 'danger'], true) ? $level : 'info';

        return [
            'level' => $level,
            'title' => $title,
            'message' => $message,
            'url' => $url !== '' ? $url : $this->getAlertActionUrl($title),
        ];
    }

    private function getMailAlerts(): array
    {
        $alerts = [];
        $driver = strtolower(trim((string)($this->config['mail_driver'] ?? 'mail')));
        $fromEmail = trim((string)($this->config['mail_from_email'] ?? ''));
        $mailLog = $this->getMailLogSummary();

        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $alerts[] = $this->makeAlert(
                'warning',
                'Почтовый профиль заполнен не полностью',
                'Не задан корректный email отправителя.'
            );
        }

        if ($driver === 'smtp') {
            $host = trim((string)($this->config['mail_host'] ?? ''));
            $port = (int)($this->config['mail_port'] ?? 0);
            if ($host === '' || $port <= 0 || $port > 65535) {
                $alerts[] = $this->makeAlert(
                    'danger',
                    'SMTP настроен неполностью',
                    'Для SMTP требуется корректный host и port.'
                );
            }

            $smtpCheck = $this->getSmtpHealthCheck();
            if (($smtpCheck['state'] ?? '') === 'error') {
                $alerts[] = $this->makeAlert(
                    'danger',
                    'SMTP live-check завершился ошибкой',
                    (string)($smtpCheck['message'] ?? 'Не удалось выполнить SMTP handshake.')
                );
            } elseif (($smtpCheck['state'] ?? '') === 'warning') {
                $alerts[] = $this->makeAlert(
                    'warning',
                    'SMTP handshake отработал не полностью',
                    (string)($smtpCheck['message'] ?? 'Соединение с SMTP нестабильно.')
                );
            }
        }

        if (($mailLog['last_level'] ?? '') === 'ERROR') {
            $alerts[] = $this->makeAlert(
                'warning',
                'Почтовый сервис недавно вернул ошибку',
                trim((string)($mailLog['last_message'] ?? '')) !== ''
                    ? (string)$mailLog['last_message']
                    : 'Последняя запись в mail.log содержит ошибку.'
            );
        }

        return $alerts;
    }

    private function getSmtpHealthCheck(): array
    {
        return $this->runCachedHealthCheck('smtp', 300, function (): array {
            $host = trim((string)($this->config['mail_host'] ?? ''));
            $port = (int)($this->config['mail_port'] ?? 25);
            $encryption = strtolower(trim((string)($this->config['mail_encryption'] ?? 'none')));
            $username = trim((string)($this->config['mail_username'] ?? ''));
            $password = (string)($this->config['mail_password'] ?? '');

            if ($host === '' || $port <= 0 || $port > 65535) {
                return ['state' => 'error', 'message' => 'SMTP host/port не заданы корректно.'];
            }

            $transportHost = $encryption === 'ssl' ? 'ssl://' . $host : $host;
            $errno = 0;
            $errstr = '';
            $socket = @stream_socket_client($transportHost . ':' . $port, $errno, $errstr, 6, STREAM_CLIENT_CONNECT);
            if (!is_resource($socket)) {
                return ['state' => 'error', 'message' => 'SMTP connect failed: ' . ($errstr !== '' ? $errstr : ('#' . $errno)) . '.'];
            }

            stream_set_timeout($socket, 6);

            try {
                $banner = $this->smtpReadResponse($socket);
                if (!$this->smtpCodeMatches($banner, [220])) {
                    return ['state' => 'error', 'message' => 'SMTP сервер не прислал корректный greeting: ' . $this->smtpCompactLine($banner)];
                }

                $helloHost = parse_url((string)($this->config['site_url'] ?? ''), PHP_URL_HOST) ?: 'localhost';
                $this->smtpWriteLine($socket, 'EHLO ' . $helloHost);
                $ehlo = $this->smtpReadResponse($socket, true);
                if (!$this->smtpCodeMatches($ehlo, [250])) {
                    return ['state' => 'error', 'message' => 'SMTP EHLO отклонён: ' . $this->smtpCompactLine($ehlo)];
                }

                if (in_array($encryption, ['tls', 'starttls'], true)) {
                    $this->smtpWriteLine($socket, 'STARTTLS');
                    $startTls = $this->smtpReadResponse($socket);
                    if (!$this->smtpCodeMatches($startTls, [220])) {
                        return ['state' => 'error', 'message' => 'STARTTLS отклонён: ' . $this->smtpCompactLine($startTls)];
                    }
                    if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                        return ['state' => 'error', 'message' => 'Не удалось включить TLS после STARTTLS.'];
                    }
                    $this->smtpWriteLine($socket, 'EHLO ' . $helloHost);
                    $ehloTls = $this->smtpReadResponse($socket, true);
                    if (!$this->smtpCodeMatches($ehloTls, [250])) {
                        return ['state' => 'warning', 'message' => 'TLS включён, но повторный EHLO завершился нестабильно: ' . $this->smtpCompactLine($ehloTls)];
                    }
                }

                if ($username !== '') {
                    $this->smtpWriteLine($socket, 'AUTH LOGIN');
                    $authStart = $this->smtpReadResponse($socket);
                    if (!$this->smtpCodeMatches($authStart, [334])) {
                        return ['state' => 'error', 'message' => 'SMTP AUTH LOGIN недоступен: ' . $this->smtpCompactLine($authStart)];
                    }

                    $this->smtpWriteLine($socket, base64_encode($username));
                    $authUser = $this->smtpReadResponse($socket);
                    if (!$this->smtpCodeMatches($authUser, [334])) {
                        return ['state' => 'error', 'message' => 'SMTP сервер не принял логин: ' . $this->smtpCompactLine($authUser)];
                    }

                    $this->smtpWriteLine($socket, base64_encode($password));
                    $authPass = $this->smtpReadResponse($socket);
                    if (!$this->smtpCodeMatches($authPass, [235])) {
                        return ['state' => 'error', 'message' => 'SMTP авторизация отклонена: ' . $this->smtpCompactLine($authPass)];
                    }
                }

                $this->smtpWriteLine($socket, 'QUIT');
                $this->smtpReadResponse($socket);

                $label = 'SMTP: ' . $host . ':' . $port;
                return ['state' => 'ok', 'message' => 'SMTP handshake пройден: ' . $label . '.', 'value' => $label];
            } finally {
                fclose($socket);
            }
        });
    }

    private function getOauthAlerts(): array
    {
        $alerts = [];
        $diagnostics = $this->collectOauthDiagnostics();
        $enabledCount = (int)($diagnostics['enabled'] ?? 0);
        $ready = (int)($diagnostics['ready'] ?? 0);
        $invalid = (int)($diagnostics['invalid'] ?? 0);
        $callbackMismatch = (int)($diagnostics['callback_mismatch'] ?? 0);
        $siteIssues = (int)($diagnostics['site_url_issues'] ?? 0);
        $scopesIssues = (int)($diagnostics['scope_issues'] ?? 0);
        $hints = (array)($diagnostics['hints'] ?? []);

        if ($enabledCount > 0 && $ready === 0) {
            $alerts[] = $this->makeAlert(
                'danger',
                'OAuth включён без готовых провайдеров',
                $this->implodeLimitedHints($hints, 'Есть активные провайдеры, но ни один не настроен полностью.')
            );
        } elseif ($enabledCount > 0 && $invalid > 0) {
            $alerts[] = $this->makeAlert(
                'warning',
                'Часть OAuth-провайдеров настроена не полностью',
                $this->implodeLimitedHints($hints, 'Готово провайдеров: ' . $ready . ' из ' . $enabledCount . '.')
            );
        }

        if ($enabledCount > 0 && ($callbackMismatch > 0 || $siteIssues > 0)) {
            $alerts[] = $this->makeAlert(
                'warning',
                'Есть замечания по callback URL OAuth',
                $this->implodeLimitedHints($hints, 'Callback-ссылки могут формироваться некорректно.')
            );
        }

        if ($enabledCount > 0 && $scopesIssues > 0) {
            $alerts[] = $this->makeAlert(
                'info',
                'Для части OAuth-провайдеров не заданы scopes',
                $this->implodeLimitedHints($hints, 'Рекомендуется явно задать scopes для включённых провайдеров.')
            );
        }

        return $alerts;
    }

    private function collectOauthDiagnostics(): array
    {
        $providers = (array)($this->config['social_auth'] ?? []);
        $siteUrl = rtrim((string)($this->config['site_url'] ?? ''), '/');
        $enabled = 0;
        $ready = 0;
        $invalid = 0;
        $callbackMismatch = 0;
        $siteUrlIssues = 0;
        $scopeIssues = 0;
        $hints = [];

        foreach ($providers as $providerKey => $settings) {
            if (!is_array($settings) || empty($settings['enabled'])) {
                continue;
            }

            $enabled++;
            $normalized = array_map(static fn($value): string => trim((string)$value), $settings);
            $providerLabel = strtoupper((string)$providerKey);

            if ($providerKey === 'telegram') {
                $isReady = $normalized['bot_token'] !== '' && $normalized['bot_username'] !== '';
            } else {
                $isReady = $normalized['client_id'] !== '' && $normalized['client_secret'] !== '';
            }

            if (!$isReady) {
                $invalid++;
                $hints[] = $providerLabel . ': не заполнены обязательные ключи';
                continue;
            }

            $ready++;

            if ($siteUrl === '' || !filter_var($siteUrl, FILTER_VALIDATE_URL)) {
                $siteUrlIssues++;
                $hints[] = $providerLabel . ': site_url не задан или некорректен';
            }

            $expectedRedirect = $siteUrl !== '' ? $siteUrl . '/auth/' . $providerKey . '/callback' : '';
            $configuredRedirect = trim((string)($normalized['redirect_uri'] ?? ''));
            if ($configuredRedirect !== '' && $expectedRedirect !== '' && rtrim($configuredRedirect, '/') !== $expectedRedirect) {
                $callbackMismatch++;
                $hints[] = $providerLabel . ': redirect_uri не совпадает с ожидаемым callback';
            }

            if ($providerKey !== 'telegram' && empty($normalized['scope'])) {
                $scopeIssues++;
                $hints[] = $providerLabel . ': scopes не заданы';
            }
        }

        return [
            'enabled' => $enabled,
            'ready' => $ready,
            'invalid' => $invalid,
            'callback_mismatch' => $callbackMismatch,
            'site_url_issues' => $siteUrlIssues,
            'scope_issues' => $scopeIssues,
            'hints' => array_values(array_unique($hints)),
        ];
    }

    private function implodeLimitedHints(array $hints, string $fallback, int $limit = 3): string
    {
        $hints = array_values(array_filter(array_map(static fn($item): string => trim((string)$item), $hints)));
        if (empty($hints)) {
            return $fallback;
        }

        $selected = array_slice($hints, 0, $limit);
        $text = implode('; ', $selected);
        if (count($hints) > $limit) {
            $text .= '; ещё ' . (count($hints) - $limit);
        }

        return $text . '.';
    }

    private function getCloudflareAlert(): ?array
    {
        $module = (array)(($this->config['modules'] ?? [])['cloudflare_cdn'] ?? []);
        if (empty($module['enabled'])) {
            return null;
        }

        $apiToken = trim((string)($module['api_token'] ?? ''));
        $zoneId = trim((string)($module['zone_id'] ?? ''));
        if ($apiToken === '' || $zoneId === '') {
            return $this->makeAlert(
                'warning',
                'CDN Security Center включён с неполной конфигурацией',
                'Для модуля CDN нужен API Token и Zone ID.'
            );
        }

        return null;
    }

    private function getCloudflareHealthCheck(): array
    {
        return $this->runCachedHealthCheck('cloudflare', 300, function (): array {
            $module = (array)(($this->config['modules'] ?? [])['cloudflare_cdn'] ?? []);
            $apiToken = trim((string)($module['api_token'] ?? ''));
            $zoneId = trim((string)($module['zone_id'] ?? ''));

            if ($apiToken === '' || $zoneId === '') {
                return ['state' => 'error', 'value' => 'неполная конфигурация', 'message' => 'Не заданы API Token и Zone ID.'];
            }

            $response = $this->performJsonHttpRequest(
                'https://api.cloudflare.com/client/v4/zones/' . rawurlencode($zoneId),
                [
                    'Authorization: Bearer ' . $apiToken,
                    'Accept: application/json',
                ],
                8
            );

            if (!($response['success'] ?? false)) {
                return ['state' => 'error', 'value' => 'API недоступен', 'message' => (string)($response['error'] ?? 'Cloudflare API недоступен.')];
            }

            $payload = (array)($response['json'] ?? []);
            if (empty($payload['success'])) {
                $errors = (array)($payload['errors'] ?? []);
                $first = is_array($errors[0] ?? null) ? (string)($errors[0]['message'] ?? '') : '';
                return ['state' => 'error', 'value' => 'ошибка API', 'message' => $first !== '' ? $first : 'Cloudflare API вернул ошибку.'];
            }

            $zone = (array)($payload['result'] ?? []);
            $zoneName = trim((string)($zone['name'] ?? $zoneId));
            $zoneStatus = trim((string)($zone['status'] ?? 'unknown'));
            $state = $zoneStatus === 'active' ? 'ok' : 'warning';

            return [
                'state' => $state,
                'value' => $zoneName,
                'message' => 'Cloudflare API отвечает. Статус зоны: ' . ($zoneStatus !== '' ? $zoneStatus : 'unknown') . '.',
            ];
        });
    }

    private function getCloudBackupAlert(): ?array
    {
        $module = (array)(($this->config['modules'] ?? [])['cloud_backup'] ?? []);
        if (empty($module['enabled'])) {
            return null;
        }

        $provider = trim((string)($module['provider'] ?? 'none'));
        if ($provider === 'yandex' && trim((string)($module['yandex_token'] ?? '')) === '') {
            return $this->makeAlert(
                'warning',
                'Cloud backup Yandex настроен не полностью',
                'Не задан OAuth token для резервного копирования в Yandex Disk.'
            );
        }

        if ($provider === 'google') {
            $googleToken = trim((string)($module['google_token'] ?? ''));
            $folderId = trim((string)($module['google_folder_id'] ?? ''));
            if ($googleToken === '' || $folderId === '') {
                return $this->makeAlert(
                    'warning',
                    'Cloud backup Google настроен не полностью',
                    'Для Google Drive нужен token и идентификатор папки.'
                );
            }
        }

        return null;
    }

    private function getCloudBackupHealthCheck(): array
    {
        return $this->runCachedHealthCheck('cloud_backup', 300, function (): array {
            $module = (array)(($this->config['modules'] ?? [])['cloud_backup'] ?? []);
            $provider = trim((string)($module['provider'] ?? 'none'));

            if ($provider === '' || $provider === 'none') {
                return ['state' => 'info', 'value' => 'выключен', 'message' => 'Cloud backup не активирован.'];
            }

            if ($provider === 'yandex') {
                $token = trim((string)($module['yandex_token'] ?? ''));
                $folder = trim((string)($module['yandex_folder'] ?? '/EnixPlatformBackups'));
                if ($token === '') {
                    return ['state' => 'error', 'value' => 'Yandex Disk', 'message' => 'Не задан OAuth token Yandex Disk.'];
                }
                $response = $this->performJsonHttpRequest(
                    'https://cloud-api.yandex.net/v1/disk/resources?path=' . rawurlencode($folder),
                    [
                        'Authorization: OAuth ' . $token,
                        'Accept: application/json',
                    ],
                    8
                );

                if (!($response['success'] ?? false)) {
                    return ['state' => 'error', 'value' => 'Yandex Disk', 'message' => (string)($response['error'] ?? 'Yandex Disk API недоступен.')];
                }

                $statusCode = (int)($response['status_code'] ?? 0);
                if ($statusCode === 404) {
                    return ['state' => 'warning', 'value' => 'Yandex Disk', 'message' => 'Токен валиден, но папка ' . $folder . ' не найдена.'];
                }
                if ($statusCode >= 200 && $statusCode < 300) {
                    return ['state' => 'ok', 'value' => 'Yandex Disk', 'message' => 'Yandex Disk API отвечает, папка резервных копий доступна.'];
                }

                return ['state' => 'error', 'value' => 'Yandex Disk', 'message' => 'Yandex Disk вернул код ' . $statusCode . '.'];
            }

            if ($provider === 'google') {
                $token = trim((string)($module['google_token'] ?? ''));
                $folderId = trim((string)($module['google_folder_id'] ?? ''));
                if ($token === '' || $folderId === '') {
                    return ['state' => 'error', 'value' => 'Google Drive', 'message' => 'Для Google Drive нужен token и folder ID.'];
                }
                $response = $this->performJsonHttpRequest(
                    'https://www.googleapis.com/drive/v3/files/' . rawurlencode($folderId) . '?fields=id,name,mimeType',
                    [
                        'Authorization: Bearer ' . $token,
                        'Accept: application/json',
                    ],
                    8
                );

                if (!($response['success'] ?? false)) {
                    return ['state' => 'error', 'value' => 'Google Drive', 'message' => (string)($response['error'] ?? 'Google Drive API недоступен.')];
                }

                $payload = (array)($response['json'] ?? []);
                $name = trim((string)($payload['name'] ?? $folderId));
                $mimeType = trim((string)($payload['mimeType'] ?? ''));
                $state = $mimeType === 'application/vnd.google-apps.folder' ? 'ok' : 'warning';

                return [
                    'state' => $state,
                    'value' => 'Google Drive',
                    'message' => $state === 'ok'
                        ? 'Google Drive API отвечает, папка "' . $name . '" доступна.'
                        : 'Google Drive ответил, но целевой объект не выглядит как папка.',
                ];
            }

            return ['state' => 'warning', 'value' => $provider, 'message' => 'Неизвестный провайдер cloud backup.'];
        });
    }

    private function countRecentFailedLogins(int $periodSeconds): int
    {
        $rows = $this->safeFindAll('login_attempts', ['order' => 'attempted_at DESC', 'limit' => 200]);
        $threshold = time() - max(60, $periodSeconds);
        $count = 0;

        foreach ($rows as $row) {
            if (!empty($row['success'])) {
                continue;
            }
            $attemptedAt = strtotime((string)($row['attempted_at'] ?? '')) ?: 0;
            if ($attemptedAt >= $threshold) {
                $count++;
            }
        }

        return $count;
    }

    private function normalizeActivityItem(array $item): array
    {
        $level = (string)($item['level'] ?? 'info');
        if (!in_array($level, ['success', 'info', 'warning', 'danger'], true)) {
            $level = 'info';
        }

        return [
            'type' => (string)($item['type'] ?? ''),
            'title' => trim((string)($item['title'] ?? 'Событие')),
            'actor' => trim((string)($item['actor'] ?? '')),
            'ip_address' => trim((string)($item['ip_address'] ?? '')),
            'created_at' => trim((string)($item['created_at'] ?? '')),
            'context_preview' => trim((string)($item['context_preview'] ?? '')),
            'badge' => trim((string)($item['badge'] ?? 'Журнал')),
            'level' => $level,
        ];
    }

    private function humanizeAdminActionKey(string $actionKey): string
    {
        $map = [
            'admin_post_action' => 'Изменение данных в панели',
            'admin_login_success' => 'Успешный вход в панель',
            'admin_logout' => 'Выход из панели',
            'settings_saved' => 'Сохранены системные настройки',
            'comment_updated' => 'Изменён комментарий',
            'comment_deleted' => 'Удалён комментарий',
            'newsletter_job_created' => 'Создана задача рассылки',
            'newsletter_queue_processed' => 'Обработана очередь рассылки',
            'rss_widget_saved' => 'Изменён RSS-информер',
            'social_provider_saved' => 'Изменены OAuth-провайдеры',
        ];

        if (isset($map[$actionKey])) {
            return $map[$actionKey];
        }

        return $this->humanizeKey($actionKey);
    }

    private function humanizeSecurityEventKey(string $eventKey): string
    {
        $map = [
            'login_success' => 'Успешный вход пользователя',
            'login_failed' => 'Неудачный вход пользователя',
            'login_locked' => 'Сработала блокировка входа',
            'email_2fa_required' => 'Запрошен второй фактор по email',
            'email_2fa_verified' => 'Пройден второй фактор по email',
            'oauth_start' => 'Запущен OAuth-вход',
            'oauth_callback' => 'Завершён OAuth callback',
            'comment_created' => 'Создан комментарий',
            'comment_vote' => 'Голос по комментарию',
            'profile_updated' => 'Обновлён профиль',
            'message_sent' => 'Отправлено личное сообщение',
        ];

        if (isset($map[$eventKey])) {
            return $map[$eventKey];
        }

        return $this->humanizeKey($eventKey);
    }

    private function humanizeNewsletterStatus(string $status): string
    {
        return match ($status) {
            'queued' => 'в очереди',
            'processing' => 'в обработке',
            'failed' => 'завершилась с ошибкой',
            'completed_with_errors' => 'завершилась частично',
            'completed' => 'успешно завершена',
            default => $this->humanizeKey($status),
        };
    }

    private function securityEventLevel(string $eventKey): string
    {
        return match ($eventKey) {
            'login_failed', 'login_locked' => 'warning',
            default => 'info',
        };
    }

    private function humanizeKey(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return 'Событие';
        }

        $key = preg_replace('/[_\-]+/', ' ', $key) ?? $key;
        $key = mb_convert_case($key, MB_CASE_TITLE, 'UTF-8');

        return $key;
    }

    private function getServiceActionUrl(string $label): string
    {
        return match ($label) {
            'Почта' => '?page=settings#mail',
            'OAuth' => '?page=social',
            'RSS-информеры' => '?page=rsswidgets',
            'Очередь рассылки' => '?page=email_center&section=queue',
            'Cloudflare' => '?page=integrations&action=cloudflare',
            'Cloud backup' => '?page=integrations&action=cloud_backup',
            'Кэш' => '?page=settings#optimization',
            'База данных' => '?page=backup',
            default => '',
        };
    }

    private function getAlertActionUrl(string $title): string
    {
        $map = [
            'Активирован аварийный SQLite-режим' => '?page=failover',
            'Выполняется восстановление SQLite → MySQL' => '?page=failover',
            'Недоступны основная и аварийная базы данных' => '?page=failover',
            'SQLite работает как основная автономная база' => '?page=failover',
            'Активен JSON legacy-режим' => '?page=failover',
            'Обнаружены конфликты обратной репликации' => '?page=failover',
            'Есть проблемные задачи рассылки' => '?page=email_center&section=queue',
            'Есть зависшие задачи рассылки' => '?page=email_center&section=queue',
            'Почтовый профиль заполнен не полностью' => '?page=settings#mail',
            'SMTP настроен неполностью' => '?page=settings#mail',
            'SMTP live-check завершился ошибкой' => '?page=settings#mail',
            'SMTP handshake отработал не полностью' => '?page=settings#mail',
            'Почтовый сервис недавно вернул ошибку' => '?page=settings#mail',
            'OAuth включён без готовых провайдеров' => '?page=social',
            'Часть OAuth-провайдеров настроена не полностью' => '?page=social',
            'Есть замечания по callback URL OAuth' => '?page=social',
            'Для части OAuth-провайдеров не заданы scopes' => '?page=social',
            'Есть RSS-информеры с ошибками' => '?page=rsswidgets',
            'Часть RSS-информеров давно не обновлялась' => '?page=rsswidgets',
            'Каталог шаблонного кэша недоступен' => '?page=settings#optimization',
            'Каталог кэша данных недоступен' => '?page=settings#optimization',
            'Зафиксирована повышенная активность неудачных входов' => '?page=logs',
            'CDN Security Center включён с неполной конфигурацией' => '?page=integrations&action=cloudflare',
            'Cloud backup Yandex настроен не полностью' => '?page=integrations&action=cloud_backup',
            'Cloud backup Google настроен не полностью' => '?page=integrations&action=cloud_backup',
        ];

        return $map[$title] ?? '';
    }

    private function resolveDashboardAuthorName(array $post): string
    {
        $authorName = trim((string)($post['author_name'] ?? ''));
        if ($authorName !== '') {
            return $authorName;
        }

        $authorId = (int)($post['author_id'] ?? $post['user_id'] ?? 0);
        if ($authorId > 0) {
            try {
                $user = $this->db->findOne('users', ['id' => $authorId]);
                if (is_array($user)) {
                    $resolved = trim((string)($user['name'] ?? $user['username'] ?? ''));
                    if ($resolved !== '') {
                        return $resolved;
                    }
                }
            } catch (Throwable $e) {
            }
        }

        return 'Автор не указан';
    }

    private function resolveDashboardCategoryName(array $post): string
    {
        $categoryName = trim((string)($post['category_name'] ?? ''));
        if ($categoryName !== '') {
            return $categoryName;
        }

        $categoryId = (int)($post['category_id'] ?? 0);
        if ($categoryId > 0) {
            try {
                $category = $this->db->findOne('categories', ['id' => $categoryId]);
                if (is_array($category)) {
                    return trim((string)($category['name'] ?? ''));
                }
            } catch (Throwable $e) {
            }
        }

        return '';
    }

    private function buildDashboardPostPreview(array $post, int $limit = 400): string
    {
        $sources = [
            (string)($post['short_content'] ?? ''),
            (string)($post['content'] ?? ''),
            (string)($post['full_content'] ?? ''),
            (string)($post['description'] ?? ''),
        ];

        foreach ($sources as $source) {
            $excerpt = $this->buildPlainExcerpt($source, $limit);
            if ($excerpt !== '') {
                return $excerpt;
            }
        }

        return '';
    }

    private function buildDashboardPostHoverPreview(array $post, int $paragraphLimit = 8, int $charLimit = 1600): string
    {
        $sources = [
            (string)($post['content'] ?? ''),
            (string)($post['full_content'] ?? ''),
            (string)($post['short_content'] ?? ''),
            (string)($post['description'] ?? ''),
        ];

        foreach ($sources as $source) {
            $preview = $this->buildParagraphPreview($source, $paragraphLimit, $charLimit);
            if ($preview !== '') {
                return $preview;
            }
        }

        return '';
    }

    private function buildPlainExcerpt(string $content, int $limit): string
    {
        $content = \Enix\Content\EditorPlaceholderSanitizer::plainText($content);

        if ($content === '') {
            return '';
        }

        if (mb_strlen($content, 'UTF-8') <= $limit) {
            return $content;
        }

        $snippet = mb_substr($content, 0, $limit, 'UTF-8');
        $lastSpace = mb_strrpos($snippet, ' ', 0, 'UTF-8');
        if ($lastSpace !== false && $lastSpace > ($limit * 0.65)) {
            $snippet = mb_substr($snippet, 0, $lastSpace, 'UTF-8');
        }

        return rtrim($snippet, " \t\n\r\0\x0B.,;:!?") . '...';
    }

    private function buildParagraphPreview(string $content, int $paragraphLimit, int $charLimit): string
    {
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $content = \Enix\Content\EditorPlaceholderSanitizer::strip($content);
        $content = preg_replace('/<(br|\\/p|\\/div|\\/li)\\b[^>]*>/iu', "\n", $content) ?? $content;
        $content = strip_tags($content);
        $content = preg_replace("/\r\n?/", "\n", $content) ?? $content;
        $content = preg_replace("/\n{3,}/", "\n\n", $content) ?? $content;
        $content = trim($content);

        if ($content === '') {
            return '';
        }

        $paragraphs = preg_split("/\n\s*\n/u", $content) ?: [];
        $paragraphs = array_values(array_filter(array_map(static function (string $paragraph): string {
            $paragraph = preg_replace('/\s+/u', ' ', trim($paragraph)) ?? trim($paragraph);
            return $paragraph;
        }, $paragraphs)));

        if (empty($paragraphs)) {
            return $this->buildPlainExcerpt($content, min($charLimit, 900));
        }

        $selected = [];
        $currentLength = 0;
        foreach ($paragraphs as $paragraph) {
            $nextLength = $currentLength + mb_strlen($paragraph, 'UTF-8');
            if (!empty($selected) && $nextLength > $charLimit) {
                break;
            }
            $selected[] = $paragraph;
            $currentLength = $nextLength;
            if (count($selected) >= max(1, $paragraphLimit)) {
                break;
            }
        }

        return trim(implode("\n\n", $selected));
    }

    private function runCachedHealthCheck(string $key, int $ttl, callable $callback): array
    {
        $ttl = max(30, $ttl);
        $cache = $this->loadDashboardHealthCache();
        $entry = $cache[$key] ?? null;
        $now = time();

        if (is_array($entry) && (int)($entry['checked_at'] ?? 0) >= ($now - $ttl) && is_array($entry['result'] ?? null)) {
            return (array)$entry['result'];
        }

        try {
            $result = (array)$callback();
        } catch (Throwable $e) {
            $result = [
                'state' => 'error',
                'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Сервисный live-check завершился исключением.',
            ];
        }

        $cache[$key] = [
            'checked_at' => $now,
            'result' => $result,
        ];
        $this->saveDashboardHealthCache($cache);

        return $result;
    }

    private function loadDashboardHealthCache(): array
    {
        $path = $this->getDashboardHealthCachePath();
        if (!is_file($path)) {
            return [];
        }

        $json = @file_get_contents($path);
        if (!is_string($json) || trim($json) === '') {
            return [];
        }

        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function saveDashboardHealthCache(array $cache): void
    {
        $path = $this->getDashboardHealthCachePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            return;
        }

        @file_put_contents($path, json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    private function getDashboardHealthCachePath(): string
    {
        return ROOT_DIR . '/cache/data/dashboard_health_checks.json';
    }

    private function performJsonHttpRequest(string $url, array $headers = [], int $timeout = 8): array
    {
        $timeout = max(3, $timeout);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['success' => false, 'error' => 'Не удалось инициализировать cURL.', 'status_code' => 0];
            }

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'EnixPlatform-DashboardHealth/2.1.0',
                CURLOPT_HEADER => false,
            ]);

            $body = curl_exec($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($errno !== 0 || $body === false) {
                return ['success' => false, 'error' => $error !== '' ? $error : ('HTTP transport error #' . $errno), 'status_code' => $statusCode];
            }

            $decoded = json_decode((string)$body, true);
            return [
                'success' => true,
                'status_code' => $statusCode,
                'body' => (string)$body,
                'json' => is_array($decoded) ? $decoded : [],
            ];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            return ['success' => false, 'error' => 'Не удалось выполнить HTTP GET.', 'status_code' => 0];
        }

        $statusCode = 0;
        foreach ((array)($http_response_header ?? []) as $headerLine) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string)$headerLine, $matches)) {
                $statusCode = (int)($matches[1] ?? 0);
                break;
            }
        }

        $decoded = json_decode((string)$body, true);
        return [
            'success' => true,
            'status_code' => $statusCode,
            'body' => (string)$body,
            'json' => is_array($decoded) ? $decoded : [],
        ];
    }

    private function smtpWriteLine($socket, string $line): void
    {
        fwrite($socket, $line . "\r\n");
    }

    private function smtpReadResponse($socket, bool $multiline = false): string
    {
        $buffer = '';
        while (!feof($socket)) {
            $line = fgets($socket, 515);
            if ($line === false) {
                break;
            }
            $buffer .= $line;
            if (!$multiline || !preg_match('/^\d{3}\-/', $line)) {
                break;
            }
        }

        return trim($buffer);
    }

    private function smtpCodeMatches(string $response, array $expectedCodes): bool
    {
        if (!preg_match('/^(\d{3})/m', $response, $matches)) {
            return false;
        }

        return in_array((int)($matches[1] ?? 0), $expectedCodes, true);
    }

    private function smtpCompactLine(string $response): string
    {
        $response = trim(preg_replace('/\s+/', ' ', $response) ?? '');
        return $response !== '' ? $response : 'пустой ответ сервера';
    }

    private function getSystemProfile(): array
    {
        $cacheRoot = ROOT_DIR . '/cache';
        $templatesCache = $cacheRoot . '/templates';
        $dataCache = $cacheRoot . '/data';
        $memoryLimitBytes = $this->parseIniBytes((string)ini_get('memory_limit'));
        $diskTotal = $this->safeDiskTotal(ROOT_DIR);
        $diskFree = $this->safeDiskFree(ROOT_DIR);
        $diskUsed = $diskTotal > 0 ? max(0, $diskTotal - $diskFree) : 0;
        $diskFreePercent = $diskTotal > 0 ? (int)round(($diskFree / $diskTotal) * 100) : null;
        $dbRuntimeMode = $this->getDbRuntimeMode();
        $dbRuntimeLabel = $this->getDbRuntimeLabel();
        $dbDiagnostics = $this->getDbDiagnostics();
        return [
            'cms_name' => 'Enix Platform',
            'cms_version' => $this->detectCmsVersion(),
            'php_version' => PHP_VERSION,
            'db_driver' => $this->getConfiguredDbLabel(),
            'db_runtime_mode' => $dbRuntimeMode,
            'db_runtime_label' => $dbRuntimeLabel,
            'db_last_error' => $this->getDbRuntimeLastError(),
            'db_diagnostics' => $dbDiagnostics,
            'failover_queue_status' => $this->buildDashboardFailoverQueueStatus($dbDiagnostics),
            'db_encoding' => $this->getDatabaseEncodingLabel(),
            'template_cache' => !empty($this->config['cache_templates']) ? 'Включен' : 'Выключен',
            'data_cache' => !empty($this->config['cache_data']) ? 'Включен' : 'Выключен',
            'template_cache_files' => $this->countCacheFiles($templatesCache, ['html', 'php', 'cache']),
            'data_cache_files' => $this->countCacheFiles($dataCache, ['cache']),
            'cache_lifetime' => (int)($this->config['cache_lifetime'] ?? 300),
            'data_cache_lifetime' => (int)($this->config['cache_data_lifetime'] ?? 300),
            'mail_driver' => strtoupper((string)($this->config['mail_driver'] ?? 'mail')),
            'php_memory_limit' => $memoryLimitBytes < 0 ? 'Без лимита' : $this->formatBytesHuman($memoryLimitBytes),
            'memory_usage' => $this->formatBytesHuman((int)memory_get_usage(true)),
            'memory_peak' => $this->formatBytesHuman((int)memory_get_peak_usage(true)),
            'disk_total' => $diskTotal > 0 ? $this->formatBytesHuman($diskTotal) : 'не определён',
            'disk_free' => $diskTotal > 0 ? $this->formatBytesHuman($diskFree) : 'не определён',
            'disk_used' => $diskTotal > 0 ? $this->formatBytesHuman($diskUsed) : 'не определён',
            'disk_summary' => $diskTotal > 0 ? ($this->formatBytesHuman($diskUsed) . ' / ' . $this->formatBytesHuman($diskTotal)) : 'не определён',
            'disk_free_percent' => $diskFreePercent,
            'server_extensions' => $this->detectServerExtensionsLabel(),
            'cms_modules' => $this->detectCmsModulesLabel(),
        ];
    }

    private function getDatabaseEncodingLabel(): string
    {
        $database = (array)($this->config['database'] ?? []);
        $charset = trim((string)($database['charset'] ?? $database['encoding'] ?? 'utf8mb4'));
        $collation = trim((string)($database['collation'] ?? $database['collate'] ?? 'utf8mb4_unicode_ci'));

        if ($charset === '' && $collation === '') {
            return 'не определена';
        }

        return $collation !== '' ? trim($charset . ' / ' . $collation, ' /') : $charset;
    }

    private function parseIniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        if ($value === '-1') {
            return -1;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float)$value;
        switch ($unit) {
            case 'g':
                $number *= 1024;
                // no break
            case 'm':
                $number *= 1024;
                // no break
            case 'k':
                $number *= 1024;
                break;
        }

        return (int)round($number);
    }

    private function formatBytesHuman(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 Б';
        }

        $units = ['Б', 'КБ', 'МБ', 'ГБ', 'ТБ'];
        $value = (float)$bytes;
        $power = 0;
        while ($value >= 1024 && $power < count($units) - 1) {
            $value /= 1024;
            $power++;
        }

        return number_format($value, $power === 0 ? 0 : 2, ',', ' ') . ' ' . $units[$power];
    }

    private function safeDiskTotal(string $path): int
    {
        $value = @disk_total_space($path);
        return is_numeric($value) ? (int)$value : 0;
    }

    private function safeDiskFree(string $path): int
    {
        $value = @disk_free_space($path);
        return is_numeric($value) ? (int)$value : 0;
    }

    private function detectServerExtensionsLabel(): string
    {
        $checks = [
            'pdo' => 'PDO',
            'mysqli' => 'MySQLi',
            'sqlite3' => 'SQLite3',
            'curl' => 'cURL',
            'gd' => 'GD',
            'mbstring' => 'mbstring',
            'intl' => 'intl',
            'zip' => 'ZIP',
            'openssl' => 'OpenSSL',
            'SimpleXML' => 'SimpleXML',
            'imagick' => 'Imagick',
            'redis' => 'Redis',
        ];

        $enabled = [];
        foreach ($checks as $ext => $label) {
            if (extension_loaded($ext)) {
                $enabled[] = $label;
            }
        }
        if (extension_loaded('Zend OPcache') && (bool)ini_get('opcache.enable')) {
            $enabled[] = 'Opcache';
        }

        if (empty($enabled)) {
            return 'не определены';
        }

        $visible = array_slice($enabled, 0, 8);
        $suffix = count($enabled) > count($visible) ? ' +' . (count($enabled) - count($visible)) : '';

        return implode(', ', $visible) . $suffix;
    }

    private function detectCmsModulesLabel(): string
    {
        $modules = [];
        $configModules = (array)($this->config['modules'] ?? []);

        if (!empty(($configModules['cloud_backup']['enabled'] ?? false))) {
            $modules[] = 'Cloud Sync';
        }
        if (!empty(($configModules['cloudflare']['enabled'] ?? false)) || !empty($this->config['cloudflare_enabled'])) {
            $modules[] = 'Cloudflare';
        }
        if (!empty($this->config['rss_widgets_enabled'])) {
            $modules[] = 'RSS-информеры';
        }
        if (!empty($this->config['oauth_enabled'])) {
            $modules[] = 'OAuth';
        }
        if (!empty($this->config['telegram_notifications_enabled'])) {
            $modules[] = 'Telegram';
        }
        if (method_exists($this->db, 'runAsyncWorker')) {
            $modules[] = 'Failover Mirror';
        }

        if (empty($modules)) {
            return 'нет активных внешних модулей';
        }

        return implode(', ', $modules);
    }

    private function detectCmsVersion(): string
    {
        $manifest = ROOT_DIR . '/RELEASE.json';
        if (is_file($manifest)) {
            $decoded = json_decode((string)@file_get_contents($manifest), true);
            $version = trim((string)($decoded['version'] ?? ''));
            if ($version !== '') { return $version; }
        }
        $candidates = [
            (string)($this->config['cms_version'] ?? ''),
            (string)($this->config['app_version'] ?? ''),
            (string)($this->config['version'] ?? ''),
        ];

        foreach ($candidates as $candidate) {
            $candidate = trim($candidate);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        $frontController = ROOT_DIR . '/index.php';
        if (is_file($frontController)) {
            $contents = @file_get_contents($frontController);
            if (is_string($contents) && preg_match('/@version\s+([0-9]+(?:\.[0-9]+){1,3})/i', $contents, $matches)) {
                return trim((string)($matches[1] ?? ''));
            }
        }

        return '2.1.0';
    }

    private function getConfiguredDbLabel(): string
    {
        $database = (array)($this->config['database'] ?? []);
        $driver = strtolower(trim((string)($database['type'] ?? $database['driver'] ?? 'mysql')));

        if ($driver === 'mysql') {
            $host = trim((string)($database['host'] ?? 'localhost'));
            $name = trim((string)($database['name'] ?? $database['database'] ?? ''));
            $suffix = $name !== '' ? sprintf(' (%s / %s)', $host, $name) : '';
            return 'MySQL' . $suffix;
        }

        if ($driver === 'sqlite') {
            return 'SQLite / автономная файловая база';
        }

        if ($driver === 'json' || $driver === 'file') {
            return 'JSON legacy / файловая база';
        }

        return $driver !== '' ? strtoupper($driver) : 'Не определена';
    }

    private function countCacheFiles(string $dir, array $extensions): int
    {
        if (!is_dir($dir)) {
            return 0;
        }

        $allowed = array_map('strtolower', $extensions);
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            /** @var SplFileInfo $fileInfo */
            if (!$fileInfo->isFile()) {
                continue;
            }
            if (in_array(strtolower($fileInfo->getExtension()), $allowed, true)) {
                $count++;
            }
        }

        return $count;
    }

    private function contextPreview(string $json): string
    {
        if ($json === '') {
            return '';
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return '';
        }

        $parts = [];
        foreach ($decoded as $key => $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $value = trim((string)$value);
            if ($value === '') {
                continue;
            }
            $parts[] = $key . '=' . $value;
            if (count($parts) >= 3) {
                break;
            }
        }

        return implode(' | ', $parts);
    }

    private function safeFindAll(string $table, array $options = []): array
    {
        try {
            return $this->db->findAll($table, [], $options);
        } catch (Throwable $e) {
            return [];
        }
    }

    private function getDbRuntimeMode(): string
    {
        if (method_exists($this->db, 'getRuntimeMode')) {
            return (string)$this->db->getRuntimeMode();
        }
        return match ($this->db->getType()) {
            'file' => 'file',
            'sqlite' => 'sqlite_standalone',
            default => 'mysql',
        };
    }

    private function getDbRuntimeLabel(): string
    {
        if (method_exists($this->db, 'getRuntimeLabel')) {
            return (string)$this->db->getRuntimeLabel();
        }
        return match ($this->getDbRuntimeMode()) {
            'file' => 'JSON legacy (основная файловая база)',
            'sqlite_standalone' => 'SQLite (основная автономная база)',
            'sqlite' => 'SQLite (аварийный read/write режим)',
            'recovery' => 'SQLite → MySQL (восстановление)',
            'degraded' => 'Failover недоступен (деградированный режим)',
            default => 'MySQL (основной)',
        };
    }


    private function getDbDiagnostics(): array
    {
        if (method_exists($this->db, 'getDiagnostics')) {
            try {
                $diagnostics = $this->db->getDiagnostics();
                return is_array($diagnostics) ? $diagnostics : [];
            } catch (Throwable $e) {
                return ['diagnostics_error' => $e->getMessage()];
            }
        }
        return [];
    }

    /**
     * Build the one dashboard queue indicator from the currently active
     * failover direction. MySQL mode reports mirror work; SQLite and recovery
     * modes report the emergency outbox that must be replayed to MySQL.
     *
     * @param array<string,mixed> $diagnostics
     * @param array<string,mixed> $workerResult
     * @return array<string,mixed>
     */
    private function buildDashboardFailoverQueueStatus(array $diagnostics = [], array $workerResult = [], bool $heartbeat = false): array
    {
        $runtimeMode = $this->getDbRuntimeMode();
        $runtimeLabel = $this->getDbRuntimeLabel();
        $summary = is_array($workerResult['summary'] ?? null) ? $workerResult['summary'] : [];
        $mirrorSummary = is_array($summary['mirror_local_drain'] ?? null) ? $summary['mirror_local_drain'] : [];
        $available = !$heartbeat || $workerResult === [];

        if ($runtimeMode === 'mysql') {
            $pending = max(0, (int)($diagnostics['mirror_queue_unresolved'] ?? $diagnostics['mirror_queue_pending'] ?? 0));
            $conflicts = max(0, (int)($diagnostics['mirror_queue_conflicts'] ?? 0));
            if (array_key_exists('unresolved_after', $workerResult) || array_key_exists('pending_after', $workerResult)) {
                $pending = max(0, (int)($workerResult['unresolved_after'] ?? $workerResult['pending_after'] ?? $pending));
                $conflicts = max(0, (int)($workerResult['conflicts'] ?? $conflicts));
                $available = true;
            } elseif ($mirrorSummary !== []) {
                $pending = max(0, (int)($mirrorSummary['unresolved_after'] ?? $mirrorSummary['pending_after'] ?? $pending));
                $conflicts = max(0, (int)($mirrorSummary['conflicts'] ?? $conflicts));
                $available = true;
            }

            return [
                'available' => $available,
                'runtime_mode' => $runtimeMode,
                'runtime_label' => $runtimeLabel,
                'direction' => 'mysql_to_sqlite',
                'label' => 'Очередь MySQL → SQLite',
                'pending' => $pending,
                'conflicts' => $conflicts,
                'processed' => max(0, (int)($workerResult['applied'] ?? 0)),
                'text' => $pending . ' ожидающих, ' . $conflicts . ' конфликтов',
            ];
        }

        if (in_array($runtimeMode, ['sqlite', 'recovery'], true)) {
            $phase = (string)($diagnostics['recovery_phase'] ?? '');
            $pending = max(0, (int)($diagnostics['pending_events'] ?? 0));
            $conflicts = max(0, (int)($diagnostics['conflicts'] ?? 0));
            $processed = 0;
            $replaySummary = is_array($summary['replay'] ?? null)
                ? $summary['replay']
                : (is_array($summary['late_replay'] ?? null) ? $summary['late_replay'] : []);
            $rebuildSummary = is_array($summary['rebuild'] ?? null) ? $summary['rebuild'] : [];

            if ($runtimeMode === 'recovery' && $phase === 'rebuild') {
                $pending = max(0, (int)($diagnostics['mirror_queue_unresolved'] ?? $diagnostics['mirror_queue_pending'] ?? 0));
                $conflicts = max(0, (int)($diagnostics['mirror_queue_conflicts'] ?? 0));
                $processed = max(0, (int)($rebuildSummary['applied'] ?? 0));
                if ($rebuildSummary !== []) {
                    $pending = max(0, (int)($rebuildSummary['unresolved_after'] ?? $rebuildSummary['pending_after'] ?? $pending));
                    $conflicts = max(0, (int)($rebuildSummary['conflicts'] ?? $conflicts));
                    $available = true;
                }
                return [
                    'available' => $available,
                    'runtime_mode' => $runtimeMode,
                    'runtime_label' => $runtimeLabel,
                    'direction' => 'rebuild_mysql_to_sqlite',
                    'label' => 'Новое зеркало MySQL → SQLite',
                    'pending' => $pending,
                    'conflicts' => $conflicts,
                    'processed' => $processed,
                    'text' => $pending . ' таблиц/событий осталось, ' . $processed . ' применено за проход',
                ];
            }

            if ($replaySummary !== []) {
                $pending = max(0, (int)($replaySummary['pending'] ?? $pending));
                $conflicts = max(0, (int)($replaySummary['conflicts_total'] ?? $replaySummary['conflicts'] ?? $conflicts));
                $processed = max(0, (int)($replaySummary['applied'] ?? 0));
                $available = true;
            } else {
                $lastReplay = json_decode((string)($diagnostics['last_replay_result'] ?? ''), true);
                if (is_array($lastReplay)) {
                    $processed = max(0, (int)($lastReplay['applied'] ?? 0));
                }
            }

            $isRecovery = $runtimeMode === 'recovery';
            $isCutover = $isRecovery && $phase === 'cutover';
            $text = $isCutover
                ? ($pending . ' поздних событий, финальная сверка перед MySQL')
                : ($isRecovery
                    ? ($pending . ' осталось, ' . $processed . ' перенесено за проход, ' . $conflicts . ' конфликтов')
                    : ($pending . ' ожидают возврата, ' . $conflicts . ' конфликтов'));

            return [
                'available' => $available,
                'runtime_mode' => $runtimeMode,
                'runtime_label' => $runtimeLabel,
                'direction' => $isCutover ? 'recovery_cutover' : ($isRecovery ? 'replay_sqlite_to_mysql' : 'sqlite_to_mysql'),
                'label' => $isCutover ? 'Финальная сверка recovery' : ($isRecovery ? 'Replay SQLite → MySQL' : 'Очередь SQLite → MySQL'),
                'pending' => $pending,
                'conflicts' => $conflicts,
                'processed' => $processed,
                'text' => $text,
            ];
        }

        if ($runtimeMode === 'degraded') {
            $replayPending = max(0, (int)($diagnostics['pending_events'] ?? 0));
            $mirrorPending = max(0, (int)($diagnostics['mirror_queue_unresolved'] ?? $diagnostics['mirror_queue_pending'] ?? 0));
            $conflicts = max(0, (int)($diagnostics['conflicts'] ?? 0))
                + max(0, (int)($diagnostics['mirror_queue_conflicts'] ?? 0));
            return [
                'available' => !$heartbeat,
                'runtime_mode' => $runtimeMode,
                'runtime_label' => $runtimeLabel,
                'direction' => 'degraded',
                'label' => 'Очереди failover',
                'pending' => $replayPending + $mirrorPending,
                'conflicts' => $conflicts,
                'processed' => 0,
                'text' => 'mirror: ' . $mirrorPending . ', replay: ' . $replayPending . ', конфликтов: ' . $conflicts,
            ];
        }

        return [
            'available' => !$heartbeat,
            'runtime_mode' => $runtimeMode,
            'runtime_label' => $runtimeLabel,
            'direction' => 'inactive',
            'label' => 'Очередь failover',
            'pending' => 0,
            'conflicts' => 0,
            'processed' => 0,
            'text' => 'не используется в текущем режиме',
        ];
    }

    /** @return array<string,mixed> */
    private function buildRecoveryPipelineStatus(array $diagnostics, array $workerResult = []): array
    {
        $mode = (string)($diagnostics['mode'] ?? $this->getDbRuntimeMode());
        $phase = (string)($diagnostics['recovery_phase'] ?? '');
        if ($mode === 'sqlite' && $phase === '') {
            $phase = 'waiting_mysql';
        } elseif ($mode !== 'recovery' && $mode !== 'sqlite') {
            $phase = $phase === 'completed' ? 'completed' : 'inactive';
        }
        $summary = is_array($workerResult['summary'] ?? null) ? $workerResult['summary'] : [];
        $replay = is_array($summary['replay'] ?? null)
            ? $summary['replay']
            : (is_array($summary['late_replay'] ?? null) ? $summary['late_replay'] : []);
        $rebuild = is_array($summary['rebuild'] ?? null) ? $summary['rebuild'] : [];
        $replayPending = max(0, (int)($replay['pending'] ?? $diagnostics['pending_events'] ?? 0));
        $replayConflicts = max(0, (int)($replay['conflicts_total'] ?? $diagnostics['conflicts'] ?? 0));
        $rebuildPending = max(0, (int)($rebuild['unresolved_after'] ?? $rebuild['pending_after'] ?? $diagnostics['mirror_queue_unresolved'] ?? 0));
        $retired = is_array($diagnostics['recovery_retired_mirror_generation'] ?? null)
            ? $diagnostics['recovery_retired_mirror_generation']
            : [];
        return [
            'mode' => $mode,
            'phase' => $phase,
            'generation_id' => (string)($diagnostics['recovery_generation_id'] ?? ''),
            'reason' => (string)($diagnostics['recovery_pending_reason'] ?? ''),
            'replay_pending' => $replayPending,
            'replay_conflicts' => $replayConflicts,
            'replay_applied_total' => max(0, (int)($diagnostics['recovery_replay_applied_total'] ?? 0)),
            'rebuild_pending' => $rebuildPending,
            'rebuild_processed_total' => max(0, (int)($diagnostics['recovery_rebuild_processed_total'] ?? 0)),
            'rebuild_total_tables' => max(0, (int)($diagnostics['recovery_rebuild_total_tables'] ?? 0)),
            'retired_mirror_events' => max(0, (int)($retired['events'] ?? 0)),
            'retired_mirror_unresolved' => max(0, (int)($retired['unresolved'] ?? 0)),
            'completed_at' => (string)($diagnostics['recovery_completed_at'] ?? ''),
        ];
    }

    private function getDbRuntimeLastError(): string
    {
        if (method_exists($this->db, 'getLastError')) {
            return (string)$this->db->getLastError();
        }
        return '';
    }

    public function __destruct()
    {
        $this->db->close();
    }
}

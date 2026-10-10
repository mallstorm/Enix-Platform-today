<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Business Pack 1: операционный слой первых шести сложных вертикалей.
 *
 * Слой не создаёт демо-данные. Он анализирует реальные записи, формирует
 * операционные предупреждения, очередь уведомлений и краткий JSON-отчёт для
 * администратора. Реальные рассылки и внешние worker-интеграции подключаются
 * следующими релизами через таблицу vertical_notification_queue.
 */
final class VerticalBusinessPack1Service
{
    private DatabaseInterface $db;
    private string $rootDir;
    private string $exportDir;

    /** @var array<string,array<string,mixed>> */
    private array $blueprints;

    public function __construct(DatabaseInterface $db, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->exportDir = $this->rootDir . '/data/exports/verticals';
        if (!is_dir($this->exportDir)) {
            @mkdir($this->exportDir, 0755, true);
        }
        $blueprints = self::blueprints();
        try {
            $config = \Enix\Core\ConfigVault::load($this->rootDir . '/data');
        } catch (\Throwable $e) {
            $config = (array)($GLOBALS['config'] ?? []);
        }
        $active = \Enix\Modules\SiteModeIsolation::activeVertical((array)$config);
        $this->blueprints = $active !== null && isset($blueprints[$active])
            ? [$active => $blueprints[$active]]
            : [];
        if ($this->blueprints !== []) {
            $this->ensureRuntimeTables();
        }
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $verticals = [];
        $totalWarnings = 0;
        $totalCritical = 0;
        $totalActions = 0;

        foreach ($this->blueprints as $key => $blueprint) {
            $scan = $this->scanVertical($key, false);
            $verticals[$key] = $scan;
            $totalWarnings += (int)($scan['warnings_count'] ?? 0);
            $totalCritical += (int)($scan['critical_count'] ?? 0);
            $totalActions += count((array)($scan['actions'] ?? []));
        }

        return [
            'business_pack1_verticals' => $verticals,
            'business_pack1_summary' => [
                'verticals' => count($verticals),
                'warnings' => $totalWarnings,
                'critical' => $totalCritical,
                'actions' => $totalActions,
                'last_events' => $this->recentEvents(12),
                'pending_notifications' => $this->blueprints !== [] ? $this->safeCount('vertical_notification_queue', ['status' => 'pending', 'vertical_key' => (string)(array_key_first($this->blueprints) ?? '')]) : 0,
            ],
            'business_pack1_recent_reports' => $this->recentReports(),
            'business_pack1_note' => 'Business Pack 1 работает только с реальными данными. Демо-данные не создаются.',
        ];
    }

    /** @return array<string,mixed> */
    public function runHealthScan(?string $verticalKey = null): array
    {
        if ($verticalKey !== null && $verticalKey !== '' && !isset($this->blueprints[$verticalKey])) {
            throw new RuntimeException('Неизвестная вертикаль для сканирования.');
        }

        $keys = ($verticalKey !== null && $verticalKey !== '') ? [$verticalKey] : array_keys($this->blueprints);
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->scanVertical($key, true);
        }

        return [
            'message' => count($keys) === 1 ? 'Проверка вертикали выполнена.' : 'Проверка Business Pack 1 выполнена по всем вертикалям.',
            'scanned' => count($keys),
            'verticals' => $result,
        ];
    }

    /** @return array<string,mixed> */
    public function enqueueDigest(?string $verticalKey = null): array
    {
        if ($verticalKey !== null && $verticalKey !== '' && !isset($this->blueprints[$verticalKey])) {
            throw new RuntimeException('Неизвестная вертикаль для формирования дайджеста.');
        }
        $keys = ($verticalKey !== null && $verticalKey !== '') ? [$verticalKey] : array_keys($this->blueprints);
        $created = 0;
        foreach ($keys as $key) {
            $scan = $this->scanVertical($key, false);
            $warnings = (array)($scan['warnings'] ?? []);
            if (!$warnings) {
                continue;
            }
            $payload = [
                'title' => (string)($scan['title'] ?? $key),
                'score' => (int)($scan['score'] ?? 0),
                'warnings' => $warnings,
                'actions' => (array)($scan['actions'] ?? []),
            ];
            $this->db->insert('vertical_notification_queue', [
                'vertical_key' => $key,
                'channel' => 'admin_digest',
                'recipient' => 'admin',
                'subject' => 'Операционный дайджест: ' . (string)($scan['title'] ?? $key),
                'body' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'pending',
                'created_at' => $this->now(),
                'updated_at' => $this->now(),
            ]);
            $created++;
        }

        return [
            'message' => $created > 0 ? ('Создано уведомлений: ' . $created) : 'Предупреждений нет, уведомления не создавались.',
            'created' => $created,
        ];
    }

    /** @return array<string,mixed> */
    public function createJsonReport(): array
    {
        $payload = $this->dashboard();
        $payload['generated_at'] = $this->now();
        $filename = 'business_pack1_' . (string)(array_key_first($this->blueprints) ?? 'inactive') . '_report_' . date('Ymd_His') . '_' . substr(hash('sha256', microtime(true) . random_bytes(4)), 0, 8) . '.json';
        $path = $this->exportDir . '/' . $filename;
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return [
            'message' => 'JSON-отчёт Business Pack 1 создан.',
            'filename' => $filename,
            'url' => '?page=vertical_business_pack1&action=download&file=' . rawurlencode($filename),
        ];
    }

    /** @return array<string,mixed> */
    private function scanVertical(string $key, bool $persist): array
    {
        $blueprint = $this->blueprints[$key] ?? null;
        if (!$blueprint) {
            throw new RuntimeException('Неизвестная вертикаль.');
        }

        $method = 'scan' . str_replace(' ', '', ucwords(str_replace('_', ' ', $key)));
        $scan = method_exists($this, $method) ? $this->{$method}() : ['metrics' => [], 'warnings' => [], 'actions' => []];

        $warnings = (array)($scan['warnings'] ?? []);
        $critical = array_values(array_filter($warnings, static fn(array $w): bool => (string)($w['level'] ?? '') === 'critical'));
        $warningCount = count($warnings);
        $criticalCount = count($critical);
        $score = max(0, 100 - ($criticalCount * 25) - (($warningCount - $criticalCount) * 10));

        $result = [
            'key' => $key,
            'title' => (string)($blueprint['title'] ?? $key),
            'page' => (string)($blueprint['page'] ?? ''),
            'public_url' => (string)($blueprint['public_url'] ?? ''),
            'purpose' => (string)($blueprint['purpose'] ?? ''),
            'score' => $score,
            'status' => $score >= 90 ? 'stable' : ($score >= 70 ? 'attention' : 'critical'),
            'metrics' => (array)($scan['metrics'] ?? []),
            'warnings' => $warnings,
            'warnings_count' => $warningCount,
            'critical_count' => $criticalCount,
            'actions' => (array)($scan['actions'] ?? []),
        ];

        if ($persist) {
            $this->persistScan($result);
        }

        return $result;
    }

    /** @return array<string,mixed> */
    private function scanAlgoPortfolio(): array
    {
        $accounts = $this->safeFindAll('trading_accounts');
        $alerts = $this->safeFindAll('trading_alerts', ['status' => 'open']);
        $syncRuns = $this->safeFindAll('trading_sync_runs', [], ['order' => 'id DESC', 'limit' => 50]);
        $portfolios = $this->safeCount('trading_portfolios');
        $stale = 0;
        $awaiting = 0;
        foreach ($accounts as $acc) {
            $sync = strtolower((string)($acc['sync_status'] ?? ''));
            if (in_array($sync, ['awaiting_connector', 'error', 'failed'], true)) {
                $awaiting++;
            }
            $last = (string)($acc['last_sync_at'] ?? '');
            if ($last === '' || $last === '0000-00-00 00:00:00' || strtotime($last) < time() - 3600) {
                $stale++;
            }
        }
        $warnings = [];
        if ($accounts && $stale > 0) { $warnings[] = $this->warning('warning', 'stale_sync', 'Есть счета без свежей синхронизации: ' . $stale); }
        if ($awaiting > 0) { $warnings[] = $this->warning('warning', 'awaiting_connector', 'Счета ожидают read-only collector: ' . $awaiting); }
        if (count($alerts) > 0) { $warnings[] = $this->warning('critical', 'open_alerts', 'Открытые торговые предупреждения: ' . count($alerts)); }
        if (!$accounts) { $warnings[] = $this->warning('info', 'no_accounts', 'Торговые счета пока не подключены.'); }

        return [
            'metrics' => [
                'Портфели' => $portfolios,
                'Счета' => count($accounts),
                'Открытые алерты' => count($alerts),
                'Последние sync-runs' => count($syncRuns),
            ],
            'warnings' => $warnings,
            'actions' => ['Проверить worker-токены read-only collector', 'Посмотреть открытые торговые алерты', 'Обновить портфельные снимки и аналитику'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanM3uPortal(): array
    {
        $playlists = $this->safeFindAll('m3u_playlists');
        $channels = $this->safeFindAll('m3u_channels');
        $runs = $this->safeFindAll('m3u_check_runs', [], ['order' => 'id DESC', 'limit' => 30]);
        $offline = 0; $unknown = 0; $due = 0; $locked = 0;
        foreach ($channels as $channel) {
            $status = strtolower((string)($channel['online_status'] ?? 'unknown'));
            if ($status === 'offline') { $offline++; }
            if ($status === 'unknown' || $status === '') { $unknown++; }
        }
        foreach ($playlists as $pl) {
            $next = (string)($pl['next_check_at'] ?? '');
            if ($next !== '' && strtotime($next) !== false && strtotime($next) <= time()) { $due++; }
            $lock = (string)($pl['check_lock_until'] ?? '');
            if ($lock !== '' && strtotime($lock) !== false && strtotime($lock) > time()) { $locked++; }
        }
        $warnings = [];
        if ($offline > 0) { $warnings[] = $this->warning('warning', 'offline_channels', 'Оффлайн-каналы: ' . $offline); }
        if ($unknown > 0) { $warnings[] = $this->warning('info', 'unknown_channels', 'Каналы без проверки: ' . $unknown); }
        if ($due > 0) { $warnings[] = $this->warning('warning', 'check_due', 'Плейлисты ждут проверки: ' . $due); }
        if ($locked > 0) { $warnings[] = $this->warning('info', 'locked_checks', 'Идёт или зависла проверка плейлистов: ' . $locked); }

        return [
            'metrics' => [
                'Плейлисты' => count($playlists),
                'Каналы' => count($channels),
                'Оффлайн' => $offline,
                'Проверок' => count($runs),
            ],
            'warnings' => $warnings,
            'actions' => ['Запустить проверку M3U по расписанию cron', 'Разобрать offline/unknown каналы', 'Проверить блокировки check_lock_until'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanEduAcademy(): array
    {
        $courses = $this->safeFindAll('edu_courses');
        $lessons = $this->safeFindAll('edu_lessons');
        $enrollments = $this->safeFindAll('edu_enrollments');
        $certificates = $this->safeFindAll('edu_certificates');
        $stalled = 0; $completedWithoutCert = 0;
        foreach ($enrollments as $enr) {
            $status = (string)($enr['status'] ?? '');
            $progress = (float)($enr['progress_percent'] ?? 0);
            $last = (string)($enr['last_activity_at'] ?? '');
            if ($status === 'active' && $progress < 100 && ($last === '' || strtotime($last) < time() - 14 * 86400)) { $stalled++; }
            if ($progress >= 100) {
                $cert = $this->safeFindOne('edu_certificates', ['enrollment_id' => (int)($enr['id'] ?? 0)]);
                if (!$cert) { $completedWithoutCert++; }
            }
        }
        $warnings = [];
        if (!$courses) { $warnings[] = $this->warning('info', 'no_courses', 'Курсы пока не созданы.'); }
        if ($courses && !$lessons) { $warnings[] = $this->warning('warning', 'no_lessons', 'Курсы есть, но уроков нет.'); }
        if ($stalled > 0) { $warnings[] = $this->warning('warning', 'stalled_students', 'Ученики без активности более 14 дней: ' . $stalled); }
        if ($completedWithoutCert > 0) { $warnings[] = $this->warning('warning', 'missing_certificates', 'Завершённые зачисления без сертификата: ' . $completedWithoutCert); }

        return [
            'metrics' => [
                'Курсы' => count($courses),
                'Уроки' => count($lessons),
                'Зачисления' => count($enrollments),
                'Сертификаты' => count($certificates),
            ],
            'warnings' => $warnings,
            'actions' => ['Проверить курсы без уроков', 'Сформировать напоминания неактивным ученикам', 'Выпустить недостающие сертификаты'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanMedicalClinic(): array
    {
        $services = $this->safeFindAll('clinic_services');
        $doctors = $this->safeFindAll('clinic_doctors');
        $slots = $this->safeFindAll('clinic_slots');
        $appointments = $this->safeFindAll('clinic_appointments');
        $upcoming = 0; $pending = 0; $withoutSlots = 0;
        foreach ($appointments as $app) {
            $status = (string)($app['status'] ?? '');
            $dt = (string)($app['appointment_at'] ?? $app['starts_at'] ?? '');
            if ($status === 'pending') { $pending++; }
            if ($dt !== '' && strtotime($dt) !== false && strtotime($dt) >= time() && strtotime($dt) <= time() + 48 * 3600) { $upcoming++; }
        }
        foreach ($doctors as $doctor) {
            $doctorSlots = array_filter($slots, static fn(array $slot): bool => (int)($slot['doctor_id'] ?? 0) === (int)($doctor['id'] ?? 0));
            if (!$doctorSlots) { $withoutSlots++; }
        }
        $warnings = [];
        if (!$services) { $warnings[] = $this->warning('info', 'no_services', 'Услуги клиники пока не созданы.'); }
        if (!$doctors) { $warnings[] = $this->warning('info', 'no_doctors', 'Врачи пока не созданы.'); }
        if ($withoutSlots > 0) { $warnings[] = $this->warning('warning', 'doctors_without_slots', 'Врачи без расписания/слотов: ' . $withoutSlots); }
        if ($pending > 0) { $warnings[] = $this->warning('warning', 'pending_appointments', 'Записи ожидают подтверждения: ' . $pending); }

        return [
            'metrics' => [
                'Услуги' => count($services),
                'Врачи' => count($doctors),
                'Слоты' => count($slots),
                'Записи 48ч' => $upcoming,
            ],
            'warnings' => $warnings,
            'actions' => ['Подтвердить ожидающие записи', 'Заполнить расписание врачей', 'Проверить ближайшие визиты и уведомления'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanHotelResidence(): array
    {
        $types = $this->safeFindAll('hotel_room_types');
        $rooms = $this->safeFindAll('hotel_rooms');
        $rates = $this->safeFindAll('hotel_rates');
        $bookings = $this->safeFindAll('hotel_bookings');
        $pending = 0; $arrivals = 0; $departures = 0; $roomTypesWithoutRates = 0;
        $today = date('Y-m-d');
        foreach ($bookings as $booking) {
            $status = (string)($booking['status'] ?? '');
            if ($status === 'pending') { $pending++; }
            if ((string)($booking['check_in_date'] ?? '') === $today && !in_array($status, ['cancelled','rejected'], true)) { $arrivals++; }
            if ((string)($booking['check_out_date'] ?? '') === $today && !in_array($status, ['cancelled','rejected'], true)) { $departures++; }
        }
        foreach ($types as $type) {
            $typeRates = array_filter($rates, static fn(array $rate): bool => (int)($rate['room_type_id'] ?? 0) === (int)($type['id'] ?? 0) && (string)($rate['status'] ?? '') === 'active');
            if (!$typeRates) { $roomTypesWithoutRates++; }
        }
        $warnings = [];
        if (!$types) { $warnings[] = $this->warning('info', 'no_room_types', 'Типы номеров пока не созданы.'); }
        if (!$rooms) { $warnings[] = $this->warning('info', 'no_rooms', 'Номера пока не созданы.'); }
        if ($roomTypesWithoutRates > 0) { $warnings[] = $this->warning('warning', 'room_types_without_rates', 'Типы номеров без активных тарифов: ' . $roomTypesWithoutRates); }
        if ($pending > 0) { $warnings[] = $this->warning('warning', 'pending_bookings', 'Брони ожидают подтверждения: ' . $pending); }

        return [
            'metrics' => [
                'Типы номеров' => count($types),
                'Номера' => count($rooms),
                'Заезды сегодня' => $arrivals,
                'Выезды сегодня' => $departures,
            ],
            'warnings' => $warnings,
            'actions' => ['Проверить тарифы по всем типам номеров', 'Подтвердить ожидающие брони', 'Сверить заезды/выезды на сегодня'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanRestaurantDelivery(): array
    {
        $categories = $this->safeFindAll('restaurant_menu_categories');
        $dishes = $this->safeFindAll('restaurant_dishes');
        $orders = $this->safeFindAll('restaurant_orders');
        $tables = $this->safeFindAll('restaurant_tables');
        $tableBookings = $this->safeFindAll('restaurant_table_bookings');
        $newOrders = 0; $unavailable = 0; $todayBookings = 0; $today = date('Y-m-d');
        foreach ($orders as $order) {
            if ((string)($order['status'] ?? '') === 'new') { $newOrders++; }
        }
        foreach ($dishes as $dish) {
            if ((int)($dish['is_available'] ?? 1) === 0 || (string)($dish['status'] ?? '') !== 'active') { $unavailable++; }
        }
        foreach ($tableBookings as $booking) {
            $dt = (string)($booking['booking_at'] ?? '');
            if ($dt !== '' && substr($dt, 0, 10) === $today && !in_array((string)($booking['status'] ?? ''), ['cancelled','rejected'], true)) { $todayBookings++; }
        }
        $warnings = [];
        if (!$categories) { $warnings[] = $this->warning('info', 'no_categories', 'Категории меню пока не созданы.'); }
        if (!$dishes) { $warnings[] = $this->warning('info', 'no_dishes', 'Блюда пока не созданы.'); }
        if ($newOrders > 0) { $warnings[] = $this->warning('critical', 'new_orders', 'Новые заказы требуют обработки: ' . $newOrders); }
        if ($unavailable > 0) { $warnings[] = $this->warning('warning', 'unavailable_dishes', 'Блюда недоступны или в стоп-листе: ' . $unavailable); }

        return [
            'metrics' => [
                'Категории' => count($categories),
                'Блюда' => count($dishes),
                'Новые заказы' => $newOrders,
                'Брони столов сегодня' => $todayBookings,
            ],
            'warnings' => $warnings,
            'actions' => ['Обработать новые заказы', 'Проверить стоп-лист и доступность блюд', 'Сверить бронирования столов на сегодня'],
        ];
    }

    /** @param array<string,mixed> $scan */
    private function persistScan(array $scan): void
    {
        $now = $this->now();
        $warnings = (array)($scan['warnings'] ?? []);
        if (!$warnings) {
            $this->db->insert('vertical_business_events', [
                'vertical_key' => (string)$scan['key'],
                'event_type' => 'health_scan_ok',
                'severity' => 'info',
                'title' => 'Проверка без предупреждений',
                'payload_json' => json_encode(['score' => (int)($scan['score'] ?? 100)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'open',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            return;
        }
        foreach ($warnings as $warning) {
            $this->db->insert('vertical_business_events', [
                'vertical_key' => (string)$scan['key'],
                'event_type' => (string)($warning['code'] ?? 'warning'),
                'severity' => (string)($warning['level'] ?? 'warning'),
                'title' => (string)($warning['message'] ?? 'Предупреждение'),
                'payload_json' => json_encode($warning, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'open',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /** @return array<string,array<string,mixed>> */
    public static function blueprints(): array
    {
        return [
            'algo_portfolio' => ['title' => 'Алго-портфель', 'page' => 'trading_portfolio', 'public_url' => '../trading', 'purpose' => 'Read-only мониторинг торговых счетов, роботов, портфелей и рисков.'],
            'm3u_portal' => ['title' => 'M3U-портал', 'page' => 'm3u_portal', 'public_url' => '../iptv', 'purpose' => 'Плейлисты, каналы, проверка доступности и пользовательские подборки.'],
            'edu_academy' => ['title' => 'Онлайн-школа', 'page' => 'edu_academy', 'public_url' => '../academy', 'purpose' => 'Курсы, уроки, ученики, прогресс, тесты и сертификаты.'],
            'medical_clinic' => ['title' => 'Медицинская клиника', 'page' => 'medical_clinic', 'public_url' => '../clinic', 'purpose' => 'Услуги, врачи, расписание, слоты и онлайн-запись.'],
            'hotel_residence' => ['title' => 'Отель и апартаменты', 'page' => 'hotel_residence', 'public_url' => '../hotel', 'purpose' => 'Номера, тарифы, бронирования, заезды и выезды.'],
            'restaurant_delivery' => ['title' => 'Ресторан и доставка', 'page' => 'restaurant_delivery', 'public_url' => '../restaurant', 'purpose' => 'Меню, стоп-лист, доставка, заказы и бронирование столов.'],
        ];
    }

    /** @return array<string,string> */
    private function warning(string $level, string $code, string $message): array
    {
        return ['level' => $level, 'code' => $code, 'message' => $message];
    }

    /** @return array<int,array<string,mixed>> */
    private function safeFindAll(string $table, array $conditions = [], array $options = []): array
    {
        try { return $this->db->findAll($table, $conditions, $options); } catch (Throwable $e) { return []; }
    }

    /** @return array<string,mixed>|null */
    private function safeFindOne(string $table, array $conditions = []): ?array
    {
        try { return $this->db->findOne($table, $conditions); } catch (Throwable $e) { return null; }
    }

    private function safeCount(string $table, array $conditions = []): int
    {
        try { return (int)$this->db->count($table, $conditions); } catch (Throwable $e) { return 0; }
    }

    /** @return array<int,array<string,mixed>> */
    private function recentEvents(int $limit): array
    {
        return $this->blueprints !== [] ? $this->safeFindAll('vertical_business_events', ['vertical_key' => (string)array_key_first($this->blueprints)], ['order' => 'id DESC', 'limit' => $limit]) : [];
    }

    /** @return array<int,array<string,mixed>> */
    private function recentReports(): array
    {
        if (!is_dir($this->exportDir)) { return []; }
        $active = (string)(array_key_first($this->blueprints) ?? '');
        if ($active === '') { return []; }
        $files = glob($this->exportDir . '/business_pack1_' . $active . '_report_*.json') ?: [];
        usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $out = [];
        foreach (array_slice($files, 0, 10) as $path) {
            $name = basename($path);
            $out[] = [
                'filename' => $name,
                'size' => filesize($path) ?: 0,
                'created_at' => date('Y-m-d H:i:s', filemtime($path) ?: time()),
                'url' => '?page=vertical_business_pack1&action=download&file=' . rawurlencode($name),
            ];
        }
        return $out;
    }

    private function ensureRuntimeTables(): void
    {
        $tables = [
            'vertical_business_events' => [
                'id' => 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
                'vertical_key' => 'VARCHAR(80) NOT NULL DEFAULT \'\'',
                'event_type' => 'VARCHAR(80) NOT NULL DEFAULT \'\'',
                'severity' => 'VARCHAR(24) NOT NULL DEFAULT \'info\'',
                'title' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
                'payload_json' => 'LONGTEXT NULL',
                'status' => 'VARCHAR(32) NOT NULL DEFAULT \'open\'',
                'created_at' => 'DATETIME NOT NULL',
                'updated_at' => 'DATETIME NOT NULL',
            ],
            'vertical_notification_queue' => [
                'id' => 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
                'vertical_key' => 'VARCHAR(80) NOT NULL DEFAULT \'\'',
                'channel' => 'VARCHAR(40) NOT NULL DEFAULT \'admin_digest\'',
                'recipient' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
                'subject' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
                'body' => 'LONGTEXT NULL',
                'status' => 'VARCHAR(32) NOT NULL DEFAULT \'pending\'',
                'created_at' => 'DATETIME NOT NULL',
                'updated_at' => 'DATETIME NOT NULL',
            ],
        ];
        foreach ($tables as $table => $columns) {
            try {
                if (method_exists($this->db, 'tableExists') && $this->db->tableExists($table)) { continue; }
                if (method_exists($this->db, 'createTable')) { $this->db->createTable($table, $columns); }
            } catch (Throwable $e) {
                // Основные вертикали должны оставаться рабочими даже если runtime-таблицы
                // создаются миграциями позже. Запись событий просто не сработает.
            }
        }
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

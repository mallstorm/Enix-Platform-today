<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Business Pack 3: операционный слой бывших showcase-направлений.
 *
 * Анализирует реальные рабочие данные фото-портфолио, видеопортала,
 * недвижимости, eco/e-commerce, AI Nova и творческого фестиваля.
 * Демо-данные не создаёт.
 */
final class VerticalBusinessPack3Service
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
            'business_pack3_verticals' => $verticals,
            'business_pack3_summary' => [
                'verticals' => count($verticals),
                'warnings' => $totalWarnings,
                'critical' => $totalCritical,
                'actions' => $totalActions,
                'last_events' => $this->recentEvents(14),
                'pending_notifications' => $this->safeCount('vertical_notification_queue', ['status' => 'pending']),
            ],
            'business_pack3_recent_reports' => $this->recentReports(),
            'business_pack3_note' => 'Business Pack 3 работает только с реальными данными. Демо-данные не создаются.',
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
            'message' => count($keys) === 1 ? 'Проверка вертикали выполнена.' : 'Проверка Business Pack 3 выполнена по всем вертикалям.',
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
                'pack' => 'business_pack3',
            ];
            $this->safeInsert('vertical_notification_queue', [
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
        $filename = 'business_pack3_' . (string)(array_key_first($this->blueprints) ?? 'inactive') . '_report_' . date('Ymd_His') . '_' . substr(hash('sha256', microtime(true) . random_bytes(4)), 0, 8) . '.json';
        $path = $this->exportDir . '/' . $filename;
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return [
            'message' => 'JSON-отчёт Business Pack 3 создан.',
            'filename' => $filename,
            'url' => '?page=vertical_business_pack3&action=download&file=' . rawurlencode($filename),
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
    private function scanPhotoMotion(): array
    {
        $albums = $this->safeFindAll('photo_albums');
        $sessions = $this->safeFindAll('photo_sessions');
        $packages = $this->safeFindAll('photo_packages');
        $bookings = $this->safeFindAll('photo_bookings');
        $privateGalleries = $this->safeFindAll('photo_private_galleries');
        $watermarks = $this->safeFindAll('photo_watermarks');

        $activeAlbums = 0; $albumsWithoutCover = 0; $publishedSessions = 0; $sessionsWithoutCover = 0; $activePackages = 0; $packagesWithoutPrice = 0; $newBookings = 0; $overdueBookings = 0; $expiredPrivate = 0;
        foreach ($albums as $album) {
            if ((string)($album['status'] ?? '') === 'active') { $activeAlbums++; }
            if (in_array((string)($album['status'] ?? ''), ['active','published'], true) && trim((string)($album['cover_image_url'] ?? '')) === '') { $albumsWithoutCover++; }
        }
        foreach ($sessions as $session) {
            if ((string)($session['status'] ?? '') === 'published') { $publishedSessions++; }
            if ((string)($session['status'] ?? '') === 'published' && trim((string)($session['cover_image_url'] ?? '')) === '') { $sessionsWithoutCover++; }
        }
        foreach ($packages as $package) {
            if ((string)($package['status'] ?? '') === 'active') { $activePackages++; }
            if ((string)($package['status'] ?? '') === 'active' && (float)($package['price'] ?? 0) <= 0) { $packagesWithoutPrice++; }
        }
        foreach ($bookings as $booking) {
            $status = (string)($booking['status'] ?? '');
            if ($status === 'new') { $newBookings++; }
            $preferred = (string)($booking['preferred_at'] ?? '');
            if (in_array($status, ['new','confirmed'], true) && $preferred !== '' && strtotime($preferred) !== false && strtotime($preferred) < time()) { $overdueBookings++; }
        }
        foreach ($privateGalleries as $gallery) {
            $expires = (string)($gallery['expires_at'] ?? '');
            if ((string)($gallery['status'] ?? '') === 'active' && $expires !== '' && strtotime($expires) !== false && strtotime($expires) < time()) { $expiredPrivate++; }
        }

        $warnings = [];
        if (!$activeAlbums) { $warnings[] = $this->warning('info', 'no_active_albums', 'Нет активных фотоальбомов.'); }
        if ($albumsWithoutCover > 0) { $warnings[] = $this->warning('warning', 'albums_without_cover', 'Активные альбомы без обложки: ' . $albumsWithoutCover); }
        if ($sessionsWithoutCover > 0) { $warnings[] = $this->warning('warning', 'sessions_without_cover', 'Опубликованные фотосессии без обложки: ' . $sessionsWithoutCover); }
        if (!$activePackages) { $warnings[] = $this->warning('info', 'no_active_packages', 'Нет активных пакетов услуг для бронирования.'); }
        if ($packagesWithoutPrice > 0) { $warnings[] = $this->warning('warning', 'packages_without_price', 'Активные пакеты без цены: ' . $packagesWithoutPrice); }
        if ($newBookings > 0) { $warnings[] = $this->warning('critical', 'new_bookings', 'Новые заявки на фотосъёмку: ' . $newBookings); }
        if ($overdueBookings > 0) { $warnings[] = $this->warning('critical', 'overdue_bookings', 'Просроченные заявки на фотосъёмку: ' . $overdueBookings); }
        if ($expiredPrivate > 0) { $warnings[] = $this->warning('warning', 'expired_private_galleries', 'Активные приватные галереи с истёкшим сроком: ' . $expiredPrivate); }
        if (!$watermarks) { $warnings[] = $this->warning('info', 'no_watermarks', 'Водяные знаки не настроены.'); }

        return [
            'metrics' => ['Альбомы' => count($albums), 'Опубликовано съёмок' => $publishedSessions, 'Пакеты услуг' => $activePackages, 'Новые заявки' => $newBookings],
            'warnings' => $warnings,
            'actions' => ['Обновить обложки альбомов и съёмок', 'Разобрать новые заявки', 'Проверить приватные галереи и сроки доступа'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanVideoStream(): array
    {
        $categories = $this->safeFindAll('video_categories');
        $channels = $this->safeFindAll('video_channels');
        $playlists = $this->safeFindAll('video_playlists');
        $videos = $this->safeFindAll('video_items');
        $comments = $this->safeFindAll('video_comments');
        $views = $this->safeFindAll('video_views');
        $reports = $this->safeFindAll('video_reports');
        $subscriptions = $this->safeFindAll('video_subscriptions');
        $liveEvents = $this->safeFindAll('video_live_events');

        $published = 0; $draft = 0; $withoutSource = 0; $withoutCover = 0; $futurePublished = 0; $pendingComments = 0; $newReports = 0; $publishedLive = 0;
        foreach ($videos as $video) {
            $status = (string)($video['status'] ?? '');
            if ($status === 'published') { $published++; }
            if ($status === 'draft') { $draft++; }
            if ($status === 'published' && trim((string)($video['embed_url'] ?? '')) === '' && trim((string)($video['video_url'] ?? '')) === '') { $withoutSource++; }
            if ($status === 'published' && trim((string)($video['cover_image_url'] ?? '')) === '') { $withoutCover++; }
            $publishedAt = (string)($video['published_at'] ?? '');
            if ($status === 'published' && $publishedAt !== '' && strtotime($publishedAt) !== false && strtotime($publishedAt) > time()) { $futurePublished++; }
        }
        foreach ($comments as $comment) {
            if ((string)($comment['status'] ?? '') === 'pending') { $pendingComments++; }
        }
        foreach ($reports as $report) { if ((string)($report['status'] ?? '') === 'new') { $newReports++; } }
        foreach ($liveEvents as $event) { if ((string)($event['status'] ?? '') === 'published') { $publishedLive++; } }

        $warnings = [];
        if (!$categories) { $warnings[] = $this->warning('info', 'no_categories', 'Категории видео не созданы.'); }
        if (!$channels) { $warnings[] = $this->warning('info', 'no_channels', 'Каналы видеопортала не созданы.'); }
        if ($draft > 0) { $warnings[] = $this->warning('info', 'draft_videos', 'Видео в черновиках: ' . $draft); }
        if ($withoutSource > 0) { $warnings[] = $this->warning('critical', 'published_without_source', 'Опубликованные видео без источника: ' . $withoutSource); }
        if ($withoutCover > 0) { $warnings[] = $this->warning('warning', 'published_without_cover', 'Опубликованные видео без обложки: ' . $withoutCover); }
        if ($futurePublished > 0) { $warnings[] = $this->warning('warning', 'future_published', 'Видео опубликованы с будущей датой: ' . $futurePublished); }
        if ($pendingComments > 0) { $warnings[] = $this->warning('critical', 'pending_comments', 'Комментарии видео на модерации: ' . $pendingComments); }
        if ($newReports > 0) { $warnings[] = $this->warning('critical', 'new_video_reports', 'Новые жалобы/проблемы видео: ' . $newReports); }

        return [
            'metrics' => ['Видео опубликовано' => $published, 'Каналы' => count($channels), 'Плейлисты' => count($playlists), 'Live' => $publishedLive, 'Просмотры' => count($views), 'Подписки' => count($subscriptions)],
            'warnings' => $warnings,
            'actions' => ['Заполнить источники и обложки видео', 'Разобрать модерацию комментариев', 'Проверить расписание публикаций'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanAureaArchitecture(): array
    {
        $types = $this->safeFindAll('realty_types');
        $locations = $this->safeFindAll('realty_locations');
        $objects = $this->safeFindAll('realty_objects');
        $floorplans = $this->safeFindAll('realty_floorplans');
        $inquiries = $this->safeFindAll('realty_inquiries');
        $viewings = $this->safeFindAll('realty_viewings');
        $mortgages = $this->safeFindAll('realty_mortgage_requests');
        $savedObjects = $this->safeFindAll('realty_saved_objects');

        $published = 0; $draft = 0; $withoutPrice = 0; $withoutCover = 0; $withoutLocation = 0; $newInquiries = 0; $newViewings = 0; $overdueViewings = 0; $newMortgages = 0;
        foreach ($objects as $object) {
            $status = (string)($object['status'] ?? '');
            if ($status === 'published') { $published++; }
            if ($status === 'draft') { $draft++; }
            if ($status === 'published' && (float)($object['price'] ?? 0) <= 0) { $withoutPrice++; }
            if ($status === 'published' && trim((string)($object['cover_image_url'] ?? '')) === '') { $withoutCover++; }
            if ($status === 'published' && (int)($object['location_id'] ?? 0) <= 0) { $withoutLocation++; }
        }
        foreach ($inquiries as $inquiry) {
            if ((string)($inquiry['status'] ?? '') === 'new') { $newInquiries++; }
        }
        foreach ($viewings as $viewing) {
            $status = (string)($viewing['status'] ?? '');
            if ($status === 'new') { $newViewings++; }
            $preferred = (string)($viewing['preferred_at'] ?? '');
            if (in_array($status, ['new','confirmed'], true) && $preferred !== '' && strtotime($preferred) !== false && strtotime($preferred) < time()) { $overdueViewings++; }
        }
        foreach ($mortgages as $mortgage) { if ((string)($mortgage['status'] ?? '') === 'new') { $newMortgages++; } }

        $warnings = [];
        if (!$types) { $warnings[] = $this->warning('info', 'no_types', 'Типы объектов недвижимости не созданы.'); }
        if (!$locations) { $warnings[] = $this->warning('info', 'no_locations', 'Локации объектов не созданы.'); }
        if ($draft > 0) { $warnings[] = $this->warning('info', 'draft_objects', 'Объекты в черновиках: ' . $draft); }
        if ($withoutPrice > 0) { $warnings[] = $this->warning('warning', 'published_without_price', 'Опубликованные объекты без цены: ' . $withoutPrice); }
        if ($withoutCover > 0) { $warnings[] = $this->warning('warning', 'published_without_cover', 'Опубликованные объекты без обложки: ' . $withoutCover); }
        if ($withoutLocation > 0) { $warnings[] = $this->warning('warning', 'published_without_location', 'Опубликованные объекты без локации: ' . $withoutLocation); }
        if ($newInquiries > 0) { $warnings[] = $this->warning('critical', 'new_inquiries', 'Новые заявки по объектам: ' . $newInquiries); }
        if ($newViewings > 0) { $warnings[] = $this->warning('warning', 'new_viewings', 'Новые заявки на просмотр: ' . $newViewings); }
        if ($overdueViewings > 0) { $warnings[] = $this->warning('critical', 'overdue_viewings', 'Просроченные просмотры объектов: ' . $overdueViewings); }
        if ($newMortgages > 0) { $warnings[] = $this->warning('warning', 'new_mortgages', 'Новые ипотечные заявки: ' . $newMortgages); }

        return [
            'metrics' => ['Объекты опубликованы' => $published, 'Локации' => count($locations), 'Планы' => count($floorplans), 'Новые заявки' => $newInquiries, 'Ипотека' => $newMortgages, 'Сохранения' => count($savedObjects)],
            'warnings' => $warnings,
            'actions' => ['Заполнить цены, обложки и локации', 'Разобрать заявки и просмотры', 'Проверить планы объектов'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanEcoArtisan(): array
    {
        $categories = $this->safeFindAll('marketplace_categories');
        $products = $this->safeFindAll('marketplace_products');
        $images = $this->safeFindAll('marketplace_product_images');
        $files = $this->safeFindAll('marketplace_product_files');
        $orders = $this->safeFindAll('marketplace_orders');
        $reviews = $this->safeFindAll('marketplace_reviews');

        $published = 0; $draft = 0; $pending = 0; $withoutPrice = 0; $withoutImage = 0; $newOrders = 0; $paymentPending = 0; $paidNotCompleted = 0; $pendingReviews = 0;
        foreach ($products as $product) {
            $status = (string)($product['status'] ?? '');
            if ($status === 'published') { $published++; }
            if ($status === 'draft') { $draft++; }
            if ($status === 'pending') { $pending++; }
            if ($status === 'published' && (float)($product['price'] ?? 0) <= 0) { $withoutPrice++; }
            $image = trim((string)($product['cover_image'] ?? '')) . trim((string)($product['image'] ?? ''));
            if ($status === 'published' && $image === '') { $withoutImage++; }
        }
        foreach ($orders as $order) {
            $status = (string)($order['status'] ?? '');
            if ($status === 'new') { $newOrders++; }
            if ($status === 'pending_payment') { $paymentPending++; }
            if (in_array($status, ['paid','manual_access'], true)) { $paidNotCompleted++; }
        }
        foreach ($reviews as $review) {
            if ((string)($review['status'] ?? '') === 'pending') { $pendingReviews++; }
        }

        $warnings = [];
        if (!$categories) { $warnings[] = $this->warning('info', 'no_categories', 'Категории эко-магазина/Marketplace не созданы.'); }
        if ($draft > 0) { $warnings[] = $this->warning('info', 'draft_products', 'Товары в черновиках: ' . $draft); }
        if ($pending > 0) { $warnings[] = $this->warning('warning', 'pending_products', 'Товары ожидают модерации: ' . $pending); }
        if ($withoutPrice > 0) { $warnings[] = $this->warning('warning', 'published_without_price', 'Опубликованные товары без цены: ' . $withoutPrice); }
        if ($withoutImage > 0) { $warnings[] = $this->warning('warning', 'published_without_image', 'Опубликованные товары без изображения: ' . $withoutImage); }
        if ($newOrders > 0) { $warnings[] = $this->warning('critical', 'new_orders', 'Новые заказы: ' . $newOrders); }
        if ($paymentPending > 0) { $warnings[] = $this->warning('warning', 'pending_payment', 'Заказы ожидают оплату: ' . $paymentPending); }
        if ($paidNotCompleted > 0) { $warnings[] = $this->warning('critical', 'paid_not_completed', 'Оплаченные заказы не завершены: ' . $paidNotCompleted); }
        if ($pendingReviews > 0) { $warnings[] = $this->warning('warning', 'pending_reviews', 'Отзывы ожидают модерации: ' . $pendingReviews); }
        if ($published > 0 && !$files) { $warnings[] = $this->warning('info', 'no_product_files', 'У опубликованных товаров нет файлов/цифровой выдачи.'); }

        return [
            'metrics' => ['Товары опубликованы' => $published, 'Категории' => count($categories), 'Изображения' => count($images), 'Заказы' => count($orders)],
            'warnings' => $warnings,
            'actions' => ['Проверить товары без цены/изображения', 'Разобрать заказы и оплату', 'Промодерировать отзывы'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanAiNova(): array
    {
        $products = $this->safeFindAll('ai_products');
        $features = $this->safeFindAll('ai_features');
        $plans = $this->safeFindAll('ai_pricing_plans');
        $cases = $this->safeFindAll('ai_cases');
        $leads = $this->safeFindAll('ai_leads');
        $testimonials = $this->safeFindAll('ai_testimonials');
        $faq = $this->safeFindAll('ai_faq');
        $trials = $this->safeFindAll('ai_trials');
        $docs = $this->safeFindAll('ai_docs');

        $activeProducts = 0; $productsWithoutDescription = 0; $activePlans = 0; $plansWithoutPrice = 0; $publishedCases = 0; $newLeads = 0; $activeTestimonials = 0; $activeFaq = 0; $newTrials = 0; $publishedDocs = 0;
        foreach ($products as $product) {
            if ((string)($product['status'] ?? '') === 'active') { $activeProducts++; }
            if ((string)($product['status'] ?? '') === 'active' && trim((string)($product['description'] ?? '')) === '') { $productsWithoutDescription++; }
        }
        foreach ($plans as $plan) {
            if ((string)($plan['status'] ?? '') === 'active') { $activePlans++; }
            if ((string)($plan['status'] ?? '') === 'active' && (float)($plan['price'] ?? 0) <= 0) { $plansWithoutPrice++; }
        }
        foreach ($cases as $case) {
            if ((string)($case['status'] ?? '') === 'published') { $publishedCases++; }
        }
        foreach ($leads as $lead) {
            if ((string)($lead['status'] ?? '') === 'new') { $newLeads++; }
        }
        foreach ($testimonials as $testimonial) {
            if ((string)($testimonial['status'] ?? '') === 'active') { $activeTestimonials++; }
        }
        foreach ($faq as $row) {
            if ((string)($row['status'] ?? '') === 'active') { $activeFaq++; }
        }
        foreach ($trials as $trial) { if ((string)($trial['status'] ?? '') === 'new') { $newTrials++; } }
        foreach ($docs as $doc) { if ((string)($doc['status'] ?? '') === 'published') { $publishedDocs++; } }

        $warnings = [];
        if (!$activeProducts) { $warnings[] = $this->warning('info', 'no_active_products', 'Активные AI-продукты не созданы.'); }
        if ($productsWithoutDescription > 0) { $warnings[] = $this->warning('warning', 'products_without_description', 'AI-продукты без описания: ' . $productsWithoutDescription); }
        if (!$features) { $warnings[] = $this->warning('info', 'no_features', 'Функции AI-продуктов не заполнены.'); }
        if (!$activePlans) { $warnings[] = $this->warning('info', 'no_active_pricing', 'Активные тарифы не настроены.'); }
        if ($plansWithoutPrice > 0) { $warnings[] = $this->warning('warning', 'plans_without_price', 'Активные тарифы без цены: ' . $plansWithoutPrice); }
        if (!$publishedCases) { $warnings[] = $this->warning('info', 'no_cases', 'Кейсы AI Nova не опубликованы.'); }
        if ($newLeads > 0) { $warnings[] = $this->warning('critical', 'new_leads', 'Новые заявки на демо/продукт: ' . $newLeads); }
        if ($newTrials > 0) { $warnings[] = $this->warning('critical', 'new_trials', 'Новые заявки на пробный доступ: ' . $newTrials); }
        if (!$activeTestimonials) { $warnings[] = $this->warning('info', 'no_testimonials', 'Отзывы клиентов не заполнены.'); }
        if (!$activeFaq) { $warnings[] = $this->warning('info', 'no_faq', 'FAQ AI Nova не заполнен.'); }

        return [
            'metrics' => ['AI-продукты' => $activeProducts, 'Функции' => count($features), 'Тарифы' => $activePlans, 'Новые лиды' => $newLeads, 'Trial' => $newTrials, 'Документация' => $publishedDocs],
            'warnings' => $warnings,
            'actions' => ['Разобрать лиды', 'Заполнить тарифы, кейсы и FAQ', 'Проверить страницы продуктов и CTA'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanCreativeFestival(): array
    {
        $venues = $this->safeFindAll('festival_venues');
        $stages = $this->safeFindAll('festival_stages');
        $speakers = $this->safeFindAll('festival_speakers');
        $events = $this->safeFindAll('festival_events');
        $schedule = $this->safeFindAll('festival_schedule');
        $tickets = $this->safeFindAll('festival_tickets');
        $partners = $this->safeFindAll('festival_partners');
        $ticketOrders = $this->safeFindAll('festival_ticket_orders');
        $checkins = $this->safeFindAll('festival_checkins');

        $publishedEvents = 0; $eventsWithoutDate = 0; $activeSchedule = 0; $scheduleWithoutStage = 0; $schedulePastDraft = 0; $activeTickets = 0; $ticketsSoldOut = 0; $draftSpeakers = 0; $newTicketOrders = 0;
        foreach ($events as $event) {
            $status = (string)($event['status'] ?? '');
            if ($status === 'published') { $publishedEvents++; }
            if ($status === 'published' && trim((string)($event['start_at'] ?? '')) === '') { $eventsWithoutDate++; }
        }
        foreach ($schedule as $row) {
            $status = (string)($row['status'] ?? '');
            if ($status === 'published') { $activeSchedule++; }
            if ($status === 'published' && (int)($row['stage_id'] ?? 0) <= 0) { $scheduleWithoutStage++; }
            $startAt = (string)($row['start_at'] ?? '');
            if ($status === 'draft' && $startAt !== '' && strtotime($startAt) !== false && strtotime($startAt) < time()) { $schedulePastDraft++; }
        }
        foreach ($tickets as $ticket) {
            if ((string)($ticket['status'] ?? '') === 'active') { $activeTickets++; }
            if ((string)($ticket['status'] ?? '') === 'active' && (int)($ticket['quantity_total'] ?? 0) > 0 && (int)($ticket['quantity_sold'] ?? 0) >= (int)($ticket['quantity_total'] ?? 0)) { $ticketsSoldOut++; }
        }
        foreach ($speakers as $speaker) {
            if ((string)($speaker['status'] ?? '') === 'draft') { $draftSpeakers++; }
        }
        foreach ($ticketOrders as $order) { if ((string)($order['status'] ?? '') === 'new') { $newTicketOrders++; } }

        $warnings = [];
        if (!$venues) { $warnings[] = $this->warning('info', 'no_venues', 'Локации фестиваля не созданы.'); }
        if (!$stages) { $warnings[] = $this->warning('info', 'no_stages', 'Сцены фестиваля не созданы.'); }
        if (!$publishedEvents) { $warnings[] = $this->warning('info', 'no_published_events', 'Опубликованные события фестиваля не созданы.'); }
        if ($eventsWithoutDate > 0) { $warnings[] = $this->warning('warning', 'events_without_date', 'Опубликованные события без даты: ' . $eventsWithoutDate); }
        if ($scheduleWithoutStage > 0) { $warnings[] = $this->warning('warning', 'schedule_without_stage', 'Элементы расписания без сцены: ' . $scheduleWithoutStage); }
        if ($schedulePastDraft > 0) { $warnings[] = $this->warning('critical', 'past_draft_schedule', 'Прошедшие пункты расписания остались черновиками: ' . $schedulePastDraft); }
        if (!$activeTickets) { $warnings[] = $this->warning('info', 'no_active_tickets', 'Активные билеты не настроены.'); }
        if ($ticketsSoldOut > 0) { $warnings[] = $this->warning('warning', 'tickets_sold_out', 'Билеты распроданы: ' . $ticketsSoldOut); }
        if ($draftSpeakers > 0) { $warnings[] = $this->warning('info', 'draft_speakers', 'Спикеры/артисты в черновиках: ' . $draftSpeakers); }
        if ($newTicketOrders > 0) { $warnings[] = $this->warning('critical', 'new_ticket_orders', 'Новые заявки на билеты: ' . $newTicketOrders); }

        return [
            'metrics' => ['События' => $publishedEvents, 'Расписание' => $activeSchedule, 'Билеты' => $activeTickets, 'Заявки билетов' => $newTicketOrders, 'Check-in' => count($checkins), 'Партнёры' => count($partners)],
            'warnings' => $warnings,
            'actions' => ['Проверить расписание и сцены', 'Обновить билеты и остатки', 'Опубликовать спикеров и события'],
        ];
    }

    /** @param array<string,mixed> $scan */
    private function persistScan(array $scan): void
    {
        $now = $this->now();
        $warnings = (array)($scan['warnings'] ?? []);
        if (!$warnings) {
            $this->safeInsert('vertical_business_events', [
                'vertical_key' => (string)$scan['key'],
                'event_type' => 'health_scan_ok',
                'severity' => 'info',
                'title' => 'Проверка без предупреждений',
                'payload_json' => json_encode(['score' => (int)($scan['score'] ?? 100), 'pack' => 'business_pack3'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'open',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            return;
        }
        foreach ($warnings as $warning) {
            $this->safeInsert('vertical_business_events', [
                'vertical_key' => (string)$scan['key'],
                'event_type' => (string)($warning['code'] ?? 'warning'),
                'severity' => (string)($warning['level'] ?? 'warning'),
                'title' => (string)($warning['message'] ?? 'Предупреждение'),
                'payload_json' => json_encode($warning + ['pack' => 'business_pack3'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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
            'photo_motion' => ['title' => 'Фото-портфолио', 'page' => 'portfolio', 'public_url' => '../photo', 'purpose' => 'Альбомы, фотосессии, пакеты услуг, заявки, приватные галереи и водяные знаки.'],
            'video_stream' => ['title' => 'Видеопортал', 'page' => 'video_portal', 'public_url' => '../video', 'purpose' => 'Каналы, плейлисты, видео, просмотры, избранное и модерация комментариев.'],
            'aurea_architecture' => ['title' => 'Каталог недвижимости', 'page' => 'properties', 'public_url' => '../realty', 'purpose' => 'Объекты, локации, планы, характеристики, заявки и просмотры.'],
            'eco_artisan' => ['title' => 'Эко-магазин', 'page' => 'marketplace', 'public_url' => '../eco', 'purpose' => 'E-commerce вертикаль на Marketplace-ядре: товары, изображения, заказы, отзывы и выдача файлов.'],
            'ai_nova' => ['title' => 'AI Nova / SaaS landing', 'page' => 'saas_landing', 'public_url' => '../ai', 'purpose' => 'AI-продукты, функции, тарифы, кейсы, FAQ, отзывы и лиды.'],
            'creative_festival' => ['title' => 'Творческий фестиваль', 'page' => 'festival', 'public_url' => '../festival', 'purpose' => 'События, площадки, сцены, спикеры, расписание, билеты и партнёры.'],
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

    private function safeCount(string $table, array $conditions = []): int
    {
        try { return (int)$this->db->count($table, $conditions); } catch (Throwable $e) { return 0; }
    }

    /** @param array<string,mixed> $data */
    private function safeInsert(string $table, array $data): void
    {
        try { $this->db->insert($table, $data); } catch (Throwable $e) { /* runtime-таблицы могут появиться после миграций */ }
    }

    /** @return array<int,array<string,mixed>> */
    private function recentEvents(int $limit): array
    {
        try {
            return $this->blueprints !== [] ? $this->db->findAll('vertical_business_events', ['vertical_key' => (string)array_key_first($this->blueprints)], ['order' => 'id DESC', 'limit' => $limit]) : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    private function recentReports(): array
    {
        if (!is_dir($this->exportDir)) { return []; }
        $active = (string)(array_key_first($this->blueprints) ?? '');
        if ($active === '') { return []; }
        $files = glob($this->exportDir . '/business_pack3_' . $active . '_report_*.json') ?: [];
        usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $out = [];
        foreach (array_slice($files, 0, 10) as $path) {
            $name = basename($path);
            $out[] = [
                'filename' => $name,
                'size' => filesize($path) ?: 0,
                'created_at' => date('Y-m-d H:i:s', filemtime($path) ?: time()),
                'url' => '?page=vertical_business_pack3&action=download&file=' . rawurlencode($name),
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
                // Операционный экран должен открываться даже если runtime-таблицы создаются миграциями позже.
            }
        }
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Business Pack 2: операционный слой structured verticals.
 *
 * Анализирует реальные рабочие данные восьми профильных вертикалей,
 * формирует health-scan, бизнес-события, очередь административных
 * уведомлений и JSON-отчёты. Демо-данные не создаёт.
 */
final class VerticalBusinessPack2Service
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
            'business_pack2_verticals' => $verticals,
            'business_pack2_summary' => [
                'verticals' => count($verticals),
                'warnings' => $totalWarnings,
                'critical' => $totalCritical,
                'actions' => $totalActions,
                'last_events' => $this->recentEvents(14),
                'pending_notifications' => $this->safeCount('vertical_notification_queue', ['status' => 'pending']),
            ],
            'business_pack2_recent_reports' => $this->recentReports(),
            'business_pack2_note' => 'Business Pack 2 работает только с реальными данными. Демо-данные не создаются.',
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
            'message' => count($keys) === 1 ? 'Проверка вертикали выполнена.' : 'Проверка Business Pack 2 выполнена по всем вертикалям.',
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
        $filename = 'business_pack2_' . (string)(array_key_first($this->blueprints) ?? 'inactive') . '_report_' . date('Ymd_His') . '_' . substr(hash('sha256', microtime(true) . random_bytes(4)), 0, 8) . '.json';
        $path = $this->exportDir . '/' . $filename;
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return [
            'message' => 'JSON-отчёт Business Pack 2 создан.',
            'filename' => $filename,
            'url' => '?page=vertical_business_pack2&action=download&file=' . rawurlencode($filename),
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
    private function scanAutoDealer(): array
    {
        $brands = $this->safeFindAll('dealer_brands');
        $models = $this->safeFindAll('dealer_models');
        $cars = $this->safeFindAll('dealer_cars');
        $leads = $this->safeFindAll('dealer_leads');
        $testDrives = $this->safeFindAll('dealer_test_drive_requests');
        $published = 0; $draft = 0; $missingImage = 0; $missingPrice = 0; $newLeads = 0; $newTestDrives = 0; $overdueTestDrives = 0;
        foreach ($cars as $car) {
            $status = (string)($car['status'] ?? '');
            if ($status === 'published') { $published++; }
            if ($status === 'draft') { $draft++; }
            if ($status === 'published' && trim((string)($car['image_url'] ?? '')) === '') { $missingImage++; }
            if ($status === 'published' && (float)($car['price'] ?? 0) <= 0) { $missingPrice++; }
        }
        foreach ($leads as $lead) {
            if ((string)($lead['status'] ?? '') === 'new') { $newLeads++; }
        }
        foreach ($testDrives as $request) {
            $status = (string)($request['status'] ?? '');
            if ($status === 'new') { $newTestDrives++; }
            $preferred = (string)($request['preferred_at'] ?? '');
            if (in_array($status, ['new','confirmed'], true) && $preferred !== '' && strtotime($preferred) !== false && strtotime($preferred) < time()) { $overdueTestDrives++; }
        }
        $warnings = [];
        if (!$brands) { $warnings[] = $this->warning('info', 'no_brands', 'Марки автомобилей пока не созданы.'); }
        if ($brands && !$models) { $warnings[] = $this->warning('warning', 'no_models', 'Марки есть, но модели не заполнены.'); }
        if ($draft > 0) { $warnings[] = $this->warning('info', 'draft_cars', 'Автомобили в черновиках: ' . $draft); }
        if ($missingImage > 0) { $warnings[] = $this->warning('warning', 'published_without_images', 'Опубликованные авто без изображения: ' . $missingImage); }
        if ($missingPrice > 0) { $warnings[] = $this->warning('warning', 'published_without_price', 'Опубликованные авто без цены: ' . $missingPrice); }
        if ($newLeads > 0) { $warnings[] = $this->warning('critical', 'new_leads', 'Новые заявки автосалона: ' . $newLeads); }
        if ($newTestDrives > 0) { $warnings[] = $this->warning('warning', 'new_test_drives', 'Новые заявки на тест-драйв: ' . $newTestDrives); }
        if ($overdueTestDrives > 0) { $warnings[] = $this->warning('critical', 'overdue_test_drives', 'Просроченные тест-драйвы: ' . $overdueTestDrives); }

        return [
            'metrics' => ['Марки' => count($brands), 'Модели' => count($models), 'Опубликовано авто' => $published, 'Новые заявки' => $newLeads],
            'warnings' => $warnings,
            'actions' => ['Обработать новые заявки и тест-драйвы', 'Заполнить фото и цены опубликованных авто', 'Проверить просроченные тест-драйвы'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanJobBoard(): array
    {
        $employers = $this->safeFindAll('jobs_employers');
        $vacancies = $this->safeFindAll('jobs_vacancies');
        $resumes = $this->safeFindAll('jobs_resumes');
        $applications = $this->safeFindAll('jobs_applications');
        $published = 0; $expiredPublished = 0; $draftEmployers = 0; $newApplications = 0; $publishedWithoutSalary = 0;
        $today = date('Y-m-d');
        foreach ($employers as $employer) {
            if ((string)($employer['status'] ?? '') === 'draft') { $draftEmployers++; }
        }
        foreach ($vacancies as $vacancy) {
            $status = (string)($vacancy['status'] ?? '');
            if ($status === 'published') {
                $published++;
                $until = (string)($vacancy['published_until'] ?? '');
                if ($until !== '' && $until !== '0000-00-00' && $until < $today) { $expiredPublished++; }
                if ((float)($vacancy['salary_from'] ?? 0) <= 0 && (float)($vacancy['salary_to'] ?? 0) <= 0) { $publishedWithoutSalary++; }
            }
        }
        foreach ($applications as $application) {
            if ((string)($application['status'] ?? '') === 'new') { $newApplications++; }
        }
        $warnings = [];
        if (!$employers) { $warnings[] = $this->warning('info', 'no_employers', 'Работодатели пока не созданы.'); }
        if (!$vacancies) { $warnings[] = $this->warning('info', 'no_vacancies', 'Вакансии пока не созданы.'); }
        if ($draftEmployers > 0) { $warnings[] = $this->warning('info', 'draft_employers', 'Работодатели в черновиках: ' . $draftEmployers); }
        if ($expiredPublished > 0) { $warnings[] = $this->warning('warning', 'expired_vacancies', 'Опубликованные вакансии с истёкшей датой: ' . $expiredPublished); }
        if ($publishedWithoutSalary > 0) { $warnings[] = $this->warning('info', 'vacancies_without_salary', 'Опубликованные вакансии без зарплатной вилки: ' . $publishedWithoutSalary); }
        if ($newApplications > 0) { $warnings[] = $this->warning('critical', 'new_applications', 'Новые отклики требуют обработки: ' . $newApplications); }

        return [
            'metrics' => ['Работодатели' => count($employers), 'Опубликовано вакансий' => $published, 'Резюме' => count($resumes), 'Новые отклики' => $newApplications],
            'warnings' => $warnings,
            'actions' => ['Обработать новые отклики', 'Закрыть или продлить истёкшие вакансии', 'Проверить работодателей в черновиках'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanCompanyDirectory(): array
    {
        $categories = $this->safeFindAll('directory_categories');
        $cities = $this->safeFindAll('directory_cities');
        $companies = $this->safeFindAll('directory_companies');
        $reviews = $this->safeFindAll('directory_reviews');
        $ratings = $this->safeFindAll('directory_rating_snapshots');
        $published = 0; $incomplete = 0; $pendingReviews = 0; $publishedReviews = 0;
        foreach ($companies as $company) {
            if ((string)($company['status'] ?? '') === 'published') {
                $published++;
                if (trim((string)($company['phone'] ?? '')) === '' || trim((string)($company['address'] ?? '')) === '' || trim((string)($company['description'] ?? '')) === '') { $incomplete++; }
            }
        }
        foreach ($reviews as $review) {
            $status = (string)($review['status'] ?? '');
            if ($status === 'pending') { $pendingReviews++; }
            if ($status === 'published') { $publishedReviews++; }
        }
        $warnings = [];
        if (!$categories) { $warnings[] = $this->warning('info', 'no_categories', 'Категории компаний пока не созданы.'); }
        if (!$cities) { $warnings[] = $this->warning('info', 'no_cities', 'Города каталога пока не созданы.'); }
        if (!$companies) { $warnings[] = $this->warning('info', 'no_companies', 'Компании пока не созданы.'); }
        if ($incomplete > 0) { $warnings[] = $this->warning('warning', 'incomplete_companies', 'Опубликованные компании с неполными карточками: ' . $incomplete); }
        if ($pendingReviews > 0) { $warnings[] = $this->warning('warning', 'pending_reviews', 'Отзывы ожидают модерации: ' . $pendingReviews); }
        if ($publishedReviews > 0 && !$ratings) { $warnings[] = $this->warning('info', 'no_rating_snapshots', 'Есть отзывы, но снимки рейтинга ещё не рассчитаны.'); }

        return [
            'metrics' => ['Компании' => count($companies), 'Опубликовано' => $published, 'Отзывы на модерации' => $pendingReviews, 'Снимки рейтинга' => count($ratings)],
            'warnings' => $warnings,
            'actions' => ['Промодерировать отзывы', 'Заполнить адреса/контакты опубликованных компаний', 'Пересчитать рейтинговые снимки'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanKnowledgeBase(): array
    {
        $categories = $this->safeFindAll('kb_categories');
        $versions = $this->safeFindAll('kb_product_versions');
        $articles = $this->safeFindAll('kb_articles');
        $faq = $this->safeFindAll('kb_faq');
        $feedback = $this->safeFindAll('kb_article_feedback');
        $published = 0; $draft = 0; $emptyContent = 0; $newFeedback = 0; $articlesWithoutVersion = 0;
        foreach ($articles as $article) {
            $status = (string)($article['status'] ?? '');
            if ($status === 'published') {
                $published++;
                if (trim(strip_tags((string)($article['content'] ?? ''))) === '') { $emptyContent++; }
            }
            if ($status === 'draft') { $draft++; }
            if ((int)($article['version_id'] ?? 0) <= 0) { $articlesWithoutVersion++; }
        }
        foreach ($feedback as $row) {
            if ((string)($row['status'] ?? '') === 'new') { $newFeedback++; }
        }
        $warnings = [];
        if (!$categories) { $warnings[] = $this->warning('info', 'no_categories', 'Разделы базы знаний пока не созданы.'); }
        if (!$versions) { $warnings[] = $this->warning('info', 'no_versions', 'Версии продукта пока не созданы.'); }
        if (!$articles) { $warnings[] = $this->warning('info', 'no_articles', 'Статьи базы знаний пока не созданы.'); }
        if ($draft > 0) { $warnings[] = $this->warning('info', 'draft_articles', 'Статьи в черновиках: ' . $draft); }
        if ($emptyContent > 0) { $warnings[] = $this->warning('warning', 'empty_published_articles', 'Опубликованные статьи без текста: ' . $emptyContent); }
        if ($articlesWithoutVersion > 0) { $warnings[] = $this->warning('info', 'articles_without_version', 'Статьи без версии продукта: ' . $articlesWithoutVersion); }
        if ($newFeedback > 0) { $warnings[] = $this->warning('warning', 'new_feedback', 'Новая обратная связь по статьям: ' . $newFeedback); }

        return [
            'metrics' => ['Разделы' => count($categories), 'Опубликовано статей' => $published, 'FAQ' => count($faq), 'Новая обратная связь' => $newFeedback],
            'warnings' => $warnings,
            'actions' => ['Разобрать новую обратную связь', 'Заполнить пустые опубликованные статьи', 'Привязать статьи к версиям продукта'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanCharityFoundation(): array
    {
        $projects = $this->safeFindAll('charity_projects');
        $campaigns = $this->safeFindAll('charity_campaigns');
        $donations = $this->safeFindAll('charity_donations');
        $reports = $this->safeFindAll('charity_reports');
        $volunteers = $this->safeFindAll('charity_volunteer_requests');
        $publishedCampaigns = 0; $pendingDonations = 0; $paidDonations = 0; $paidAmount = 0.0; $expiredCampaigns = 0; $newVolunteers = 0; $projectsWithoutReports = 0;
        $today = date('Y-m-d');
        foreach ($campaigns as $campaign) {
            $status = (string)($campaign['status'] ?? '');
            if ($status === 'published') { $publishedCampaigns++; }
            $deadline = (string)($campaign['deadline'] ?? '');
            if ($status === 'published' && $deadline !== '' && $deadline !== '0000-00-00' && $deadline < $today) { $expiredCampaigns++; }
        }
        foreach ($donations as $donation) {
            $status = (string)($donation['status'] ?? '');
            if ($status === 'pending') { $pendingDonations++; }
            if ($status === 'paid') { $paidDonations++; $paidAmount += (float)($donation['amount'] ?? 0); }
        }
        foreach ($volunteers as $request) {
            if ((string)($request['status'] ?? '') === 'new') { $newVolunteers++; }
        }
        foreach ($projects as $project) {
            $hasReport = false;
            foreach ($reports as $report) {
                if ((int)($report['project_id'] ?? 0) === (int)($project['id'] ?? 0) && (string)($report['status'] ?? '') === 'published') { $hasReport = true; break; }
            }
            if ((string)($project['status'] ?? '') === 'published' && !$hasReport) { $projectsWithoutReports++; }
        }
        $warnings = [];
        if (!$projects) { $warnings[] = $this->warning('info', 'no_projects', 'Проекты фонда пока не созданы.'); }
        if (!$campaigns) { $warnings[] = $this->warning('info', 'no_campaigns', 'Сборы пока не созданы.'); }
        if ($pendingDonations > 0) { $warnings[] = $this->warning('warning', 'pending_donations', 'Пожертвования ожидают подтверждения: ' . $pendingDonations); }
        if ($expiredCampaigns > 0) { $warnings[] = $this->warning('warning', 'expired_campaigns', 'Опубликованные сборы с истёкшим сроком: ' . $expiredCampaigns); }
        if ($newVolunteers > 0) { $warnings[] = $this->warning('warning', 'new_volunteers', 'Новые заявки волонтёров: ' . $newVolunteers); }
        if ($projectsWithoutReports > 0) { $warnings[] = $this->warning('info', 'projects_without_reports', 'Опубликованные проекты без отчётов: ' . $projectsWithoutReports); }

        return [
            'metrics' => ['Проекты' => count($projects), 'Активные сборы' => $publishedCampaigns, 'Оплачено донатов' => $paidDonations, 'Сумма донатов' => number_format($paidAmount, 2, '.', ' ')],
            'warnings' => $warnings,
            'actions' => ['Подтвердить пожертвования', 'Обновить статусы истёкших сборов', 'Опубликовать отчёты по проектам'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanSportsLeague(): array
    {
        $seasons = $this->safeFindAll('league_seasons');
        $teams = $this->safeFindAll('league_teams');
        $players = $this->safeFindAll('league_players');
        $matches = $this->safeFindAll('league_matches');
        $events = $this->safeFindAll('league_match_events');
        $standings = $this->safeFindAll('league_standings');
        $scheduled = 0; $finished = 0; $pastScheduled = 0; $finishedWithoutEvents = 0; $activeSeasonsWithoutStanding = 0;
        foreach ($matches as $match) {
            $status = (string)($match['status'] ?? '');
            if ($status === 'scheduled') { $scheduled++; }
            if ($status === 'finished') { $finished++; }
            $starts = (string)($match['starts_at'] ?? '');
            if ($status === 'scheduled' && $starts !== '' && strtotime($starts) !== false && strtotime($starts) < time()) { $pastScheduled++; }
            if ($status === 'finished') {
                $hasEvents = false;
                foreach ($events as $event) {
                    if ((int)($event['match_id'] ?? 0) === (int)($match['id'] ?? 0)) { $hasEvents = true; break; }
                }
                if (!$hasEvents) { $finishedWithoutEvents++; }
            }
        }
        foreach ($seasons as $season) {
            if ((string)($season['status'] ?? '') === 'active') {
                $hasStanding = false;
                foreach ($standings as $row) {
                    if ((int)($row['season_id'] ?? 0) === (int)($season['id'] ?? 0)) { $hasStanding = true; break; }
                }
                if (!$hasStanding) { $activeSeasonsWithoutStanding++; }
            }
        }
        $warnings = [];
        if (!$seasons) { $warnings[] = $this->warning('info', 'no_seasons', 'Сезоны пока не созданы.'); }
        if (!$teams) { $warnings[] = $this->warning('info', 'no_teams', 'Команды пока не созданы.'); }
        if ($pastScheduled > 0) { $warnings[] = $this->warning('warning', 'past_scheduled_matches', 'Прошедшие матчи всё ещё запланированы: ' . $pastScheduled); }
        if ($finishedWithoutEvents > 0) { $warnings[] = $this->warning('info', 'finished_without_events', 'Завершённые матчи без событий: ' . $finishedWithoutEvents); }
        if ($activeSeasonsWithoutStanding > 0) { $warnings[] = $this->warning('warning', 'season_without_standing', 'Активные сезоны без турнирной таблицы: ' . $activeSeasonsWithoutStanding); }

        return [
            'metrics' => ['Команды' => count($teams), 'Игроки' => count($players), 'Запланировано матчей' => $scheduled, 'Завершено матчей' => $finished],
            'warnings' => $warnings,
            'actions' => ['Обновить статусы прошедших матчей', 'Пересчитать турнирные таблицы', 'Добавить события завершённых матчей'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanCryptoPortfolio(): array
    {
        $portfolios = $this->safeFindAll('crypto_portfolios');
        $wallets = $this->safeFindAll('crypto_wallets');
        $assets = $this->safeFindAll('crypto_assets');
        $transactions = $this->safeFindAll('crypto_transactions');
        $quotes = $this->safeFindAll('crypto_price_quotes');
        $snapshots = $this->safeFindAll('crypto_portfolio_snapshots');
        $syncJobs = $this->safeFindAll('crypto_sync_jobs');
        $walletsWithoutAssets = 0; $assetsWithoutPrice = 0; $failedJobs = 0; $queuedJobs = 0; $staleSnapshots = 0; $publicPortfolios = 0;
        foreach ($portfolios as $portfolio) {
            if ((int)($portfolio['is_public'] ?? 0) === 1) { $publicPortfolios++; }
            $latest = 0;
            foreach ($snapshots as $snapshot) {
                if ((int)($snapshot['portfolio_id'] ?? 0) === (int)($portfolio['id'] ?? 0)) {
                    $t = strtotime((string)($snapshot['captured_at'] ?? '')) ?: 0;
                    if ($t > $latest) { $latest = $t; }
                }
            }
            if ($latest > 0 && $latest < time() - 24 * 3600) { $staleSnapshots++; }
        }
        foreach ($wallets as $wallet) {
            $hasAsset = false;
            foreach ($assets as $asset) {
                if ((int)($asset['wallet_id'] ?? 0) === (int)($wallet['id'] ?? 0)) { $hasAsset = true; break; }
            }
            if (!$hasAsset) { $walletsWithoutAssets++; }
        }
        foreach ($assets as $asset) {
            if ((float)($asset['last_price'] ?? 0) <= 0) { $assetsWithoutPrice++; }
        }
        foreach ($syncJobs as $job) {
            $status = (string)($job['status'] ?? '');
            if (in_array($status, ['failed','error'], true)) { $failedJobs++; }
            if (in_array($status, ['queued','running'], true)) { $queuedJobs++; }
        }
        $latestQuote = 0;
        foreach ($quotes as $quote) {
            $t = strtotime((string)($quote['captured_at'] ?? '')) ?: 0;
            if ($t > $latestQuote) { $latestQuote = $t; }
        }
        $warnings = [];
        if (!$portfolios) { $warnings[] = $this->warning('info', 'no_portfolios', 'Крипто-портфели пока не созданы.'); }
        if ($walletsWithoutAssets > 0) { $warnings[] = $this->warning('info', 'wallets_without_assets', 'Кошельки без активов: ' . $walletsWithoutAssets); }
        if ($assetsWithoutPrice > 0) { $warnings[] = $this->warning('warning', 'assets_without_price', 'Активы без актуальной цены: ' . $assetsWithoutPrice); }
        if ($latestQuote > 0 && $latestQuote < time() - 24 * 3600) { $warnings[] = $this->warning('warning', 'stale_quotes', 'Котировки не обновлялись более 24 часов.'); }
        if ($staleSnapshots > 0) { $warnings[] = $this->warning('warning', 'stale_snapshots', 'Портфели со старыми снимками стоимости: ' . $staleSnapshots); }
        if ($failedJobs > 0) { $warnings[] = $this->warning('critical', 'failed_sync_jobs', 'Ошибочные read-only sync jobs: ' . $failedJobs); }
        if ($queuedJobs > 0) { $warnings[] = $this->warning('info', 'queued_sync_jobs', 'Задачи синхронизации в очереди/в работе: ' . $queuedJobs); }

        return [
            'metrics' => ['Портфели' => count($portfolios), 'Публичные' => $publicPortfolios, 'Активы' => count($assets), 'Транзакции' => count($transactions)],
            'warnings' => $warnings,
            'actions' => ['Проверить worker обновления цен', 'Разобрать ошибочные sync jobs', 'Сформировать свежие снимки стоимости портфелей'],
        ];
    }

    /** @return array<string,mixed> */
    private function scanSaasStatus(): array
    {
        $components = $this->safeFindAll('status_components');
        $incidents = $this->safeFindAll('status_incidents');
        $maintenances = $this->safeFindAll('status_maintenances');
        $subscribers = $this->safeFindAll('status_subscribers');
        $checks = $this->safeFindAll('status_uptime_checks');
        $snapshots = $this->safeFindAll('status_uptime_snapshots');
        $queue = $this->safeFindAll('status_notification_queue');
        $nonOperational = 0; $openIncidents = 0; $upcomingMaintenance = 0; $checksWithoutSnapshots = 0; $failedLatestChecks = 0; $staleChecks = 0; $queuedNotifications = 0;
        foreach ($components as $component) {
            $status = (string)($component['current_status'] ?? 'operational');
            if ((string)($component['status'] ?? 'active') === 'active' && $status !== 'operational') { $nonOperational++; }
        }
        foreach ($incidents as $incident) {
            $status = (string)($incident['status'] ?? '');
            $incidentStatus = (string)($incident['incident_status'] ?? '');
            if (in_array($status, ['published'], true) && !in_array($incidentStatus, ['resolved','closed'], true)) { $openIncidents++; }
        }
        foreach ($maintenances as $maintenance) {
            $status = (string)($maintenance['status'] ?? '');
            $starts = (string)($maintenance['starts_at'] ?? '');
            if ($status === 'scheduled' && $starts !== '' && strtotime($starts) !== false && strtotime($starts) >= time() && strtotime($starts) <= time() + 7 * 86400) { $upcomingMaintenance++; }
        }
        foreach ($checks as $check) {
            if ((string)($check['status'] ?? 'active') !== 'active') { continue; }
            $latest = null; $latestTime = 0;
            foreach ($snapshots as $snapshot) {
                if ((int)($snapshot['uptime_check_id'] ?? 0) === (int)($check['id'] ?? 0)) {
                    $t = strtotime((string)($snapshot['captured_at'] ?? '')) ?: 0;
                    if ($t > $latestTime) { $latestTime = $t; $latest = $snapshot; }
                }
            }
            if ($latest === null) { $checksWithoutSnapshots++; continue; }
            if ($latestTime < time() - 3600) { $staleChecks++; }
            if ((int)($latest['success'] ?? 0) !== 1) { $failedLatestChecks++; }
        }
        foreach ($queue as $notice) {
            if ((string)($notice['status'] ?? '') === 'queued') { $queuedNotifications++; }
        }
        $warnings = [];
        if (!$components) { $warnings[] = $this->warning('info', 'no_components', 'Компоненты status page пока не созданы.'); }
        if ($nonOperational > 0) { $warnings[] = $this->warning('critical', 'non_operational_components', 'Компоненты не в operational: ' . $nonOperational); }
        if ($openIncidents > 0) { $warnings[] = $this->warning('critical', 'open_incidents', 'Открытые инциденты: ' . $openIncidents); }
        if ($upcomingMaintenance > 0) { $warnings[] = $this->warning('info', 'upcoming_maintenance', 'Плановые работы в ближайшие 7 дней: ' . $upcomingMaintenance); }
        if ($checksWithoutSnapshots > 0) { $warnings[] = $this->warning('warning', 'checks_without_snapshots', 'Активные uptime-проверки без снимков: ' . $checksWithoutSnapshots); }
        if ($staleChecks > 0) { $warnings[] = $this->warning('warning', 'stale_checks', 'Uptime-проверки без свежего снимка более часа: ' . $staleChecks); }
        if ($failedLatestChecks > 0) { $warnings[] = $this->warning('critical', 'failed_latest_checks', 'Последняя проверка неуспешна: ' . $failedLatestChecks); }
        if ($queuedNotifications > 0) { $warnings[] = $this->warning('info', 'queued_notifications', 'Уведомления status page в очереди: ' . $queuedNotifications); }

        return [
            'metrics' => ['Компоненты' => count($components), 'Инциденты открыты' => $openIncidents, 'Uptime-проверки' => count($checks), 'Подписчики' => count($subscribers)],
            'warnings' => $warnings,
            'actions' => ['Разобрать открытые инциденты', 'Проверить worker uptime-мониторинга', 'Отправить/очистить очередь уведомлений status page'],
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
                'payload_json' => json_encode(['score' => (int)($scan['score'] ?? 100), 'pack' => 'business_pack2'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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
                'payload_json' => json_encode($warning + ['pack' => 'business_pack2'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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
            'auto_dealer' => ['title' => 'Автосалон', 'page' => 'auto_dealer', 'public_url' => '../cars', 'purpose' => 'Автомобили, характеристики, заявки, тест-драйвы и статус продаж.'],
            'job_board' => ['title' => 'Вакансии и резюме', 'page' => 'job_board', 'public_url' => '../jobs', 'purpose' => 'Работодатели, вакансии, резюме, отклики и срок публикации.'],
            'company_directory' => ['title' => 'Каталог компаний', 'page' => 'company_directory', 'public_url' => '../companies', 'purpose' => 'Компании, города, услуги, отзывы, модерация и рейтинги.'],
            'knowledge_base' => ['title' => 'База знаний', 'page' => 'knowledge_base', 'public_url' => '../kb', 'purpose' => 'Документация, статьи, версии, FAQ и обратная связь.'],
            'charity_foundation' => ['title' => 'Благотворительный фонд', 'page' => 'charity_foundation', 'public_url' => '../charity', 'purpose' => 'Проекты, сборы, пожертвования, отчёты и волонтёры.'],
            'sports_league' => ['title' => 'Спортивная лига', 'page' => 'sports_league', 'public_url' => '../league', 'purpose' => 'Команды, сезоны, матчи, события и турнирная таблица.'],
            'crypto_portfolio' => ['title' => 'Крипто-портфель', 'page' => 'crypto_portfolio', 'public_url' => '../crypto', 'purpose' => 'Read-only кошельки, активы, транзакции, котировки и снимки стоимости.'],
            'saas_status' => ['title' => 'Страница статуса SaaS', 'page' => 'saas_status', 'public_url' => '../status', 'purpose' => 'Компоненты, инциденты, плановые работы, uptime и подписчики.'],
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
        $files = glob($this->exportDir . '/business_pack2_' . $active . '_report_*.json') ?: [];
        usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $out = [];
        foreach (array_slice($files, 0, 10) as $path) {
            $name = basename($path);
            $out[] = [
                'filename' => $name,
                'size' => filesize($path) ?: 0,
                'created_at' => date('Y-m-d H:i:s', filemtime($path) ?: time()),
                'url' => '?page=vertical_business_pack2&action=download&file=' . rawurlencode($name),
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
                // Сама вертикаль должна оставаться доступной даже если служебные
                // runtime-таблицы создаются миграциями позже.
            }
        }
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

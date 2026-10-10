<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/** Public storefront for former showcase verticals. No demo-data. */
final class ShowcaseBusinessVerticalService
{
    private DatabaseInterface $db;
    private string $vertical;
    /** @var array<string,mixed> */
    private array $spec;

    /** @var array<string,array<string,mixed>> */
    private static array $catalog = [
        'photo_motion'=>[
            'title'=>'Фото-портфолио','path'=>'photo','primary'=>'albums',
            'detail_tables'=>['albums'=>'photo_albums','sessions'=>'photo_sessions','packages'=>'photo_packages'],
            'cards'=>['albums','sessions','packages'],
            'services'=>['альбомы','фотосессии','пакеты услуг','заявка на съёмку','слоты съёмки','приватные галереи','избранное клиента','водяные знаки'],
        ],
        'video_stream'=>[
            'title'=>'Видеопортал','path'=>'video','primary'=>'videos',
            'detail_tables'=>['videos'=>'video_items','channels'=>'video_channels','playlists'=>'video_playlists','live'=>'video_live_events'],
            'cards'=>['videos','channels','playlists','live'],
            'services'=>['каталог видео','каналы','плейлисты','live-события','просмотры','комментарии','избранное','смотреть позже','жалобы','подписка на канал'],
        ],
        'aurea_architecture'=>[
            'title'=>'Каталог недвижимости','path'=>'realty','primary'=>'objects',
            'detail_tables'=>['objects'=>'realty_objects','floorplans'=>'realty_floorplans','locations'=>'realty_locations'],
            'cards'=>['objects','locations'],
            'services'=>['каталог объектов','локации','планы','характеристики','заявка','запись на просмотр','ипотечная заявка','сохранённые объекты'],
        ],
        'ai_nova'=>[
            'title'=>'AI Nova','path'=>'ai','primary'=>'products',
            'detail_tables'=>['products'=>'ai_products','plans'=>'ai_pricing_plans','cases'=>'ai_cases','docs'=>'ai_docs'],
            'cards'=>['products','plans','cases','docs'],
            'services'=>['AI-продукты','функции','тарифы','кейсы','лиды','пробный доступ','документация','FAQ','отзывы'],
        ],
        'creative_festival'=>[
            'title'=>'Творческий фестиваль','path'=>'festival','primary'=>'events',
            'detail_tables'=>['events'=>'festival_events','schedule'=>'festival_schedule','tickets'=>'festival_tickets','speakers'=>'festival_speakers','venues'=>'festival_venues'],
            'cards'=>['events','schedule','tickets','speakers','venues'],
            'services'=>['события','расписание','сцены','спикеры','площадки','билеты','заказы билетов','check-in','избранное расписание','партнёры'],
        ],
    ];

    public function __construct(DatabaseInterface $db, string $vertical)
    {
        $this->db = $db;
        $this->vertical = $vertical;
        $this->spec = self::$catalog[$vertical] ?? [];
        if (!$this->spec) { throw new RuntimeException('Неизвестная showcase-вертикаль: ' . $vertical); }
    }

    /** @return array<string,mixed> */ public function spec(): array { return $this->spec + ['slug'=>$this->vertical]; }

    /** @return array<string,mixed> */
    public function snapshot(): array
    {
        $out = ['spec'=>$this->spec(), 'sections'=>[], 'services'=>(array)($this->spec['services'] ?? [])];
        foreach ((array)$this->spec['cards'] as $key) {
            $table = (string)($this->spec['detail_tables'][$key] ?? '');
            $out['sections'][$key] = ['title'=>$this->sectionTitle($key), 'rows'=>$this->publicRows($table), 'table'=>$table];
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public function detail(string $slug): ?array
    {
        foreach ((array)$this->spec['detail_tables'] as $key => $table) {
            $row = $this->findBySlug((string)$table, $slug);
            if ($row) {
                $id = (int)($row['id'] ?? 0);
                if ($key === 'videos') { $this->trackVideoView($id); }
                return [
                    'section'=>(string)$key,
                    'section_title'=>$this->sectionTitle((string)$key),
                    'row'=>$row,
                    'related'=>$this->related((string)$key, $row),
                    'services'=>(array)($this->spec['services'] ?? []),
                ];
            }
        }
        return null;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function submit(string $workflow, int $id, array $input): array
    {
        $now = date('Y-m-d H:i:s');
        if ($workflow === 'photo_booking' || $workflow === 'photo_session_booking') {
            $this->requirePrivacy($input); $name = $this->required($input['display_name'] ?? '', 'Имя');
            $bookingId = $this->insertSafe('photo_bookings', [
                'package_id'=>$workflow === 'photo_booking' ? $id : (int)($input['package_id'] ?? 0),
                'client_id'=>0,
                'display_name'=>$name,
                'email'=>$this->email((string)($input['email'] ?? ''), false),
                'phone'=>trim((string)($input['phone'] ?? '')),
                'preferred_at'=>$this->dateOrNull((string)($input['preferred_at'] ?? '')),
                'comment'=>trim((string)($input['comment'] ?? '')),
                'manage_token_hash'=>hash('sha256', bin2hex(random_bytes(16))),
                'status'=>'new',
                'created_at'=>$now,
                'updated_at'=>$now,
            ]);
            return ['id'=>$bookingId, 'message'=>'Заявка на фотосъёмку принята.'];
        }
        if ($workflow === 'video_comment') {
            $this->requirePrivacy($input); $body = $this->required($input['body'] ?? '', 'Комментарий');
            $commentId = $this->insertSafe('video_comments', ['video_id'=>$id, 'user_id'=>$this->userId(), 'author_name'=>$this->required($input['author_name'] ?? '', 'Имя'), 'body'=>$body, 'status'=>'pending', 'created_at'=>$now, 'updated_at'=>$now]);
            return ['id'=>$commentId, 'message'=>'Комментарий отправлен на модерацию.'];
        }
        if ($workflow === 'video_watch_later') {
            $watchId = $this->insertSafe('video_watch_later', ['video_id'=>$id, 'user_id'=>$this->userId(), 'session_hash'=>$this->sessionHash(), 'created_at'=>$now]);
            return ['id'=>$watchId, 'message'=>'Видео добавлено в «Смотреть позже».'];
        }
        if ($workflow === 'video_report') {
            $this->requirePrivacy($input);
            $reportId = $this->insertSafe('video_reports', ['video_id'=>$id, 'reason'=>trim((string)($input['reason'] ?? 'other')), 'message'=>trim((string)($input['message'] ?? '')), 'email'=>$this->email((string)($input['email'] ?? ''), false), 'status'=>'new', 'created_at'=>$now, 'updated_at'=>$now]);
            return ['id'=>$reportId, 'message'=>'Жалоба отправлена на проверку.'];
        }
        if ($workflow === 'video_subscribe') {
            $this->requirePrivacy($input);
            $email = $this->email((string)($input['email'] ?? ''), true);
            $subscriptionId = $this->insertSafe('video_subscriptions', ['channel_id'=>$id, 'user_id'=>$this->userId(), 'email'=>$email, 'status'=>'active', 'created_at'=>$now, 'updated_at'=>$now]);
            return ['id'=>$subscriptionId, 'message'=>'Подписка на канал оформлена.'];
        }
        if ($workflow === 'realty_inquiry' || $workflow === 'realty_viewing' || $workflow === 'realty_mortgage') {
            $this->requirePrivacy($input);
            if ($workflow === 'realty_mortgage') {
                return ['id'=>$this->insertSafe('realty_mortgage_requests', [
                    'object_id'=>$id,
                    'display_name'=>$this->required($input['display_name'] ?? '', 'Имя'),
                    'email'=>$this->email((string)($input['email'] ?? ''), false),
                    'phone'=>trim((string)($input['phone'] ?? '')),
                    'initial_payment'=>(float)str_replace(',', '.', (string)($input['initial_payment'] ?? 0)),
                    'term_years'=>(int)($input['term_years'] ?? 0),
                    'message'=>trim((string)($input['message'] ?? '')),
                    'status'=>'new',
                    'created_at'=>$now,
                    'updated_at'=>$now,
                ]), 'message'=>'Ипотечная заявка принята.'];
            }
            $table = $workflow === 'realty_viewing' ? 'realty_viewings' : 'realty_inquiries';
            $data = ['object_id'=>$id, 'display_name'=>$this->required($input['display_name'] ?? '', 'Имя'), 'email'=>$this->email((string)($input['email'] ?? ''), false), 'phone'=>trim((string)($input['phone'] ?? '')), 'status'=>'new', 'created_at'=>$now, 'updated_at'=>$now];
            if ($workflow === 'realty_viewing') { $data['preferred_at'] = $this->dateOrNull((string)($input['preferred_at'] ?? '')); } else { $data['message'] = trim((string)($input['message'] ?? '')); }
            return ['id'=>$this->insertSafe($table, $data), 'message'=>'Заявка по объекту недвижимости принята.'];
        }
        if ($workflow === 'realty_save') {
            return ['id'=>$this->insertSafe('realty_saved_objects', ['object_id'=>$id, 'user_id'=>$this->userId(), 'session_hash'=>$this->sessionHash(), 'created_at'=>$now]), 'message'=>'Объект добавлен в сохранённые.'];
        }
        if ($workflow === 'ai_lead' || $workflow === 'ai_trial') {
            $this->requirePrivacy($input);
            if ($workflow === 'ai_trial') {
                return ['id'=>$this->insertSafe('ai_trials', ['product_id'=>$id, 'plan_id'=>(int)($input['plan_id'] ?? 0), 'display_name'=>$this->required($input['display_name'] ?? '', 'Имя'), 'email'=>$this->email((string)($input['email'] ?? ''), true), 'company'=>trim((string)($input['company'] ?? '')), 'use_case'=>trim((string)($input['use_case'] ?? $input['message'] ?? '')), 'status'=>'new', 'created_at'=>$now, 'updated_at'=>$now]), 'message'=>'Заявка на пробный доступ принята.'];
            }
            return ['id'=>$this->insertSafe('ai_leads', ['product_id'=>$id, 'display_name'=>$this->required($input['display_name'] ?? '', 'Имя'), 'email'=>$this->email((string)($input['email'] ?? ''), true), 'phone'=>trim((string)($input['phone'] ?? '')), 'company'=>trim((string)($input['company'] ?? '')), 'message'=>trim((string)($input['message'] ?? '')), 'status'=>'new', 'created_at'=>$now, 'updated_at'=>$now]), 'message'=>'Заявка на демо принята.'];
        }
        if ($workflow === 'festival_ticket') {
            $this->requirePrivacy($input);
            return ['id'=>$this->insertSafe('festival_ticket_orders', ['ticket_id'=>$id, 'display_name'=>$this->required($input['display_name'] ?? '', 'Имя'), 'email'=>$this->email((string)($input['email'] ?? ''), false), 'phone'=>trim((string)($input['phone'] ?? '')), 'quantity'=>max(1, min(20, (int)($input['quantity'] ?? 1))), 'status'=>'new', 'created_at'=>$now, 'updated_at'=>$now]), 'message'=>'Заявка на билет принята.'];
        }
        if ($workflow === 'festival_schedule_favorite') {
            return ['id'=>$this->insertSafe('festival_schedule_favorites', ['schedule_id'=>$id, 'user_id'=>$this->userId(), 'session_hash'=>$this->sessionHash(), 'created_at'=>$now]), 'message'=>'Событие добавлено в избранное расписание.'];
        }
        throw new RuntimeException('Неизвестное действие вертикали.');
    }

    /** @return array<int,array<string,mixed>> */
    private function publicRows(string $table): array
    {
        if ($table === '') { return []; }
        foreach ([['status'=>'published'], ['status'=>'active'], ['status'=>'scheduled']] as $conditions) {
            try {
                $rows = $this->db->findAll($table, $conditions, ['order'=>'updated_at DESC, id DESC','limit'=>120]);
                if ($rows) { return array_map([$this, 'publicRow'], $rows); }
            } catch (Throwable) { }
        }
        return [];
    }

    /** @return array<string,mixed>|null */
    private function findBySlug(string $table, string $slug): ?array
    {
        try { $row = $this->db->findOne($table, ['slug'=>$slug]); } catch (Throwable) { return null; }
        if (!$row) { return null; }
        $status = (string)($row['status'] ?? '');
        if (!in_array($status, ['published','active','scheduled'], true)) { return null; }
        return $this->publicRow($row);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function related(string $section, array $row): array
    {
        $id = (int)($row['id'] ?? 0);
        $related = [];
        if ($section === 'videos') {
            $related['comments'] = $this->safeFindAll('video_comments', ['video_id'=>$id, 'status'=>'published']);
            $categoryId = (int)($row['category_id'] ?? 0);
            $channelId = (int)($row['channel_id'] ?? 0);
            if ($categoryId > 0) { $related['category_videos'] = $this->safeFindAll('video_items', ['category_id'=>$categoryId, 'status'=>'published']); }
            if ($channelId > 0) { $related['channel_videos'] = $this->safeFindAll('video_items', ['channel_id'=>$channelId, 'status'=>'published']); }
        }
        if ($section === 'channels') { $related['videos'] = $this->safeFindAll('video_items', ['channel_id'=>$id, 'status'=>'published']); $related['live'] = $this->safeFindAll('video_live_events', ['channel_id'=>$id, 'status'=>'published']); }
        if ($section === 'playlists') { $related['videos'] = $this->safeFindAll('video_items', ['playlist_id'=>$id, 'status'=>'published']); }
        if ($section === 'objects') { $related['floorplans'] = $this->safeFindAll('realty_floorplans', ['object_id'=>$id, 'status'=>'active']); $related['features'] = $this->safeFindAll('realty_object_features', ['object_id'=>$id]); }
        if ($section === 'products') { $related['features'] = $this->safeFindAll('ai_features', ['product_id'=>$id, 'status'=>'active']); $related['plans'] = $this->safeFindAll('ai_pricing_plans', ['product_id'=>$id, 'status'=>'published']); $related['docs'] = $this->safeFindAll('ai_docs', ['product_id'=>$id, 'status'=>'published']); }
        if ($section === 'events') { $related['schedule'] = $this->safeFindAll('festival_schedule', ['event_id'=>$id, 'status'=>'published']); }
        return $related;
    }

    private function trackVideoView(int $videoId): void
    {
        if ($videoId <= 0) { return; }
        try {
            $this->db->insert('video_views', ['video_id'=>$videoId, 'user_id'=>$this->userId(), 'ip_hash'=>$this->ipHash(), 'viewed_at'=>date('Y-m-d H:i:s'), 'watch_seconds'=>0]);
        } catch (Throwable) { }
    }

    /** @return array<int,array<string,mixed>> */ private function safeFindAll(string $table, array $conditions): array { try { return array_map([$this, 'publicRow'], $this->db->findAll($table, $conditions, ['order'=>'updated_at DESC, id DESC','limit'=>50])); } catch (Throwable) { return []; } }
    /** @param array<string,mixed> $row @return array<string,mixed> */ private function publicRow(array $row): array { foreach (array_keys($row) as $k) { if (preg_match('/token|hash|email|phone/i', (string)$k)) { unset($row[$k]); } } return $row; }
    private function insertSafe(string $table, array $data): int { try { return $this->db->insert($table, $data); } catch (Throwable $e) { throw new RuntimeException('Таблица ' . $table . ' недоступна. Выполните миграции вертикали.'); } }
    private function required(mixed $value, string $label): string { $v = trim((string)$value); if ($v === '') { throw new RuntimeException('Заполните поле: ' . $label); } return $v; }
    private function email(string $value, bool $required): string { $value = trim($value); if ($value === '' && !$required) { return ''; } if (!filter_var($value, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Укажите корректный email.'); } return strtolower($value); }
    private function requirePrivacy(array $input): void { if (empty($input['privacy_consent'])) { throw new RuntimeException('Необходимо согласие на обработку персональных данных.'); } }
    private function dateOrNull(string $value): ?string { $value = trim($value); if ($value === '') { return null; } $ts = strtotime($value); return $ts ? date('Y-m-d H:i:s', $ts) : null; }
    private function userId(): int { return (int)($_SESSION['user_id'] ?? 0); }
    private function sessionHash(): string { if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); } return hash('sha256', session_id() ?: bin2hex(random_bytes(8))); }
    private function ipHash(): string { return hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')); }
    private function sectionTitle(string $key): string { return ['albums'=>'Альбомы','sessions'=>'Фотосессии','packages'=>'Пакеты','videos'=>'Видео','channels'=>'Каналы','playlists'=>'Плейлисты','live'=>'Live-события','objects'=>'Объекты','locations'=>'Локации','floorplans'=>'Планы','products'=>'Продукты','plans'=>'Тарифы','cases'=>'Кейсы','docs'=>'Документация','events'=>'События','schedule'=>'Расписание','tickets'=>'Билеты','speakers'=>'Спикеры','venues'=>'Площадки'][$key] ?? ucfirst($key); }
}

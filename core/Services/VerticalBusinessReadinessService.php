<?php
namespace Enix\Services;

use Enix\Modules\VerticalBlueprintCatalog;

/**
 * Реальная бизнес-готовность профильных вертикалей.
 *
 * Важно: это второй показатель, отдельный от технического контракта. Контракт
 * отвечает на вопрос "каркас есть?", а business_score отвечает на вопрос
 * "вертикаль уже похожа на конечный продукт для владельца сайта?".
 * Демо-данные не используются и не требуются.
 */
final class VerticalBusinessReadinessService
{
    private string $rootDir;
    private VerticalContractService $contracts;

    /** @var array<string,array<string,mixed>> */
    private array $matrix = [];

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->contracts = new VerticalContractService($this->rootDir);
        $this->matrix = $this->buildMatrix();
    }

    /** @return array<string,mixed> */
    public function inspect(string $slug): array
    {
        $slug = preg_replace('/[^a-z0-9_-]/i', '', $slug) ?: '';
        $contract = $this->contracts->inspect($slug);
        $base = $this->matrix[$slug] ?? $this->fallback($slug);
        $checks = $this->runtimeChecks($slug, (array)$base);
        $implemented = array_values(array_unique(array_merge((array)($base['implemented'] ?? []), $checks['implemented'])));
        $missing = array_values(array_unique(array_merge((array)($base['missing'] ?? []), $checks['missing'])));
        $businessScore = (int)($base['business_score'] ?? 0);
        $businessScore += (int)$checks['bonus'];
        $businessScore -= (int)$checks['penalty'];
        $businessScore = max(0, min(100, $businessScore));
        $gapTo100 = max(0, 100 - $businessScore);

        return [
            'slug' => $slug,
            'title' => (string)($base['title'] ?? $contract['title'] ?? \Enix\Modules\TemplateDisplayCatalog::title((string)$slug, $this->rootDir . '/templates', 'Профильная вертикаль')),
            'group' => (string)($base['group'] ?? 'vertical'),
            'contract_score' => (int)($contract['score'] ?? 0),
            'business_score' => $businessScore,
            'gap_to_100' => $gapTo100,
            'status' => $this->status($businessScore),
            'is_90_real' => $businessScore >= 90,
            'implemented' => $implemented,
            'missing' => $missing,
            'next_steps' => (array)($base['next_steps'] ?? []),
            'acceptance' => (array)($base['acceptance'] ?? []),
            'services' => (array)($base['services'] ?? []),
            'contract_missing' => (array)($contract['missing'] ?? []),
            'note' => 'Business-score не подменяет технический контракт. 90%+ означает реально близкую к продукту вертикаль, а не просто наличие паспорта и миграций.',
        ];
    }

    /** @return array<string,array<string,mixed>> */
    public function inspectAll(): array
    {
        $slugs = class_exists(VerticalBlueprintCatalog::class) ? VerticalBlueprintCatalog::slugs() : array_keys($this->matrix);
        $out = [];
        foreach ($slugs as $slug) {
            $out[(string)$slug] = $this->inspect((string)$slug);
        }
        uasort($out, static fn(array $a, array $b): int => ((int)$b['business_score'] <=> (int)$a['business_score']));
        return $out;
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        $items = $this->inspectAll();
        $scores = array_map(static fn(array $row): int => (int)$row['business_score'], $items);
        return [
            'total' => count($items),
            'average_business_score' => $scores ? (int)round(array_sum($scores) / count($scores)) : 0,
            'real_90_plus' => count(array_filter($scores, static fn(int $s): bool => $s >= 90)),
            'needs_product_work' => count(array_filter($scores, static fn(int $s): bool => $s < 90)),
            'critical_under_70' => count(array_filter($scores, static fn(int $s): bool => $s < 70)),
            'demo_data_required' => false,
        ];
    }

    /** @return array<string,mixed> */
    public function createJsonReport(?string $slug = null): array
    {
        $dir = $this->rootDir . '/data/exports/verticals';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $slug = preg_replace('/[^a-z0-9_-]/i', '', trim((string)$slug)) ?: '';
        $items = $slug !== '' ? [$slug => $this->inspect($slug)] : $this->inspectAll();
        $scores = array_map(static fn(array $row): int => (int)($row['business_score'] ?? 0), $items);
        $summary = [
            'total' => count($items),
            'average_business_score' => $scores ? (int)round(array_sum($scores) / count($scores)) : 0,
            'real_90_plus' => count(array_filter($scores, static fn(int $score): bool => $score >= 90)),
            'needs_product_work' => count(array_filter($scores, static fn(int $score): bool => $score < 90)),
            'critical_under_70' => count(array_filter($scores, static fn(int $score): bool => $score < 70)),
            'demo_data_required' => false,
        ];
        $payload = ['generated_at'=>date('Y-m-d H:i:s'), 'summary'=>$summary, 'items'=>$items];
        $filename = 'vertical_business_readiness_' . date('Ymd_His') . '.json';
        $path = $dir . '/' . $filename;
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return ['ok'=>true, 'message'=>'Отчёт бизнес-готовности вертикалей создан.', 'filename'=>$filename, 'path'=>$path, 'url'=>'?page=vertical_monitor&action=download&file=' . rawurlencode($filename), 'report'=>$payload];
    }

    private function status(int $score): string
    {
        if ($score >= 90) { return 'production_ready'; }
        if ($score >= 80) { return 'near_ready'; }
        if ($score >= 70) { return 'mvp_plus'; }
        if ($score >= 60) { return 'mvp'; }
        return 'needs_buildout';
    }

    /** @return array<string,mixed> */
    private function fallback(string $slug): array
    {
        return ['title'=>$slug, 'group'=>'vertical', 'business_score'=>50, 'implemented'=>[], 'missing'=>['Не заполнена матрица бизнес-готовности.'], 'next_steps'=>['Описать обязательный бизнес-процесс.'], 'acceptance'=>['Есть публичный путь, админский CRUD и импорт/экспорт.']];
    }

    /** @return array<string,array<string,mixed>> */
    private function buildMatrix(): array
    {
        return [
            'algo_portfolio' => ['title'=>'Алго-портфель','group'=>'pack1','business_score'=>90,'implemented'=>['Портфели, счета, брокерские контуры, read-only подключение, сигналы и risk-monitoring.','Есть MT4/MT5/cTrader/external connector слой и ownership verification.'],'missing'=>['Боевой QA с реальными брокерскими серверами.','Публичный каталог сигналов и графики equity/balance требуют финального UI-теста.'],'next_steps'=>['Провести live smoke-test подключения через investor password.','Зафиксировать документацию broker/server/account flow.'],'acceptance'=>['Счёт подключается read-only, пароль не раскрывается, снимки баланса обновляются через worker.']],
            'm3u_portal' => ['title'=>'M3U-портал','group'=>'pack1','business_score'=>88,'implemented'=>['Плейлисты, каналы, builder, short links, M3U export, custom playlist watch/download, maintenance worker.'],'missing'=>['EPG XMLTV импорт и дедупликация каналов ещё требуют отдельного QA.','Избранное пользователей и расширенный player UI не закрыты полностью.'],'next_steps'=>['Довести EPG XMLTV importer и cron-проверку потоков.','Добавить массовое сопоставление логотипов.'],'acceptance'=>['Администратор импортирует M3U, посетитель собирает подборку и скачивает валидный .m3u.']],
            'edu_academy' => ['title'=>'Онлайн-школа','group'=>'pack1','business_score'=>84,'implemented'=>['Курсы, уроки, ученики, зачисления, тесты, попытки, прогресс, сертификаты и проверка сертификата.'],'missing'=>['Конструктор уроков, задания, группы учеников, PDF/QR сертификаты и платные курсы.'],'next_steps'=>['Добавить задания и проверку преподавателем.','Подключить PDF-сертификаты с QR.'],'acceptance'=>['Студент проходит курс, видит прогресс, проходит тест и получает проверяемый сертификат.']],
            'medical_clinic' => ['title'=>'Медицинская клиника','group'=>'pack1','business_score'=>82,'implemented'=>['Услуги, врачи, расписание, слоты, пациенты, публичная запись и отмена по токену.'],'missing'=>['Филиалы, кабинеты, удобная сетка расписания, согласия и уведомления пациентам.'],'next_steps'=>['Добавить филиалы/кабинеты и календарный вид расписания.','Подключить email/SMS уведомления.'],'acceptance'=>['Пациент записывается к врачу, получает приватную ссылку и может отменить запись.']],
            'hotel_residence' => ['title'=>'Отель и апартаменты','group'=>'pack1','business_score'=>80,'implemented'=>['Типы номеров, номера, удобства, тарифы, гости, бронирования, публичная заявка и отмена по токену.'],'missing'=>['Календарь занятости, проверка доступности по датам, сезонные тарифы, промокоды, iCal.'],'next_steps'=>['Добавить availability calendar.','Добавить сезонные правила и минимальные ночи.'],'acceptance'=>['Гость выбирает даты, видит доступные номера и отправляет бронирование.']],
            'restaurant_delivery' => ['title'=>'Ресторан и доставка','group'=>'pack1','business_score'=>78,'implemented'=>['Меню, категории, модификаторы, зоны доставки, заказы, столы, бронирование, часы работы.'],'missing'=>['Корзина/checkout как единый flow, стоп-лист, статусы кухни, комбо-наборы, расчёт доставки.'],'next_steps'=>['Довести публичную корзину и checkout.','Добавить KDS/кухонный режим.'],'acceptance'=>['Гость собирает заказ, выбирает доставку/самовывоз и получает статус заказа.']],
            'eco_artisan' => ['title'=>'Эко-магазин','group'=>'pack3','business_score'=>82,'services'=>['Storefront /eco','Marketplace checkout','Эко-атрибуты','Фильтры характеристик','Отзывы','Лицензии/скачивания'],'implemented'=>['Опирается на Marketplace: товары, категории, файлы, заказы, отзывы, лицензии и скачивания.','Добавлены эко-атрибуты товаров и значения характеристик для фильтрации storefront.'],'missing'=>['Финальный checkout зависит от настроек Marketplace/оплаты и доставки.','Нужен браузерный QA storefront /eco на реальных товарах.'],'next_steps'=>['Подключить реальные способы доставки и оплаты.','Настроить фильтры по eco_product_attributes.'],'acceptance'=>['Посетитель открывает /eco, фильтрует товары по эко-атрибутам и оформляет заказ через marketplace-flow.']],
            'knowledge_base' => ['title'=>'База знаний','group'=>'pack2','business_score'=>72,'implemented'=>['Категории, версии, статьи, FAQ, ревизии, feedback, связанные статьи.'],'missing'=>['Полнотекстовый поиск, оглавление, вложения, история версий в UI, аналитика полезности.'],'next_steps'=>['Добавить индекс поиска по статьям.','Сделать автооглавление и attachments.'],'acceptance'=>['Пользователь ищет статью, читает версию, оценивает полезность и видит связанные материалы.']],
            'saas_status' => ['title'=>'SaaS Status Page','group'=>'pack2','business_score'=>72,'implemented'=>['Компоненты, инциденты, обновления, работы, подписчики, uptime checks и подписка.'],'missing'=>['Реальный uptime checker cron, публичная красивая status-page, email подписчикам, webhook-пинги.'],'next_steps'=>['Добавить cron uptime poller.','Подключить рассылку подписчикам.'],'acceptance'=>['Инцидент публикуется, подписчики получают уведомление, uptime записывается cron.']],
            'auto_dealer' => ['title'=>'Автосалон','group'=>'pack2','business_score'=>68,'implemented'=>['Марки, модели, авто, характеристики, заявки, тест-драйвы, импорт/экспорт.'],'missing'=>['Уникальный каталог, фильтры, детальная карточка авто, trade-in, кредитный калькулятор, сравнение.'],'next_steps'=>['Добавить фильтр по марке/цене/году.','Добавить trade-in и кредитный калькулятор.'],'acceptance'=>['Пользователь фильтрует авто, открывает карточку и оставляет заявку/тест-драйв.']],
            'sports_league' => ['title'=>'Спортивная лига','group'=>'pack2','business_score'=>68,'implemented'=>['Сезоны, команды, игроки, матчи, события матча, турнирная таблица.'],'missing'=>['Календарь игр, страница матча, статистика игроков, страницы команды/игрока, таблица бомбардиров.'],'next_steps'=>['Добавить публичный календарь матчей.','Добавить match/player/team pages.'],'acceptance'=>['Посетитель видит расписание, матч, таблицу и статистику игроков.']],
            'company_directory' => ['title'=>'Каталог компаний','group'=>'pack2','business_score'=>67,'implemented'=>['Компании, категории, города, услуги, отзывы, рейтинги.'],'missing'=>['Карта, филиалы, заявка на владение, платное размещение, сильная карточка компании.'],'next_steps'=>['Добавить branches и claim-flow.','Добавить карту и фильтры.'],'acceptance'=>['Пользователь находит компанию по категории/городу, смотрит контакты и оставляет отзыв.']],
            'job_board' => ['title'=>'Вакансии и резюме','group'=>'pack2','business_score'=>66,'implemented'=>['Работодатели, категории, города, вакансии, резюме, отклики, избранное.'],'missing'=>['Личный кабинет работодателя/кандидата, фильтры вакансий, карточка компании, уведомления работодателю.'],'next_steps'=>['Добавить employer/candidate dashboard.','Довести фильтры и уведомления.'],'acceptance'=>['Кандидат фильтрует вакансии и отправляет отклик, работодатель видит заявку.']],
            'crypto_portfolio' => ['title'=>'Крипто-портфель','group'=>'pack2','business_score'=>66,'implemented'=>['Портфели, кошельки, активы, транзакции, котировки, snapshots, sync jobs.'],'missing'=>['Live price API, PnL-графики, импорт биржевых транзакций, read-only exchange connector, watchlist.'],'next_steps'=>['Добавить price provider adapter.','Добавить PnL snapshots и watchlist.'],'acceptance'=>['Портфель показывает баланс, распределение, PnL и не принимает приватные ключи.']],
            'charity_foundation' => ['title'=>'Благотворительный фонд','group'=>'pack2','business_score'=>64,'implemented'=>['Проекты, сборы, пожертвования, отчёты, волонтёры, мониторинг.'],'missing'=>['Платёжный шлюз, публичная форма доната с прогрессом, истории помощи, документы фонда.'],'next_steps'=>['Добавить donation checkout/payment gateway adapter.','Сделать прозрачные публичные отчёты.'],'acceptance'=>['Посетитель видит прогресс сбора, жертвует и получает статус пожертвования.']],
            'video_stream' => ['title'=>'Видеопортал','group'=>'pack3','business_score'=>86,'services'=>['Каталог видео','Каналы','Плейлисты','Live-события','Player','Учёт просмотров','Комментарии','Смотреть позже','Жалобы','Подписки'],'implemented'=>['Каталог видео, категории, каналы, плейлисты и live-события.','Публичные маршруты /video и /video/{slug}, встроенный player, автоучёт просмотров, комментарии, смотреть позже, жалобы и подписка на канал.','Добавлены таблицы video_subscriptions, video_watch_later, video_reports, video_live_events.'],'missing'=>['Нужны финальные фильтры по категории/каналу в интерфейсе и браузерный QA player.','Транскодирование/обработка собственных upload-видео не реализованы, используется embed/video URL.'],'next_steps'=>['Довести фильтры каталога и модерацию комментариев в админке.','Добавить transcoding worker, если нужен собственный видеохостинг.'],'acceptance'=>['Посетитель открывает каталог, смотрит видео, просмотры пишутся, комментарий уходит на модерацию, подписка/жалоба/смотреть позже создают реальные записи.']],
            'aurea_architecture' => ['title'=>'Каталог недвижимости','group'=>'pack3','business_score'=>84,'services'=>['Каталог объектов','Локации','Планы','Заявка','Просмотр','Ипотечная заявка','Сохранённые объекты'],'implemented'=>['Объекты, типы, локации, характеристики, планы, заявки и просмотры.','Публичные маршруты /realty и /realty/{slug}, формы заявки, записи на просмотр, ипотечной заявки и сохранения объекта.','Добавлены realty_mortgage_requests и realty_saved_objects.'],'missing'=>['Нужны расширенные фильтры каталога, карта и галерея объекта из нескольких изображений.'],'next_steps'=>['Довести фильтр по цене/типу/локации и подключить карту.','Добавить калькулятор платежа на фронте.'],'acceptance'=>['Посетитель открывает объект, отправляет заявку, просмотр, ипотечную заявку и сохраняет объект.']],
            'photo_motion' => ['title'=>'Фото-портфолио','group'=>'pack3','business_score'=>82,'services'=>['Альбомы','Фотосессии','Пакеты','Бронирование','Слоты','Приватные галереи','Водяные знаки'],'implemented'=>['Альбомы, фотосессии, пакеты, бронирования, приватные галереи, водяные знаки.','Публичные маршруты /photo и /photo/{slug}, формы бронирования пакета и сессии.','Добавлены слоты съёмки, заметки бронирований и журнал доступа к приватным галереям.'],'missing'=>['Приватная галерея по паролю и выбор избранных фото клиентом требуют отдельного UI.'],'next_steps'=>['Довести password-gate приватной галереи.','Добавить клиентский выбор избранных кадров.'],'acceptance'=>['Посетитель видит портфолио, выбирает пакет/сессию и оставляет заявку на съёмку.']],
            'creative_festival' => ['title'=>'Творческий фестиваль','group'=>'pack3','business_score'=>82,'services'=>['События','Расписание','Сцены','Спикеры','Билеты','Заказы билетов','Check-in','Избранное расписания'],'implemented'=>['События, сцены, спикеры, расписание, билеты, партнёры, площадки.','Публичные маршруты /festival и /festival/{slug}, заявка на билет, избранное расписания.','Добавлены festival_ticket_orders, festival_checkins и festival_schedule_favorites.'],'missing'=>['Полноценный платёжный ticket checkout и карта площадок требуют отдельной интеграции.'],'next_steps'=>['Подключить оплату билетов и QR/check-in flow.','Добавить фильтры программы по сцене/дате/спикеру.'],'acceptance'=>['Посетитель смотрит программу, бронирует билет и добавляет событие расписания в избранное.']],
            'ai_nova' => ['title'=>'AI Nova','group'=>'pack3','business_score'=>83,'services'=>['AI-продукты','Функции','Тарифы','Кейсы','Демо-заявки','Trial-заявки','Документация','FAQ'],'implemented'=>['Продукты, функции, тарифы, кейсы, лиды, отзывы и FAQ.','Публичные маршруты /ai и /ai/{slug}, формы демо-заявки и пробного доступа.','Добавлены ai_trials и ai_docs для trial-flow и документации продукта.'],'missing'=>['CRM-интеграция, email-цепочки по лидам и полноценный портал документации требуют настройки.'],'next_steps'=>['Подключить уведомления/CRM webhook для лидов.','Сделать отдельный индекс документации AI-продуктов.'],'acceptance'=>['Посетитель выбирает продукт/тариф, отправляет demo lead или trial request, администратор видит заявку.']],
        ];
    }

    /** @param array<string,mixed> $base @return array{implemented:array<int,string>,missing:array<int,string>,bonus:int,penalty:int} */
    private function runtimeChecks(string $slug, array $base): array
    {
        $implemented = [];
        $missing = [];
        $bonus = 0;
        $penalty = 0;
        $router = $this->read($this->rootDir . '/core/Core/Router.php');
        $layout = $this->rootDir . '/templates/' . $slug . '/layout.php';
        if (is_file($layout)) { $implemented[] = 'Есть публичный layout.php вертикали.'; $bonus += 1; } else { $missing[] = 'Нет layout.php вертикали.'; $penalty += 6; }
        $needle = $this->routeNeedle($slug);
        if ($needle !== '' && (str_contains($router, $slug) || str_contains($router, $needle))) { $implemented[] = 'Публичные маршруты зарегистрированы в Router.'; $bonus += 1; }
        elseif ($needle !== '') { $missing[] = 'Публичные маршруты не найдены в Router.'; $penalty += 4; }
        return compact('implemented','missing','bonus','penalty');
    }

    private function routeNeedle(string $slug): string
    {
        return match($slug) {
            'algo_portfolio' => 'trading',
            'm3u_portal' => 'iptv',
            'edu_academy' => 'courses',
            'medical_clinic' => 'clinic',
            'hotel_residence' => 'rooms',
            'restaurant_delivery' => 'menu',
            'auto_dealer' => 'cars',
            'job_board' => 'jobs',
            'company_directory' => 'companies',
            'knowledge_base' => 'kb',
            'charity_foundation' => 'charity',
            'sports_league' => 'league',
            'crypto_portfolio' => 'crypto',
            'saas_status' => 'status',
            'photo_motion' => 'photo',
            'video_stream' => 'video',
            'aurea_architecture' => 'realty',
            'ai_nova' => 'ai',
            'creative_festival' => 'festival',
            'eco_artisan' => 'eco',
            default => '',
        };
    }

    private function read(string $path): string
    {
        return is_file($path) ? (string)file_get_contents($path) : '';
    }
}

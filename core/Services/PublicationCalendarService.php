<?php
/**
 * Enix Platform — сервис календаря публикаций.
 */

namespace Enix\Services;

use Throwable;

class PublicationCalendarService
{
    private mixed $db;
    /** @var array<string,mixed> */
    private array $config;

    /** @param array<string,mixed> $config */
    public function __construct(mixed $db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
    }

    /**
     * Собирает данные для фронтового виджета календаря.
     *
     * @return array<string,mixed>
     */
    public function build(int $year = 0, int $month = 0): array
    {
        $now = time();
        $currentYear = (int)date('Y', $now);
        $currentMonth = (int)date('n', $now);
        $currentDay = (int)date('j', $now);

        if ($year < 1970 || $year > 2100) {
            $year = $currentYear;
        }
        if ($month < 1 || $month > 12) {
            $month = $currentMonth;
        }

        $monthStart = mktime(0, 0, 0, $month, 1, $year);
        $daysInMonth = (int)date('t', $monthStart);
        $firstWeekday = (int)date('N', $monthStart); // 1 = Monday
        $todayYmd = date('Y-m-d', $now);
        $selectedYm = sprintf('%04d-%02d', $year, $month);

        $postsByDay = $this->loadPostsByDay($selectedYm, $now);
        $specialMap = $this->parseSpecialDays();

        $cells = [];
        $previousMonthDays = (int)date('t', strtotime('-1 month', $monthStart));
        for ($i = 1; $i < $firstWeekday; $i++) {
            $dayNumber = $previousMonthDays - ($firstWeekday - $i) + 1;
            $cells[] = [
                'day' => $dayNumber,
                'outside' => true,
                'today' => false,
                'count' => 0,
                'titles' => [],
                'special' => [],
                'date' => '',
            ];
        }

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $ymd = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $md = sprintf('%02d.%02d', $day, $month);
            $dayPosts = $postsByDay[$day] ?? ['count' => 0, 'titles' => [], 'posts' => []];
            $special = [];
            if (isset($specialMap[$ymd])) {
                $special = array_merge($special, $specialMap[$ymd]);
            }
            if (isset($specialMap[$md])) {
                $special = array_merge($special, $specialMap[$md]);
            }

            $cells[] = [
                'day' => $day,
                'outside' => false,
                'today' => $ymd === $todayYmd,
                'count' => (int)($dayPosts['count'] ?? 0),
                'titles' => (array)($dayPosts['titles'] ?? []),
                'posts' => (array)($dayPosts['posts'] ?? []),
                'special' => array_values(array_unique(array_map('strval', $special))),
                'date' => $ymd,
            ];
        }

        $tail = 1;
        while (count($cells) % 7 !== 0) {
            $cells[] = [
                'day' => $tail++,
                'outside' => true,
                'today' => false,
                'count' => 0,
                'titles' => [],
                'special' => [],
                'date' => '',
            ];
        }

        $todayMd = date('d.m', $now);
        $todaySpecial = [];
        if (isset($specialMap[$todayYmd])) {
            $todaySpecial = array_merge($todaySpecial, $specialMap[$todayYmd]);
        }
        if (isset($specialMap[$todayMd])) {
            $todaySpecial = array_merge($todaySpecial, $specialMap[$todayMd]);
        }
        $todaySpecial = array_values(array_unique(array_map('strval', $todaySpecial)));

        $prevTs = strtotime('-1 month', $monthStart) ?: $monthStart;
        $nextTs = strtotime('+1 month', $monthStart) ?: $monthStart;

        return [
            'year' => $year,
            'month' => $month,
            'month_label' => $this->monthName($month) . ' ' . $year,
            'cells' => $cells,
            'weekdays' => ['П', 'В', 'С', 'Ч', 'П', 'С', 'В'],
            'today' => [
                'day' => $currentDay,
                'weekday' => $this->weekdayName((int)date('N', $now)),
                'month_label' => $this->monthName($currentMonth),
                'date_label' => date('d.m.Y', $now),
                'special' => $todaySpecial,
            ],
            'on_this_day_enabled' => !empty($this->config['calendar_on_this_day_enabled']),
            'total_month_posts' => array_sum(array_map(static fn(array $item): int => (int)($item['count'] ?? 0), $postsByDay)),
            'prev' => ['year' => (int)date('Y', $prevTs), 'month' => (int)date('n', $prevTs)],
            'next' => ['year' => (int)date('Y', $nextTs), 'month' => (int)date('n', $nextTs)],
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function loadPostsByDay(string $selectedYm, int $now): array
    {
        $result = [];
        $showFuture = !empty($this->config['news_show_future_posts']);

        try {
            $posts = $this->db && method_exists($this->db, 'findAll')
                ? $this->db->findAll('posts', ['status' => 'published', 'content_type' => 'post'], [
                    'order' => 'published_at DESC, created_at DESC',
                    'limit' => 5000,
                ])
                : [];
        } catch (Throwable $e) {
            $posts = [];
        }

        foreach ($posts as $post) {
            if (!is_array($post)) {
                continue;
            }
            $dateRaw = trim((string)($post['published_at'] ?? ''));
            if ($dateRaw === '' || $dateRaw === '0000-00-00 00:00:00') {
                $dateRaw = trim((string)($post['created_at'] ?? ''));
            }
            $ts = $dateRaw !== '' ? strtotime($dateRaw) : false;
            if (!$ts) {
                continue;
            }
            if (!$showFuture && $ts > $now) {
                continue;
            }
            if (date('Y-m', $ts) !== $selectedYm) {
                continue;
            }

            $day = (int)date('j', $ts);
            if (!isset($result[$day])) {
                $result[$day] = ['count' => 0, 'titles' => [], 'posts' => []];
            }
            $result[$day]['count']++;

            $title = trim((string)($post['title'] ?? 'Без названия'));
            if ($title === '') {
                $title = 'Без названия';
            }
            if (count($result[$day]['titles']) < 4) {
                $result[$day]['titles'][] = $title;
            }
            if (count($result[$day]['posts']) < 3) {
                $url = function_exists('post_url') ? \post_url($post) : '#';
                $result[$day]['posts'][] = [
                    'title' => $title,
                    'url' => $url,
                ];
            }
        }

        ksort($result);
        return $result;
    }

    /**
     * Поддерживаем форматы:
     * 31.05=Троица
     * 31.05 — Троица
     * 2026-05-31=Троица
     *
     * @return array<string,array<int,string>>
     */
    private function parseSpecialDays(): array
    {
        $raw = (string)($this->config['calendar_on_this_day_items'] ?? $this->config['calendar_special_days'] ?? '');
        $map = [];
        foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
            $line = trim((string)$line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $parts = preg_split('/\s*(?:=|—|-{2,}|:)\s*/u', $line, 2);
            if (!$parts || count($parts) < 2) {
                continue;
            }

            $date = trim((string)$parts[0]);
            $title = trim((string)$parts[1]);
            if ($title === '') {
                continue;
            }

            $key = $this->normalizeSpecialDateKey($date);
            if ($key === '') {
                continue;
            }

            $map[$key][] = function_exists('mb_substr') ? mb_substr($title, 0, 160) : substr($title, 0, 160);
        }

        return $map;
    }

    private function normalizeSpecialDateKey(string $date): string
    {
        $date = trim($date);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $date, $m)) {
            return sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
        }
        if (preg_match('/^(\d{1,2})[\.\/\-](\d{1,2})$/', $date, $m)) {
            return sprintf('%02d.%02d', (int)$m[1], (int)$m[2]);
        }
        if (preg_match('/^(\d{1,2})\s+([а-яё]+)$/iu', $date, $m)) {
            $months = [
                'января' => 1, 'февраля' => 2, 'марта' => 3, 'апреля' => 4,
                'мая' => 5, 'июня' => 6, 'июля' => 7, 'августа' => 8,
                'сентября' => 9, 'октября' => 10, 'ноября' => 11, 'декабря' => 12,
            ];
            $monthName = function_exists('mb_strtolower') ? mb_strtolower((string)$m[2]) : strtolower((string)$m[2]);
            if (isset($months[$monthName])) {
                return sprintf('%02d.%02d', (int)$m[1], $months[$monthName]);
            }
        }
        return '';
    }

    private function monthName(int $month): string
    {
        $months = [
            1 => 'Январь', 2 => 'Февраль', 3 => 'Март', 4 => 'Апрель',
            5 => 'Май', 6 => 'Июнь', 7 => 'Июль', 8 => 'Август',
            9 => 'Сентябрь', 10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь',
        ];
        return $months[$month] ?? '';
    }

    private function weekdayName(int $weekday): string
    {
        $weekdays = [
            1 => 'Понедельник', 2 => 'Вторник', 3 => 'Среда', 4 => 'Четверг',
            5 => 'Пятница', 6 => 'Суббота', 7 => 'Воскресенье',
        ];
        return $weekdays[$weekday] ?? '';
    }
}

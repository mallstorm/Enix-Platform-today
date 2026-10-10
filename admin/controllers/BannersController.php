<?php
/**
 * Enix Platform - контроллер рекламных баннеров
 */

class BannersController
{
    private string $dataFile;

    public function __construct($db = null)
    {
        $this->dataFile = ROOT_DIR . '/data/banners.json';
        $this->ensureStorage();
    }

    public function index($id = null): array
    {
        $search = trim((string)($_GET['search'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));

        $banners = $this->filterBanners($this->loadBanners(), $search, $status);
        usort($banners, static function (array $left, array $right): int {
            $leftPos = (int)($left['position'] ?? 0);
            $rightPos = (int)($right['position'] ?? 0);
            if ($leftPos === $rightPos) {
                return (int)($left['id'] ?? 0) <=> (int)($right['id'] ?? 0);
            }
            return $leftPos <=> $rightPos;
        });

        return [
            'banners' => $banners,
            'stats' => $this->getStats($this->loadBanners()),
            'placements' => $this->buildPlacements($this->loadBanners()),
            'filters' => [
                'search' => $search,
                'status' => in_array($status, ['', 'active', 'paused', 'scheduled', 'expired'], true) ? $status : '',
            ],
            'actions' => [
                ['url' => '?page=banners&action=create', 'title' => 'Добавить баннер', 'icon' => '+', 'class' => 'btn-primary'],
            ],
        ];
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->saveBanner();
        }

        return [
            'isNew' => true,
            'banner' => $this->defaultBanner(),
        ];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            header('Location: ?page=banners');
            exit;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->saveBanner($id);
        }

        $banner = $this->findBanner($id);
        if (!$banner) {
            header('Location: ?page=banners');
            exit;
        }

        return [
            'isNew' => false,
            'banner' => $banner,
        ];
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_POST['id'] ?? ($_GET['id'] ?? 0)));
        if ($id <= 0) {
            header('Location: ?page=banners');
            exit;
        }

        $banners = $this->loadBanners();
        $filtered = array_values(array_filter($banners, static fn(array $row): bool => (int)($row['id'] ?? 0) !== $id));
        $this->saveBanners($filtered);

        header('Location: ?page=banners&deleted=1');
        exit;
    }

    private function saveBanner(?int $id = null): array
    {
        $title = trim((string)($_POST['title'] ?? ''));
        $scriptCode = trim((string)($_POST['script_code'] ?? ''));

        $data = [
            'title' => $title,
            'code_key' => $this->normalizeCodeKey((string)($_POST['code_key'] ?? '')),
            'script_code' => $scriptCode,
            'link_url' => trim((string)($_POST['link_url'] ?? '')),
            'image_url' => trim((string)($_POST['image_url'] ?? '')),
            'target' => in_array((string)($_POST['target'] ?? '_blank'), ['_blank', '_self'], true) ? (string)$_POST['target'] : '_blank',
            'position' => (int)($_POST['position'] ?? 0),
            'status' => in_array((string)($_POST['status'] ?? 'active'), ['active', 'paused'], true) ? (string)$_POST['status'] : 'active',
            'start_at' => trim((string)($_POST['start_at'] ?? '')),
            'end_at' => trim((string)($_POST['end_at'] ?? '')),
            'notes' => trim((string)($_POST['notes'] ?? '')),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($title === '') {
            return [
                'isNew' => $id === null,
                'banner' => array_merge($this->defaultBanner(), $data),
                'error' => 'Укажите название баннера',
            ];
        }

        if (!empty($_FILES['image_file']['name'] ?? '')) {
            $upload = $this->uploadBannerImage($_FILES['image_file']);
            if (!$upload['success']) {
                return [
                    'isNew' => $id === null,
                    'banner' => array_merge($this->defaultBanner(), $data),
                    'error' => (string)$upload['error'],
                ];
            }
            $data['image_url'] = (string)$upload['path'];
        }

        if ($data['code_key'] === '') {
            $data['code_key'] = $this->generateCodeKeyFromTitle($title);
        }

        $banners = $this->loadBanners();
        $data['code_key'] = $this->ensureUniqueCodeKey($data['code_key'], $banners, $id);
        if ($data['script_code'] === '') {
            $data['script_code'] = $this->buildLegacyBannerHtml($data);
        }
        if ($data['script_code'] === '') {
            return [
                'isNew' => $id === null,
                'banner' => array_merge($this->defaultBanner(), $data),
                'error' => 'Добавьте рекламный код или изображение со ссылкой для баннера',
            ];
        }

        $data['template_token'] = '{' . $data['code_key'] . '}';
        $data['post_token'] = '[' . $data['code_key'] . ']';

        if ($id === null) {
            $data['id'] = $this->nextId($banners);
            $data['views'] = 0;
            $data['clicks'] = 0;
            $data['created_at'] = date('Y-m-d H:i:s');
            $banners[] = $data;
            $this->saveBanners($banners);
            header('Location: ?page=banners&saved=1');
            exit;
        }

        $updated = false;
        foreach ($banners as &$row) {
            if ((int)($row['id'] ?? 0) === $id) {
                $data['id'] = $id;
                $data['views'] = (int)($row['views'] ?? 0);
                $data['clicks'] = (int)($row['clicks'] ?? 0);
                $data['created_at'] = (string)($row['created_at'] ?? date('Y-m-d H:i:s'));
                $row = $data;
                $updated = true;
                break;
            }
        }
        unset($row);

        if (!$updated) {
            return [
                'isNew' => false,
                'banner' => array_merge($this->defaultBanner(), $data, ['id' => $id]),
                'error' => 'Баннер не найден',
            ];
        }

        $this->saveBanners($banners);
        header('Location: ?page=banners&action=edit&id=' . $id . '&saved=1');
        exit;
    }

    private function filterBanners(array $banners, string $search, string $status): array
    {
        $searchLower = mb_strtolower($search, 'UTF-8');

        return array_values(array_filter($banners, function (array $banner) use ($searchLower, $status): bool {
            if ($status !== '' && ($banner['runtime_state'] ?? '') !== $status) {
                return false;
            }

            if ($searchLower === '') {
                return true;
            }

            $haystack = mb_strtolower(
                (string)(($banner['title'] ?? '') . ' ' . ($banner['code_key'] ?? '') . ' ' . ($banner['notes'] ?? '')),
                'UTF-8'
            );

            return mb_strpos($haystack, $searchLower) !== false;
        }));
    }

    private function getStats(array $banners): array
    {
        $stats = [
            'total' => count($banners),
            'active' => 0,
            'paused' => 0,
            'scheduled' => 0,
            'expired' => 0,
            'views' => 0,
            'clicks' => 0,
        ];

        foreach ($banners as $banner) {
            $state = (string)($banner['runtime_state'] ?? 'paused');
            if (isset($stats[$state])) {
                $stats[$state]++;
            }
            $stats['views'] += (int)($banner['views'] ?? 0);
            $stats['clicks'] += (int)($banner['clicks'] ?? 0);
        }

        return $stats;
    }

    private function buildPlacements(array $banners): array
    {
        $placements = [];

        foreach ($banners as $banner) {
            $position = (int)($banner['position'] ?? 0);
            $label = 'Позиция ' . $position;
            if (!isset($placements[$label])) {
                $placements[$label] = [
                    'label' => $label,
                    'count' => 0,
                    'active' => 0,
                    'views' => 0,
                ];
            }

            $placements[$label]['count']++;
            $placements[$label]['views'] += (int)($banner['views'] ?? 0);
            if (($banner['runtime_state'] ?? '') === 'active') {
                $placements[$label]['active']++;
            }
        }

        uasort($placements, static fn(array $a, array $b): int => strcmp($a['label'], $b['label']));
        return array_values($placements);
    }

    private function buildLegacyBannerHtml(array $data): string
    {
        $image = trim((string)($data['image_url'] ?? ''));
        $link = trim((string)($data['link_url'] ?? ''));
        $target = in_array((string)($data['target'] ?? '_blank'), ['_blank', '_self'], true) ? (string)$data['target'] : '_blank';
        $title = htmlspecialchars((string)($data['title'] ?? ''), ENT_QUOTES, 'UTF-8');

        if ($image === '') {
            return '';
        }

        $safeImage = htmlspecialchars($image, ENT_QUOTES, 'UTF-8');
        if ($link !== '') {
            $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
            return '<a href="' . $safeLink . '" target="' . $target . '" rel="nofollow sponsored noopener"><img src="' . $safeImage . '" alt="' . $title . '" loading="lazy"></a>';
        }

        return '<img src="' . $safeImage . '" alt="' . $title . '" loading="lazy">';
    }

    private function normalizeCodeKey(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $value = mb_strtolower($value, 'UTF-8');
        $value = preg_replace('/\s+/u', '-', $value);
        $value = preg_replace('/[^a-zа-я0-9_-]+/iu', '', (string)$value);
        $value = str_replace('-', '_', (string)$value);
        $value = str_replace(' ', '_', (string)$value);

        $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k',
            'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c',
            'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        ];
        $value = strtr($value, $map);
        $value = preg_replace('/[^a-z0-9_]+/', '_', (string)$value);
        $value = trim((string)$value, '_');
        return $value;
    }

    private function generateCodeKeyFromTitle(string $title): string
    {
        $base = $this->normalizeCodeKey($title);
        if ($base === '') {
            $base = 'banner';
        }
        if (!str_starts_with($base, 'id')) {
            $base = 'id' . $base;
        }
        return $base;
    }

    private function ensureUniqueCodeKey(string $codeKey, array $banners, ?int $currentId): string
    {
        $codeKey = $this->normalizeCodeKey($codeKey);
        if ($codeKey === '') {
            $codeKey = 'idbanner';
        }

        $used = [];
        foreach ($banners as $row) {
            $rowId = (int)($row['id'] ?? 0);
            if ($currentId !== null && $rowId === $currentId) {
                continue;
            }
            $rowKey = $this->normalizeCodeKey((string)($row['code_key'] ?? ''));
            if ($rowKey !== '') {
                $used[$rowKey] = true;
            }
        }

        if (!isset($used[$codeKey])) {
            return $codeKey;
        }

        $counter = 2;
        $candidate = $codeKey . '_' . $counter;
        while (isset($used[$candidate])) {
            $counter++;
            $candidate = $codeKey . '_' . $counter;
        }

        return $candidate;
    }

    private function uploadBannerImage(array $file): array
    {
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        $validated = \Enix\Security\ImageUploadService::validateImageUpload(
            $file,
            $allowed,
            5 * 1024 * 1024,
            [
                'missing' => 'Файл баннера не найден',
                'empty' => 'Пустой файл баннера',
                'too_large' => 'Размер файла не должен превышать 5 МБ',
                'invalid_type' => 'Допустимы только JPG, PNG, GIF и WebP',
            ]
        );
        if (empty($validated['success'])) {
            return ['success' => false, 'error' => (string)($validated['error'] ?? 'Ошибка загрузки баннера')];
        }

        $dir = ROOT_DIR . '/uploads/banners';
        if (!\Enix\Security\ImageUploadService::ensureDirectory($dir)) {
            return ['success' => false, 'error' => 'Не удалось создать директорию баннеров'];
        }

        $name = \Enix\Security\ImageUploadService::generateFileName('banner', (string)$validated['extension']);
        $path = $dir . '/' . $name;

        if (!\Enix\Security\ImageUploadService::moveUploadedFile((string)$validated['tmp_name'], $path)) {
            return ['success' => false, 'error' => 'Не удалось загрузить изображение'];
        }

        return ['success' => true, 'path' => '/uploads/banners/' . $name];
    }

    private function ensureStorage(): void
    {
        $dir = dirname($this->dataFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (!file_exists($this->dataFile)) {
            @file_put_contents($this->dataFile, '[]');
        }
    }

    private function loadBanners(): array
    {
        $raw = @file_get_contents($this->dataFile);
        $rows = json_decode((string)$raw, true);
        if (!is_array($rows)) {
            return [];
        }

        $normalized = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $banner = array_merge($this->defaultBanner(), $row);
            $banner['id'] = (int)($banner['id'] ?? 0);
            $banner['views'] = (int)($banner['views'] ?? 0);
            $banner['clicks'] = (int)($banner['clicks'] ?? 0);
            $banner['code_key'] = $this->normalizeCodeKey((string)($banner['code_key'] ?? ''));
            if ($banner['code_key'] === '') {
                $banner['code_key'] = $this->generateCodeKeyFromTitle((string)($banner['title'] ?? 'banner'));
            }
            if ((string)($banner['script_code'] ?? '') === '') {
                $banner['script_code'] = $this->buildLegacyBannerHtml($banner);
            }
            $banner['template_token'] = '{' . $banner['code_key'] . '}';
            $banner['post_token'] = '[' . $banner['code_key'] . ']';
            $banner['runtime_state'] = $this->resolveRuntimeState($banner);
            $banner['ctr'] = (int)($banner['views'] ?? 0) > 0
                ? round(((int)($banner['clicks'] ?? 0) / (int)$banner['views']) * 100, 2)
                : 0.0;
            $normalized[] = $banner;
        }

        return $normalized;
    }

    private function resolveRuntimeState(array $banner): string
    {
        $status = (string)($banner['status'] ?? 'active');
        if ($status === 'paused') {
            return 'paused';
        }

        $now = time();
        $startAt = !empty($banner['start_at']) ? strtotime((string)$banner['start_at']) : null;
        $endAt = !empty($banner['end_at']) ? strtotime((string)$banner['end_at']) : null;

        if ($startAt && $startAt > $now) {
            return 'scheduled';
        }
        if ($endAt && $endAt < $now) {
            return 'expired';
        }
        return 'active';
    }

    private function saveBanners(array $rows): void
    {
        @file_put_contents($this->dataFile, json_encode(array_values($rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    private function findBanner(int $id): ?array
    {
        foreach ($this->loadBanners() as $row) {
            if ((int)($row['id'] ?? 0) === $id) {
                return $row;
            }
        }
        return null;
    }

    private function nextId(array $rows): int
    {
        $max = 0;
        foreach ($rows as $row) {
            $max = max($max, (int)($row['id'] ?? 0));
        }
        return $max + 1;
    }

    private function defaultBanner(): array
    {
        return [
            'id' => null,
            'title' => '',
            'code_key' => '',
            'template_token' => '',
            'post_token' => '',
            'script_code' => '',
            'link_url' => '',
            'image_url' => '',
            'target' => '_blank',
            'position' => 0,
            'status' => 'active',
            'start_at' => '',
            'end_at' => '',
            'notes' => '',
            'views' => 0,
            'clicks' => 0,
        ];
    }
}

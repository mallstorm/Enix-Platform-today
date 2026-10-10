<?php

namespace Enix\Services;

/**
 * Проверка готовности стандартных шаблонов Enix Platform.
 *
 * Задача сервиса — убрать неявную skin-логику из интерфейса: каждый шаблон
 * должен иметь собственную директорию, template.json, views, assets и общий
 * функциональный renderer через templates/_core.
 */
final class TemplateContractService
{
    private string $rootDir;
    private string $templatesDir;

    /** @var string[] */
    private array $standardSlugs = [
        'default',
        'bytrade',
        'rukopis',
        'blog_story',
        'news_pulse',
        'magazine_grid',
        'market_hub',
        'minimal_line',
        'atelier_frame',
        'silver_core',
        'ocean_depth',
        'ember_news',
    ];

    /** @var string[] */
    private array $requiredViews = [
        'layout.php',
        'home.php',
        'home/index.php',
        'post.php',
        'page.php',
        'pages.php',
        'category.php',
        'search.php',
        'gallery/index.php',
        'tag.php',
        'tag-cloud.php',
        'tag-navigator.php',
        'login.php',
        'register.php',
        'user.php',
        'user_messages.php',
        'user_agreement.php',
        'maintenance.php',
        '404.php',
        '500.php',
    ];

    /** @var string[] */
    private array $requiredContexts = ['home', 'post', 'page', 'category', 'gallery', 'search'];

    /** @var string[] */
    private array $requiredFeatures = [
        'layout_builder',
        'publication_calendar',
        'gallery',
        'search',
        'profile',
        'messages',
        'auth',
        'forum',
        'marketplace',
        'maintenance',
    ];

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->templatesDir = $this->rootDir . '/templates';
    }

    /** @return string[] */
    public function standardSlugs(): array
    {
        return $this->standardSlugs;
    }

    public function isStandard(string $slug): bool
    {
        return in_array($slug, $this->standardSlugs, true);
    }

    /** @return array<string,array<string,mixed>> */
    public function inspectAll(): array
    {
        $result = [];
        foreach ($this->discoverTemplateSlugs() as $slug) {
            $result[$slug] = $this->inspect($slug);
        }
        return $result;
    }

    /** @return array<string,mixed> */
    public function inspect(string $slug): array
    {
        $slug = preg_replace('/[^a-z0-9_-]/i', '', $slug) ?: 'default';
        $dir = $this->templatesDir . '/' . $slug;
        $isStandard = $this->isStandard($slug);
        $metadata = $this->readMetadata($slug);
        $missing = [];
        $present = [];

        if (!is_dir($dir)) {
            return [
                'slug' => $slug,
                'class' => $isStandard ? 'standard' : 'vertical',
                'score' => 0,
                'label' => '0%',
                'status' => 'Каталог отсутствует',
                'missing' => ['templates/' . $slug . '/'],
                'present' => [],
                'metadata' => [],
            ];
        }

        foreach ($this->requiredViews as $file) {
            if (is_file($dir . '/' . $file)) {
                $present[] = $file;
            } else {
                $missing[] = $file;
            }
        }

        if (is_file($dir . '/template.json')) {
            $present[] = 'template.json';
        } else {
            $missing[] = 'template.json';
        }

        if (is_file($dir . '/preview.jpg') || is_file($dir . '/preview.png')) {
            $present[] = 'preview';
        } else {
            $missing[] = 'preview.jpg';
        }

        if (is_file($dir . '/assets/theme.css')) {
            $present[] = 'assets/theme.css';
        } else {
            $missing[] = 'assets/theme.css';
        }

        $metadataContexts = array_values(array_filter((array)($metadata['contexts'] ?? []), 'is_string'));
        $metadataFeatures = array_values(array_filter((array)($metadata['features'] ?? []), 'is_string'));
        $missingContexts = array_values(array_diff($this->requiredContexts, $metadataContexts));
        $missingFeatures = array_values(array_diff($this->requiredFeatures, $metadataFeatures));
        foreach ($missingContexts as $context) {
            $missing[] = 'context:' . $context;
        }
        foreach ($missingFeatures as $feature) {
            $missing[] = 'feature:' . $feature;
        }

        $checksTotal = count($this->requiredViews) + 3 + count($this->requiredContexts) + count($this->requiredFeatures);
        $checksOk = count($present)
            + (count($this->requiredContexts) - count($missingContexts))
            + (count($this->requiredFeatures) - count($missingFeatures));

        if ($isStandard && is_file($this->templatesDir . '/_core/layout.php')) {
            $checksOk++;
            $checksTotal++;
            $present[] = 'templates/_core/layout.php';
        } elseif ($isStandard) {
            $checksTotal++;
            $missing[] = 'templates/_core/layout.php';
        }

        foreach (['helpers.php', 'home.php', 'category.php', 'search.php', 'page.php', 'gallery.php', 'standard.css'] as $coreStandardFile) {
            $checksTotal++;
            if ($isStandard && is_file($this->templatesDir . '/_core/standard/' . $coreStandardFile)) {
                $checksOk++;
                $present[] = 'templates/_core/standard/' . $coreStandardFile;
            } elseif ($isStandard) {
                $missing[] = 'templates/_core/standard/' . $coreStandardFile;
            }
        }

        $score = (int)max(0, min(100, round(($checksOk / max(1, $checksTotal)) * 100)));

        // ENIX 2.3.46n16: новая линейка может явно закрывать контракт через template.json,
        // если все обязательные файлы/контексты уже присутствуют. Это убирает старый статус
        // «85% / нужна шлифовка» после фактического завершения modern_portal.
        $declaredScore = isset($metadata['contract_score']) ? (int)$metadata['contract_score'] : 0;
        $declaredStatus = trim((string)($metadata['contract_status'] ?? ''));
        if ($declaredScore >= 100 && empty($missing)) {
            $score = 100;
        }

        $status = $score >= 96 ? 'Полный стандарт' : ($score >= 85 ? 'Готов, нужна шлифовка' : ($score >= 70 ? 'Рабочий MVP' : 'Требует доработки'));
        if ($score >= 100 && $declaredStatus !== '') {
            $status = $declaredStatus;
        }

        return [
            'slug' => $slug,
            'class' => $isStandard ? 'standard' : 'vertical',
            'score' => $score,
            'label' => $score . '%',
            'status' => $status,
            'missing' => array_values(array_unique($missing)),
            'present' => array_values(array_unique($present)),
            'metadata' => $metadata,
        ];
    }

    /** @return string[] */
    private function discoverTemplateSlugs(): array
    {
        if (!is_dir($this->templatesDir)) {
            return ['default'];
        }
        $slugs = [];
        foreach (scandir($this->templatesDir) ?: [] as $dir) {
            if ($dir === '.' || $dir === '..' || $dir === 'errors' || str_starts_with($dir, '_')) {
                continue;
            }
            if (is_dir($this->templatesDir . '/' . $dir) && is_file($this->templatesDir . '/' . $dir . '/layout.php')) {
                $slugs[] = $dir;
            }
        }
        sort($slugs);
        return $slugs;
    }

    /** @return array<string,mixed> */
    private function readMetadata(string $slug): array
    {
        $file = $this->templatesDir . '/' . $slug . '/template.json';
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string)file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }
}

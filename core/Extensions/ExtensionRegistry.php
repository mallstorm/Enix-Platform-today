<?php
/**
 * ENIX PLATFORM 1.8.x — безопасный runtime registry для внешних расширений.
 */
namespace Enix\Extensions;

final class ExtensionRegistry
{
    private static ?self $instance = null;

    /** @var array<string,array<int,callable>> */
    private array $hooks = [];
    /** @var array<string,array<int,array<string,mixed>>> */
    private array $adminPages = [];
    /** @var array<string,array<int,array<string,mixed>>> */
    private array $widgets = [];
    /** @var array<string,array<string,mixed>> */
    private array $providers = [];
    /** @var array<string,callable> */
    private array $shortcodes = [];
    /** @var array<int,array<string,mixed>> */
    private array $bootErrors = [];
    /** @var array<int,string> */
    private array $loadedExtensions = [];
    private string $currentExtension = '';
    private string $context = 'public';

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function reset(string $context = 'public'): void
    {
        $this->hooks = [];
        $this->adminPages = [];
        $this->widgets = [];
        $this->providers = [];
        $this->shortcodes = [];
        $this->bootErrors = [];
        $this->loadedExtensions = [];
        $this->currentExtension = '';
        $this->context = $context;
    }

    public function setCurrentExtension(string $extensionId): void
    {
        $this->currentExtension = $extensionId;
        if ($extensionId !== '' && !in_array($extensionId, $this->loadedExtensions, true)) {
            $this->loadedExtensions[] = $extensionId;
        }
    }

    public function context(): string
    {
        return $this->context;
    }

    public function addHook(string $hook, callable $callback, int $priority = 100): void
    {
        $hook = $this->safeKey($hook);
        if ($hook === '') { return; }
        $this->hooks[$hook][] = ['priority' => $priority, 'callback' => $callback, 'extension' => $this->currentExtension];
        usort($this->hooks[$hook], static fn(array $a, array $b): int => ((int)$a['priority']) <=> ((int)$b['priority']));
    }

    /** @param mixed $payload @return mixed */
    public function apply(string $hook, mixed $payload = null, array $context = []): mixed
    {
        $hook = $this->safeKey($hook);
        foreach ($this->hooks[$hook] ?? [] as $row) {
            try {
                $payload = ($row['callback'])($payload, $context, $this);
            } catch (\Throwable $e) {
                $this->addBootError((string)($row['extension'] ?? ''), 'Hook ' . $hook . ': ' . $e->getMessage());
            }
        }
        return $payload;
    }

    public function do(string $hook, array $context = []): void
    {
        $this->apply($hook, null, $context);
    }

    public function addAdminPage(string $pageId, string $title, callable $renderer, array $meta = []): void
    {
        $pageId = $this->safeKey($pageId);
        if ($pageId === '' || $this->currentExtension === '') { return; }
        $this->adminPages[$this->currentExtension][] = [
            'id' => $pageId,
            'title' => $title,
            'renderer' => $renderer,
            'meta' => $meta,
        ];
    }

    /** @return array<string,array<int,array<string,mixed>>> */
    public function adminPages(): array
    {
        return $this->adminPages;
    }

    public function renderAdminPage(string $extensionId, string $pageId, array $context = []): ?string
    {
        foreach ($this->adminPages[$extensionId] ?? [] as $page) {
            if ((string)($page['id'] ?? '') !== $pageId) { continue; }
            try {
                return (string)($page['renderer'])($context, $this);
            } catch (\Throwable $e) {
                $this->addBootError($extensionId, 'Admin page ' . $pageId . ': ' . $e->getMessage());
                return '<div class="alert alert-error">Ошибка страницы расширения: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</div>';
            }
        }
        return null;
    }

    public function addWidget(string $area, string $title, callable $renderer, array $meta = []): void
    {
        $area = $this->safeKey($area);
        if ($area === '' || $this->currentExtension === '') { return; }
        $this->widgets[$area][] = ['extension' => $this->currentExtension, 'title' => $title, 'renderer' => $renderer, 'meta' => $meta];
    }

    /** @return array<string,array<int,array<string,mixed>>> */
    public function widgets(): array
    {
        return $this->widgets;
    }

    public function addProvider(string $type, string $providerId, array $definition): void
    {
        $type = $this->safeKey($type);
        $providerId = $this->safeKey($providerId);
        if ($type === '' || $providerId === '' || $this->currentExtension === '') { return; }
        $this->providers[$type . ':' . $providerId] = $definition + ['extension' => $this->currentExtension, 'type' => $type, 'id' => $providerId];
    }

    /** @return array<string,array<string,mixed>> */
    public function providers(): array
    {
        return $this->providers;
    }

    public function addShortcode(string $shortcode, callable $renderer): void
    {
        $shortcode = $this->safeKey($shortcode);
        if ($shortcode === '' || $this->currentExtension === '') { return; }
        $this->shortcodes[$shortcode] = $renderer;
    }

    /** @return array<string,callable> */
    public function shortcodes(): array
    {
        return $this->shortcodes;
    }

    public function addBootError(string $extensionId, string $message): void
    {
        $this->bootErrors[] = ['extension' => $extensionId, 'message' => $message, 'created_at' => date('Y-m-d H:i:s')];
    }

    /** @return array<int,array<string,mixed>> */
    public function bootErrors(): array
    {
        return $this->bootErrors;
    }

    /** @return array<int,string> */
    public function loadedExtensions(): array
    {
        return $this->loadedExtensions;
    }

    private function safeKey(string $value): string
    {
        $value = strtolower(trim($value));
        return preg_match('/^[a-z][a-z0-9_.-]{1,80}$/', $value) ? $value : '';
    }
}

<?php
/**
 * Enix Platform 2.1.0 — совместимый маршрут старого общего редактора витрин.
 *
 * Общий CRUD больше не используется: он допускал неподходящие типы материалов
 * и конкурировал с профильными редакторами шести специализированных шаблонов.
 * Старые закладки безопасно перенаправляются в редактор активной темы.
 */
class ShowcaseController
{
    private array $config;

    public function __construct($config)
    {
        $this->config = is_array($config) ? $config : [];
    }

    public function allowedActions(): array
    {
        return ['index', 'create', 'edit', 'delete'];
    }

    public function index($id = null): array { return $this->redirectToCurrentEditor(); }
    public function create($id = null): array { return $this->redirectToCurrentEditor(); }
    public function edit($id = null): array { return $this->redirectToCurrentEditor(); }
    public function delete($id = null): array { return $this->redirectToCurrentEditor(); }

    private function redirectToCurrentEditor(): array
    {
        $target = \Enix\Modules\TemplateContentRegistry::primaryEditorUrl($this->config);
        header('Location: ' . $target, true, 302);
        exit;
    }
}

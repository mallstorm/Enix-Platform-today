<?php
/**
 * Enix Platform 2.1.0 — совместимость со старыми закладками раздела модулей.
 *
 * Старый агрегирующий контроллер удалён: он смешивал Marketplace, SEO,
 * интеграции и импорт. Реальные действия теперь доступны только через
 * профильные контроллеры.
 */
class ModulesController
{
    public function __construct($config) {}

    public function allowedActions(): array
    {
        return ['index'];
    }

    public function index($id = null): array
    {
        header('Location: ?page=components', true, 302);
        exit;
    }
}

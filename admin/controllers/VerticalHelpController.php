<?php
/** ENIX PLATFORM 2.3.46n — universal vertical help controller. */
final class VerticalHelpController
{
    public function __construct($db = null) {}
    public function allowedActions(): array { return ['index']; }
    public function index($id = null): array
    {
        $config = (array)($GLOBALS['config'] ?? []);
        $active = \Enix\Modules\SiteModeIsolation::activeVertical($config);
        if ($active === null) {
            throw new RuntimeException('Активен стандартный шаблон. Справка вертикали недоступна.');
        }
        $requested = (string)($_GET['vertical'] ?? $active);
        \Enix\Modules\SiteModeIsolation::assertActiveVertical($config, $requested);
        return [
            'vertical' => $active,
            'actions' => [],
        ];
    }
}

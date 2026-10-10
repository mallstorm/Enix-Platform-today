<?php

/** Центр обработки очереди уведомлений профильных вертикалей. */
final class VerticalNotificationsController
{
    private function redirectToVerticalMonitor(): void
    {
        if (!headers_sent()) {
            header('Location: ?page=vertical_monitor#notifications');
        }
        exit;
    }

    private \Enix\Services\VerticalNotificationDispatcherService $service;

    public function __construct(AdminDb $db)
    {
        $this->service = new \Enix\Services\VerticalNotificationDispatcherService($db->getCoreDb(), dirname(__DIR__, 2));
    }

    public function allowedActions(): array
    {
        return ['index'];
    }

    /** @return array<string,mixed> */
    public function index($id = null): array
    {
        $this->redirectToVerticalMonitor();
        return [];
    }
}

<?php

class VerticalContractsController
{
    private function redirectToVerticalMonitor(): void
    {
        if (!headers_sent()) {
            header('Location: ?page=vertical_monitor#contracts');
        }
        exit;
    }

    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function index($id = null): array
    {
        $this->redirectToVerticalMonitor();
        return [];
    }
}

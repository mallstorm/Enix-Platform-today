<?php

use Enix\Services\RedirectService;

class RedirectsController
{
    private $service;

    public function __construct($db)
    {
        $this->service = new RedirectService($db);
    }

    public function index($id = null): array
    {
        return [
            'redirects' => $this->service->getAll(),
            'actions' => [
                ['url' => '?page=redirects&action=create', 'title' => 'Добавить редирект', 'icon' => '+', 'class' => 'btn-primary'],
            ],
        ];
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        return [
            'redirect' => [
                'type' => 'exact',
                'from_url' => '',
                'to_url' => '',
                'is_enabled' => 1,
            ],
            'errors' => [],
        ];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            return ['error' => 'Неверный идентификатор редиректа.'];
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $redirect = $this->service->getById($id);
        if (!$redirect) {
            return ['error' => 'Редирект не найден.'];
        }

        $redirect['is_enabled'] = (int)($redirect['is_enabled'] ?? 0);

        return ['redirect' => $redirect, 'errors' => []];
    }

    public function delete($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            return ['error' => 'Неверный идентификатор редиректа.'];
        }

        if ($this->service->delete($id)) {
            header('Location: ?page=redirects&deleted=1');
            exit;
        }

        return ['error' => 'Не удалось удалить редирект.'];
    }

    private function save(?int $id = null): array
    {
        $redirect = [
            'id' => $id,
            'type' => trim((string)($_POST['type'] ?? 'exact')),
            'from_url' => trim((string)($_POST['from_url'] ?? '')),
            'to_url' => trim((string)($_POST['to_url'] ?? '')),
            'is_enabled' => !empty($_POST['is_enabled']) ? 1 : 0,
        ];

        try {
            $savedId = $this->service->save($redirect);
            header('Location: ?page=redirects&saved=1');
            exit;
        } catch (InvalidArgumentException $e) {
            return ['redirect' => $redirect, 'errors' => [$e->getMessage()]];
        } catch (Throwable $e) {
            return ['redirect' => $redirect, 'errors' => ['Не удалось сохранить редирект.']];
        }
    }
}

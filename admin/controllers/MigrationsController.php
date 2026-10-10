<?php
/**
 * Enix Platform - controlled schema migrations from admin panel.
 */

class MigrationsController
{
    private AdminDb $db;
    private \Enix\Database\DatabaseInterface $coreDb;
    private \Enix\Database\MigrationRunner $runner;

    public function __construct(AdminDb $db)
    {
        $this->db = $db;
        $this->coreDb = $db->getCoreDb();
        $this->runner = new \Enix\Database\MigrationRunner($this->coreDb);
    }

    public function index($id = null): array
    {
        $this->requireSuperAdmin();
        $flash = $_SESSION['migrations_flash'] ?? null;
        unset($_SESSION['migrations_flash']);
        return [
            'migrationStatus' => $this->runner->inspect(),
            'flash' => is_array($flash) ? $flash : null,
            'actions' => [
                ['title' => 'Резервные копии', 'url' => '?page=backup', 'class' => 'btn-secondary', 'icon' => '↧'],
            ],
        ];
    }

    public function apply($id = null): array
    {
        $this->requireSuperAdmin();
        $this->requirePost();
        if (empty($_POST['backup_confirmed'])) {
            $this->flash('warning', 'Перед применением подтвердите, что резервная копия файлов и базы данных создана.');
            $this->redirect();
        }

        $results = $this->runner->runMigrations((int)($_SESSION['admin_user']['id'] ?? 0));
        $errors = array_values(array_filter($results, static fn(array $row): bool => empty($row['success'])));
        $applied = array_values(array_filter($results, static fn(array $row): bool => !empty($row['success']) && empty($row['skipped'])));

        if (empty($errors)) {
            $mirrorMessage = '';
            if (method_exists($this->coreDb, 'scheduleAsyncWorker')) {
                $this->coreDb->scheduleAsyncWorker('migration_commit');
                $mirrorMessage = ' События схемы поставлены в асинхронную очередь SQLite.';
            }
            $this->flash('success', empty($applied)
                ? 'Неприменённых миграций нет.'
                : 'Миграции применены успешно. Выполнено: ' . count($applied) . '.' . $mirrorMessage);
        } else {
            $first = (string)($errors[0]['error'] ?? 'Неизвестная ошибка');
            $this->flash('danger', 'Применение миграций остановлено. Ошибка: ' . $first);
        }
        $this->redirect();
    }

    public function accept_checksums($id = null): array
    {
        $this->requireSuperAdmin();
        $this->requirePost();
        if (empty($_POST['checksum_review_confirmed'])) {
            $this->flash('warning', 'Перед принятием текущих контрольных сумм подтвердите ручную проверку изменённых файлов миграций.');
            $this->redirect();
        }

        try {
            $versions = [];
            if (!empty($_POST['versions']) && is_array($_POST['versions'])) {
                $versions = array_values(array_filter(array_map('strval', $_POST['versions'])));
            }
            $result = $this->runner->acceptChangedChecksums($versions);
            $count = (int)($result['accepted_count'] ?? 0);
            if ($count > 0) {
                $this->flash('success', 'Контрольные суммы применённых миграций обновлены после ручной проверки. Принято: ' . $count . '.');
            } else {
                $this->flash('warning', 'Изменённые применённые миграции не найдены или уже актуальны.');
            }
        } catch (Throwable $e) {
            $this->flash('danger', 'Не удалось принять текущие контрольные суммы: ' . $e->getMessage());
        }
        $this->redirect();
    }

    private function requireSuperAdmin(): void
    {
        if ((int)($_SESSION['admin_user']['group_id'] ?? 999) > 1) {
            throw new RuntimeException('Применение миграций доступно только супер-администратору.');
        }
    }

    private function requirePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            throw new RuntimeException('Действие доступно только методом POST.');
        }
    }

    private function flash(string $level, string $message): void
    {
        $_SESSION['migrations_flash'] = ['level' => $level, 'message' => $message];
    }

    private function redirect(): never
    {
        header('Location: ?page=migrations');
        exit;
    }
}

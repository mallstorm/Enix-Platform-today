<?php
/**
 * ENIX PLATFORM 2.3.46n16 — Центр расширений.
 */

use Enix\Services\ExtensionManagerService;
use Enix\Extensions\ExtensionRuntime;

class ExtensionsController
{
    private array $config;
    private ExtensionManagerService $manager;

    public function __construct($config = [])
    {
        $this->config = is_array($config) ? $config : [];
        $root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
        $this->manager = new ExtensionManagerService($root, $this->config);
    }

    public function allowedActions(): array
    {
        return ['index'];
    }

    public function index($id = null): array
    {
        $section = $this->normalizeSection((string)($_GET['section'] ?? 'overview'));
        $flash = $this->pullFlash();
        $message = (string)($flash['message'] ?? '');
        $error = (string)($flash['error'] ?? '');
        $package = null;
        $adminPageHtml = '';
        $adminPages = [];
        $bootErrors = [];
        $redirectAfterPost = false;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
            $action = (string)($_POST['extension_action'] ?? '');
            $isRuntimePost = ($section === 'runtime_page' && $action === '');
            try {
                if ($isRuntimePost) {
                    // POST без extension_action принадлежит самой runtime-странице расширения.
                    // Не показываем ошибку «Неизвестное действие Центра расширений» и даём расширению обработать $_POST при renderAdminPage().
                } elseif ($action === 'upload_package') {
                    $package = $this->manager->uploadPackage((array)($_FILES['extension_zip'] ?? []));
                    $requestedReturnSection = $this->normalizeSection((string)($_POST['return_section'] ?? 'overview'));
                    $section = $requestedReturnSection;
                } elseif ($action === 'inspect_staging') {
                    $package = $this->manager->inspectStaging((string)($_POST['token'] ?? ''));
                    $section = 'overview';
                } elseif ($action === 'install_staged') {
                    $result = $this->manager->installStaged((string)($_POST['token'] ?? ''));
                    $message = !empty($result['ok']) ? (string)$result['message'] : '';
                    $error = !empty($result['ok']) ? '' : (string)$result['message'];
                    $section = $this->normalizeSection((string)($_POST['return_section'] ?? 'overview'));
                    $redirectAfterPost = !empty($result['ok']);
                    if (empty($result['ok'])) { $package = $this->manager->inspectStaging((string)($_POST['token'] ?? '')); }
                } elseif ($action === 'enable') {
                    $result = $this->manager->enable((string)($_POST['extension_id'] ?? ''));
                    $message = !empty($result['ok']) ? (string)$result['message'] : '';
                    $error = !empty($result['ok']) ? '' : (string)$result['message'];
                    $section = $this->normalizeSection((string)($_POST['return_section'] ?? 'overview'));
                    if ($section === 'installed') { $section = 'overview'; }
                    $redirectAfterPost = true;
                } elseif ($action === 'disable') {
                    $result = $this->manager->disable((string)($_POST['extension_id'] ?? ''));
                    $message = !empty($result['ok']) ? (string)$result['message'] : '';
                    $error = !empty($result['ok']) ? '' : (string)$result['message'];
                    $section = $this->normalizeSection((string)($_POST['return_section'] ?? 'overview'));
                    if ($section === 'installed') { $section = 'overview'; }
                    $redirectAfterPost = true;
                } elseif ($action === 'uninstall') {
                    $result = $this->manager->uninstall((string)($_POST['extension_id'] ?? ''), (string)($_POST['confirmation'] ?? ''));
                    $message = !empty($result['ok']) ? (string)$result['message'] : '';
                    $error = !empty($result['ok']) ? '' : (string)$result['message'];
                    $section = $this->normalizeSection((string)($_POST['return_section'] ?? 'overview'));
                    if ($section === 'installed') { $section = 'overview'; }
                    $redirectAfterPost = true;
                } elseif ($action === 'restore_trash') {
                    $result = $this->manager->restoreFromTrash((string)($_POST['trash_entry'] ?? ''));
                    $message = !empty($result['ok']) ? (string)$result['message'] : '';
                    $error = !empty($result['ok']) ? '' : (string)$result['message'];
                    $section = $this->normalizeSection((string)($_POST['return_section'] ?? 'overview'));
                    if ($section === 'installed') { $section = 'overview'; }
                    $redirectAfterPost = true;
                } elseif ($action === 'delete_trash_entry') {
                    $result = $this->manager->deleteTrashEntry((string)($_POST['trash_entry'] ?? ''));
                    $message = !empty($result['ok']) ? (string)$result['message'] : '';
                    $error = !empty($result['ok']) ? '' : (string)$result['message'];
                    $section = $this->normalizeSection((string)($_POST['return_section'] ?? 'overview'));
                    if ($section === 'installed') { $section = 'overview'; }
                    $redirectAfterPost = true;
                } elseif ($action === 'purge_trash') {
                    $result = $this->manager->purgeTrash();
                    $message = !empty($result['ok']) ? (string)$result['message'] : '';
                    $error = !empty($result['ok']) ? '' : (string)$result['message'];
                    $section = $this->normalizeSection((string)($_POST['return_section'] ?? 'overview'));
                    if ($section === 'installed') { $section = 'overview'; }
                    $redirectAfterPost = true;
                } elseif ($action === 'clear_logs') {
                    $result = $this->manager->clearLogs();
                    $message = !empty($result['ok']) ? (string)$result['message'] : '';
                    $error = !empty($result['ok']) ? '' : (string)$result['message'];
                    $section = 'logs';
                    $redirectAfterPost = true;
                } else {
                    $error = 'Неизвестное действие Центра расширений.';
                }
            } catch (Throwable $e) {
                $error = 'Ошибка Центра расширений: ' . $e->getMessage();
            }
            if (is_array($package)) {
                if (!empty($package['ok'])) { $message = (string)($package['message'] ?? $message); }
                else { $error = (string)($package['message'] ?? $error); }
            }

            // PRG: после включения/отключения/удаления/восстановления делаем нормальный refresh страницы.
            // Это возвращает старый понятный механизм переключателя, но убирает ручной reload и предупреждение браузера
            // «Подтвердите повторную отправку формы» при обновлении страницы на мобильном.
            if ($redirectAfterPost && !headers_sent()) {
                $this->pushFlash($message, $error);
                header('Location: ' . $this->adminUrl($section));
                exit;
            }
        }

        try {
            $runtime = ExtensionRuntime::boot(defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2), $this->config, 'admin');
            $adminPages = $runtime->adminPages();
            $bootErrors = $runtime->bootErrors();
            if ($section === 'runtime_page') {
                $ext = (string)($_GET['extension'] ?? '');
                $page = (string)($_GET['extension_page'] ?? '');
                $adminPageHtml = $runtime->renderAdminPage($ext, $page, ['config' => $this->config]) ?? '';
            }
        } catch (Throwable $e) {
            $bootErrors[] = ['extension' => 'runtime', 'message' => $e->getMessage(), 'created_at' => date('Y-m-d H:i:s')];
        }

        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }

        return [
            'section' => $section,
            'tabs' => $this->tabs(),
            'message' => $message,
            'error' => $error,
            'overview' => $this->manager->overview(),
            'extensions' => $this->manager->listInstalled(),
            'trashEntries' => $this->manager->trashEntries(),
            'package' => $package,
            'logs' => $this->manager->logs(160),
            'checks' => $this->manager->runHealthCheck(),
            'types' => $this->manager->extensionTypes(),
            'manifestExample' => $this->manager->manifestExample(),
            'adminPages' => $adminPages,
            'bootErrors' => $bootErrors,
            'adminPageHtml' => $adminPageHtml,
        ];
    }

    private function adminUrl(string $section): string
    {
        $section = $this->normalizeSection($section);
        return '?page=extensions&section=' . rawurlencode($section) . '&_ec=' . time();
    }

    /** @return array{message:string,error:string} */
    private function pullFlash(): array
    {
        $this->ensureSession();
        $flash = isset($_SESSION['enix_extension_center_flash']) && is_array($_SESSION['enix_extension_center_flash'])
            ? $_SESSION['enix_extension_center_flash']
            : [];
        unset($_SESSION['enix_extension_center_flash']);
        return [
            'message' => (string)($flash['message'] ?? ''),
            'error' => (string)($flash['error'] ?? ''),
        ];
    }

    private function pushFlash(string $message, string $error): void
    {
        $this->ensureSession();
        $_SESSION['enix_extension_center_flash'] = [
            'message' => $message,
            'error' => $error,
        ];
    }

    private function ensureSession(): void
    {
        if (PHP_SAPI === 'cli') { return; }
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
        if (session_status() !== PHP_SESSION_ACTIVE && !isset($_SESSION)) {
            $_SESSION = [];
        }
    }

    private function normalizeSection(string $section): string
    {
        $legacy = ['installed' => 'overview', 'upload' => 'overview', 'permissions' => 'overview'];
        if (isset($legacy[$section])) { return $legacy[$section]; }
        $allowed = ['overview', 'catalog', 'logs', 'check', 'sdk', 'runtime_page'];
        return in_array($section, $allowed, true) ? $section : 'overview';
    }

    private function tabs(): array
    {
        return [
            'overview' => ['Обзор расширений', 'Состояние Extension Center'],
            'catalog' => ['Каталог типов', 'Справочник ZIP-расширений'],
            'logs' => ['Логи', 'События установки'],
            'check' => ['Проверка', 'Health-check центра'],
            'sdk' => ['SDK', 'Manifest и структура'],
        ];
    }
}

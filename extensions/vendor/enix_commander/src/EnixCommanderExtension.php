<?php
namespace EnixExtension\EnixCommander;

use Enix\Extensions\EnixExtensionInterface;
use Enix\Extensions\ExtensionRegistry;
use ZipArchive;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use Throwable;

final class EnixCommanderExtension implements EnixExtensionInterface
{
    private array $manifest;
    private array $config;
    private string $rootDir;
    private string $dataDir;
    private string $logFile;
    private string $message = '';
    private string $error = '';

    /** @var array<int,string> */
    private array $protectedPrefixes = [
        'core/', 'admin/index.php', 'install/', 'vendor/', '.git/',
        'data/config.php', 'data/config.enc', 'data/keys/'
    ];

    /** @var array<int,string> */
    private array $editableExtensions = [
        'txt','md','json','css','js','html','htm','xml','yml','yaml','sql','csv','ini','log','svg','php','phtml','tpl','blade','conf','htaccess'
    ];

    public function __construct(array $manifest = [], array $config = [], string $rootDir = '')
    {
        $this->manifest = $manifest;
        $this->config = $config;
        $this->rootDir = rtrim(str_replace('\\', '/', $rootDir !== '' ? $rootDir : dirname(__DIR__, 5)), '/');
        $this->dataDir = $this->rootDir . '/data/extensions/enix_commander';
        $this->logFile = $this->dataDir . '/commander.log';
        $this->ensureRuntimeDirs();
    }

    public function id(): string
    {
        return 'enix_commander';
    }

    public function title(): string
    {
        return 'ENIX Commander';
    }

    public function register(ExtensionRegistry $registry): void
    {
        $registry->addAdminPage('files', 'ENIX Commander', function (array $context = []): string {
            return $this->renderPage($context);
        }, [
            'description' => 'Файловый менеджер CMS без FTP-доступа',
            'icon' => '🗂',
            'menu_section' => 'integrations',
            'menu_title' => 'Enix Commander',
            'menu_badge' => 'ex',
            'menu_badge_tone' => 'warning',
        ]);
    }

    public function renderPage(array $context = []): string
    {
        $this->handleRequest();

        // Однопанельный режим: не держим две независимые области, чтобы интерфейс не сжимался.
        // Для обратной совместимости понимаем старые параметры left/cmd_path.
        $path = $this->cleanRel((string)($_GET['path'] ?? ($_GET['left'] ?? ($_GET['cmd_path'] ?? ''))));
        $editRel = $this->cleanRel((string)($_GET['edit'] ?? ''));
        $search = trim((string)($_GET['q'] ?? ''));

        ob_start();
        ?>
        <div class="enix-commander" data-enix-commander="1">
            <style><?= $this->css(); ?></style>
            <script><?= $this->js(); ?></script>

            <section class="cmd-hero">
                <div>
                    <span class="cmd-kicker">Расширение · не ядро CMS</span>
                    <h2>ENIX Commander</h2>
                    <p>Однопанельный файловый менеджер CMS: переходите по уровням, редактируйте файлы, создавайте ZIP и работайте без FTP-доступа.</p>
                </div>
                <div class="cmd-hero-actions">
                    <a class="cmd-btn" href="<?= $this->u(['path' => '', 'left' => null, 'right' => null, 'active' => null]) ?>">Корень CMS</a>
                    <a class="cmd-btn" href="<?= $this->u(['path' => 'data/extensions/enix_commander', 'left' => null, 'right' => null, 'active' => null]) ?>">Данные расширения</a>
                </div>
            </section>

            <?php if ($this->error !== ''): ?><div class="cmd-alert is-error"><?= $this->h($this->error) ?></div><?php endif; ?>
            <?php if ($this->message !== ''): ?><div class="cmd-alert is-ok"><?= $this->h($this->message) ?></div><?php endif; ?>

            <section class="cmd-quick">
                <?php foreach ($this->quickPaths() as $label => $quickPath): ?>
                    <a href="<?= $this->u(['path' => $quickPath, 'left' => null, 'right' => null, 'active' => null]) ?>"><?= $this->h($label) ?></a>
                <?php endforeach; ?>
            </section>

            <section class="cmd-toolbar">
                <form method="get" class="cmd-search">
                    <input type="hidden" name="page" value="extensions">
                    <input type="hidden" name="section" value="runtime_page">
                    <input type="hidden" name="extension" value="enix_commander">
                    <input type="hidden" name="extension_page" value="files">
                    <input type="hidden" name="path" value="<?= $this->h($path) ?>">
                    <input type="search" name="q" value="<?= $this->h($search) ?>" placeholder="Фильтр по имени в текущей папке">
                    <button class="cmd-btn is-primary">Найти</button>
                    <?php if ($search !== ''): ?><a class="cmd-btn" href="<?= $this->u(['q' => null, 'path' => $path, 'left' => null, 'right' => null, 'active' => null]) ?>">Сбросить</a><?php endif; ?>
                </form>
                <div class="cmd-badges">
                    <span>Путь: <b><?= $this->h($path === '' ? 'CMS_ROOT' : 'CMS_ROOT / ' . $path) ?></b></span>
                    <span>ZipArchive: <b><?= class_exists(ZipArchive::class) ? 'OK' : 'недоступен' ?></b></span>
                    <span>Версия CMS: <b>2.3.46n16</b></span>
                </div>
            </section>

            <?php if ($editRel !== ''): ?>
                <?= $this->renderEditor($editRel, $path, '', 'left') ?>
            <?php endif; ?>

            <section class="cmd-actions-card">
                <h3>Действия в текущей папке</h3>
                <?= $this->renderActionForms($path, 'left', $path, '') ?>
            </section>

            <section class="cmd-panels is-single">
                <?= $this->renderPanel('path', 'Файлы CMS', $path, '', 'path', $search) ?>
            </section>

            <section class="cmd-footer-card">
                <h3>Защита</h3>
                <div class="cmd-security-grid">
                    <div><strong>Выход выше CMS_ROOT</strong><span>заблокирован</span></div>
                    <div><strong>Удаление</strong><span>переносит в корзину расширения</span></div>
                    <div><strong>Редактирование PHP</strong><span>только с супер-подтверждением</span></div>
                    <div><strong>Журнал</strong><span>data/extensions/enix_commander/commander.log</span></div>
                </div>
            </section>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    private function handleRequest(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { return; }
        $action = (string)($_POST['commander_action'] ?? '');
        if ($action === '') { return; }
        if (!$this->validCsrf()) {
            $this->error = 'CSRF-токен не прошёл проверку.';
            return;
        }
        try {
            match ($action) {
                'create_file' => $this->actionCreateFile(),
                'create_folder' => $this->actionCreateFolder(),
                'upload' => $this->actionUpload(),
                'save_file' => $this->actionSaveFile(),
                'rename' => $this->actionRename(),
                'trash' => $this->actionTrash(),
                'chmod' => $this->actionChmod(),
                'archive' => $this->actionArchive(),
                'extract' => $this->actionExtract(),
                default => $this->error = 'Неизвестное действие ENIX Commander.',
            };
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            $this->audit('error', ['message' => $e->getMessage(), 'action' => $action]);
        }
    }

    private function renderPanel(string $panel, string $title, string $rel, string $otherRel, string $active, string $search): string
    {
        $dir = $this->resolveExistingDir($rel);
        $rows = $this->scanDir($dir, $search);
        $parent = $this->parentRel($rel);
        $archiveFormId = 'cmd_archive_' . $panel;
        ob_start();
        ?>
        <div class="cmd-panel <?= $active === $panel ? 'is-active' : '' ?>">
            <div class="cmd-panel-head">
                <div>
                    <strong><?= $this->h($title) ?></strong>
                    <code>/<?= $this->h($rel) ?></code>
                </div>
                <a class="cmd-btn is-mini" href="<?= $this->u(['active' => $panel]) ?>">Активировать</a>
            </div>
            <div class="cmd-breadcrumbs">
                <a href="<?= $this->u([$panel => '', 'active' => $panel]) ?>">CMS_ROOT</a>
                <?php $acc = ''; foreach (array_filter(explode('/', $rel)) as $part): $acc = trim($acc . '/' . $part, '/'); ?>
                    <span>/</span><a href="<?= $this->u([$panel => $acc, 'active' => $panel]) ?>"><?= $this->h($part) ?></a>
                <?php endforeach; ?>
            </div>
            <div class="cmd-bulk">
                <div class="cmd-table-wrap">
                    <table class="cmd-table">
                        <thead>
                            <tr>
                                <th><input type="checkbox" data-cmd-select-all></th>
                                <th>Имя</th>
                                <th>Права</th>
                                <th>Владелец</th>
                                <th>Группа</th>
                                <th>Размер</th>
                                <th>Дата</th>
                                <th>Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($rel !== ''): ?>
                            <tr>
                                <td></td>
                                <td class="cmd-name"><a href="<?= $this->u([$panel => $parent, 'active' => $panel]) ?>">⬆ ..</a></td>
                                <td colspan="6">Родительская папка</td>
                            </tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $row): ?>
                                <?php $itemRel = trim($rel . '/' . $row['name'], '/'); ?>
                                <tr class="<?= $row['is_dir'] ? 'is-dir' : 'is-file' ?> <?= $row['protected'] ? 'is-protected' : '' ?>">
                                    <td><input type="checkbox" name="selected[]" value="<?= $this->h($itemRel) ?>" form="<?= $this->h($archiveFormId) ?>"></td>
                                    <td class="cmd-name">
                                        <?php if ($row['is_dir']): ?>
                                            <a href="<?= $this->u([$panel => $itemRel, 'active' => $panel]) ?>">📁 <?= $this->h($row['name']) ?></a>
                                        <?php else: ?>
                                            <?php $rowExt = strtolower(pathinfo((string)$row['name'], PATHINFO_EXTENSION)); $rowCanOpen = in_array($rowExt, $this->editableExtensions, true); $rowIsMarkdown = in_array($rowExt, ['md', 'markdown'], true); ?>
                                            <?php if ($rowCanOpen): ?>
                                                <a href="<?= $this->u(['edit' => $itemRel, 'active' => $panel]) ?>">📄 <?= $this->h($row['name']) ?><?php if ($rowIsMarkdown): ?> <em>MD</em><?php endif; ?></a>
                                            <?php else: ?>
                                                <span>📄 <?= $this->h($row['name']) ?></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if ($row['protected']): ?><em>🔒 ядро</em><?php endif; ?>
                                    </td>
                                    <td><code><?= $this->h($row['perms']) ?></code><small><?= $this->h($row['perms_human']) ?></small></td>
                                    <td><?= $this->h($row['owner']) ?></td>
                                    <td><?= $this->h($row['group']) ?></td>
                                    <td><?= $this->h($row['size']) ?></td>
                                    <td><?= $this->h($row['mtime']) ?></td>
                                    <td class="cmd-row-actions">
                                        <?php $actionExt = strtolower(pathinfo((string)$row['name'], PATHINFO_EXTENSION)); ?>
                                        <details class="cmd-action-menu">
                                            <summary aria-label="Действия с <?= $this->h($row['name']) ?>"><span class="cmd-dots">⋮</span><span>Действия</span></summary>
                                            <div class="cmd-menu-pop">
                                                <?php if (!$row['is_dir']): ?>
                                                    <?php if (in_array($actionExt, $this->editableExtensions, true)): ?>
                                                        <a class="cmd-menu-item" href="<?= $this->u(['edit' => $itemRel, 'active' => $panel]) ?>"><?= in_array($actionExt, ['md', 'markdown'], true) ? 'Читать MD' : 'Редактировать' ?></a>
                                                    <?php endif; ?>
                                                    <?php if ($row['can_inline_download']): ?><a class="cmd-menu-item" download="<?= $this->h($row['name']) ?>" href="<?= $this->h($row['data_uri']) ?>">Скачать</a><?php endif; ?>
                                                    <?php if ($actionExt === 'zip'): ?>
                                                        <form method="post" class="cmd-ajax-form" data-confirm="Распаковать ZIP в текущую папку?">
                                                            <?= $this->csrfField() ?><input type="hidden" name="commander_action" value="extract"><input type="hidden" name="target" value="<?= $this->h($itemRel) ?>"><input type="hidden" name="extract_to" value="<?= $this->h($rel) ?>"><button class="cmd-menu-item">Извлечь ZIP</button>
                                                        </form>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <?php if (!$row['protected']): ?>
                                                    <form method="post" class="cmd-ajax-form" data-cmd-prompt="Новое имя" data-cmd-prompt-field="new_name" data-cmd-prompt-default="<?= $this->h($row['name']) ?>">
                                                        <?= $this->csrfField() ?><input type="hidden" name="commander_action" value="rename"><input type="hidden" name="target" value="<?= $this->h($itemRel) ?>"><input type="hidden" name="new_name" value=""><button class="cmd-menu-item">Переименовать</button>
                                                    </form>
                                                    <form method="post" class="cmd-ajax-form" data-cmd-prompt="Права chmod" data-cmd-prompt-field="mode" data-cmd-prompt-default="<?= $row['is_dir'] ? '755' : '644' ?>">
                                                        <?= $this->csrfField() ?><input type="hidden" name="commander_action" value="chmod"><input type="hidden" name="target" value="<?= $this->h($itemRel) ?>"><input type="hidden" name="mode" value=""><button class="cmd-menu-item">Права CHMOD</button>
                                                    </form>
                                                    <form method="post" class="cmd-ajax-form" data-confirm="Перенести в корзину?">
                                                        <?= $this->csrfField() ?><input type="hidden" name="commander_action" value="trash"><input type="hidden" name="target" value="<?= $this->h($itemRel) ?>"><button class="cmd-menu-item is-danger">Удалить</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="cmd-menu-note">Защищено ядром</span>
                                                <?php endif; ?>
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($rows)): ?><tr><td colspan="8" class="cmd-empty">Папка пуста или фильтр ничего не нашёл.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <form id="<?= $this->h($archiveFormId) ?>" method="post" class="cmd-bulk-actions cmd-ajax-form">
                    <?= $this->csrfField() ?>
                    <input type="hidden" name="commander_action" value="archive">
                    <input type="hidden" name="active_panel" value="<?= $this->h($panel) ?>">
                    <input type="hidden" name="current_path" value="<?= $this->h($rel) ?>">
                    <input name="archive_name" placeholder="archive.zip" value="selection_<?= date('Ymd_His') ?>.zip">
                    <button class="cmd-btn">Создать ZIP из выбранного</button>
                </form>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    private function renderActionForms(string $rel, string $active, string $left, string $right): string
    {
        ob_start();
        ?>
        <div class="cmd-action-grid">
            <form method="post" class="cmd-action cmd-ajax-form">
                <?= $this->csrfField() ?>
                <input type="hidden" name="commander_action" value="create_folder">
                <input type="hidden" name="current_path" value="<?= $this->h($rel) ?>">
                <strong>Создать папку</strong>
                <input name="name" placeholder="new-folder" required>
                <button>Создать</button>
            </form>
            <form method="post" class="cmd-action cmd-ajax-form">
                <?= $this->csrfField() ?>
                <input type="hidden" name="commander_action" value="create_file">
                <input type="hidden" name="current_path" value="<?= $this->h($rel) ?>">
                <strong>Создать файл</strong>
                <input name="name" placeholder="file.txt" required>
                <button>Создать</button>
            </form>
            <form method="post" enctype="multipart/form-data" class="cmd-action cmd-ajax-form">
                <?= $this->csrfField() ?>
                <input type="hidden" name="commander_action" value="upload">
                <input type="hidden" name="current_path" value="<?= $this->h($rel) ?>">
                <strong>Загрузить файлы</strong>
                <input type="file" name="upload_files[]" multiple required>
                <button>Загрузить</button>
            </form>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    private function renderEditor(string $rel, string $left, string $right, string $active): string
    {
        $file = $this->resolveExistingFile($rel);
        $size = is_file($file) ? (int)filesize($file) : 0;
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $isText = $this->isEditableText($file);
        $isPhp = in_array($ext, ['php','phtml'], true);
        $isMarkdown = in_array($ext, ['md', 'markdown'], true);
        $content = '';
        $tooLarge = $size > 1024 * 1024;
        if ($isText && !$tooLarge) {
            $content = (string)@file_get_contents($file);
        }
        ob_start();
        ?>
        <section class="cmd-editor-card">
            <div class="cmd-card-head">
                <div><h3>Файл: /<?= $this->h($rel) ?></h3><span><?= $this->h($this->humanSize($size)) ?> · <?= $this->h($this->permissionString($file)) ?></span></div>
                <a class="cmd-btn" href="<?= $this->u(['edit' => null]) ?>">Закрыть</a>
            </div>
            <?php if (!$isText): ?>
                <div class="cmd-alert">Этот тип файла доступен для просмотра сведений, но не для текстового редактирования.</div>
            <?php elseif ($tooLarge): ?>
                <div class="cmd-alert is-warning">Файл больше 1 MB. Редактирование через браузер отключено для безопасности.</div>
            <?php else: ?>
                <?php if ($isMarkdown): ?>
                    <div class="cmd-md-reader" data-cmd-md-reader data-md-theme="light">
                        <div class="cmd-md-head">
                            <div>
                                <strong>Markdown Reader</strong>
                                <span>Безопасное чтение README/документации без внешних библиотек</span>
                            </div>
                            <div class="cmd-md-theme-switch" role="group" aria-label="Тема Markdown Reader">
                                <button type="button" class="cmd-md-theme-btn is-active" data-cmd-md-theme="light">Светлая</button>
                                <button type="button" class="cmd-md-theme-btn" data-cmd-md-theme="dark">Тёмная</button>
                            </div>
                        </div>
                        <div class="cmd-md-preview">
                            <?= $this->markdownToHtml($content) ?>
                        </div>
                    </div>
                    <details class="cmd-md-source">
                        <summary>Исходник Markdown / редактировать</summary>
                        <form method="post" class="cmd-editor-form cmd-ajax-form">
                            <?= $this->csrfField() ?>
                            <input type="hidden" name="commander_action" value="save_file">
                            <input type="hidden" name="target" value="<?= $this->h($rel) ?>">
                            <textarea name="content" spellcheck="false"><?= $this->h($content) ?></textarea>
                            <div class="cmd-form-actions"><button class="cmd-btn is-primary">Сохранить</button><span>Перед сохранением будет создана резервная копия.</span></div>
                        </form>
                    </details>
                <?php else: ?>
                    <form method="post" class="cmd-editor-form cmd-ajax-form">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="commander_action" value="save_file">
                        <input type="hidden" name="target" value="<?= $this->h($rel) ?>">
                        <textarea name="content" spellcheck="false"><?= $this->h($content) ?></textarea>
                        <?php if ($isPhp): ?>
                            <label class="cmd-super"><input type="checkbox" name="super_edit" value="1"> Разрешить супер-редактирование PHP-файла. Перед сохранением будет создан snapshot.</label>
                        <?php endif; ?>
                        <div class="cmd-form-actions"><button class="cmd-btn is-primary">Сохранить</button><span>Перед сохранением будет создана резервная копия.</span></div>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
        return (string)ob_get_clean();
    }

    private function actionCreateFolder(): void
    {
        $dir = $this->resolveExistingDir((string)($_POST['current_path'] ?? ''));
        $name = $this->safeName((string)($_POST['name'] ?? ''));
        $target = $dir . '/' . $name;
        $this->assertCanWriteIn($dir);
        if (file_exists($target)) { throw new \RuntimeException('Папка или файл уже существует.'); }
        if (!@mkdir($target, 0755, true)) { throw new \RuntimeException('Не удалось создать папку.'); }
        $this->message = 'Папка создана: ' . $name;
        $this->audit('create_folder', ['path' => $this->shortPath($target)]);
    }

    private function actionCreateFile(): void
    {
        $dir = $this->resolveExistingDir((string)($_POST['current_path'] ?? ''));
        $name = $this->safeName((string)($_POST['name'] ?? ''));
        $target = $dir . '/' . $name;
        $this->assertCanWriteIn($dir);
        if (file_exists($target)) { throw new \RuntimeException('Файл или папка уже существует.'); }
        if (@file_put_contents($target, '') === false) { throw new \RuntimeException('Не удалось создать файл.'); }
        @chmod($target, 0644);
        $this->message = 'Файл создан: ' . $name;
        $this->audit('create_file', ['path' => $this->shortPath($target)]);
    }

    private function actionUpload(): void
    {
        $dir = $this->resolveExistingDir((string)($_POST['current_path'] ?? ''));
        $this->assertCanWriteIn($dir);
        $files = $_FILES['upload_files'] ?? null;
        if (!is_array($files) || empty($files['name'])) { throw new \RuntimeException('Файлы не выбраны.'); }
        $count = 0;
        foreach ((array)$files['name'] as $i => $nameRaw) {
            if ((int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) { continue; }
            $name = $this->safeName((string)$nameRaw);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($ext, ['phar','exe','bat','cmd','sh','ps1','dll','so','dylib'], true)) { continue; }
            $target = $dir . '/' . $name;
            if (is_file($target)) { $this->snapshot($target, 'overwrite_upload'); }
            if (@move_uploaded_file((string)$files['tmp_name'][$i], $target) || @copy((string)$files['tmp_name'][$i], $target)) {
                @chmod($target, 0644);
                $count++;
                $this->audit('upload', ['path' => $this->shortPath($target)]);
            }
        }
        $this->message = 'Загружено файлов: ' . $count;
    }

    private function actionSaveFile(): void
    {
        $file = $this->resolveExistingFile((string)($_POST['target'] ?? ''));
        if (!$this->isEditableText($file)) { throw new \RuntimeException('Этот тип файла нельзя редактировать через ENIX Commander.'); }
        if ($this->isProtected($this->relativeFromAbs($file))) { throw new \RuntimeException('Файл защищён ядром. Редактирование заблокировано.'); }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (in_array($ext, ['php','phtml'], true) && empty($_POST['super_edit'])) {
            throw new \RuntimeException('PHP-файлы требуют супер-подтверждения перед сохранением.');
        }
        $this->assertCanWriteIn(dirname($file));
        $this->snapshot($file, 'before_edit');
        $content = (string)($_POST['content'] ?? '');
        if (@file_put_contents($file, $content, LOCK_EX) === false) { throw new \RuntimeException('Не удалось сохранить файл.'); }
        $this->message = 'Файл сохранён и предварительно скопирован в snapshots.';
        $this->audit('save_file', ['path' => $this->shortPath($file), 'bytes' => strlen($content)]);
    }

    private function actionRename(): void
    {
        $path = $this->resolveExistingPath((string)($_POST['target'] ?? ''));
        $rel = $this->relativeFromAbs($path);
        if ($this->isProtected($rel)) { throw new \RuntimeException('Путь защищён ядром. Переименование запрещено.'); }
        $name = $this->safeName((string)($_POST['new_name'] ?? ''));
        $target = dirname($path) . '/' . $name;
        $this->assertCanWriteIn(dirname($path));
        if (file_exists($target)) { throw new \RuntimeException('Целевой файл/папка уже существует.'); }
        if (!@rename($path, $target)) { throw new \RuntimeException('Не удалось переименовать.'); }
        $this->message = 'Переименовано.';
        $this->audit('rename', ['from' => $rel, 'to' => $this->relativeFromAbs($target)]);
    }

    private function actionTrash(): void
    {
        $path = $this->resolveExistingPath((string)($_POST['target'] ?? ''));
        $rel = $this->relativeFromAbs($path);
        if ($this->isProtected($rel)) { throw new \RuntimeException('Путь защищён ядром. Перенос в корзину запрещён.'); }
        $trashDir = $this->dataDir . '/trash/' . date('Ymd_His');
        @mkdir($trashDir, 0755, true);
        $target = $trashDir . '/' . basename($path);
        if (!@rename($path, $target)) { throw new \RuntimeException('Не удалось перенести в корзину.'); }
        $this->message = 'Перенесено в корзину расширения: ' . $this->shortPath($target);
        $this->audit('trash', ['from' => $rel, 'trash' => $this->shortPath($target)]);
    }

    private function actionChmod(): void
    {
        $path = $this->resolveExistingPath((string)($_POST['target'] ?? ''));
        $rel = $this->relativeFromAbs($path);
        if ($this->isProtected($rel)) { throw new \RuntimeException('Путь защищён ядром. CHMOD запрещён.'); }
        $modeRaw = trim((string)($_POST['mode'] ?? ''));
        if (!preg_match('/^[0-7]{3,4}$/', $modeRaw)) { throw new \RuntimeException('Некорректный режим прав. Пример: 644 или 755.'); }
        $mode = octdec($modeRaw);
        if (!@chmod($path, $mode)) { throw new \RuntimeException('Не удалось изменить права.'); }
        $this->message = 'Права изменены на ' . $modeRaw;
        $this->audit('chmod', ['path' => $rel, 'mode' => $modeRaw]);
    }

    private function actionArchive(): void
    {
        if (!class_exists(ZipArchive::class)) { throw new \RuntimeException('ZipArchive недоступен.'); }
        $dir = $this->resolveExistingDir((string)($_POST['current_path'] ?? ''));
        $selected = (array)($_POST['selected'] ?? []);
        if (!$selected) { throw new \RuntimeException('Выберите файлы или папки для архива.'); }
        $archiveName = $this->safeName((string)($_POST['archive_name'] ?? ('selection_' . date('Ymd_His') . '.zip')));
        if (strtolower(pathinfo($archiveName, PATHINFO_EXTENSION)) !== 'zip') { $archiveName .= '.zip'; }
        $archivePath = $dir . '/' . $archiveName;
        $this->assertCanWriteIn($dir);
        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { throw new \RuntimeException('Не удалось создать ZIP.'); }
        foreach ($selected as $rel) {
            $path = $this->resolveExistingPath((string)$rel);
            $localBase = basename($path);
            if (is_dir($path)) { $this->zipDirectory($zip, $path, $localBase); }
            elseif (is_file($path)) { $zip->addFile($path, $localBase); }
        }
        $zip->close();
        $this->message = 'ZIP создан: ' . $this->shortPath($archivePath);
        $this->audit('archive', ['path' => $this->shortPath($archivePath), 'items' => count($selected)]);
    }

    private function actionExtract(): void
    {
        if (!class_exists(ZipArchive::class)) { throw new \RuntimeException('ZipArchive недоступен.'); }
        $zipPath = $this->resolveExistingFile((string)($_POST['target'] ?? ''));
        if (strtolower(pathinfo($zipPath, PATHINFO_EXTENSION)) !== 'zip') { throw new \RuntimeException('Извлекать можно только ZIP.'); }
        $targetDir = $this->resolveExistingDir((string)($_POST['extract_to'] ?? ''));
        $this->assertCanWriteIn($targetDir);
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) { throw new \RuntimeException('Не удалось открыть ZIP.'); }
        $extractDir = $targetDir . '/' . preg_replace('/[^a-zA-Z0-9_.-]+/', '_', pathinfo($zipPath, PATHINFO_FILENAME)) . '_extracted';
        @mkdir($extractDir, 0755, true);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            $trim = trim($name, '/');
            if ($trim === '' || str_starts_with($trim, '/') || preg_match('~(^|/)\.\.(/|$)~', $trim)) {
                $zip->close();
                throw new \RuntimeException('ZIP содержит небезопасный путь: ' . $name);
            }
        }
        if (!$zip->extractTo($extractDir)) { $zip->close(); throw new \RuntimeException('Не удалось распаковать ZIP.'); }
        $zip->close();
        $this->message = 'ZIP распакован в: ' . $this->shortPath($extractDir);
        $this->audit('extract', ['zip' => $this->shortPath($zipPath), 'to' => $this->shortPath($extractDir)]);
    }

    /** @return array<int,array<string,mixed>> */
    private function scanDir(string $dir, string $search = ''): array
    {
        $items = @scandir($dir) ?: [];
        $rows = [];
        foreach ($items as $name) {
            if ($name === '.' || $name === '..') { continue; }
            if ($search !== '' && mb_stripos($name, $search) === false) { continue; }
            $path = $dir . '/' . $name;
            $rel = $this->relativeFromAbs($path);
            $isDir = is_dir($path);
            $dataUri = '';
            $canInline = false;
            if (!$isDir && is_file($path) && (int)@filesize($path) <= 1024 * 1024) {
                $mime = function_exists('mime_content_type') ? (string)@mime_content_type($path) : 'application/octet-stream';
                $dataUri = 'data:' . ($mime ?: 'application/octet-stream') . ';base64,' . base64_encode((string)@file_get_contents($path));
                $canInline = true;
            }
            $rows[] = [
                'name' => $name,
                'is_dir' => $isDir,
                'protected' => $this->isProtected($rel),
                'perms' => $this->permissionString($path),
                'perms_human' => $this->permissionHuman($path),
                'owner' => $this->ownerName($path),
                'group' => $this->groupName($path),
                'size' => $isDir ? '-' : $this->humanSize((int)@filesize($path)),
                'mtime' => date('d.m.Y H:i:s', (int)@filemtime($path)),
                'data_uri' => $dataUri,
                'can_inline_download' => $canInline,
            ];
        }
        usort($rows, static function (array $a, array $b): int {
            if ($a['is_dir'] !== $b['is_dir']) { return $a['is_dir'] ? -1 : 1; }
            return strnatcasecmp((string)$a['name'], (string)$b['name']);
        });
        return $rows;
    }

    private function resolveExistingDir(string $rel): string
    {
        $path = $this->resolveExistingPath($rel === '' ? '.' : $rel);
        if (!is_dir($path)) { throw new \RuntimeException('Папка не найдена: ' . $rel); }
        return $path;
    }

    private function resolveExistingFile(string $rel): string
    {
        $path = $this->resolveExistingPath($rel);
        if (!is_file($path)) { throw new \RuntimeException('Файл не найден: ' . $rel); }
        return $path;
    }

    private function resolveExistingPath(string $rel): string
    {
        $rel = $this->cleanRel($rel);
        $path = $rel === '' || $rel === '.' ? $this->rootDir : $this->rootDir . '/' . $rel;
        $real = realpath($path);
        if (!$real) { throw new \RuntimeException('Путь не найден: ' . $rel); }
        $real = str_replace('\\', '/', $real);
        $root = $this->rootDir;
        if ($real !== $root && !str_starts_with($real, $root . '/')) { throw new \RuntimeException('Выход за пределы CMS_ROOT запрещён.'); }
        return $real;
    }

    private function cleanRel(string $rel): string
    {
        $rel = str_replace('\\', '/', trim($rel));
        $rel = preg_replace('/\0+/', '', $rel) ?? '';
        $rel = trim($rel, '/');
        $parts = [];
        foreach (explode('/', $rel) as $part) {
            if ($part === '' || $part === '.') { continue; }
            if ($part === '..') { continue; }
            $parts[] = $part;
        }
        return implode('/', $parts);
    }

    private function safeName(string $name): string
    {
        $name = trim(str_replace(['\\', '/'], '', $name));
        $name = preg_replace('/[^a-zA-Z0-9а-яА-ЯёЁ_.@\- ]+/u', '_', $name) ?? '';
        $name = trim($name, " .\t\n\r\0\x0B");
        if ($name === '' || $name === '.' || $name === '..') { throw new \RuntimeException('Некорректное имя.'); }
        return $name;
    }

    private function isProtected(string $rel): bool
    {
        $rel = trim($this->cleanRel($rel), '/');
        foreach ($this->protectedPrefixes as $prefix) {
            $prefix = trim($prefix, '/');
            if ($rel === $prefix || str_starts_with($rel . '/', $prefix . '/')) { return true; }
        }
        return false;
    }

    private function assertCanWriteIn(string $dir): void
    {
        $rel = $this->relativeFromAbs($dir);
        if ($this->isProtected($rel)) { throw new \RuntimeException('Папка защищена ядром. Запись запрещена.'); }
        if (!is_writable($dir)) { throw new \RuntimeException('Нет прав записи в папку: ' . $this->shortPath($dir)); }
    }

    private function snapshot(string $file, string $reason): void
    {
        if (!is_file($file)) { return; }
        $rel = $this->relativeFromAbs($file);
        $target = $this->dataDir . '/snapshots/' . date('Ymd_His') . '/' . str_replace('/', '__', $rel) . '.bak';
        @mkdir(dirname($target), 0755, true);
        @copy($file, $target);
        $this->audit('snapshot', ['reason' => $reason, 'source' => $rel, 'snapshot' => $this->shortPath($target)]);
    }

    private function zipDirectory(ZipArchive $zip, string $dir, string $localBase): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $path = str_replace('\\', '/', $item->getPathname());
            $local = $localBase . '/' . substr($path, strlen(str_replace('\\', '/', $dir)) + 1);
            if ($item->isDir()) { $zip->addEmptyDir($local); }
            elseif ($item->isFile()) { $zip->addFile($path, $local); }
        }
    }

    private function markdownToHtml(string $markdown): string
    {
        $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
        $lines = explode("\n", $markdown);
        $html = [];
        $paragraph = [];
        $inCode = false;
        $codeLines = [];
        $inUl = false;
        $inOl = false;

        $flushParagraph = function () use (&$html, &$paragraph): void {
            if (!$paragraph) { return; }
            $text = trim(implode(' ', $paragraph));
            if ($text !== '') { $html[] = '<p>' . $this->markdownInline($text) . '</p>'; }
            $paragraph = [];
        };
        $closeLists = function () use (&$html, &$inUl, &$inOl): void {
            if ($inUl) { $html[] = '</ul>'; $inUl = false; }
            if ($inOl) { $html[] = '</ol>'; $inOl = false; }
        };

        foreach ($lines as $line) {
            $raw = rtrim($line, "\n");
            if (preg_match('/^\s*```/', $raw)) {
                if ($inCode) {
                    $html[] = '<pre><code>' . $this->h(implode("\n", $codeLines)) . '</code></pre>';
                    $codeLines = [];
                    $inCode = false;
                } else {
                    $flushParagraph();
                    $closeLists();
                    $inCode = true;
                    $codeLines = [];
                }
                continue;
            }
            if ($inCode) { $codeLines[] = $raw; continue; }

            $trim = trim($raw);
            if ($trim === '') {
                $flushParagraph();
                $closeLists();
                continue;
            }
            if (preg_match('/^---+$/', $trim)) {
                $flushParagraph();
                $closeLists();
                $html[] = '<hr>';
                continue;
            }
            if (preg_match('/^(#{1,6})\s+(.+)$/u', $trim, $m)) {
                $flushParagraph();
                $closeLists();
                $level = min(6, strlen($m[1]));
                $html[] = '<h' . $level . '>' . $this->markdownInline($m[2]) . '</h' . $level . '>';
                continue;
            }
            if (preg_match('/^>\s*(.*)$/u', $trim, $m)) {
                $flushParagraph();
                $closeLists();
                $html[] = '<blockquote>' . $this->markdownInline($m[1]) . '</blockquote>';
                continue;
            }
            if (preg_match('/^[-*+]\s+(.+)$/u', $trim, $m)) {
                $flushParagraph();
                if ($inOl) { $html[] = '</ol>'; $inOl = false; }
                if (!$inUl) { $html[] = '<ul>'; $inUl = true; }
                $html[] = '<li>' . $this->markdownInline($m[1]) . '</li>';
                continue;
            }
            if (preg_match('/^\d+[.)]\s+(.+)$/u', $trim, $m)) {
                $flushParagraph();
                if ($inUl) { $html[] = '</ul>'; $inUl = false; }
                if (!$inOl) { $html[] = '<ol>'; $inOl = true; }
                $html[] = '<li>' . $this->markdownInline($m[1]) . '</li>';
                continue;
            }
            $paragraph[] = $trim;
        }

        if ($inCode) {
            $html[] = '<pre><code>' . $this->h(implode("\n", $codeLines)) . '</code></pre>';
        }
        $flushParagraph();
        $closeLists();

        return implode("\n", $html);
    }

    private function markdownInline(string $text): string
    {
        $escaped = $this->h($text);
        $escaped = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/__([^_]+)__/u', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/u', '<em>$1</em>', $escaped) ?? $escaped;
        $escaped = preg_replace('/(?<!_)_([^_]+)_(?!_)/u', '<em>$1</em>', $escaped) ?? $escaped;
        $escaped = preg_replace_callback('/\[([^\]]+)\]\(([^\)]+)\)/u', function (array $m): string {
            $label = $m[1];
            $href = html_entity_decode((string)$m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if (!preg_match('#^(https?://|/|\.\.?/)#i', $href)) {
                return $label;
            }
            return '<a href="' . $this->h($href) . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
        }, $escaped) ?? $escaped;
        return $escaped;
    }

    private function isEditableText(string $file): bool
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!in_array($ext, $this->editableExtensions, true)) { return false; }
        if (!is_file($file)) { return false; }
        $sample = (string)@file_get_contents($file, false, null, 0, 4096);
        return strpos($sample, "\0") === false;
    }

    private function quickPaths(): array
    {
        $paths = [
            'Корень CMS' => '',
            'Admin' => 'admin',
            'Assets' => 'assets',
            'Uploads' => 'uploads',
            'Templates' => 'templates',
            'Data' => 'data',
            'Backups' => 'data/backups',
            'Updates' => 'data/updates',
            'Logs' => 'data/logs',
            'Failover' => 'data/failover',
            'Extensions' => 'extensions/vendor',
        ];
        return array_filter($paths, fn(string $p): bool => $p === '' || is_dir($this->rootDir . '/' . $p));
    }

    private function relativeFromAbs(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim($this->rootDir, '/') . '/';
        if ($path === rtrim($this->rootDir, '/')) { return ''; }
        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }

    private function shortPath(string $path): string
    {
        $rel = $this->relativeFromAbs($path);
        return $rel === '' ? 'CMS_ROOT' : $rel;
    }

    private function parentRel(string $rel): string
    {
        $rel = trim($this->cleanRel($rel), '/');
        if ($rel === '') { return ''; }
        $parent = dirname($rel);
        return $parent === '.' ? '' : $parent;
    }

    private function csrfField(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . $this->h((string)($_SESSION['csrf_token'] ?? '')) . '">';
    }

    private function validCsrf(): bool
    {
        $token = (string)($_POST['csrf_token'] ?? '');
        return $token !== '' && hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token);
    }

    private function audit(string $action, array $context = []): void
    {
        $row = [
            'created_at' => date('Y-m-d H:i:s'),
            'action' => $action,
            'user' => (string)($_SESSION['admin_user']['username'] ?? ($_SESSION['admin_user']['name'] ?? 'admin')),
            'context' => $context,
        ];
        @file_put_contents($this->logFile, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }

    private function ensureRuntimeDirs(): void
    {
        foreach ([$this->dataDir, $this->dataDir . '/snapshots', $this->dataDir . '/trash'] as $dir) {
            if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        }
    }

    private function h(mixed $v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function u(array $override = []): string
    {
        $base = [
            'page' => 'extensions',
            'section' => 'runtime_page',
            'extension' => 'enix_commander',
            'extension_page' => 'files',
            'path' => (string)($_GET['path'] ?? ($_GET['left'] ?? ($_GET['cmd_path'] ?? ''))),
            'q' => (string)($_GET['q'] ?? ''),
            'edit' => (string)($_GET['edit'] ?? ''),
        ];
        foreach ($override as $k => $v) {
            if ($v === null) { unset($base[$k]); }
            else { $base[$k] = (string)$v; }
        }
        // В однопанельном режиме не тащим старые параметры left/right/active в новые ссылки.
        unset($base['left'], $base['right'], $base['active']);
        foreach ($base as $k => $v) { if ($v === '') { unset($base[$k]); } }
        return '?' . http_build_query($base);
    }

    private function permissionString(string $path): string
    {
        return substr(sprintf('%o', (int)@fileperms($path)), -4);
    }

    private function permissionHuman(string $path): string
    {
        $perms = (int)@fileperms($path);
        $info = is_dir($path) ? 'd' : (is_link($path) ? 'l' : '-');
        $info .= (($perms & 0x0100) ? 'r' : '-');
        $info .= (($perms & 0x0080) ? 'w' : '-');
        $info .= (($perms & 0x0040) ? 'x' : '-');
        $info .= (($perms & 0x0020) ? 'r' : '-');
        $info .= (($perms & 0x0010) ? 'w' : '-');
        $info .= (($perms & 0x0008) ? 'x' : '-');
        $info .= (($perms & 0x0004) ? 'r' : '-');
        $info .= (($perms & 0x0002) ? 'w' : '-');
        $info .= (($perms & 0x0001) ? 'x' : '-');
        return $info;
    }

    private function ownerName(string $path): string
    {
        $id = @fileowner($path);
        if ($id === false) { return '—'; }
        if (function_exists('posix_getpwuid')) {
            $row = @posix_getpwuid($id);
            if (is_array($row) && !empty($row['name'])) { return (string)$row['name']; }
        }
        return (string)$id;
    }

    private function groupName(string $path): string
    {
        $id = @filegroup($path);
        if ($id === false) { return '—'; }
        if (function_exists('posix_getgrgid')) {
            $row = @posix_getgrgid($id);
            if (is_array($row) && !empty($row['name'])) { return (string)$row['name']; }
        }
        return (string)$id;
    }

    private function humanSize(int $bytes): string
    {
        $units = ['B','KB','MB','GB','TB'];
        $size = max(0, $bytes);
        $i = 0;
        while ($size >= 1024 && $i < count($units) - 1) { $size /= 1024; $i++; }
        return ($i === 0 ? (string)$size : number_format($size, 2, ',', ' ')) . ' ' . $units[$i];
    }

    private function css(): string
    {
        return <<<'CSS'
.enix-commander{--c-blue:#0b65ff;--c-border:#e2eaf5;--c-text:#142238;--c-muted:#66758b;--c-bg:#f6f8fc;--c-ok:#16a34a;--c-red:#ef4444;display:grid;gap:16px;color:var(--c-text)}
.enix-commander *{box-sizing:border-box}.cmd-hero,.cmd-actions-card,.cmd-panel,.cmd-editor-card,.cmd-footer-card{background:#fff;border:1px solid var(--c-border);border-radius:16px;box-shadow:0 10px 26px rgba(15,23,42,.055)}
.cmd-hero{padding:20px;display:flex;justify-content:space-between;gap:16px;align-items:center;background:linear-gradient(135deg,#fff,#f3f8ff)}.cmd-kicker{display:inline-flex;background:#eaf2ff;color:#0b65ff;border-radius:999px;padding:5px 10px;font-weight:900;font-size:.78rem}.cmd-hero h2{margin:8px 0 5px;color:#0f315f;font-weight:950;font-size:1.8rem}.cmd-hero p{margin:0;color:var(--c-muted)}.cmd-hero-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}
.cmd-btn,.cmd-quick a,.cmd-row-actions a,.cmd-action button,.cmd-bulk-actions button,.cmd-menu-pop button{border:1px solid #d9e4f2;border-radius:10px;background:#fff;color:#19304d;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:9px 12px;font-weight:850;cursor:pointer}.cmd-btn.is-primary,.cmd-action button,.cmd-bulk-actions button{background:var(--c-blue);border-color:var(--c-blue);color:#fff}.cmd-btn.is-mini{padding:6px 9px;font-size:.78rem}.cmd-menu-pop button.is-danger{background:#ef4444;border-color:#ef4444;color:#fff}.cmd-alert{padding:12px 14px;border-radius:12px;background:#eef6ff;border:1px solid #cfe3ff;color:#174a8b;font-weight:800}.cmd-alert.is-ok{background:#ecfdf3;border-color:#b7f0ca;color:#176b35}.cmd-alert.is-error{background:#fff1f2;border-color:#fecdd3;color:#a21c35}.cmd-alert.is-warning{background:#fff7ed;border-color:#fed7aa;color:#9a3412}
.cmd-quick{display:flex;gap:8px;overflow:auto;padding:4px 0}.cmd-quick a{white-space:nowrap;background:#fff}.cmd-toolbar{display:flex;justify-content:space-between;gap:12px;align-items:center}.cmd-search{display:flex;gap:8px;flex:1}.cmd-search input{min-width:220px;flex:1;border:1px solid #d9e4f2;border-radius:10px;padding:10px 12px}.cmd-badges{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}.cmd-badges span{border:1px solid #e2eaf5;border-radius:999px;background:#fff;padding:7px 10px;color:var(--c-muted)}.cmd-badges b{color:var(--c-text)}
.cmd-panels{display:grid;grid-template-columns:1fr 1fr;gap:16px}.cmd-panel{overflow:hidden}.cmd-panel.is-active{outline:2px solid rgba(11,101,255,.22)}.cmd-panel-head{padding:14px 16px;border-bottom:1px solid var(--c-border);display:flex;justify-content:space-between;align-items:center;gap:10px;background:#fbfdff}.cmd-panel-head strong{display:block;font-size:1rem}.cmd-panel-head code{display:block;color:#607089;margin-top:3px;overflow-wrap:anywhere}.cmd-breadcrumbs{padding:10px 16px;display:flex;gap:6px;overflow:auto;border-bottom:1px solid var(--c-border);font-size:.86rem}.cmd-breadcrumbs a{color:#0b65ff;text-decoration:none;font-weight:850;white-space:nowrap}.cmd-table-wrap{overflow:auto}.cmd-table{width:100%;border-collapse:collapse;min-width:760px}.cmd-table th{background:#f7f9fd;color:#52627a;text-align:left;font-size:.78rem;padding:10px;border-bottom:1px solid var(--c-border)}.cmd-table td{padding:10px;border-bottom:1px solid #edf2f7;vertical-align:middle}.cmd-table tr:hover{background:#fbfdff}.cmd-name a,.cmd-name span{font-weight:900;text-decoration:none;color:#19304d}.cmd-name em{display:inline-flex;margin-left:5px;color:#9a3412;font-size:.72rem}.cmd-table small{display:block;color:#8a98ac;margin-top:2px}.cmd-row-actions{white-space:nowrap}.cmd-row-actions a{padding:6px 8px;font-size:.78rem}.cmd-row-actions details{display:inline-block;position:relative}.cmd-row-actions summary{list-style:none;cursor:pointer;border:1px solid #d9e4f2;border-radius:9px;padding:6px 8px;font-weight:850}.cmd-row-actions summary::-webkit-details-marker{display:none}.cmd-menu-pop{position:absolute;right:0;top:34px;z-index:30;background:#fff;border:1px solid #dfe7f1;border-radius:12px;padding:10px;box-shadow:0 18px 34px rgba(15,23,42,.18);display:grid;gap:9px;min-width:240px}.cmd-menu-pop form{display:grid;gap:6px}.cmd-menu-pop input,.cmd-action input,.cmd-bulk-actions input{border:1px solid #d9e4f2;border-radius:9px;padding:8px;width:100%}.cmd-empty{text-align:center;color:#66758b;padding:22px!important}.cmd-bulk-actions{display:flex;gap:8px;padding:12px;border-top:1px solid var(--c-border);background:#fbfdff}.cmd-bulk-actions input{max-width:240px}
.cmd-actions-card{padding:16px}.cmd-actions-card h3,.cmd-footer-card h3{margin:0 0 12px;color:#142238}.cmd-action-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.cmd-action{display:grid;gap:8px;border:1px solid #edf2f7;border-radius:12px;padding:12px;background:#fbfdff}.cmd-action strong{color:#24364f}.cmd-action input{background:#fff}
.cmd-editor-card{padding:16px}.cmd-card-head{display:flex;justify-content:space-between;gap:12px;align-items:center;margin-bottom:12px}.cmd-card-head h3{margin:0;color:#142238}.cmd-card-head span{display:block;color:var(--c-muted);margin-top:4px}.cmd-editor-form textarea{width:100%;min-height:360px;border:1px solid #d9e4f2;border-radius:12px;padding:12px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;line-height:1.45;background:#0f172a;color:#e5e7eb}.cmd-super{display:flex;gap:8px;margin:10px 0;color:#9a3412;font-weight:850}.cmd-form-actions{display:flex;align-items:center;gap:12px;margin-top:10px}.cmd-form-actions span{color:var(--c-muted)}
.cmd-md-reader{margin:0 0 14px;border:1px solid #dbe7f4;border-radius:14px;background:#f8fbff;overflow:hidden}.cmd-md-head{display:flex;justify-content:space-between;gap:10px;align-items:center;padding:10px 12px;background:#edf5ff;border-bottom:1px solid #dbe7f4}.cmd-md-head strong{display:block;color:#132238}.cmd-md-head span{display:block;font-size:12px;color:#64748b;margin-top:3px}.cmd-md-theme-switch{display:inline-flex;gap:4px;padding:3px;border:1px solid #dbe7f4;border-radius:999px;background:#fff;flex-shrink:0}.cmd-md-theme-btn{border:0;border-radius:999px;background:transparent;color:#52627a;font-weight:900;font-size:12px;padding:7px 10px;cursor:pointer}.cmd-md-theme-btn.is-active{background:#0b65ff;color:#fff;box-shadow:0 7px 18px rgba(11,101,255,.22)}.cmd-md-preview{padding:16px;max-height:560px;overflow:auto;background:#fff;color:#1f2937;line-height:1.65}.cmd-md-preview h1,.cmd-md-preview h2,.cmd-md-preview h3{margin:18px 0 10px;color:#111827}.cmd-md-preview h1{font-size:1.65rem;border-bottom:1px solid #e5edf7;padding-bottom:8px}.cmd-md-preview h2{font-size:1.35rem}.cmd-md-preview h3{font-size:1.12rem}.cmd-md-preview p{margin:0 0 10px}.cmd-md-preview ul,.cmd-md-preview ol{margin:0 0 12px 22px}.cmd-md-preview blockquote{margin:0 0 12px;padding:10px 12px;border-left:4px solid #93c5fd;background:#eff6ff;color:#1e3a8a;border-radius:10px}.cmd-md-preview pre{margin:0 0 12px;padding:12px;border-radius:12px;background:#0f172a;color:#e5e7eb;overflow:auto}.cmd-md-preview code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;background:#eef2ff;border-radius:6px;padding:1px 5px}.cmd-md-preview pre code{background:transparent;padding:0}.cmd-md-preview a{color:#2563eb;text-decoration:none;font-weight:800}.cmd-md-preview a:hover{text-decoration:underline}.cmd-md-preview hr{border:0;border-top:1px solid #e5edf7;margin:16px 0}.cmd-md-reader[data-md-theme="dark"]{border-color:#1e293b;background:#0f172a}.cmd-md-reader[data-md-theme="dark"] .cmd-md-head{background:#111c31;border-bottom-color:#243247}.cmd-md-reader[data-md-theme="dark"] .cmd-md-head strong{color:#f8fafc}.cmd-md-reader[data-md-theme="dark"] .cmd-md-head span{color:#94a3b8}.cmd-md-reader[data-md-theme="dark"] .cmd-md-theme-switch{background:#0b1220;border-color:#2b3a52}.cmd-md-reader[data-md-theme="dark"] .cmd-md-theme-btn{color:#94a3b8}.cmd-md-reader[data-md-theme="dark"] .cmd-md-theme-btn.is-active{background:#f7cf39;color:#2b2100;box-shadow:none}.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview{background:#0f172a;color:#e5e7eb}.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview h1,.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview h2,.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview h3{color:#f8fafc}.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview h1{border-bottom-color:#243247}.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview blockquote{background:#16233b;color:#dbeafe;border-left-color:#60a5fa}.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview code{background:#1e293b;color:#e5e7eb}.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview pre{background:#020617;color:#e5e7eb}.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview a{color:#93c5fd}.cmd-md-reader[data-md-theme="dark"] .cmd-md-preview hr{border-top-color:#243247}.cmd-md-source{margin-top:12px;border:1px solid #dbe7f4;border-radius:14px;background:#fbfdff;overflow:hidden}.cmd-md-source summary{cursor:pointer;padding:11px 13px;font-weight:900;color:#19304d;background:#f3f7fc;border-bottom:1px solid #e3ebf5}.cmd-md-source:not([open]) summary{border-bottom:0}.cmd-md-source .cmd-editor-form{padding:12px}.cmd-md-source .cmd-editor-form textarea{min-height:300px}
.cmd-footer-card{padding:16px}.cmd-security-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.cmd-security-grid div{border:1px solid #edf2f7;border-radius:12px;padding:12px;background:#fbfdff}.cmd-security-grid strong{display:block}.cmd-security-grid span{display:block;color:#66758b;margin-top:4px}.cmd-loading{opacity:.58;pointer-events:none}@media(max-width:1180px){.cmd-panels{grid-template-columns:1fr}.cmd-security-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:720px){.cmd-hero,.cmd-toolbar,.cmd-card-head{flex-direction:column;align-items:flex-start}.cmd-search{width:100%;flex-direction:column}.cmd-action-grid,.cmd-security-grid{grid-template-columns:1fr}.cmd-bulk-actions{flex-direction:column}.cmd-hero-actions{justify-content:flex-start}.cmd-panel-head{align-items:flex-start;flex-direction:column}}

/* Однопанельный компактный режим */
.enix-commander{max-width:100%;overflow-x:hidden}
.cmd-panels,.cmd-panels.is-single{grid-template-columns:1fr!important;gap:16px;min-width:0}
.cmd-panel{border-radius:18px;overflow:visible;min-width:0}
.cmd-panel .cmd-bulk{min-width:0}
.cmd-table-wrap{width:100%;max-width:100%;overflow-x:auto;overflow-y:visible;border-top:1px solid var(--c-border)}
.cmd-table{min-width:980px;table-layout:fixed}
.cmd-table th:nth-child(1),.cmd-table td:nth-child(1){width:42px;text-align:center}
.cmd-table th:nth-child(2),.cmd-table td:nth-child(2){width:34%}
.cmd-table th:nth-child(3),.cmd-table td:nth-child(3){width:105px;text-align:center}
.cmd-table th:nth-child(4),.cmd-table td:nth-child(4),.cmd-table th:nth-child(5),.cmd-table td:nth-child(5){width:96px;text-align:center}
.cmd-table th:nth-child(6),.cmd-table td:nth-child(6){width:90px;text-align:center}
.cmd-table th:nth-child(7),.cmd-table td:nth-child(7){width:130px;text-align:center}
.cmd-table th:nth-child(8),.cmd-table td:nth-child(8){width:230px;text-align:left}
.cmd-name a,.cmd-name span{display:inline-block;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:middle}
.cmd-row-actions{white-space:normal;display:flex;align-items:center;gap:6px;flex-wrap:wrap;min-width:210px}
.cmd-row-actions a,.cmd-row-actions summary{min-height:30px}
.cmd-row-actions details{position:relative}
.cmd-menu-pop{right:0;top:36px;min-width:270px;max-width:360px}
.cmd-bulk-actions{align-items:center;flex-wrap:wrap}
.cmd-bulk-actions input{max-width:300px}
@media(max-width:980px){.cmd-table{min-width:900px}.cmd-action-grid{grid-template-columns:1fr}.cmd-security-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}


/* Мобильная строка быстрых действий: три секции рядом, без растягивания вниз */
.cmd-actions-card{padding:12px 14px;margin-top:-2px}
.cmd-actions-card h3{margin-bottom:8px;font-size:.98rem}
.cmd-action-grid{grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:8px;align-items:stretch}
.cmd-action{padding:8px;gap:6px;min-width:0;align-content:start}
.cmd-action strong{font-size:.82rem;line-height:1.15;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cmd-action input{min-width:0;width:100%;height:32px;padding:6px 8px;font-size:.8rem}
.cmd-action input[type="file"]{font-size:.72rem;padding:5px 4px;line-height:1.2;background:#fff}
.cmd-action button{height:32px;padding:6px 8px;font-size:.78rem;white-space:nowrap;min-width:0}
@media(max-width:720px){
  .cmd-actions-card{padding:10px 12px;margin-top:-4px}
  .cmd-action-grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:6px;overflow:visible}
  .cmd-action{padding:7px 6px;border-radius:10px;gap:5px}
  .cmd-action strong{font-size:.74rem}
  .cmd-action input{height:30px;padding:5px 6px;font-size:.72rem;border-radius:8px}
  .cmd-action input[type="file"]{font-size:.62rem;padding:4px 2px}
  .cmd-action button{height:30px;padding:5px 6px;font-size:.7rem;border-radius:8px}
}
@media(max-width:380px){
  .cmd-action-grid{gap:5px}
  .cmd-action{padding:6px 5px}
  .cmd-action strong{font-size:.68rem}
  .cmd-action input,.cmd-action button{font-size:.66rem}
}


/* Строгое компактное меню действий */
.cmd-table{min-width:900px}
.cmd-table th:nth-child(2),.cmd-table td:nth-child(2){width:30%}
.cmd-table th:nth-child(3),.cmd-table td:nth-child(3){width:92px;text-align:center}
.cmd-table th:nth-child(4),.cmd-table td:nth-child(4),.cmd-table th:nth-child(5),.cmd-table td:nth-child(5){width:88px;text-align:center}
.cmd-table th:nth-child(6),.cmd-table td:nth-child(6){width:78px;text-align:center}
.cmd-table th:nth-child(7),.cmd-table td:nth-child(7){width:118px;text-align:center}
.cmd-table th:nth-child(8),.cmd-table td:nth-child(8){width:116px;text-align:center}
.cmd-row-actions{display:table-cell!important;white-space:nowrap!important;text-align:center!important;min-width:0!important;overflow:visible;position:relative}
.cmd-row-actions .cmd-action-menu{display:inline-block;position:relative;text-align:left}
.cmd-row-actions .cmd-action-menu>summary{height:30px;min-width:84px;padding:0 9px;border:1px solid #d8e3f0;border-radius:9px;background:#fff;color:#19304d;font-weight:900;font-size:.75rem;display:inline-flex;align-items:center;justify-content:center;gap:5px;box-shadow:0 1px 2px rgba(15,23,42,.04)}
.cmd-row-actions .cmd-action-menu>summary:hover{background:#f5f9ff;border-color:#bfd3ee}
.cmd-dots{font-size:1rem;line-height:1;font-weight:950;margin-top:-2px}
.cmd-menu-pop{right:-4px;top:36px;min-width:180px;max-width:220px;padding:6px;gap:2px;border-radius:12px;box-shadow:0 18px 38px rgba(15,23,42,.22)}
.cmd-menu-pop form{display:block;margin:0}
.cmd-menu-pop .cmd-menu-item,.cmd-menu-pop a.cmd-menu-item,.cmd-menu-pop button.cmd-menu-item{width:100%;min-height:32px;border:0;background:transparent;color:#19304d;border-radius:8px;padding:8px 9px;font-size:.8rem;font-weight:850;line-height:1.1;text-align:left;justify-content:flex-start;box-shadow:none;text-decoration:none;display:flex;align-items:center}
.cmd-menu-pop .cmd-menu-item:hover{background:#f2f7ff;color:#0b65ff}
.cmd-menu-pop .cmd-menu-item.is-danger{color:#b42318;background:transparent}
.cmd-menu-pop .cmd-menu-item.is-danger:hover{background:#fff1f2;color:#b42318}
.cmd-menu-note{display:block;padding:8px 9px;color:#9a3412;font-weight:850;font-size:.78rem}
.cmd-menu-pop input[type="hidden"]{display:none}
@media(max-width:720px){
  .cmd-table{min-width:760px}
  .cmd-table th,.cmd-table td{padding:8px 7px}
  .cmd-table th:nth-child(4),.cmd-table td:nth-child(4),.cmd-table th:nth-child(5),.cmd-table td:nth-child(5){width:72px}
  .cmd-table th:nth-child(8),.cmd-table td:nth-child(8){width:92px}
  .cmd-row-actions .cmd-action-menu>summary{min-width:72px;height:29px;font-size:.7rem;padding:0 7px}
  .cmd-menu-pop{right:-2px;min-width:176px}
}


CSS;
    }

    private function js(): string
    {
        return <<<'JS'
document.addEventListener('change', function(e){
  if(e.target && e.target.matches('[data-cmd-select-all]')){
    const panel = e.target.closest('.cmd-panel');
    if(!panel) return;
    panel.querySelectorAll('input[type="checkbox"][name="selected[]"]').forEach(function(cb){ cb.checked = e.target.checked; });
  }
});
(function(){
  const key = 'enixCommanderMarkdownTheme';
  function applyTheme(theme){
    theme = theme === 'dark' ? 'dark' : 'light';
    document.querySelectorAll('[data-cmd-md-reader]').forEach(function(reader){
      reader.setAttribute('data-md-theme', theme);
      reader.querySelectorAll('[data-cmd-md-theme]').forEach(function(btn){
        btn.classList.toggle('is-active', btn.getAttribute('data-cmd-md-theme') === theme);
      });
    });
  }
  try { applyTheme(localStorage.getItem(key) || 'light'); } catch(e) { applyTheme('light'); }
  document.addEventListener('click', function(e){
    const btn = e.target && e.target.closest ? e.target.closest('[data-cmd-md-theme]') : null;
    if(!btn) return;
    const theme = btn.getAttribute('data-cmd-md-theme') === 'dark' ? 'dark' : 'light';
    try { localStorage.setItem(key, theme); } catch(err) {}
    applyTheme(theme);
  });
})();
document.addEventListener('submit', function(e){
  const form = e.target;
  if(!form || !form.classList || !form.classList.contains('cmd-ajax-form')) return;
  const promptField = form.getAttribute('data-cmd-prompt-field');
  if(promptField){
    const label = form.getAttribute('data-cmd-prompt') || 'Введите значение';
    const def = form.getAttribute('data-cmd-prompt-default') || '';
    const value = window.prompt(label, def);
    if(value === null || String(value).trim() === '') { e.preventDefault(); return; }
    const input = form.querySelector('[name="' + promptField + '"]');
    if(input) input.value = String(value).trim();
  }
  const confirmText = form.getAttribute('data-confirm');
  if(confirmText && !window.confirm(confirmText)) { e.preventDefault(); return; }
  if(!window.fetch || form.method.toLowerCase() !== 'post') return;
  e.preventDefault();
  const shell = document.querySelector('[data-enix-commander]');
  shell && shell.classList.add('cmd-loading');
  fetch(window.location.href, {method:'POST', body:new FormData(form), credentials:'same-origin'})
    .then(function(){ window.location.reload(); })
    .catch(function(){ form.submit(); });
});
JS;
    }
}

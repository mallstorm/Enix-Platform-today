<?php
$post = $post ?? [];
$preview = $preview ?? [];

$__enixPreviewMediaResolver = static function (string $content): string {
    if ($content === '' || stripos($content, 'media:id_') === false) {
        return $content;
    }
    $root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 3);
    $uploads = rtrim($root, '/\\') . '/uploads';
    $uploadsReal = realpath($uploads);
    if (!$uploadsReal || !is_dir($uploadsReal)) {
        return preg_replace('/(?:\[|&#0*91;|&#x0*5b;|&lbrack;|&lsqb;)media:id_[a-z0-9_-]{1,128}(?:\]|&#0*93;|&#x0*5d;|&rbrack;|&rsqb;)/iu', '', $content) ?? $content;
    }
    $makeId = static function (string $relative): string {
        $relative = str_replace('\\', '/', trim($relative));
        $digits = preg_replace('/\D+/', '', sprintf('%u', crc32($relative))) ?: '0';
        return 'id_' . substr(str_pad($digits, 5, '0', STR_PAD_LEFT), -5);
    };
    $index = [];
    try {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploadsReal, FilesystemIterator::SKIP_DOTS));
        $base = strlen(rtrim(str_replace('\\', '/', $uploadsReal), '/')) + 1;
        foreach ($it as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) { continue; }
            $full = str_replace('\\', '/', $file->getPathname());
            $relative = ltrim(substr($full, $base), '/');
            if ($relative === '' || str_starts_with($relative, '.') || str_starts_with($relative, '.media_trash/') || str_starts_with($relative, 'media/_variants/')) { continue; }
            $ext = strtolower((string)$file->getExtension());
            if (in_array($ext, ['php','phtml','phar','cgi','pl','py','sh','bash','cmd','bat','exe','com','js','html','htm'], true)) { continue; }
            $index[$makeId($relative)] = ['relative' => $relative, 'ext' => $ext, 'name' => $file->getFilename()];
        }
    } catch (Throwable $e) {}
    return preg_replace_callback('/(?:\[|&#0*91;|&#x0*5b;|&lbrack;|&lsqb;)media:(id_[a-z0-9_-]{1,128})(?:\]|&#0*93;|&#x0*5d;|&rbrack;|&rsqb;)/iu', static function (array $m) use ($index): string {
        $id = strtolower((string)($m[1] ?? ''));
        $item = $index[$id] ?? null;
        if (!$item) { return ''; }
        $url = '../uploads/' . ltrim((string)$item['relative'], '/');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8');
        if (in_array((string)$item['ext'], ['jpg','jpeg','png','gif','webp','bmp','svg','tif','tiff','avif','ico'], true)) {
            return '<img src="' . $safeUrl . '" alt="' . $label . '" style="max-width:100%;height:auto;border-radius:8px;">';
        }
        return '<a href="' . $safeUrl . '" target="_blank" rel="noopener">📎 ' . $label . '</a>';
    }, $content) ?? $content;
};

$previewContent = (string)($post['full_content'] ?? '');

$galleryRaw = (string)($post['gallery'] ?? '');
if ($previewContent !== '' && $galleryRaw !== '') {
    $decoded = json_decode($galleryRaw, true);
    if (is_array($decoded)) {
        $map = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $token = trim((string)($item['token'] ?? ''));
            $path = trim((string)($item['path'] ?? ''));
            if ($token === '' || $path === '') {
                continue;
            }
            if (!\Enix\Content\EditorPlaceholderSanitizer::isSupportedToken($token)) {
                continue;
            }
            if (!preg_match('/^uploads\/posts\/[a-zA-Z0-9._-]+$/', $path)) {
                continue;
            }
            $map['[' . $token . ']'] = '<img src="../' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '" alt="" style="max-width:100%;height:auto;border-radius:8px;">';
        }
        if (!empty($map)) {
            $previewContent = strtr($previewContent, $map);
$previewContent = $__enixPreviewMediaResolver($previewContent);
        }
    }
}
$previewContent = \Enix\Content\EditorPlaceholderSanitizer::strip($previewContent);
$previewShortContent = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($post['short_content'] ?? ''));
?>

<div class="card">
    <div class="card-header">
        <h3>Предпросмотр публикации</h3>
        <span class="badge <?= !empty($preview['is_draft']) ? 'badge-warning' : 'badge-success' ?>">
            <?= !empty($preview['is_draft']) ? 'Черновик (не опубликован)' : 'Опубликовано' ?>
        </span>
    </div>
    <div class="card-body">
        <h1 style="font-size:2rem;margin-bottom:12px;line-height:1.25;">
            <?= htmlspecialchars((string)($post['title'] ?? 'Без заголовка')) ?>
        </h1>

        <div style="display:flex;gap:12px;color:#6c757d;margin-bottom:18px;flex-wrap:wrap;">
            <span>Категория: <?= htmlspecialchars((string)($preview['category_name'] ?? 'Не выбрана')) ?></span>
            <span>Дата: <?= htmlspecialchars((string)($preview['published_at'] ?? date('Y-m-d H:i:s'))) ?></span>
            <span>Статус: <?= htmlspecialchars((string)($post['status'] ?? 'draft')) ?></span>
        </div>

        <?php if (!empty($post['image'])): ?>
        <div style="margin-bottom:18px;">
            <img src="../<?= htmlspecialchars((string)$post['image']) ?>" alt="" style="max-width:100%;border-radius:10px;">
        </div>
        <?php endif; ?>

        <?php if ($previewShortContent !== ''): ?>
        <div style="font-size:1.05rem;color:#333;margin-bottom:20px;padding:14px;background:#f8f9fa;border-radius:8px;">
            <?= nl2br(htmlspecialchars($previewShortContent)) ?>
        </div>
        <?php endif; ?>

        <div style="font-size:1rem;line-height:1.7;color:#222;">
            <?= $previewContent ?>
        </div>
    </div>
</div>

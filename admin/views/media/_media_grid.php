<?php
$list = is_array($list ?? null) ? $list : [];
$h = $h ?? static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$mediaIdFallback = $mediaIdFallback ?? static function (string $relative): string {
    $digits = preg_replace('/\D+/', '', sprintf('%u', crc32($relative))) ?: '0';
    return 'id_' . substr(str_pad($digits, 5, '0', STR_PAD_LEFT), -5);
};
?>
<?php if (empty($list)): ?>
    <div class="mc-empty">Файлы не найдены.</div>
<?php else: ?>
<div class="mc-media-grid">
    <?php foreach ($list as $file):
        $isImage = (($file['category'] ?? '') === 'images') && !empty($file['preview_url']) && strtolower((string)($file['ext'] ?? '')) !== 'svg';
        $physicalName = (string)($file['name'] ?? '');
        $name = (string)($file['display_name'] ?? ($physicalName ?: ($file['name'] ?? '')));
        $relative = (string)($file['relative'] ?? '');
        $mediaId = (string)($file['media_id'] ?? ($file['id_code'] ?? ''));
        if ($mediaId === '' && $relative !== '') { $mediaId = $mediaIdFallback($relative); }
        $payload = [
            'id' => $mediaId,
            'name' => $name,
            'url' => (string)($file['url'] ?? ''),
            'download' => (string)($file['download_url'] ?? ''),
            'size' => (string)($file['size_human'] ?? ''),
            'type' => (string)($file['category_label'] ?? ''),
            'mime' => (string)($file['mime_type'] ?? ''),
            'relative' => $relative,
            'physicalName' => $physicalName,
            'preview' => (string)($file['preview_url'] ?? ''),
            'isImage' => $isImage,
        ];
        $payloadJson = htmlspecialchars((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
    ?>
        <article class="mc-media-item mc-row" data-name="<?= $h($name . ' ' . $mediaId . ' ' . $relative) ?>" data-type="<?= $h($file['category'] ?? 'other') ?>" data-used="<?= !empty($file['used']) ? '1' : '0' ?>" data-security="<?= $h($file['security_status'] ?? 'ok') ?>">
            <?php if ($isImage): ?>
                <button type="button" class="mc-media-preview mc-preview-button" onclick="mcOpenPreview(<?= $payloadJson ?>)" title="Открыть просмотр на весь экран">
                    <img src="<?= $h($file['preview_url'] ?? '') ?>" alt="<?= $h($name) ?>">
                </button>
            <?php else: ?>
                <div class="mc-media-preview" aria-hidden="true"><span class="mc-file-icon">📄</span></div>
            <?php endif; ?>
            <div class="mc-media-body">
                <div class="mc-media-name" title="<?= $h($name) ?>"><?= $h($name) ?></div>
                <div class="mc-media-meta">
                    <span class="mc-id-chip static"><?= $h($mediaId) ?></span>
                    <span><?= $h($file['category_label'] ?? '') ?> · <?= $h($file['size_human'] ?? '') ?><?= !empty($file['width']) ? ' · ' . (int)$file['width'] . '×' . (int)$file['height'] : '' ?></span>
                </div>
                <div><span class="mc-pill <?= !empty($file['used']) ? 'ok' : 'idle' ?>"><?= !empty($file['used']) ? 'Используется' : 'Не используется' ?></span> <span class="mc-pill <?= $h($file['security_status'] ?? 'ok') ?>"><?= $h($file['security_label'] ?? 'OK') ?></span></div>
                <details class="mc-tech-details"><summary>Технически</summary><div><b>Путь:</b> <code><?= $h($relative) ?></code></div><?php if (!empty($file['url'])): ?><div><b>URL:</b> <code><?= $h($file['url']) ?></code></div><?php endif; ?></details>
                <?php $one = $file; include __DIR__ . '/_media_actions.php'; ?>
            </div>
        </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

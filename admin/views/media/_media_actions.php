<?php
$one = is_array($one ?? null) ? $one : [];
$h = $h ?? static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$csrf = (string)($csrf ?? ($csrf_token ?? ''));
$url = (string)($one['url'] ?? '');
$downloadUrl = (string)($one['download_url'] ?? '');
$token = (string)($one['token'] ?? '');
$physicalName = (string)($one['name'] ?? '');
$name = (string)($one['display_name'] ?? ($physicalName ?: ($one['name'] ?? '')));
$relative = (string)($one['relative'] ?? '');
$mediaId = (string)($one['media_id'] ?? ($one['id_code'] ?? ''));
if ($mediaId === '' && $relative !== '') {
    $digits = preg_replace('/\D+/', '', sprintf('%u', crc32($relative))) ?: '0';
    $mediaId = 'id_' . substr(str_pad($digits, 5, '0', STR_PAD_LEFT), -5);
}
$typeLabel = (string)($one['category_label'] ?? ($one['mime_type'] ?? 'Файл'));
$sizeHuman = (string)($one['size_human'] ?? '');
$isImage = !empty($one['is_image']) || (($one['category'] ?? '') === 'images');
$payload = [
    'id' => $mediaId,
    'name' => $name,
    'url' => $url,
    'download' => $downloadUrl,
    'size' => $sizeHuman,
    'type' => $typeLabel,
    'mime' => (string)($one['mime_type'] ?? ''),
    'relative' => $relative,
    'physicalName' => $physicalName,
    'preview' => (string)($one['preview_url'] ?? ''),
    'isImage' => $isImage,
];
$payloadJson = htmlspecialchars((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
$replaceId = 'mc_replace_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $mediaId . '_' . substr(sha1($token), 0, 10));
$icon = static function (string $name): string {
    $common = 'width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"';
    $icons = [
        'eye' => '<svg ' . $common . '><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
        'download' => '<svg ' . $common . '><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>',
        'refresh' => '<svg ' . $common . '><path d="M21 12a9 9 0 0 1-15.5 6.2"/><path d="M3 12A9 9 0 0 1 18.5 5.8"/><path d="M18 2v4h4"/><path d="M6 22v-4H2"/></svg>',
        'trash' => '<svg ' . $common . '><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>',
    ];
    return $icons[$name] ?? '';
};
?>
<div class="mc-actions" role="group" aria-label="Действия файла <?= $h($mediaId) ?>">
    <?php if ($url !== ''): ?>
        <?php if ($isImage && !empty($one['preview_url'])): ?>
            <button type="button" class="mc-icon-btn mc-icon-open" title="Открыть просмотр" aria-label="Открыть просмотр" onclick="mcOpenPreview(<?= $payloadJson ?>)"><?= $icon('eye') ?><span class="mc-action-label">Просмотр</span></button>
        <?php else: ?>
            <a class="mc-icon-btn mc-icon-open" href="../<?= ltrim($h($url), '/') ?>" target="_blank" rel="noopener" title="Открыть" aria-label="Открыть"><?= $icon('eye') ?><span class="mc-action-label">Открыть</span></a>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($downloadUrl !== ''): ?><a class="mc-icon-btn mc-icon-download" href="<?= $h($downloadUrl) ?>" title="Скачать" aria-label="Скачать"><?= $icon('download') ?><span class="mc-action-label">Скачать</span></a><?php endif; ?>
    <?php if ($token !== ''): ?>
        <form method="post" enctype="multipart/form-data" action="?page=media&tab=library" class="mc-replace-form">
            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
            <input type="hidden" name="media_center_action" value="replace_file">
            <input type="hidden" name="media_token" value="<?= $h($token) ?>">
            <input id="<?= $h($replaceId) ?>" type="file" name="replacement_file" class="mc-replace-input" onchange="mcConfirmReplace(this)">
            <button type="button" class="mc-icon-btn mc-icon-replace" title="Заменить файл" aria-label="Заменить файл" onclick="mcOpenReplace('<?= $h($replaceId) ?>')"><?= $icon('refresh') ?><span class="mc-action-label">Замена</span></button>
        </form>
    <?php endif; ?>
    <?php if ($token !== ''): ?>
        <form method="post" action="?page=media&action=delete&id=<?= rawurlencode($token) ?>" onsubmit="return confirm('Перенести файл в корзину Media Center?');">
            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
            <button class="mc-icon-btn mc-icon-delete" title="Удалить в корзину" aria-label="Удалить в корзину"><?= $icon('trash') ?><span class="mc-action-label">Удалить</span></button>
        </form>
    <?php endif; ?>
</div>

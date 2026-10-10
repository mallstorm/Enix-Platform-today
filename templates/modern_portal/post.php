<?php
$post = is_array($post ?? null) ? $post : [];
$comments = is_array($comments ?? null) ? $comments : [];
$related = is_array($related ?? null) ? $related : [];
$prevPost = is_array($prev_post ?? null) ? $prev_post : [];
$nextPost = is_array($next_post ?? null) ? $next_post : [];
$postUrl = post_url($post);
$antiSpamQuestion = $anti_spam_question ?? null;
$commentsOpen = !empty($comments_open);
$commentsEnabled = !empty($comments_enabled);
$commentsTreeEnabled = !empty($comments_tree_enabled);
$commentsRatingEnabled = !empty($comments_rating_enabled);
$commentsRatingType = strtolower((string)($config['comments_rating_type'] ?? 'likes_dislikes'));
$commentsDynamicLoading = !empty($comments_dynamic_loading);
$commentsPagination = is_array($comments_pagination ?? null) ? $comments_pagination : null;
$commentsSubscriptionEnabled = !empty($comments_subscription_enabled);
$simpleReplyForm = !empty($config['comments_simple_reply_form']);
$user = $user ?? null;
$canQuickEditPost = !empty($can_quick_edit);
$quickEditOpen = $canQuickEditPost && (get('quick_edit') === '1');
$quickEditSaved = !empty($quick_edit_saved);
$lazyAttr = !empty($config['image_lazy_load']) ? ' loading="lazy"' : '';
$shareSelectedTextEnabled = !empty($config['news_allow_share_selected_text']);
$commentsRecaptchaEnabled = function_exists('should_use_recaptcha') && should_use_recaptcha('comments');
$commentsTurnstileEnabled = function_exists('should_use_turnstile') && should_use_turnstile('comments');
$recaptchaSiteKey = function_exists('recaptcha_site_key') ? recaptcha_site_key() : '';
$defaultCommentDateFormat = trim((string)($config['comments_date_format'] ?? 'd.m.Y H:i'));
if ($defaultCommentDateFormat === '') {
    $defaultCommentDateFormat = 'd.m.Y H:i';
}

$fullPostLayout = 'builder_article';

// Полная новость modern_portal слушает конструктор макета: внутри шаблона нет собственных боковых колонок.
// Настройки специальных режимов полной новости убраны: шаблон всегда выводит одну статью,
// компактную строку тем, строку социальных иконок, тонкую навигацию и одну строку из 4 похожих новостей.
$showPostTagsBlock = true;
$showPostShareBlock = true;
$showPostNavigationBlock = true;
$showPostRelatedBlock = true;
$related = array_slice($related, 0, 4);

$postImage = function_exists('post_image_url') ? trim((string)post_image_url($post, 'medium')) : '';
if ($postImage === '') {
    $postImage = trim((string)($post['image'] ?? $post['image_url'] ?? $post['thumbnail'] ?? $post['cover'] ?? ''));
}
if ($postImage !== '' && !preg_match('#^(https?:)?//#i', $postImage) && !str_starts_with($postImage, '/')) {
    $postImage = url($postImage);
}
$postImageAlt = trim((string)($post['title'] ?? ''));
$postPublishedAt = (string)($post['published_at'] ?? $post['created_at'] ?? 'now');
$postPublishedLabel = date((string)($config['news_date_format'] ?? 'd.m.Y H:i'), strtotime($postPublishedAt));
$postViews = number_format((int)($post['views'] ?? 0));
$postCommentsCount = (int)($post['comments_count'] ?? count($comments));
$postRating = (float)($post['rating'] ?? 0);
$postVotes = (int)($post['votes_count'] ?? 0);
$postAuthor = (string)($post['author_name'] ?? 'Редакция');
$postCategoryName = (string)($post['category_name'] ?? '');
$postCategorySlug = (string)($post['category_slug'] ?? '');
$postFullContent = trim((string)($post['full_content'] ?? ''));
if ($postFullContent === '') {
    $postFullContent = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($post['short_content'] ?? ''));
}
$postEditorContent = $postFullContent;
if (!class_exists('\Enix\Content\MediaCenterTokenRenderer')) {
    $__enixTemplateRoot = defined('ROOT_DIR') ? (string)ROOT_DIR : dirname(__DIR__, 2);
    $__enixSanitizerPath = rtrim($__enixTemplateRoot, '/\\') . '/core/Content/EditorPlaceholderSanitizer.php';
    $__enixRendererPath = rtrim($__enixTemplateRoot, '/\\') . '/core/Content/MediaCenterTokenRenderer.php';
    if (is_file($__enixSanitizerPath)) { require_once $__enixSanitizerPath; }
    if (is_file($__enixRendererPath)) { require_once $__enixRendererPath; }
}
$__enixMediaHeroFromToken = false;
if ($postImage === '' && class_exists('\Enix\Content\MediaCenterTokenRenderer')) {
    $__enixMediaScan = implode("\n", [
        $postFullContent,
        (string)($post['short_content'] ?? ''),
        (string)($post['content'] ?? ''),
        (string)($post['gallery_json'] ?? ''),
        (string)($post['media_json'] ?? ''),
    ]);
    $__enixFirstMediaImage = \Enix\Content\MediaCenterTokenRenderer::firstImageUrl($__enixMediaScan);
    if ($__enixFirstMediaImage !== '') {
        $postImage = $__enixFirstMediaImage;
        $__enixMediaHeroFromToken = true;
    }
}
if ($__enixMediaHeroFromToken && $postFullContent !== '') {
    $__enixMediaTokenInlinePattern = '(?:\[|&#0*91;|&#x0*5b;|&lbrack;|&lsqb;)media:(id_[a-z0-9_-]{1,128})(?:\]|&#0*93;|&#x0*5d;|&rbrack;|&rsqb;)';
    $postFullContent = preg_replace('/^\s*(?:<p[^>]*>\s*)?' . $__enixMediaTokenInlinePattern . '\s*(?:<\/p>)?\s*/iu', '', $postFullContent, 1) ?? $postFullContent;
}
if ($postImage !== '' && $postFullContent !== '') {
    $imageCandidates = [$postImage];
    $imagePath = (string)(parse_url($postImage, PHP_URL_PATH) ?: '');
    if ($imagePath !== '') {
        $imageCandidates[] = $imagePath;
        $imageCandidates[] = ltrim($imagePath, '/');
    }
    $imageCandidates = array_values(array_unique(array_filter($imageCandidates)));
    $isAnnouncementImage = static function (string $tag) use ($imageCandidates): bool {
        if (!preg_match('/\bsrc\s*=\s*([\"\'])(.*?)\1/iu', $tag, $match)) {
            return false;
        }
        $src = html_entity_decode(trim((string)($match[2] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return in_array($src, $imageCandidates, true);
    };
    $postFullContent = preg_replace_callback('/<a\b[^>]*>\s*(<img\b[^>]*>)\s*<\/a>/iu', static function (array $match) use ($isAnnouncementImage): string {
        return $isAnnouncementImage((string)($match[1] ?? '')) ? '' : (string)($match[0] ?? '');
    }, $postFullContent) ?? $postFullContent;
    $postFullContent = preg_replace_callback('/<img\b[^>]*>/iu', static function (array $match) use ($isAnnouncementImage): string {
        return $isAnnouncementImage((string)($match[0] ?? '')) ? '' : (string)($match[0] ?? '');
    }, $postFullContent) ?? $postFullContent;
    $postFullContent = preg_replace('/<p>\s*<\/p>/iu', '', $postFullContent) ?? $postFullContent;
}
$postTitleForContent = trim((string)($post['title'] ?? ''));
if ($postTitleForContent !== '' && $postFullContent !== '') {
    $normalizeContentHeading = static function (string $value): string {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim((string)preg_replace('/\s+/u', ' ', $value));
        return mb_strtolower($value, 'UTF-8');
    };
    $normalizedPostTitle = $normalizeContentHeading($postTitleForContent);
    $postFullContent = preg_replace_callback('/^\s*<h[1-3]\b[^>]*>.*?<\/h[1-3]>\s*/isu', static function (array $match) use ($normalizeContentHeading, $normalizedPostTitle): string {
        return $normalizeContentHeading((string)($match[0] ?? '')) === $normalizedPostTitle ? '' : (string)($match[0] ?? '');
    }, $postFullContent, 1) ?? $postFullContent;
}

$__enixRenderMediaToken = static function (string $content): string {
    if ($content === '' || stripos($content, 'media:id_') === false) { return $content; }
    $root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
    $uploads = rtrim($root, '/\\') . '/uploads';
    $uploadsReal = realpath($uploads);
    if (!$uploadsReal || !is_dir($uploadsReal)) {
        return \Enix\Content\EditorPlaceholderSanitizer::strip($content);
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
            foreach (array_unique([$makeId($relative), $makeId('uploads/' . $relative), $makeId('/uploads/' . $relative)]) as $id) {
                $index[$id] = ['relative' => $relative, 'ext' => $ext, 'name' => $file->getFilename()];
            }
        }
    } catch (Throwable $e) {}
    $content = preg_replace_callback('/(?:\[|&#0*91;|&#x0*5b;|&lbrack;|&lsqb;)media:(id_[a-z0-9_-]{1,128})(?:\]|&#0*93;|&#x0*5d;|&rbrack;|&rsqb;)/iu', static function (array $m) use ($index): string {
        $id = strtolower((string)($m[1] ?? ''));
        $item = $index[$id] ?? null;
        if (!$item) { return ''; }
        $url = url('uploads/' . ltrim((string)$item['relative'], '/'));
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8');
        if (in_array((string)$item['ext'], ['jpg','jpeg','png','gif','webp','bmp','svg','tif','tiff','avif','ico'], true)) {
            return '<img src="' . $safeUrl . '" alt="' . $label . '" class="post-inline-image post-media-center-image" data-media-id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '" style="max-width:100%;height:auto;border-radius:8px;">';
        }
        return '<a href="' . $safeUrl . '" target="_blank" rel="noopener" class="post-media-center-file">📎 ' . $label . '</a>';
    }, $content) ?? $content;
    return \Enix\Content\EditorPlaceholderSanitizer::strip($content);
};
$postFullContent = \Enix\Content\MediaCenterTokenRenderer::render($postFullContent);

$postSummarySource = (string)($post['excerpt_240'] ?? $post['short_content'] ?? '');
$postSummary = \Enix\Content\EditorPlaceholderSanitizer::plainText($postSummarySource);
if ($postSummary === '') {
    $postSummary = 'Материал опубликован в редакционной ленте и доступен для чтения и обсуждения.';
}

$postTags = [];
if (!empty($post['tags'])) {
    foreach (explode(',', (string)$post['tags']) as $tagItem) {
        $tagItem = trim($tagItem);
        if ($tagItem !== '') {
            $postTags[] = $tagItem;
        }
    }
}

$quickEditGalleryItems = [];
$rawQuickEditGallery = (string)($post['gallery'] ?? '');
if ($rawQuickEditGallery !== '') {
    $decodedGallery = json_decode($rawQuickEditGallery, true);
    if (is_array($decodedGallery)) {
        foreach ($decodedGallery as $item) {
            if (!is_array($item)) {
                continue;
            }
            $token = trim((string)($item['token'] ?? ''));
            $path = trim((string)($item['path'] ?? ''));
            if (!\Enix\Content\EditorPlaceholderSanitizer::isSupportedToken($token) || !preg_match('/^uploads\/posts\/[a-zA-Z0-9._-]+$/', $path)) {
                continue;
            }
            $quickEditGalleryItems[] = [
                'token' => $token,
                'path' => $path,
                'url' => url($path),
            ];
            if (count($quickEditGalleryItems) >= 50) {
                break;
            }
        }
    }
}
$quickEditGalleryJson = json_encode(array_map(static fn(array $item): array => [
    'token' => $item['token'],
    'path' => $item['path'],
], $quickEditGalleryItems), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$quickEditGalleryJson = $quickEditGalleryJson === false ? '[]' : $quickEditGalleryJson;

$renderComment = function (array $comment, int $depth = 1) use (&$renderComment, $commentsOpen, $commentsTreeEnabled, $commentsRatingEnabled, $commentsRatingType, $defaultCommentDateFormat): string {
    $authorName = (string)($comment['author_name'] ?? 'Гость');
    $createdLabel = (string)($comment['created_label'] ?? '');
    if ($createdLabel === '') {
        $createdAt = (string)($comment['created_at'] ?? '');
        $timestamp = strtotime($createdAt);
        $createdLabel = $timestamp !== false ? date($defaultCommentDateFormat, $timestamp) : $createdAt;
    }

    $children = is_array($comment['children'] ?? null) ? $comment['children'] : [];
    $avatarLetter = function_exists('mb_strtoupper')
        ? mb_strtoupper((string)mb_substr($authorName, 0, 1, 'UTF-8'), 'UTF-8')
        : strtoupper(substr($authorName, 0, 1));

    $replyLink = '';
    if ($commentsOpen && $commentsTreeEnabled) {
        $replyLink = '<button type="button" class="story-comment-reply" data-comment-id="' . (int)($comment['id'] ?? 0) . '" data-author="' . htmlspecialchars($authorName, ENT_QUOTES, 'UTF-8') . '">Ответить</button>';
    }

    $ratingHtml = '';
    if ($commentsRatingEnabled) {
        $ratingValue = (int)($comment['rating'] ?? 0);
        if ($commentsRatingType === 'likes') {
            $ratingHtml = '<div class="story-comment-rating story-comment-rating-likes" data-comment-id="' . (int)($comment['id'] ?? 0) . '">'
                . '<button type="button" class="story-comment-rate" data-vote="1" aria-label="Нравится">👍</button>'
                . '<span class="story-comment-rating-value">' . max(0, $ratingValue) . '</span>'
                . '</div>';
        } else {
            $ratingHtml = '<div class="story-comment-rating" data-comment-id="' . (int)($comment['id'] ?? 0) . '">'
                . '<button type="button" class="story-comment-rate" data-vote="-1" aria-label="Минус">−</button>'
                . '<span class="story-comment-rating-value">' . $ratingValue . '</span>'
                . '<button type="button" class="story-comment-rate" data-vote="1" aria-label="Плюс">+</button>'
                . '</div>';
        }
    }

    $contentHtml = $comment['content_html'] ?? nl2br(htmlspecialchars((string)($comment['content'] ?? ''), ENT_QUOTES, 'UTF-8'));

    $html = '<div class="story-comment depth-' . $depth . '" id="comment-' . (int)($comment['id'] ?? 0) . '">';
    $html .= '<div class="story-comment-avatar">' . htmlspecialchars($avatarLetter, ENT_QUOTES, 'UTF-8') . '</div>';
    $html .= '<div class="story-comment-body">';
    $html .= '<div class="story-comment-head"><strong>' . htmlspecialchars($authorName, ENT_QUOTES, 'UTF-8') . '</strong><span>' . htmlspecialchars($createdLabel, ENT_QUOTES, 'UTF-8') . '</span></div>';
    $html .= '<div class="story-comment-text">' . $contentHtml . '</div>';

    if ($replyLink !== '' || $ratingHtml !== '') {
        $html .= '<div class="story-comment-actions">' . $ratingHtml . $replyLink . '</div>';
    }

    if (!empty($children)) {
        $html .= '<div class="story-comment-children">';
        foreach ($children as $child) {
            $html .= $renderComment($child, $depth + 1);
        }
        $html .= '</div>';
    }

    $html .= '</div></div>';
    return $html;
};
?>

<style>
.story-page {
    display: grid;
    gap: 26px;
}

.story-surface,
.story-side-card,
.story-related-card,
.story-comments {
    background: rgba(255, 253, 244, .94);
    border: 1px solid rgba(126, 82, 39, .13);
    border-radius: 26px;
    box-shadow: 0 18px 42px rgba(99, 64, 33, .10);
}

.story-hero {
    display: grid;
    grid-template-columns: minmax(0, 1.4fr) minmax(300px, .72fr);
    gap: 18px;
    align-items: start;
}

.story-head {
    display: grid;
    align-content: start;
    gap: 10px;
    min-height: 0;
    padding: clamp(16px, 2vw, 24px);
}

.story-admin-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.story-kicker {
    display: inline-flex;
    align-items: center;
    width: max-content;
    min-height: 34px;
    padding: 0 14px;
    border-radius: 999px;
    background: #efe0c7;
    color: #7b4c22;
    font-size: .78rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .06em;
}

.story-quick-edit-toggle,
.story-quick-edit-submit,
.story-quick-edit-admin {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 28px;
    padding: 0 10px;
    border-radius: 999px;
    border: 1px solid rgba(126, 82, 39, .18);
    background: #111;
    color: #fff8e4;
    font-size: .74rem;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
}

.story-quick-edit-admin {
    background: #fff8eb;
    color: #5f3a1f;
}

.story-quick-edit-panel {
    display: grid;
    gap: 8px;
    padding: 10px;
    border: 1px solid rgba(126, 82, 39, .16);
    border-radius: 16px;
    background: #fff8eb;
}

.story-quick-edit-panel[hidden] {
    display: none;
}

.story-quick-edit-alert {
    padding: 10px 12px;
    border-radius: 12px;
    background: #e8f8df;
    color: #276019;
    border: 1px solid #b7df9d;
    font-size: .86rem;
    font-weight: 700;
}

.story-quick-edit-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
}

.story-quick-edit-toolbar button {
    border: 1px solid #d7c29d;
    border-radius: 999px;
    background: #fffdf7;
    color: #5f3a1f;
    min-height: 26px;
    padding: 0 8px;
    font-size: .72rem;
    font-weight: 800;
    cursor: pointer;
}

.story-quick-edit-mode {
    display: inline-flex;
    width: max-content;
    gap: 3px;
    padding: 3px;
    border-radius: 999px;
    background: #ead6b7;
}

.story-quick-edit-mode button {
    min-height: 26px;
    padding: 0 10px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: #5f3a1f;
    font-size: .72rem;
    font-weight: 800;
    cursor: pointer;
}

.story-quick-edit-mode button.is-active {
    background: #111;
    color: #fff8e4;
}

.story-quick-edit-field {
    display: grid;
    gap: 4px;
}

.story-quick-edit-field label {
    color: #5f3a1f;
    font-size: .76rem;
    font-weight: 800;
}

.story-quick-edit-field input,
.story-quick-edit-field textarea {
    width: 100%;
    border: 1px solid #d7c29d;
    border-radius: 10px;
    background: #fffdf7;
    color: #2d2117;
    padding: 8px 10px;
    font: inherit;
}

.story-quick-edit-field textarea {
    min-height: 260px;
    resize: vertical;
    font-family: Consolas, Menlo, Monaco, monospace;
    font-size: .82rem;
    line-height: 1.48;
}

.story-quick-edit-visual {
    min-height: 260px;
    overflow: auto;
    border: 1px solid #d7c29d;
    border-radius: 10px;
    background: #fffdf7;
    color: #2d2117;
    padding: 10px;
    font-size: .88rem;
    line-height: 1.52;
}

.story-quick-edit-visual:focus {
    outline: 2px solid rgba(138, 79, 25, .25);
    outline-offset: 1px;
}

.story-quick-edit-media {
    display: grid;
    gap: 8px;
    padding: 9px;
    border: 1px dashed #d7c29d;
    border-radius: 14px;
    background: #fffdf7;
}

.story-quick-edit-media-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.story-quick-edit-media-head strong {
    color: #5f3a1f;
}

.story-quick-edit-upload {
    border: 1px solid #d7c29d;
    border-radius: 999px;
    background: #fff8eb;
    color: #5f3a1f;
    min-height: 28px;
    padding: 0 10px;
    font-size: .74rem;
    font-weight: 800;
    cursor: pointer;
}

.story-quick-edit-gallery {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
    gap: 12px;
    align-items: stretch;
}

.story-quick-edit-tile {
    display: grid;
    grid-template-rows: auto auto auto;
    gap: 10px;
    align-content: start;
    padding: 10px;
    border-radius: 12px;
    background: #fff8eb;
    border: 1px solid rgba(126, 82, 39, .18);
    box-shadow: 0 1px 2px rgba(95, 58, 31, .05);
}

.story-quick-edit-tile img {
    display: block;
    width: 100%;
    aspect-ratio: 16 / 9;
    min-height: 108px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid rgba(126, 82, 39, .14);
    background: #f4ecdf;
}

.story-quick-edit-token {
    width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    padding: 8px 10px;
    border-radius: 10px;
    border: 1px solid rgba(39, 96, 25, .18);
    background: #f7fbf3;
    color: #276019;
    font-size: .74rem;
    font-weight: 800;
    box-sizing: border-box;
}

.story-quick-edit-tile-actions {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
    align-items: stretch;
}

.story-quick-edit-tile-actions button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    min-height: 34px;
    padding: 0 8px;
    border: 1px solid #d7c29d;
    border-radius: 10px;
    background: #fffdf7;
    color: #5f3a1f;
    font-size: .74rem;
    font-weight: 800;
    text-align: center;
    line-height: 1.15;
    cursor: pointer;
    box-sizing: border-box;
}

.story-quick-edit-tile-actions button:hover,
.story-quick-edit-upload:hover {
    background: #fff3dc;
}

@media (max-width: 640px) {
    .story-quick-edit-gallery {
        grid-template-columns: 1fr;
    }

    .story-quick-edit-tile-actions {
        grid-template-columns: 1fr;
    }
}

.story-quick-edit-status {
    color: #735841;
    font-size: .76rem;
    font-weight: 700;
}

.story-quick-edit-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    align-items: center;
}


.story-hero--content-only {
    grid-template-columns: minmax(0, 1fr);
}

.story-meta-rating {
    color: #1f5fbf;
    font-weight: 800;
}

.story-side--post-tools .story-side-card {
    padding: 16px;
}

.story-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin: 4px 0 6px;
    color: #94745b;
    font-size: .86rem;
}

.story-meta a {
    color: #8a4f19;
}

.story-head h1 {
    margin: 0;
    color: #2d2117;
    font-size: clamp(1.35rem, 2vw, 2rem);
    line-height: 1.2;
    letter-spacing: 0;
}

.story-article {
    display: grid;
    gap: 22px;
}

.story-article-head {
    display: grid;
    gap: 12px;
    padding-bottom: 18px;
    border-bottom: 1px solid rgba(126, 82, 39, .13);
}

.story-article-head h1 {
    margin: 0;
    color: #2d2117;
    font-size: clamp(1.8rem, 2.8vw, 3rem);
    line-height: 1.16;
    letter-spacing: 0;
}

.story-cover-inline {
    margin: 0;
    border-radius: 20px;
    box-shadow: none;
}

.story-cover-inline img {
    max-height: 460px;
    border-radius: 20px;
}

.story-content {
    min-width: 0;
    font-size: .94rem;
    line-height: 1.62;
}

.story-content > :first-child {
    margin-top: 0;
}

.story-content > :last-child {
    margin-bottom: 0;
}

.story-content p,
.story-content div,
.story-content li {
    font-size: inherit !important;
    line-height: 1.62 !important;
}

.story-content p,
.story-content .article__block,
.story-content > div {
    margin-top: 0 !important;
    margin-bottom: .78em !important;
}

.story-page > .story-cover:not(.story-cover-inline),
.story-page > .story-grid {
    display: none;
}

.story-side {
    display: grid;
    gap: 14px;
}

.story-side-card {
    padding: 18px;
}

.story-side-card h3 {
    margin: 0 0 12px;
    font-size: 1rem;
    color: #3d281a;
}

.story-cover {
    overflow: hidden;
    border-radius: 30px;
    background: #d8b98f;
    box-shadow: 0 20px 48px rgba(99, 64, 33, .12);
}

.story-cover img {
    display: block;
    width: 100%;
    max-height: 620px;
    object-fit: cover;
    border-radius: 30px;
}

.story-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(280px, .82fr);
    gap: 24px;
    align-items: start;
}

.story-body {
    padding: clamp(24px, 3vw, 42px);
    font-size: 1rem;
    line-height: 1.78;
    color: #3f3125;
}

.story-body > :first-child {
    margin-top: 0;
}

.story-body > :last-child {
    margin-bottom: 0;
}

.story-body p {
    margin: 0 0 1.15em;
}

.story-body img {
    max-width: 100%;
    height: auto;
    border-radius: 14px;
}

.story-body h2,
.story-body h3,
.story-body h4 {
    color: #2d2117;
    line-height: 1.24;
    margin-top: 1.7em;
}

.story-facts {
    display: grid;
    gap: 10px;
    padding: 0;
    margin: 0;
}

.story-facts li {
    list-style: none;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    color: #735841;
    font-size: .92rem;
}

.story-facts strong {
    color: #2d2117;
}

.story-tags {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.story-tag {
    display: inline-flex;
    align-items: center;
    min-height: 32px;
    padding: 0 11px;
    border-radius: 999px;
    background: #ead6b7;
    color: #643817;
    font-size: .82rem;
    font-weight: 800;
}

.story-share {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.story-share a,
.story-nav a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding: 0 16px;
    border-radius: 999px;
    background: #fff8eb;
    color: #5f3a1f;
    font-weight: 700;
    border: 1px solid rgba(126, 82, 39, .13);
}

.story-nav {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.story-related {
    display: grid;
    gap: 16px;
}

.story-related h2,
.story-comments h2 {
    margin: 0;
    color: #2d2117;
}

.story-related-grid {
    display: grid;
    grid-template-columns: repeat(var(--story-related-columns, 3), minmax(0, 1fr));
    gap: 18px;
}

.story-related-card {
    display: block;
    overflow: hidden;
    color: inherit;
    text-decoration: none;
}

.story-related-card img,
.story-related-placeholder {
    display: block;
    width: 100%;
    height: 172px;
    object-fit: cover;
    background: linear-gradient(135deg, rgba(255, 255, 255, .20), transparent), linear-gradient(135deg, #cfaa76, #986b3e);
}

.story-related-body {
    padding: 16px;
}

.story-related-body h3 {
    margin: 0 0 8px;
    color: #3d281a;
    line-height: 1.3;
}

.story-related-body span {
    color: #94745b;
    font-size: .86rem;
}

.story-comments {
    padding: 24px;
}

.story-comments-intro {
    color: #735841;
    margin: 8px 0 0;
}

.story-comment-form {
    display: grid;
    gap: 16px;
    margin-top: 18px;
    margin-bottom: 26px;
    padding: 20px;
    border-radius: 18px;
    background: #fff8eb;
    border: 1px solid rgba(126, 82, 39, .12);
}

.story-comment-grid {
    display: grid;
    gap: 14px;
}

.story-comment-field {
    display: grid;
    gap: 6px;
}

.story-comment-field label,
.story-comment-grid label,
.story-antispam label {
    font-weight: 600;
    color: #3d281a;
}

.story-comment-form input[type="text"],
.story-comment-form input[type="email"],
.story-comment-form textarea {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #e5d2b3;
    border-radius: 12px;
    background: #fffdf7;
}

.story-comment-form textarea {
    resize: vertical;
    min-height: 118px;
}

.story-comment-checkbox {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #735841;
}

.story-comment-submit {
    width: max-content;
    min-height: 42px;
    padding: 0 20px;
    border: 0;
    border-radius: 999px;
    background: #111;
    color: #fff8e4;
    font-weight: 700;
    cursor: pointer;
}

.story-reply-indicator {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 12px;
    background: #f6e6c8;
    color: #5f3a1f;
}

.story-reply-indicator button {
    border: 0;
    background: none;
    color: inherit;
    font-weight: 700;
    cursor: pointer;
}

.story-antispam {
    display: grid;
    gap: 8px;
    padding: 14px;
    border-radius: 12px;
    background: #fff4dd;
    border: 1px solid #ead6b7;
}

.story-comments-empty {
    text-align: center;
    color: #94745b;
    padding: 20px 0;
}

.story-comment {
    display: flex;
    gap: 14px;
    padding: 18px 0;
    border-bottom: 1px solid #ead6b7;
}

.story-comment:last-child {
    border-bottom: 0;
}

.story-comment-avatar {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: #111;
    color: #fff8e4;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    flex: 0 0 48px;
}

.story-comment-body {
    flex: 1;
    min-width: 0;
}

.story-comment-head {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: flex-start;
    margin-bottom: 10px;
    flex-wrap: wrap;
}

.story-comment-head span {
    color: #94745b;
    font-size: .83rem;
}

.story-comment-text {
    line-height: 1.68;
    color: #3f3125;
}

.story-comment-actions {
    margin-top: 10px;
    display: flex;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
}

.story-comment-reply {
    border: 0;
    background: none;
    color: #8a4f19;
    cursor: pointer;
    padding: 0;
    font-size: .9rem;
}

.story-comment-rating {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 4px 10px;
    border: 1px solid #ead6b7;
    border-radius: 999px;
    background: #fff8eb;
}

.story-comment-rate {
    border: 0;
    background: #ead6b7;
    color: #643817;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    cursor: pointer;
    font-size: 18px;
    line-height: 1;
}

.story-comment-rating-value {
    min-width: 24px;
    text-align: center;
    font-weight: 700;
    color: #2d2117;
}

.story-comment-children {
    margin-top: 16px;
    padding-left: 20px;
    border-left: 2px solid #ead6b7;
}

.story-comments-pagination {
    display: flex;
    justify-content: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 22px;
}

.story-comments-pagination .comments-pagination-label {
    padding: 8px 12px;
    color: #94745b;
}

.story-comments-loading {
    padding: 18px 0;
    color: #94745b;
    text-align: center;
}

.selected-text-share {
    position: fixed;
    left: 50%;
    bottom: 18px;
    transform: translateX(-50%);
    z-index: 1200;
    padding: 12px 14px;
    background: #111;
    color: #fff8e4;
    border-radius: 12px;
    box-shadow: 0 16px 36px rgba(15, 23, 42, .28);
    max-width: min(92vw, 680px);
}

.selected-text-share__label {
    font-size: 13px;
    color: #f2d59a;
    margin-bottom: 8px;
}

.selected-text-share__preview {
    font-size: 14px;
    line-height: 1.45;
    margin-bottom: 10px;
    max-height: 72px;
    overflow: hidden;
}

.selected-text-share__actions {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.selected-text-share__actions a {
    color: #f2c66d;
}

.selected-text-share__actions button {
    margin-left: auto;
    border: 0;
    background: #1e293b;
    color: #fff;
    padding: 6px 10px;
    border-radius: 8px;
    cursor: pointer;
}

@media (max-width: 1180px) {
    .story-hero,
    .story-grid,
    .story-related-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 760px) {
    .story-head,
    .story-body,
    .story-side-card,
    .story-comments {
        padding: 18px;
    }

    .story-comment-grid {
        grid-template-columns: 1fr !important;
    }

    .story-comment {
        gap: 10px;
    }

    .story-comment-avatar {
        width: 40px;
        height: 40px;
        flex-basis: 40px;
    }

    .story-comment-children {
        padding-left: 14px;
    }
}
</style>



<style>
/* Enix Platform 2.3.44 — Modern Portal: full post must obey layout-builder width.
   Если в контексте post у конструктора одна колонка {content}, статья занимает всю ширину этой колонки.
   Если конструктор добавит вторую колонку, статья сжимается естественно шириной своей колонки. */
body.theme-modern_portal .layout-column-main .story-page,
body.theme-modern_portal .layout-column-main .story-hero,
body.theme-modern_portal .layout-column-main .story-hero--content-only,
body.theme-modern_portal .layout-column-main .story-surface.story-head {
    width: 100% !important;
    max-width: none !important;
    min-width: 0 !important;
}

body.theme-modern_portal .layout-column-main .story-surface.story-head {
    display: grid !important;
    box-sizing: border-box !important;
}

body.theme-modern_portal .layout-column-main .story-head h1,
body.theme-modern_portal .layout-column-main .story-summary,
body.theme-modern_portal .layout-column-main .story-content {
    width: 100% !important;
    max-width: none !important;
}

body.theme-modern_portal .layout-column-main .story-main-image,
body.theme-modern_portal .layout-column-main .story-main-image img,
body.theme-modern_portal .layout-column-main .story-main-image--placeholder {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    box-sizing: border-box !important;
}

body.theme-modern_portal .layout-column-main .story-main-image--placeholder {
    min-height: clamp(180px, 28vw, 360px) !important;
    display: grid !important;
    place-items: center !important;
    background: linear-gradient(135deg, #e8f3ff 0%, #cfe3fb 100%) !important;
}

body.theme-modern_portal .layout-column-main .story-main-image img {
    height: auto !important;
    object-fit: cover !important;
}

body.theme-modern_portal .layout-column-main .story-related,
body.theme-modern_portal .layout-column-main .story-comments {
    width: 100% !important;
    max-width: none !important;
}
</style>

<article class="story-page story-post-layout-<?= htmlspecialchars($fullPostLayout, ENT_QUOTES, 'UTF-8') ?>">
    <section class="story-hero story-hero--content-only">
        <div class="story-surface story-head">
            <div class="story-admin-row">
                <div class="story-kicker">Материал</div>
                <?php if ($canQuickEditPost): ?>
                    <button type="button" class="story-quick-edit-toggle" data-quick-edit-toggle>Правка</button>
                <?php endif; ?>
            </div>
            <div class="story-meta">
                <span><?= htmlspecialchars($postPublishedLabel) ?></span>
                <?php if ($postCategoryName !== ''): ?>
                    <a href="<?= htmlspecialchars(category_url($postCategorySlug)) ?>"><?= htmlspecialchars($postCategoryName) ?></a>
                <?php endif; ?>
                <span><?= htmlspecialchars($postAuthor) ?></span>
                <span class="story-meta-rating">★ <?= number_format($postRating, 1) ?> / 5</span>
                <span><?= $postViews ?> просмотров</span>
            </div>
            <h1 data-story-title><?= htmlspecialchars((string)($post['title'] ?? 'Без названия')) ?></h1>
            <p class="story-summary"><?= htmlspecialchars($postSummary) ?></p>
            <?php if ($quickEditSaved): ?>
                <div class="story-quick-edit-alert">Новость сохранена.</div>
            <?php endif; ?>
            <?php if ($canQuickEditPost): ?>
                <form
                    class="story-quick-edit-panel"
                    id="quick-edit"
                    method="post"
                    action="<?= htmlspecialchars(url('post/' . (int)($post['id'] ?? 0) . '/quick-edit')) ?>"
                    data-quick-edit-form
                    data-upload-url="<?= htmlspecialchars(url('post/' . (int)($post['id'] ?? 0) . '/quick-upload')) ?>"
                    <?= $quickEditOpen ? '' : 'hidden' ?>
                >
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="gallery_json" id="quick-edit-gallery-json" value="<?= htmlspecialchars($quickEditGalleryJson) ?>">
                    <div class="story-quick-edit-toolbar" aria-label="Форматирование">
                        <button type="button" data-cmd="bold">B</button>
                        <button type="button" data-cmd="italic">I</button>
                        <button type="button" data-cmd="underline">U</button>
                        <button type="button" data-cmd="strike">S</button>
                        <button type="button" data-cmd="h2">H2</button>
                        <button type="button" data-cmd="h3">H3</button>
                        <button type="button" data-cmd="paragraph">P</button>
                        <button type="button" data-cmd="quote">Quote</button>
                        <button type="button" data-cmd="code">Code</button>
                        <button type="button" data-cmd="pre">Pre</button>
                        <button type="button" data-cmd="ul">UL</button>
                        <button type="button" data-cmd="ol">OL</button>
                        <button type="button" data-cmd="link">Link</button>
                        <button type="button" data-cmd="unlink">Unlink</button>
                        <button type="button" data-cmd="image">Image</button>
                        <button type="button" data-cmd="hr">HR</button>
                        <button type="button" data-cmd="left">Left</button>
                        <button type="button" data-cmd="center">Center</button>
                        <button type="button" data-cmd="right">Right</button>
                        <button type="button" data-cmd="sub">Sub</button>
                        <button type="button" data-cmd="sup">Sup</button>
                        <button type="button" data-cmd="spoiler">Spoiler</button>
                        <button type="button" data-cmd="color">Color</button>
                        <button type="button" data-cmd="table">Table</button>
                    </div>
                    <div class="story-quick-edit-mode" aria-label="Режим редактора">
                        <button type="button" class="is-active" data-editor-mode="visual">Visual</button>
                        <button type="button" data-editor-mode="source">HTML</button>
                    </div>
                    <div class="story-quick-edit-field">
                        <label for="quick-edit-title">Заголовок</label>
                        <input id="quick-edit-title" name="title" value="<?= htmlspecialchars((string)($post['title'] ?? '')) ?>" required>
                    </div>
                    <div class="story-quick-edit-field">
                        <label for="quick-edit-content">Полный текст новости</label>
                        <div id="quick-edit-visual" class="story-quick-edit-visual" contenteditable="true"></div>
                        <textarea id="quick-edit-content" name="full_content" hidden><?= htmlspecialchars($postEditorContent) ?></textarea>
                    </div>
                    <div class="story-quick-edit-media">
                        <div class="story-quick-edit-media-head">
                            <strong>Медиа публикации</strong>
                            <button type="button" class="story-quick-edit-upload" data-media-upload>Добавить изображение</button>
                        </div>
                        <input type="file" accept="image/*" multiple data-media-input hidden>
                        <div class="story-quick-edit-gallery" data-media-gallery>
                            <?php foreach ($quickEditGalleryItems as $item): ?>
                                <div class="story-quick-edit-tile" data-token="<?= htmlspecialchars((string)$item['token']) ?>" data-path="<?= htmlspecialchars((string)$item['path']) ?>">
                                    <img src="<?= htmlspecialchars((string)$item['url']) ?>" alt="">
                                    <button type="button" class="story-quick-edit-token" data-copy-token title="Нажмите, чтобы скопировать токен">[<?= htmlspecialchars((string)$item['token']) ?>]</button>
                                    <div class="story-quick-edit-tile-actions">
                                        <button type="button" data-insert-token>Вставить</button>
                                        <button type="button" data-delete-token>Удалить</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="story-quick-edit-status" data-quick-edit-status></div>
                    </div>
                    <div class="story-quick-edit-actions">
                        <button type="submit" class="story-quick-edit-submit">Сохранить здесь</button>
                        <a class="story-quick-edit-admin" href="<?= htmlspecialchars(url('admin/?page=posts&action=edit&id=' . (int)($post['id'] ?? 0))) ?>">Открыть в админке</a>
                    </div>
                </form>
            <?php endif; ?>
            <?php if ($postImage !== ''): ?>
                <figure class="story-main-image">
                    <img src="<?= htmlspecialchars($postImage) ?>" alt="<?= htmlspecialchars($postImageAlt) ?>"<?= $lazyAttr ?>>
                </figure>
            <?php endif; ?>

            <div class="story-content" data-story-content>
                <?= $postFullContent ?>
            </div>

            <?php if ($showPostTagsBlock && !empty($postTags)): ?>
                <div class="story-inline-tools story-inline-tags" aria-label="Темы материала">
                    <span class="story-inline-title">Темы:</span>
                    <div class="story-tags">
                        <?php foreach ($postTags as $tag): ?>
                            <a href="<?= htmlspecialchars(tag_url($tag)) ?>" class="story-tag"><?= htmlspecialchars($tag) ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($showPostShareBlock): ?>
                <div class="story-inline-tools story-share-line" aria-label="Поделиться">
                    <span class="story-inline-title">Поделиться:</span>
                    <div class="story-share">
                        <a href="https://vk.com/share.php?url=<?= urlencode($postUrl) ?>" target="_blank" rel="nofollow noopener">VK</a>
                        <a href="https://t.me/share/url?url=<?= urlencode($postUrl) ?>&text=<?= urlencode((string)($post['title'] ?? '')) ?>" target="_blank" rel="nofollow noopener">Telegram</a>
                        <a href="https://twitter.com/intent/tweet?url=<?= urlencode($postUrl) ?>&text=<?= urlencode((string)($post['title'] ?? '')) ?>" target="_blank" rel="nofollow noopener">X</a>
                        <a href="https://connect.ok.ru/offer?url=<?= urlencode($postUrl) ?>" target="_blank" rel="nofollow noopener">OK</a>
                        <a href="https://api.whatsapp.com/send?text=<?= urlencode((string)($post['title'] ?? '') . ' ' . $postUrl) ?>" target="_blank" rel="nofollow noopener">WhatsApp</a>
                        <button type="button" class="story-share-copy" data-story-copy-url="<?= htmlspecialchars($postUrl, ENT_QUOTES, 'UTF-8') ?>">Instagram</button>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($showPostNavigationBlock && (!empty($prevPost) || !empty($nextPost))): ?>
                <nav class="story-inline-tools story-nav-line" aria-label="Навигация по публикациям">
                    <?php if (!empty($prevPost)): ?>
                        <a href="<?= htmlspecialchars(post_url($prevPost)) ?>">← Предыдущая</a>
                    <?php endif; ?>
                    <?php if (!empty($nextPost)): ?>
                        <a href="<?= htmlspecialchars(post_url($nextPost)) ?>">Следующая →</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($showPostRelatedBlock && !empty($related)): ?>
        <section class="story-related story-related--compact-row">
            <h2>Похожие новости</h2>
            <div class="story-related-grid" style="--story-related-columns: 4;">
                <?php foreach ($related as $item): ?>
                    <?php $itemImage = function_exists('post_image_url') ? post_image_url((array)$item, 'medium') : (string)($item['image'] ?? ''); ?>
                    <a class="story-related-card" href="<?= htmlspecialchars(post_url((array)$item)) ?>">
                        <?php if ($itemImage !== ''): ?>
                            <img src="<?= htmlspecialchars($itemImage) ?>" alt="<?= htmlspecialchars((string)($item['title'] ?? '')) ?>">
                        <?php else: ?>
                            <span class="story-related-placeholder"></span>
                        <?php endif; ?>
                        <div class="story-related-body">
                            <h3><?= htmlspecialchars((string)($item['title'] ?? 'Без названия')) ?></h3>
                            <span><?= htmlspecialchars(date((string)($config['news_date_format'] ?? 'd.m.Y'), strtotime((string)($item['published_at'] ?? $item['created_at'] ?? 'now')))) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($commentsEnabled): ?>
        <section class="story-comments" id="comments">
            <h2>Комментарии</h2>
            <p class="story-comments-intro">Обсуждение материала и ответы читателей.</p>

            <?php if ($commentsOpen): ?>
                <form class="story-comment-form" method="post" action="<?= htmlspecialchars($postUrl . '/comment') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="post_id" value="<?= (int)($post['id'] ?? 0) ?>">
                    <input type="hidden" name="parent_id" id="comment-parent-id" value="0">

                    <?php if (empty($user)): ?>
                        <div class="story-comment-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));">
                            <div class="story-comment-field">
                                <label>Имя *</label>
                                <input type="text" name="author_name" required>
                            </div>
                            <div class="story-comment-field">
                                <label>Email *</label>
                                <input type="email" name="author_email" required>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div id="comment-reply-indicator" class="story-reply-indicator" style="display:none;">
                        <span id="comment-reply-text"></span>
                        <button type="button" onclick="resetReply()">Отмена</button>
                    </div>

                    <div class="story-comment-field">
                        <label><?= $simpleReplyForm ? 'Текст ответа *' : 'Комментарий *' ?></label>
                        <textarea name="content" rows="<?= $simpleReplyForm ? '3' : '4' ?>" required placeholder="<?= $simpleReplyForm ? 'Напишите короткий ответ...' : '' ?>"></textarea>
                    </div>

                    <?php if ($commentsSubscriptionEnabled): ?>
                        <label class="story-comment-checkbox">
                            <input type="checkbox" name="subscribe_to_replies" value="1">
                            <span>Подписаться на новые ответы к публикации</span>
                        </label>
                    <?php endif; ?>

                    <?php if (!empty($antiSpamQuestion) && empty($user)): ?>
                        <input type="hidden" name="anti_spam_question_id" value="<?= (int)($antiSpamQuestion['id'] ?? 0) ?>">
                        <div class="story-antispam">
                            <label>Антиспам-вопрос *</label>
                            <div><?= htmlspecialchars((string)($antiSpamQuestion['question'] ?? '')) ?></div>
                            <input type="text" name="anti_spam_answer" required placeholder="Введите ответ">
                        </div>
                    <?php endif; ?>

                    <?php if ($commentsTurnstileEnabled && empty($user)): ?>
                        <div class="story-comment-field">
                            <?= turnstile_field('comments') ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($commentsRecaptchaEnabled && $recaptchaSiteKey !== '' && empty($user)): ?>
                        <div class="story-comment-field">
                            <div class="g-recaptcha" data-sitekey="<?= htmlspecialchars($recaptchaSiteKey) ?>"></div>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="story-comment-submit"><?= $simpleReplyForm ? 'Отправить ответ' : 'Отправить комментарий' ?></button>
                </form>
            <?php endif; ?>

            <p class="story-comments-empty"<?= empty($comments) ? '' : ' style="display:none;"' ?>>Пока нет комментариев.</p>
            <div
                class="comments-list"
                id="comments-list"
                data-post-comments-url="<?= htmlspecialchars(rtrim($postUrl, '/') . '/comments') ?>"
                data-dynamic-loading="<?= $commentsDynamicLoading ? '1' : '0' ?>"
                data-rating-enabled="<?= $commentsRatingEnabled ? '1' : '0' ?>"
            >
                <?php foreach ($comments as $comment): ?>
                    <?= $renderComment($comment, (int)($comment['depth'] ?? 1)) ?>
                <?php endforeach; ?>
            </div>

            <div id="comments-pagination" class="story-comments-pagination" style="display:<?= (!empty($commentsPagination) && (int)($commentsPagination['total_pages'] ?? 1) > 1) ? 'flex' : 'none' ?>;">
                <?php if (!empty($commentsPagination) && (int)($commentsPagination['total_pages'] ?? 1) > 1): ?>
                    <?php if (!empty($commentsPagination['has_prev'])): ?>
                        <a href="<?= htmlspecialchars(comments_page_url($post, (int)$commentsPagination['current'] - 1)) ?>" class="story-tag" data-comments-page="<?= (int)$commentsPagination['current'] - 1 ?>">Назад</a>
                    <?php endif; ?>
                    <span class="comments-pagination-label">Страница <?= (int)$commentsPagination['current'] ?> из <?= (int)$commentsPagination['total_pages'] ?></span>
                    <?php if (!empty($commentsPagination['has_next'])): ?>
                        <a href="<?= htmlspecialchars(comments_page_url($post, (int)$commentsPagination['current'] + 1)) ?>" class="story-tag" data-comments-page="<?= (int)$commentsPagination['current'] + 1 ?>">Дальше</a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($shareSelectedTextEnabled): ?>
        <div id="selected-text-share" class="selected-text-share" style="display:none;">
            <div class="selected-text-share__label">Поделиться выделенным фрагментом</div>
            <div id="selected-text-share-preview" class="selected-text-share__preview"></div>
            <div class="selected-text-share__actions">
                <a id="selected-share-vk" href="#" target="_blank" rel="nofollow noopener">VK</a>
                <a id="selected-share-tg" href="#" target="_blank" rel="nofollow noopener">Telegram</a>
                <a id="selected-share-x" href="#" target="_blank" rel="nofollow noopener">X</a>
                <button type="button" id="selected-text-share-close">Скрыть</button>
            </div>
        </div>
    <?php endif; ?>
</article>

<script>
(function () {
    var toggle = document.querySelector('[data-quick-edit-toggle]');
    var panel = document.getElementById('quick-edit');
    var textarea = document.getElementById('quick-edit-content');
    var visual = document.getElementById('quick-edit-visual');
    var titleInput = document.getElementById('quick-edit-title');
    var galleryInput = document.getElementById('quick-edit-gallery-json');
    var galleryNode = panel ? panel.querySelector('[data-media-gallery]') : null;
    var mediaInput = panel ? panel.querySelector('[data-media-input]') : null;
    var uploadButton = panel ? panel.querySelector('[data-media-upload]') : null;
    var statusNode = panel ? panel.querySelector('[data-quick-edit-status]') : null;
    var storyContent = document.querySelector('[data-story-content]');
    var storyTitle = document.querySelector('[data-story-title]');
    var csrfToken = <?= json_encode((string)($csrf_token ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var editorMode = 'visual';

    function setStatus(message, isError) {
        if (!statusNode) return;
        statusNode.textContent = message || '';
        statusNode.style.color = isError ? '#b91c1c' : '#276019';
    }

    function syncVisualFromSource() {
        if (visual && textarea) {
            visual.innerHTML = textarea.value || '';
        }
    }

    function syncSourceFromVisual() {
        if (visual && textarea) {
            textarea.value = visual.innerHTML || '';
        }
    }

    function setEditorMode(mode) {
        editorMode = mode === 'source' ? 'source' : 'visual';
        if (!visual || !textarea || !panel) return;
        if (editorMode === 'visual') {
            syncVisualFromSource();
            visual.hidden = false;
            textarea.hidden = true;
            visual.focus();
        } else {
            syncSourceFromVisual();
            visual.hidden = true;
            textarea.hidden = false;
            textarea.focus();
        }
        panel.querySelectorAll('[data-editor-mode]').forEach(function (button) {
            button.classList.toggle('is-active', button.getAttribute('data-editor-mode') === editorMode);
        });
    }

    function insertIntoSource(text) {
        if (!textarea) return;
        var start = textarea.selectionStart || 0;
        var end = textarea.selectionEnd || 0;
        textarea.value = textarea.value.substring(0, start) + text + textarea.value.substring(end);
        textarea.focus();
        textarea.setSelectionRange(start + text.length, start + text.length);
    }

    function insertIntoVisual(html) {
        if (!visual) return;
        visual.focus();
        document.execCommand('insertHTML', false, html);
    }

    function insertToken(token) {
        var text = '[' + token + ']';
        if (editorMode === 'visual') {
            insertIntoVisual(text);
            syncSourceFromVisual();
        } else {
            insertIntoSource(text);
        }
    }

    function selectedSourceText() {
        if (!textarea) return '';
        var start = textarea.selectionStart || 0;
        var end = textarea.selectionEnd || 0;
        return textarea.value.substring(start, end);
    }

    function replaceSourceSelection(next) {
        if (!textarea) return;
        var start = textarea.selectionStart || 0;
        var end = textarea.selectionEnd || 0;
        textarea.value = textarea.value.substring(0, start) + next + textarea.value.substring(end);
        textarea.focus();
        textarea.setSelectionRange(start + next.length, start + next.length);
    }

    function wrapSource(before, after, fallback) {
        var selected = selectedSourceText() || fallback || '';
        replaceSourceSelection(before + selected + after);
    }

    function sourceCommand(command) {
        switch (command) {
            case 'bold': wrapSource('<strong>', '</strong>'); break;
            case 'italic': wrapSource('<em>', '</em>'); break;
            case 'underline': wrapSource('<u>', '</u>'); break;
            case 'strike': wrapSource('<s>', '</s>'); break;
            case 'h2': wrapSource('<h2>', '</h2>', 'Заголовок'); break;
            case 'h3': wrapSource('<h3>', '</h3>', 'Подзаголовок'); break;
            case 'paragraph': wrapSource('<p>', '</p>', 'Текст'); break;
            case 'quote': wrapSource('<blockquote>', '</blockquote>', 'Цитата'); break;
            case 'code': wrapSource('<code>', '</code>', 'code'); break;
            case 'pre': wrapSource('<pre><code>', '</code></pre>', 'code'); break;
            case 'ul': replaceSourceSelection('<ul>\n<li>Пункт</li>\n</ul>'); break;
            case 'ol': replaceSourceSelection('<ol>\n<li>Пункт</li>\n</ol>'); break;
            case 'link': {
                var href = window.prompt('URL ссылки', 'https://');
                if (href) wrapSource('<a href="' + escapeHtml(href) + '">', '</a>', href);
                break;
            }
            case 'unlink': {
                var selected = selectedSourceText();
                replaceSourceSelection(selected.replace(/<\/?a\b[^>]*>/gi, ''));
                break;
            }
            case 'image':
                if (uploadButton) uploadButton.click();
                break;
            case 'hr': replaceSourceSelection('<hr>'); break;
            case 'left': wrapSource('<div style="text-align:left">', '</div>'); break;
            case 'center': wrapSource('<div style="text-align:center">', '</div>'); break;
            case 'right': wrapSource('<div style="text-align:right">', '</div>'); break;
            case 'sub': wrapSource('<sub>', '</sub>'); break;
            case 'sup': wrapSource('<sup>', '</sup>'); break;
            case 'spoiler': wrapSource('<details><summary>Спойлер</summary>', '</details>', 'Скрытый текст'); break;
            case 'color': {
                var color = window.prompt('Цвет текста', '#1f5fbf');
                if (color) wrapSource('<span style="color:' + escapeHtml(color) + '">', '</span>');
                break;
            }
            case 'table':
                replaceSourceSelection('<table><tbody><tr><td>Ячейка</td><td>Ячейка</td></tr></tbody></table>');
                break;
        }
    }

    function visualCommand(command) {
        switch (command) {
            case 'bold': document.execCommand('bold', false); break;
            case 'italic': document.execCommand('italic', false); break;
            case 'underline': document.execCommand('underline', false); break;
            case 'strike': document.execCommand('strikeThrough', false); break;
            case 'h2': document.execCommand('formatBlock', false, 'h2'); break;
            case 'h3': document.execCommand('formatBlock', false, 'h3'); break;
            case 'paragraph': document.execCommand('formatBlock', false, 'p'); break;
            case 'quote': document.execCommand('formatBlock', false, 'blockquote'); break;
            case 'code': insertIntoVisual('<code>' + (window.getSelection ? escapeHtml(String(window.getSelection())) : 'code') + '</code>'); break;
            case 'pre': insertIntoVisual('<pre><code>code</code></pre>'); break;
            case 'ul': document.execCommand('insertUnorderedList', false); break;
            case 'ol': document.execCommand('insertOrderedList', false); break;
            case 'link': {
                var href = window.prompt('URL ссылки', 'https://');
                if (href) document.execCommand('createLink', false, href);
                break;
            }
            case 'unlink': document.execCommand('unlink', false); break;
            case 'image':
                if (uploadButton) uploadButton.click();
                break;
            case 'hr': document.execCommand('insertHorizontalRule', false); break;
            case 'left': document.execCommand('justifyLeft', false); break;
            case 'center': document.execCommand('justifyCenter', false); break;
            case 'right': document.execCommand('justifyRight', false); break;
            case 'sub': document.execCommand('subscript', false); break;
            case 'sup': document.execCommand('superscript', false); break;
            case 'spoiler': insertIntoVisual('<details><summary>Спойлер</summary><p>Скрытый текст</p></details>'); break;
            case 'color': {
                var color = window.prompt('Цвет текста', '#1f5fbf');
                if (color) document.execCommand('foreColor', false, color);
                break;
            }
            case 'table':
                insertIntoVisual('<table><tbody><tr><td>Ячейка</td><td>Ячейка</td></tr></tbody></table>');
                break;
        }
        syncSourceFromVisual();
    }

    function removeGalleryItem(token, tile) {
        if (!token) return;
        var items = readGallery().filter(function (row) { return row && row.token !== token; });
        writeGallery(items);
        if (textarea) {
            textarea.value = textarea.value.split('[' + token + ']').join('');
        }
        if (visual) {
            syncVisualFromSource();
        }
        if (tile && tile.parentNode) {
            tile.parentNode.removeChild(tile);
        }
        setStatus('Изображение удалено. Сохраните новость, чтобы закрепить изменение.', false);
    }

    function readGallery() {
        if (!galleryInput || !galleryInput.value) return [];
        try {
            var parsed = JSON.parse(galleryInput.value);
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function writeGallery(items) {
        if (galleryInput) {
            galleryInput.value = JSON.stringify(items || []);
        }
    }

    function addGalleryItem(item) {
        if (!item || !item.token || !item.path) return;
        var items = readGallery().filter(function (row) { return row && row.token !== item.token; });
        items.push({token: item.token, path: item.path});
        writeGallery(items);
        renderTile(item);
    }

    function renderTile(item) {
        if (!galleryNode) return;
        var tile = document.createElement('div');
        tile.className = 'story-quick-edit-tile';
        tile.dataset.token = item.token;
        tile.dataset.path = item.path;
        tile.innerHTML = '<img src="' + escapeHtml(item.url || item.path) + '" alt="">'
            + '<button type="button" class="story-quick-edit-token" data-copy-token title="Нажмите, чтобы скопировать токен">[' + escapeHtml(item.token) + ']</button>'
            + '<div class="story-quick-edit-tile-actions">'
            + '<button type="button" data-insert-token>Вставить</button>'
            + '<button type="button" data-delete-token>Удалить</button>'
            + '</div>';
        galleryNode.appendChild(tile);
    }

    if (toggle && panel) {
        toggle.addEventListener('click', function () {
            panel.hidden = !panel.hidden;
            if (!panel.hidden) {
                panel.scrollIntoView({behavior: 'smooth', block: 'start'});
                setEditorMode(editorMode);
            }
        });
    }

    if (textarea && visual) {
        syncVisualFromSource();
    }

    if (panel) {
        panel.querySelectorAll('[data-editor-mode]').forEach(function (button) {
            button.addEventListener('click', function () {
                setEditorMode(button.getAttribute('data-editor-mode') || 'visual');
            });
        });
    }

    if (panel && textarea) {
        panel.querySelectorAll('.story-quick-edit-toolbar button').forEach(function (button) {
            button.addEventListener('click', function () {
                var command = button.getAttribute('data-cmd') || '';
                if (!command) return;
                if (editorMode === 'visual') visualCommand(command);
                else sourceCommand(command);
            });
        });
    }

    if (galleryNode) {
        galleryNode.addEventListener('click', function (event) {
            var tile = event.target.closest('.story-quick-edit-tile');
            if (!tile) return;
            var token = tile.dataset.token || '';
            if (event.target.closest('[data-insert-token]')) {
                insertToken(token);
            }
            if (event.target.closest('[data-copy-token]')) {
                var text = '[' + token + ']';
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function () { setStatus('Токен скопирован', false); });
                } else {
                    setStatus(text, false);
                }
            }
            if (event.target.closest('[data-delete-token]')) {
                if (window.confirm('Удалить это изображение из публикации?')) {
                    removeGalleryItem(token, tile);
                }
            }
        });
        galleryNode.addEventListener('input', function (event) {
        });
    }

    if (uploadButton && mediaInput && panel) {
        uploadButton.addEventListener('click', function () {
            mediaInput.click();
        });
        mediaInput.addEventListener('change', function () {
            var files = Array.prototype.slice.call(mediaInput.files || []);
            if (!files.length) return;
            setStatus('Загрузка изображений...', false);
            Promise.all(files.map(function (file) {
                var data = new FormData();
                data.append('_token', csrfToken);
                data.append('media', file);
                return fetch(panel.getAttribute('data-upload-url') || '', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-Token': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: data
                }).then(function (response) { return response.json(); });
            })).then(function (rows) {
                var uploaded = 0;
                rows.forEach(function (row) {
                    if (row && row.success) {
                        addGalleryItem(row);
                        insertToken(row.token);
                        uploaded++;
                    } else if (row && row.error) {
                        setStatus(row.error, true);
                    }
                });
                if (uploaded > 0) {
                    setStatus('Загружено: ' + uploaded + '. Токены вставлены в текст.', false);
                }
                mediaInput.value = '';
            }).catch(function () {
                setStatus('Ошибка загрузки изображений', true);
            });
        });
    }

    if (panel) {
        panel.addEventListener('submit', function (event) {
            event.preventDefault();
            if (editorMode === 'visual') {
                syncSourceFromVisual();
            }
            setStatus('Сохранение...', false);
            var data = new FormData(panel);
            fetch(panel.action, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: data
            }).then(function (response) {
                return response.json().then(function (payload) {
                    if (!response.ok || !payload.success) {
                        throw new Error((payload && payload.error) ? payload.error : 'Ошибка сохранения');
                    }
                    return payload;
                });
            }).then(function (payload) {
                if (storyTitle && payload.title) {
                    storyTitle.textContent = payload.title;
                }
                if (storyContent && typeof payload.content_html === 'string') {
                    storyContent.innerHTML = payload.content_html;
                }
                if (titleInput && payload.title) {
                    titleInput.value = payload.title;
                }
                if (galleryInput && typeof payload.gallery_json === 'string') {
                    galleryInput.value = payload.gallery_json || '[]';
                }
                setStatus(payload.message || 'Новость сохранена', false);
            }).catch(function (error) {
                setStatus(error.message || 'Ошибка сохранения', true);
            });
        });
    }
})();

function ratePost(postId, rating) {
    fetch('<?= rtrim((string)($config['site_url'] ?? '/'), '/') ?>/api/rate', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({post_id: postId, rating: rating})
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'Ошибка');
        }
    })
    .catch(function () {
        alert('Ошибка');
    });
}

function resetReply() {
    var parentInput = document.getElementById('comment-parent-id');
    var indicator = document.getElementById('comment-reply-indicator');
    var text = document.getElementById('comment-reply-text');
    if (parentInput) parentInput.value = '0';
    if (indicator) indicator.style.display = 'none';
    if (text) text.textContent = '';
}

var commentCsrfToken = <?= json_encode((string)($csrf_token ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function bindReplyButtons(root) {
    (root || document).querySelectorAll('.story-comment-reply').forEach(function (button) {
        if (button.dataset.boundReply === '1') {
            return;
        }
        button.dataset.boundReply = '1';
        button.addEventListener('click', function () {
            var commentId = this.getAttribute('data-comment-id') || '0';
            var author = this.getAttribute('data-author') || 'комментарию';
            var parentInput = document.getElementById('comment-parent-id');
            var indicator = document.getElementById('comment-reply-indicator');
            var text = document.getElementById('comment-reply-text');
            var textarea = document.querySelector('textarea[name="content"]');
            if (parentInput) parentInput.value = commentId;
            if (indicator) indicator.style.display = 'flex';
            if (text) text.textContent = 'Ответ для: ' + author;
            if (textarea) {
                textarea.focus();
                textarea.scrollIntoView({behavior: 'smooth', block: 'center'});
            }
        });
    });
}

function bindCommentVoteButtons(root) {
    (root || document).querySelectorAll('.story-comment-rate').forEach(function (button) {
        if (button.dataset.boundVote === '1') {
            return;
        }
        button.dataset.boundVote = '1';
        button.addEventListener('click', function () {
            var rating = this.closest('.story-comment-rating');
            if (!rating) {
                return;
            }
            fetch('<?= rtrim((string)($config['site_url'] ?? '/'), '/') ?>/comment/rate', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': commentCsrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    comment_id: parseInt(rating.getAttribute('data-comment-id') || '0', 10),
                    vote: parseInt(this.getAttribute('data-vote') || '0', 10)
                })
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || !data.success) {
                    alert((data && (data.error || data.message)) ? (data.error || data.message) : 'Не удалось учесть голос');
                    return;
                }
                var valueNode = rating.querySelector('.story-comment-rating-value');
                if (valueNode) {
                    valueNode.textContent = String(data.rating || 0);
                }
            })
            .catch(function () {
                alert('Ошибка сети при голосовании');
            });
        });
    });
}

function escapeHtml(value) {
    return String(value || '').replace(/[&<>"']/g, function (char) {
        return ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', '\'': '&#039;'})[char] || char;
    });
}

function buildCommentsPageUrl(postUrl, page) {
    var safePage = Math.max(1, parseInt(page || 1, 10));
    var url = new URL(postUrl, window.location.origin);
    if (safePage <= 1) {
        url.searchParams.delete('comments_page');
    } else {
        url.searchParams.set('comments_page', String(safePage));
    }
    url.hash = 'comments';
    return url.pathname + url.search + url.hash;
}

function renderCommentNode(comment, depth, options) {
    var authorName = String((comment && comment.author_name) || 'Гость');
    var createdLabel = String((comment && comment.created_label) || '');
    var contentHtml = String((comment && comment.content_html) || '');
    var rating = parseInt((comment && comment.rating) || 0, 10);
    var id = parseInt((comment && comment.id) || 0, 10);
    var children = Array.isArray(comment && comment.children) ? comment.children : [];
    var avatarLetter = authorName ? authorName.charAt(0).toUpperCase() : '?';
    var actions = '';

    if (options.ratingEnabled) {
        if (options.ratingType === 'likes') {
            actions += '<div class="story-comment-rating story-comment-rating-likes" data-comment-id="' + id + '">'
                + '<button type="button" class="story-comment-rate" data-vote="1" aria-label="Нравится">👍</button>'
                + '<span class="story-comment-rating-value">' + Math.max(0, rating) + '</span>'
                + '</div>';
        } else {
            actions += '<div class="story-comment-rating" data-comment-id="' + id + '">'
                + '<button type="button" class="story-comment-rate" data-vote="-1" aria-label="Минус">−</button>'
                + '<span class="story-comment-rating-value">' + rating + '</span>'
                + '<button type="button" class="story-comment-rate" data-vote="1" aria-label="Плюс">+</button>'
                + '</div>';
        }
    }
    if (options.commentsOpen && options.treeEnabled) {
        actions += '<button type="button" class="story-comment-reply" data-comment-id="' + id + '" data-author="' + escapeHtml(authorName) + '">Ответить</button>';
    }

    var html = '<div class="story-comment depth-' + depth + '" id="comment-' + id + '">'
        + '<div class="story-comment-avatar">' + escapeHtml(avatarLetter) + '</div>'
        + '<div class="story-comment-body">'
        + '<div class="story-comment-head"><strong>' + escapeHtml(authorName) + '</strong><span>' + escapeHtml(createdLabel) + '</span></div>'
        + '<div class="story-comment-text">' + contentHtml + '</div>';

    if (actions !== '') {
        html += '<div class="story-comment-actions">' + actions + '</div>';
    }
    if (children.length) {
        html += '<div class="story-comment-children">';
        children.forEach(function (child) {
            html += renderCommentNode(child, depth + 1, options);
        });
        html += '</div>';
    }

    html += '</div></div>';
    return html;
}

function renderCommentsPagination(container, pagination, postUrl) {
    if (!container) return;
    if (!pagination || parseInt(pagination.total_pages || 1, 10) <= 1) {
        container.style.display = 'none';
        container.innerHTML = '';
        return;
    }

    var current = parseInt(pagination.current || 1, 10);
    var total = parseInt(pagination.total_pages || 1, 10);
    var html = '';
    if (pagination.has_prev) {
        html += '<a href="' + escapeHtml(buildCommentsPageUrl(postUrl, current - 1)) + '" class="story-tag" data-comments-page="' + (current - 1) + '">Назад</a>';
    }
    html += '<span class="comments-pagination-label">Страница ' + current + ' из ' + total + '</span>';
    if (pagination.has_next) {
        html += '<a href="' + escapeHtml(buildCommentsPageUrl(postUrl, current + 1)) + '" class="story-tag" data-comments-page="' + (current + 1) + '">Дальше</a>';
    }

    container.style.display = 'flex';
    container.innerHTML = html;
}

function initDynamicComments() {
    var list = document.getElementById('comments-list');
    if (!list || list.getAttribute('data-dynamic-loading') !== '1') {
        return;
    }

    var pagination = document.getElementById('comments-pagination');
    var emptyState = document.querySelector('.story-comments-empty');
    var endpoint = list.getAttribute('data-post-comments-url') || '';
    var params = new URLSearchParams(window.location.search);
    var page = parseInt(params.get('comments_page') || '1', 10);
    var options = {
        treeEnabled: <?= $commentsTreeEnabled ? 'true' : 'false' ?>,
        ratingEnabled: list.getAttribute('data-rating-enabled') === '1',
        ratingType: <?= json_encode($commentsRatingType, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        commentsOpen: <?= $commentsOpen ? 'true' : 'false' ?>,
        postUrl: <?= json_encode($postUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
    };

    function loadComments(targetPage) {
        list.innerHTML = '<div class="story-comments-loading">Загрузка комментариев...</div>';
        fetch(endpoint + '?comments_page=' + encodeURIComponent(String(targetPage || 1)), {
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        })
        .then(function (response) { return response.json(); })
        .then(function (data) {
            if (!data || !data.success) {
                throw new Error((data && data.error) ? data.error : 'Ошибка загрузки комментариев');
            }
            var comments = Array.isArray(data.comments) ? data.comments : [];
            if (!comments.length) {
                list.innerHTML = '';
                if (emptyState) emptyState.style.display = 'block';
            } else {
                if (emptyState) emptyState.style.display = 'none';
                list.innerHTML = comments.map(function (comment) {
                    return renderCommentNode(comment, parseInt(comment.depth || 1, 10), options);
                }).join('');
                bindReplyButtons(list);
                bindCommentVoteButtons(list);
            }
            renderCommentsPagination(pagination, data.pagination || null, options.postUrl);
            if ((data.pagination && data.pagination.current) > 1) {
                params.set('comments_page', String(data.pagination.current));
            } else {
                params.delete('comments_page');
            }
            var nextUrl = window.location.pathname + (params.toString() ? ('?' + params.toString()) : '') + '#comments';
            window.history.replaceState({}, '', nextUrl);
        })
        .catch(function () {
            list.innerHTML = '';
            if (emptyState) emptyState.style.display = 'block';
        });
    }

    if (pagination) {
        pagination.addEventListener('click', function (event) {
            var link = event.target.closest('[data-comments-page]');
            if (!link) return;
            event.preventDefault();
            var targetPage = parseInt(link.getAttribute('data-comments-page') || '1', 10);
            if (targetPage > 0) loadComments(targetPage);
        });
    }

    loadComments(page > 0 ? page : 1);
}

bindReplyButtons(document);
bindCommentVoteButtons(document);
initDynamicComments();

document.querySelectorAll('[data-story-copy-url]').forEach(function (button) {
    button.addEventListener('click', function () {
        var value = button.getAttribute('data-story-copy-url') || window.location.href;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(function () {
                button.textContent = 'Ссылка скопирована';
                window.setTimeout(function () { button.textContent = 'Instagram'; }, 1800);
            });
        } else {
            window.prompt('Скопируйте ссылку', value);
        }
    });
});

<?php if ($shareSelectedTextEnabled): ?>
(function () {
    var widget = document.getElementById('selected-text-share');
    var preview = document.getElementById('selected-text-share-preview');
    var closeButton = document.getElementById('selected-text-share-close');
    var vkLink = document.getElementById('selected-share-vk');
    var tgLink = document.getElementById('selected-share-tg');
    var xLink = document.getElementById('selected-share-x');
    var articleUrl = <?= json_encode($postUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    if (!widget || !preview || !vkLink || !tgLink || !xLink) return;

    function hideSelectedTextWidget() {
        widget.style.display = 'none';
    }

    function updateSelectedTextWidget() {
        var selection = window.getSelection ? String(window.getSelection()) : '';
        selection = selection.replace(/\s+/g, ' ').trim();
        if (!selection || selection.length < 8) {
            hideSelectedTextWidget();
            return;
        }
        if (selection.length > 240) {
            selection = selection.substring(0, 237) + '...';
        }
        preview.textContent = '«' + selection + '»';
        var text = selection + ' — ' + <?= json_encode((string)($post['title'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        vkLink.href = 'https://vk.com/share.php?url=' + encodeURIComponent(articleUrl) + '&comment=' + encodeURIComponent(text);
        tgLink.href = 'https://t.me/share/url?url=' + encodeURIComponent(articleUrl) + '&text=' + encodeURIComponent(text);
        xLink.href = 'https://twitter.com/intent/tweet?url=' + encodeURIComponent(articleUrl) + '&text=' + encodeURIComponent(text);
        widget.style.display = 'block';
    }

    document.addEventListener('mouseup', function () { window.setTimeout(updateSelectedTextWidget, 0); });
    document.addEventListener('keyup', function (event) {
        if (event.key === 'Escape') {
            hideSelectedTextWidget();
            return;
        }
        window.setTimeout(updateSelectedTextWidget, 0);
    });
    closeButton.addEventListener('click', hideSelectedTextWidget);
})();
<?php endif; ?>
</script>
<?php if ($commentsRecaptchaEnabled && $recaptchaSiteKey !== '' && empty($user)): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>


<style>
/* compact related news cards in full post */
.story-related {
    gap: 10px !important;
}

.story-related h2 {
    font-size: 1.05rem !important;
    line-height: 1.25 !important;
}

.story-related-grid {
    grid-template-columns: repeat(var(--story-related-columns, 3), minmax(0, 1fr)) !important;
    gap: 10px !important;
}

.story-related-card {
    border-radius: 13px !important;
    box-shadow: 0 8px 18px rgba(99, 64, 33, .07) !important;
}

.story-related-card img,
.story-related-placeholder {
    height: 86px !important;
}

.story-related-body {
    padding: 8px 10px 10px !important;
}

.story-related-body h3 {
    margin: 0 0 5px !important;
    font-size: .82rem !important;
    line-height: 1.25 !important;
    font-weight: 700 !important;
}

.story-related-body span {
    font-size: .72rem !important;
}

@media (max-width: 1180px) {
    .story-related-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }
}

@media (max-width: 520px) {
    .story-related-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }

    .story-related-card img,
    .story-related-placeholder {
        height: 72px !important;
    }

    .story-related-body h3 {
        font-size: .76rem !important;
    }
}
</style>


<style>
/* Enix Platform 2.3.42 — Modern Portal: constructor-aware full post cleanup */
.story-page,
.story-page * {
    box-sizing: border-box;
}

.story-page {
    gap: 16px !important;
}

.story-page .story-surface,
.story-page .story-related-card,
.story-page .story-comments {
    background: rgba(255,255,255,.94) !important;
    border: 1px solid rgba(35, 101, 191, .12) !important;
    box-shadow: 0 16px 40px rgba(25, 91, 174, .09) !important;
}

.story-page .story-side,
.story-page .story-side-card,
.story-page .story-facts {
    display: none !important;
}

.story-hero,
.story-hero--content-only {
    display: block !important;
    grid-template-columns: minmax(0,1fr) !important;
}

.story-head {
    padding: clamp(14px, 3vw, 24px) !important;
    gap: 10px !important;
}

.story-admin-row {
    margin-bottom: 2px !important;
}

.story-kicker {
    min-height: 26px !important;
    padding: 0 10px !important;
    background: #dbeafe !important;
    color: #1d4f9a !important;
    font-size: .66rem !important;
    letter-spacing: .04em !important;
}

.story-quick-edit-toggle,
.story-quick-edit-submit {
    min-height: 30px !important;
    padding: 0 12px !important;
    background: linear-gradient(135deg,#2b73d9,#1f5fbf) !important;
    border: 0 !important;
    color: #fff !important;
    box-shadow: 0 8px 18px rgba(31,95,191,.18) !important;
}

.story-quick-edit-admin {
    min-height: 30px !important;
    padding: 0 12px !important;
    background: #f7fbff !important;
    border: 1px solid #bfdbfe !important;
    color: #1f5fbf !important;
}

.story-meta {
    align-items: center !important;
    gap: 6px !important;
    margin: 0 0 2px !important;
    color: #355786 !important;
    font-size: .68rem !important;
    line-height: 1.25 !important;
}

.story-meta span,
.story-meta a {
    display: inline-flex !important;
    align-items: center !important;
    min-height: 22px !important;
    padding: 0 8px !important;
    border-radius: 999px !important;
    background: #eff6ff !important;
    color: #1e5a9e !important;
    text-decoration: none !important;
    font-weight: 700 !important;
}

.story-meta .story-meta-rating {
    background: #eef7ff !important;
    color: #1f5fbf !important;
}

.story-head h1 {
    max-width: 920px !important;
    margin: 2px 0 0 !important;
    color: #061a3a !important;
    font-size: clamp(1.22rem, 3.8vw, 1.75rem) !important;
    line-height: 1.14 !important;
    letter-spacing: -.025em !important;
}

.story-summary {
    max-width: 860px !important;
    margin: 0 !important;
    color: #486387 !important;
    font-size: .82rem !important;
    line-height: 1.58 !important;
}

.story-main-image {
    margin: 10px 0 12px !important;
    border-radius: 18px !important;
    overflow: hidden !important;
}

.story-main-image img,
.story-main-image--placeholder {
    border-radius: 18px !important;
    max-height: 360px !important;
}

.story-content {
    color: #13243d !important;
    font-size: .88rem !important;
    line-height: 1.66 !important;
}

.story-content h1,
.story-content h2,
.story-content h3 {
    color: #061a3a !important;
}

.story-inline-tools {
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
    flex-wrap: wrap !important;
    margin-top: 12px !important;
    padding-top: 10px !important;
    border-top: 1px solid rgba(35,101,191,.10) !important;
    color: #486387 !important;
    font-size: .78rem !important;
}

.story-inline-title {
    color: #264568 !important;
    font-weight: 800 !important;
}

.story-tags {
    display: flex !important;
    flex-wrap: wrap !important;
    gap: 6px !important;
}

.story-tag {
    min-height: 26px !important;
    padding: 0 9px !important;
    background: #eff6ff !important;
    border: 1px solid #dbeafe !important;
    color: #1f5fbf !important;
    font-size: .72rem !important;
    font-weight: 800 !important;
    text-decoration: none !important;
}

.story-share {
    display: flex !important;
    align-items: center !important;
    flex-wrap: wrap !important;
    gap: 6px !important;
}

.story-share a,
.story-share-copy,
.story-nav-line a {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    min-height: 28px !important;
    padding: 0 10px !important;
    border-radius: 999px !important;
    border: 1px solid #dbeafe !important;
    background: #f7fbff !important;
    color: #1f5fbf !important;
    font-size: .72rem !important;
    font-weight: 800 !important;
    text-decoration: none !important;
    cursor: pointer !important;
}

.story-share a:hover,
.story-share-copy:hover,
.story-nav-line a:hover {
    background: #e8f2ff !important;
}

.story-nav-line {
    justify-content: flex-start !important;
}

.story-related--compact-row {
    gap: 10px !important;
}

.story-related--compact-row h2 {
    margin: 0 !important;
    color: #061a3a !important;
    font-size: .98rem !important;
}

.story-related--compact-row .story-related-grid {
    display: grid !important;
    grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
    gap: 10px !important;
}

.story-related--compact-row .story-related-card {
    border-radius: 15px !important;
    overflow: hidden !important;
    text-decoration: none !important;
    color: inherit !important;
}

.story-related--compact-row .story-related-card img,
.story-related--compact-row .story-related-placeholder {
    height: auto !important;
    aspect-ratio: 1 / 1 !important;
    object-fit: cover !important;
    background: linear-gradient(135deg,#eaf3ff,#cfe4ff) !important;
}

.story-related--compact-row .story-related-body {
    padding: 8px !important;
}

.story-related--compact-row .story-related-body h3 {
    display: -webkit-box !important;
    -webkit-line-clamp: 2 !important;
    -webkit-box-orient: vertical !important;
    overflow: hidden !important;
    min-height: 2.35em !important;
    margin: 0 0 4px !important;
    color: #061a3a !important;
    font-size: .74rem !important;
    line-height: 1.2 !important;
}

.story-related--compact-row .story-related-body span {
    color: #6a7f9d !important;
    font-size: .66rem !important;
}

.story-quick-edit-panel {
    background: #f8fbff !important;
    border: 1px solid #dbeafe !important;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.8) !important;
}

.story-quick-edit-toolbar button,
.story-quick-edit-mode button,
.story-quick-edit-tile-actions button,
.story-quick-edit-upload {
    border-color: #dbeafe !important;
    background: #fff !important;
    color: #1d4f9a !important;
}

.story-quick-edit-mode {
    background: #eaf3ff !important;
}

.story-quick-edit-mode button.is-active {
    background: #1f5fbf !important;
    color: #fff !important;
}

.story-quick-edit-field label,
.story-quick-edit-media-head strong {
    color: #173b68 !important;
}

.story-quick-edit-field input,
.story-quick-edit-field textarea,
.story-quick-edit-visual {
    border-color: #dbeafe !important;
    background: #fff !important;
    color: #10233f !important;
}

.story-quick-edit-media,
.story-quick-edit-tile {
    border-color: #dbeafe !important;
    background: #f8fbff !important;
}

.story-comments {
    background: rgba(255,255,255,.94) !important;
}

@media (max-width: 760px) {
    .story-head {
        padding: 14px !important;
    }
    .story-admin-row {
        align-items: center !important;
    }
    .story-head h1 {
        font-size: 1.35rem !important;
    }
    .story-meta {
        gap: 5px !important;
        font-size: .64rem !important;
    }
    .story-meta span,
    .story-meta a {
        min-height: 20px !important;
        padding: 0 7px !important;
    }
    .story-related--compact-row .story-related-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }
}
</style>

<style>
/* Enix Platform 2.3.43 — финальная нормализация медиа-карточек быстрой правки modern_portal. */
.story-quick-edit-media {
    margin-top: 12px !important;
    padding: 14px !important;
    border: 1px solid #d8e8ff !important;
    border-radius: 20px !important;
    background: linear-gradient(180deg, #f8fbff 0%, #eef6ff 100%) !important;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.9) !important;
}

.story-quick-edit-media-head {
    align-items: center !important;
    margin-bottom: 2px !important;
}

.story-quick-edit-media-head strong {
    color: #0d3568 !important;
    font-size: .96rem !important;
    font-weight: 900 !important;
}

.story-quick-edit-upload {
    min-height: 34px !important;
    padding: 0 14px !important;
    border: 1px solid #cfe2ff !important;
    border-radius: 999px !important;
    background: #fff !important;
    color: #1f5fbf !important;
    font-size: .78rem !important;
    font-weight: 900 !important;
    box-shadow: 0 8px 20px rgba(31,95,191,.08) !important;
}

.story-quick-edit-upload:hover {
    background: #eaf3ff !important;
    border-color: #a9ccff !important;
}

.story-quick-edit-gallery {
    display: grid !important;
    grid-template-columns: repeat(auto-fill, minmax(180px, 220px)) !important;
    gap: 14px !important;
    align-items: start !important;
}

.story-quick-edit-tile {
    display: grid !important;
    grid-template-rows: auto auto auto !important;
    gap: 10px !important;
    padding: 10px !important;
    border: 1px solid #d8e8ff !important;
    border-radius: 18px !important;
    background: #fff !important;
    box-shadow: 0 10px 28px rgba(16,65,132,.08) !important;
}

.story-quick-edit-tile img {
    width: 100% !important;
    aspect-ratio: 16 / 10 !important;
    min-height: 118px !important;
    object-fit: cover !important;
    border: 1px solid #dbeafe !important;
    border-radius: 14px !important;
    background: linear-gradient(135deg,#edf6ff,#cfe4ff) !important;
}

.story-quick-edit-token {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100% !important;
    min-height: 34px !important;
    padding: 0 10px !important;
    border: 1px solid #cfe2ff !important;
    border-radius: 12px !important;
    background: #eff6ff !important;
    color: #174f9b !important;
    font-size: .78rem !important;
    font-weight: 900 !important;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace !important;
    text-align: center !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    cursor: copy !important;
    box-sizing: border-box !important;
}

.story-quick-edit-token:hover,
.story-quick-edit-token:focus-visible {
    background: #dcecff !important;
    border-color: #9fc7ff !important;
    outline: none !important;
}

.story-quick-edit-tile-actions {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    gap: 8px !important;
    align-items: stretch !important;
}

.story-quick-edit-tile-actions button {
    min-height: 34px !important;
    padding: 0 10px !important;
    border-radius: 12px !important;
    font-size: .76rem !important;
    font-weight: 900 !important;
    line-height: 1.1 !important;
}

.story-quick-edit-tile-actions button[data-insert-token] {
    border-color: #1f5fbf !important;
    background: linear-gradient(135deg,#2b73dd,#1f5fbf) !important;
    color: #fff !important;
    box-shadow: 0 8px 18px rgba(31,95,191,.18) !important;
}

.story-quick-edit-tile-actions button[data-insert-token]:hover {
    background: linear-gradient(135deg,#1f67cb,#174f9b) !important;
}

.story-quick-edit-tile-actions button[data-delete-token] {
    border-color: #ffd6de !important;
    background: #fff4f6 !important;
    color: #bf1f46 !important;
}

.story-quick-edit-tile-actions button[data-delete-token]:hover {
    background: #ffe6eb !important;
}

.story-quick-edit-status {
    min-height: 18px !important;
    color: #356189 !important;
    font-size: .76rem !important;
    font-weight: 800 !important;
}

@media (max-width: 640px) {
    .story-quick-edit-gallery {
        grid-template-columns: minmax(0, 1fr) !important;
    }
    .story-quick-edit-tile-actions {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }
}
</style>


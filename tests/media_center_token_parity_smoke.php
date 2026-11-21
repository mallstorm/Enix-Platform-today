<?php
$root = dirname(__DIR__);
require_once $root . '/core/Content/EditorPlaceholderSanitizer.php';
$fail = function(string $message): void { fwrite(STDERR, $message . "
"); exit(1); };
if (\Enix\Content\EditorPlaceholderSanitizer::plainText('[media:id_38640] Огненная Лиса') !== 'Огненная Лиса') { $fail('media token leaked into plainText'); }
if (\Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField('[media:id_38640]') !== '') { $fail('media token leaked into plain field'); }
if (!\Enix\Content\EditorPlaceholderSanitizer::isSupportedToken('media:id_38640')) { $fail('media token unsupported'); }
$create = file_get_contents($root . '/admin/views/posts/create.php');
$adminPosts = file_get_contents($root . '/admin/controllers/PostsController.php');
$front = file_get_contents($root . '/core/Controllers/PostController.php');
$renderer = file_get_contents($root . '/core/Content/MediaCenterTokenRenderer.php');
$preview = file_get_contents($root . '/admin/views/posts/preview.php');
foreach (['media:id_[a-z0-9_-]{1,128}', 'stripEditorPlaceholders'] as $needle) { if (strpos($create, $needle) === false) { $fail('create editor missing marker ' . $needle); } }
foreach (['Final server-side guard', 'sanitizePlainField($shortContent)'] as $needle) { if (strpos($adminPosts, $needle) === false) { $fail('admin save missing marker ' . $needle); } }
foreach (['replaceMediaCenterTokensInContent', 'MediaCenterTokenRenderer::render'] as $needle) { if (strpos($front, $needle) === false) { $fail('front renderer hook missing marker ' . $needle); } }
foreach (['post-media-center-image', 'post-media-center-file', '&lbrack;', 'candidateIds'] as $needle) { if (strpos($renderer, $needle) === false) { $fail('front renderer missing marker ' . $needle); } }
if (strpos($preview, '$__enixPreviewMediaResolver') === false) { $fail('preview media resolver missing'); }
$templates = glob($root . '/templates/*/post.php') ?: [];
if (!$templates) { $fail('templates missing'); }
foreach ($templates as $tpl) { $txt = file_get_contents($tpl); if (strpos($txt, '$__enixRenderMediaToken') === false) { $fail('template fallback missing in ' . basename(dirname($tpl))); } }
echo "Media Center token parity smoke OK
";

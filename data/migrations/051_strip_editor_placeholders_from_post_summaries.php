<?php
/**
 * Remove leaked editor image placeholders from stored public summary fields.
 *
 * Full article content is intentionally preserved: known placeholders may still
 * be needed to render inline images from the gallery map. Public rendering strips
 * unresolved leftovers after converting known tokens to <img> tags.
 */
return (static function ($db): bool {
    if (!class_exists(\Enix\Content\EditorPlaceholderSanitizer::class)) {
        throw new RuntimeException('EditorPlaceholderSanitizer недоступен.');
    }

    try {
        $posts = $db->findAll('posts');
    } catch (Throwable $e) {
        // Fresh or partially installed schemas may not have posts yet.
        return true;
    }

    foreach ($posts as $post) {
        if (!is_array($post)) {
            continue;
        }

        $id = (int)($post['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }

        $oldShort = (string)($post['short_content'] ?? '');
        $oldMetaDescription = (string)($post['meta_description'] ?? '');
        $oldMetaKeywords = (string)($post['meta_keywords'] ?? '');

        $short = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField($oldShort);
        $metaDescription = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField($oldMetaDescription);
        $metaKeywords = \Enix\Content\EditorPlaceholderSanitizer::sanitizeKeywordField($oldMetaKeywords);

        $updates = [];
        if ($short !== $oldShort) {
            $updates['short_content'] = $short;
        }
        if ($metaDescription !== $oldMetaDescription) {
            $updates['meta_description'] = $metaDescription;
        }
        if ($metaKeywords !== $oldMetaKeywords) {
            $updates['meta_keywords'] = $metaKeywords;
        }
        if ($updates) {
            $updates['updated_at'] = date('Y-m-d H:i:s');
            $db->update('posts', $updates, ['id' => $id]);
        }
    }

    return true;
})($db);

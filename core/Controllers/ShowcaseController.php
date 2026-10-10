<?php
namespace Enix\Controllers;

class ShowcaseController extends BaseController
{
    public function viewAction(): void
    {
        $id = (int)($this->params['id'] ?? 0);
        $activeTemplate = \Enix\Modules\SiteModeIsolation::activeVertical((array)$this->app->getConfig());
        $item = ($id > 0 && $activeTemplate !== null)
            ? $this->db->findOne('showcase_items', ['id' => $id, 'template_slug' => $activeTemplate, 'is_active' => 1])
            : null;

        if (!$item) {
            http_response_code(404);
            $this->render('showcase/view', [
                'item' => null,
                'current_page' => 'showcase',
                'layout_context' => 'showcase',
                'hide_sidebar' => true,
            ]);
            return;
        }

        $item['meta'] = $this->decodeMeta((string)($item['meta_json'] ?? '{}'));
        $item['embed_url'] = $this->resolveEmbedUrl((string)($item['video_url'] ?? ''));
        $item['is_local_video'] = $this->isLocalVideo((string)($item['video_url'] ?? ''));

        $this->setMeta($this->buildSeoMeta('showcase', [
            'title' => (string)($item['title'] ?? ''),
            'description' => (string)($item['description'] ?? ''),
            'canonical' => url('showcase/' . $id),
            'og_type' => in_array((string)($item['item_type'] ?? ''), ['video'], true) ? 'video.other' : 'article',
            'twitter_card' => 'summary_large_image',
            'og_image' => (string)($item['image'] ?? ''),
        ]));

        $related = $this->db->findAll('showcase_items', [
            'template_slug' => (string)($item['template_slug'] ?? ''),
            'item_type' => (string)($item['item_type'] ?? ''),
            'is_active' => 1,
        ], ['order' => 'position ASC, id DESC', 'limit' => 8]);
        $related = array_values(array_filter($related, static fn(array $row): bool => (int)($row['id'] ?? 0) !== $id));

        $this->render('showcase/view', [
            'item' => $item,
            'related_items' => array_slice($related, 0, 6),
            'current_page' => 'showcase',
            'layout_context' => 'showcase',
            'hide_sidebar' => true,
        ]);
    }

    private function decodeMeta(string $raw): array
    {
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function isLocalVideo(string $url): bool
    {
        return (bool)preg_match('#\.(mp4|webm|ogg)(?:\?.*)?$#i', trim($url));
    }

    private function resolveEmbedUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([A-Za-z0-9_-]{6,})#i', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/' . rawurlencode($m[1]);
        }

        if (preg_match('#rutube\.ru/(?:video|play/embed)/([A-Za-z0-9_-]{6,})#i', $url, $m)) {
            return 'https://rutube.ru/play/embed/' . rawurlencode($m[1]);
        }

        if (preg_match('#vkvideo\.ru/video_ext\.php\?(.+)$#i', $url, $m)) {
            return 'https://vkvideo.ru/video_ext.php?' . $m[1];
        }

        if (preg_match('#^https?://[^"\']+$#i', $url) && str_contains($url, '/embed/')) {
            return $url;
        }

        return '';
    }
}

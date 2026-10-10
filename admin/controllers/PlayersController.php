<?php
/**
 * Enix Platform - media players admin controller.
 */

class PlayersController
{
    private array $config;
    private string $dataDir;

    public function __construct($db)
    {
        $this->dataDir = DATA_DIR;
        $this->config = \Enix\Core\ConfigVault::load($this->dataDir);
    }

    public function index($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $new = $this->config;
            $new['media_players'] = $this->normalizeSettings($_POST);
            \Enix\Core\ConfigVault::save($new, $this->dataDir);

            header('Location: ?page=players&saved=1');
            exit;
        }

        $settings = $this->normalizeSettings((array)($this->config['media_players'] ?? []));
        $previewExamples = [
            'youtube' => 'https://youtu.be/dQw4w9WgXcQ',
            'vimeo' => 'https://vimeo.com/76979871',
            'audio' => 'https://www.soundhelix.com/examples/mp3/SoundHelix-Song-1.mp3',
        ];

        return [
            'settings' => $settings,
            'preview_examples' => $previewExamples,
            'preview_embeds' => $this->buildPreviewEmbeds($settings, $previewExamples),
            'provider_states' => $this->buildProviderStates($settings),
        ];
    }

    private function normalizeSettings(array $source): array
    {
        $defaults = $this->defaultSettings();
        $source = array_replace($defaults, $source);

        return [
            'youtube_enabled' => !empty($source['youtube_enabled']),
            'vimeo_enabled' => !empty($source['vimeo_enabled']),
            'audio_enabled' => !empty($source['audio_enabled']),
            'autoplay' => !empty($source['autoplay']),
            'mute' => !empty($source['mute']),
            'loop' => !empty($source['loop']),
            'controls' => !array_key_exists('controls', $source) || !empty($source['controls']),
            'audio_download' => !empty($source['audio_download']),
            'lazy_load' => !array_key_exists('lazy_load', $source) || !empty($source['lazy_load']),
            'caption_enabled' => !empty($source['caption_enabled']),
            'embed_shadow' => !array_key_exists('embed_shadow', $source) || !empty($source['embed_shadow']),
            'show_source_link' => !empty($source['show_source_link']),
            'youtube_nocookie' => !empty($source['youtube_nocookie']),
            'preload' => in_array((string)$source['preload'], ['none', 'metadata', 'auto'], true) ? (string)$source['preload'] : 'metadata',
            'iframe_min_height' => max(240, min(1080, (int)$source['iframe_min_height'])),
            'iframe_max_width' => max(320, min(2560, (int)$source['iframe_max_width'])),
            'iframe_radius' => max(0, min(48, (int)$source['iframe_radius'])),
            'aspect_ratio' => in_array((string)$source['aspect_ratio'], ['16:9', '4:3', '21:9', '1:1'], true) ? (string)$source['aspect_ratio'] : '16:9',
            'allowed_hosts' => $this->normalizeHosts((string)$source['allowed_hosts']),
            'render_mode' => in_array((string)$source['render_mode'], ['replace_link', 'append_player'], true) ? (string)$source['render_mode'] : 'replace_link',
            'source_link_target' => in_array((string)$source['source_link_target'], ['same_tab', 'new_tab'], true) ? (string)$source['source_link_target'] : 'new_tab',
        ];
    }

    private function defaultSettings(): array
    {
        return [
            'youtube_enabled' => true,
            'vimeo_enabled' => true,
            'audio_enabled' => true,
            'autoplay' => false,
            'mute' => false,
            'loop' => false,
            'controls' => true,
            'audio_download' => false,
            'lazy_load' => true,
            'caption_enabled' => false,
            'embed_shadow' => true,
            'show_source_link' => true,
            'youtube_nocookie' => true,
            'preload' => 'metadata',
            'iframe_min_height' => 420,
            'iframe_max_width' => 1280,
            'iframe_radius' => 12,
            'aspect_ratio' => '16:9',
            'allowed_hosts' => 'youtube.com,youtu.be,vimeo.com',
            'render_mode' => 'replace_link',
            'source_link_target' => 'new_tab',
        ];
    }

    private function normalizeHosts(string $raw): string
    {
        $parts = preg_split('/[\s,]+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts) || empty($parts)) {
            $parts = ['youtube.com', 'youtu.be', 'vimeo.com'];
        }

        $parts = array_values(array_unique(array_map(static function (string $host): string {
            return trim(mb_strtolower($host), ". \t\n\r\0\x0B");
        }, $parts)));

        return implode(',', array_filter($parts, static fn(string $host): bool => $host !== ''));
    }

    private function buildProviderStates(array $settings): array
    {
        $allowedHosts = explode(',', (string)$settings['allowed_hosts']);
        $isHostAllowed = static function (array $hosts, string $needle): bool {
            foreach ($hosts as $host) {
                $host = trim($host);
                if ($host === '') {
                    continue;
                }
                if ($host === $needle || str_ends_with($host, '.' . $needle) || str_ends_with($needle, '.' . $host)) {
                    return true;
                }
            }

            return false;
        };

        return [
            'youtube' => [
                'enabled' => !empty($settings['youtube_enabled']),
                'status' => !empty($settings['youtube_enabled']) && ($isHostAllowed)($allowedHosts, 'youtube.com') ? 'ready' : 'limited',
                'note' => !empty($settings['youtube_enabled'])
                    ? 'Поддерживаются youtube.com и youtu.be.'
                    : 'Провайдер отключен.',
            ],
            'vimeo' => [
                'enabled' => !empty($settings['vimeo_enabled']),
                'status' => !empty($settings['vimeo_enabled']) && ($isHostAllowed)($allowedHosts, 'vimeo.com') ? 'ready' : 'limited',
                'note' => !empty($settings['vimeo_enabled'])
                    ? 'Поддерживаются ссылки вида vimeo.com/{id}.'
                    : 'Провайдер отключен.',
            ],
            'audio' => [
                'enabled' => !empty($settings['audio_enabled']),
                'status' => !empty($settings['audio_enabled']) ? 'ready' : 'limited',
                'note' => !empty($settings['audio_enabled'])
                    ? 'Поддерживаются mp3, ogg и wav.'
                    : 'HTML5 audio отключен.',
            ],
        ];
    }

    private function buildPreviewEmbeds(array $settings, array $examples): array
    {
        $lazy = !empty($settings['lazy_load']) ? 'lazy' : 'eager';
        $aspectRatio = (string)$settings['aspect_ratio'];
        $height = (int)$settings['iframe_min_height'];
        $radius = (int)$settings['iframe_radius'];
        $maxWidth = (int)$settings['iframe_max_width'];
        $shadow = !empty($settings['embed_shadow']) ? '0 18px 45px rgba(15,23,42,.12)' : 'none';
        $caption = !empty($settings['caption_enabled']);
        $sourceLink = !empty($settings['show_source_link']);
        $linkTarget = (($settings['source_link_target'] ?? 'new_tab') === 'new_tab') ? '_blank' : '_self';
        $rel = $linkTarget === '_blank' ? 'noopener' : '';
        $frameStyle = 'width:100%;aspect-ratio:' . $aspectRatio . ';min-height:' . $height . 'px;border:0;border-radius:' . $radius . 'px;';
        $wrapStyle = 'max-width:' . $maxWidth . 'px;padding:14px;border:1px solid #e2e8f0;border-radius:' . ($radius + 4) . 'px;background:#fff;box-shadow:' . $shadow . ';';
        $audioControls = !empty($settings['controls']) ? ' controls' : '';
        $audioDownload = empty($settings['audio_download']) ? ' controlslist="nodownload"' : '';
        $captionHtml = $caption ? '<div style="margin-top:10px;color:#475569;font-size:13px;">Пример подписи к медиаблоку.</div>' : '';
        $sourceHtml = $sourceLink
            ? '<div style="margin-top:10px;"><a href="%s" target="' . $linkTarget . '" rel="' . $rel . '" style="color:#2563eb;">Открыть источник</a></div>'
            : '';

        return [
            'youtube' => sprintf(
                '<div style="%s"><iframe src="%s" loading="%s" allowfullscreen style="%s"></iframe>%s%s</div>',
                $wrapStyle,
                htmlspecialchars('https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0', ENT_QUOTES, 'UTF-8'),
                $lazy,
                $frameStyle,
                $captionHtml,
                sprintf($sourceHtml, htmlspecialchars($examples['youtube'], ENT_QUOTES, 'UTF-8'))
            ),
            'vimeo' => sprintf(
                '<div style="%s"><iframe src="%s" loading="%s" allowfullscreen style="%s"></iframe>%s%s</div>',
                $wrapStyle,
                htmlspecialchars('https://player.vimeo.com/video/76979871', ENT_QUOTES, 'UTF-8'),
                $lazy,
                $frameStyle,
                $captionHtml,
                sprintf($sourceHtml, htmlspecialchars($examples['vimeo'], ENT_QUOTES, 'UTF-8'))
            ),
            'audio' => sprintf(
                '<div style="%s"><audio%s preload="%s"%s style="width:100%%;"><source src="%s"></audio>%s%s</div>',
                $wrapStyle,
                $audioControls,
                htmlspecialchars((string)$settings['preload'], ENT_QUOTES, 'UTF-8'),
                $audioDownload,
                htmlspecialchars($examples['audio'], ENT_QUOTES, 'UTF-8'),
                $captionHtml,
                sprintf($sourceHtml, htmlspecialchars($examples['audio'], ENT_QUOTES, 'UTF-8'))
            ),
        ];
    }
}

<?php
/** Enix Platform 2.3.46n16 public M3U-портал controller. */
namespace Enix\Controllers;

use Enix\Services\M3uPortalService;
use Enix\Security\RateLimitingService;
use RuntimeException;
use Throwable;

final class M3uPortalController extends BaseController
{
    private function service(): M3uPortalService { return new M3uPortalService($this->db, (array)$this->app->getConfig()); }

    public function indexAction(): void
    {
        $service = $this->service();
        $this->setMeta(['title'=>'M3U-портал — онлайн-плейлисты','description'=>'Каталог разрешённых M3U-плейлистов, проверка доступности каналов и конструктор персональных подборок.']);
        $this->render('m3u_portal/index', ['m3u_snapshot'=>$service->publicSnapshot(),'m3u_flash'=>$this->getFlash(),'current_page'=>'m3u-portal','layout_context'=>'m3u_portal','hide_sidebar'=>true]);
    }

    public function detailAction(): void
    {
        $detail = $this->service()->publicPlaylistBySlug((string)$this->param('slug',''));
        if (!$detail) { http_response_code(404); }
        $this->render('m3u_portal/detail', ['m3u_detail'=>$detail,'m3u_flash'=>$this->getFlash(),'current_page'=>'m3u-playlist','layout_context'=>'m3u_portal','hide_sidebar'=>true]);
    }

    public function watchAction(): void
    {
        $payload = $this->service()->publicChannelForWatch((string)$this->param('slug',''), (int)$this->param('id',0));
        if (!$payload) { http_response_code(404); }
        $this->privateHeaders();
        $this->render('m3u_portal/watch', ['m3u_watch'=>$payload,'m3u_flash'=>$this->getFlash(),'current_page'=>'m3u-watch','layout_context'=>'m3u_portal','hide_sidebar'=>true]);
    }

    public function builderAction(): void
    {
        $service = $this->service(); $error='';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                if (!$this->verifyCsrf()) { throw new RuntimeException('Сессия формы устарела. Обновите страницу и повторите действие.'); }
                $rate = new RateLimitingService($this->db);
                $limit = $rate->checkLimit('m3u_builder', $this->clientIp(), 12, 3600);
                if (empty($limit['allowed'])) { throw new RuntimeException('Слишком много запросов конструктора. Повторите позднее.'); }
                $created = $service->createCustomPlaylist((array)($_POST['channel_ids'] ?? []), (string)($_POST['title'] ?? ''));
                $this->redirect(url('iptv/custom/' . (string)$created['public_token']));
            } catch (Throwable $e) { $error=$e->getMessage(); }
        }
        $this->render('m3u_portal/builder', ['m3u_channels'=>$service->publicBuilderChannels(),'m3u_error'=>$error,'m3u_flash'=>$this->getFlash(),'current_page'=>'m3u-builder','layout_context'=>'m3u_portal','hide_sidebar'=>true]);
    }

    public function customAction(): void
    {
        $payload = $this->service()->customPlaylistByToken((string)$this->param('token',''));
        if (!$payload) { http_response_code(404); }
        $this->privateHeaders();
        $this->render('m3u_portal/custom', ['m3u_custom'=>$payload,'m3u_flash'=>$this->getFlash(),'current_page'=>'m3u-custom','layout_context'=>'m3u_portal','hide_sidebar'=>true]);
    }

    public function customWatchAction(): void
    {
        $payload = $this->service()->customChannelForWatch((string)$this->param('token',''), (int)$this->param('id',0));
        if (!$payload) { http_response_code(404); }
        $this->privateHeaders();
        $this->render('m3u_portal/watch', ['m3u_watch'=>$payload,'m3u_flash'=>$this->getFlash(),'current_page'=>'m3u-watch','layout_context'=>'m3u_portal','hide_sidebar'=>true]);
    }

    public function downloadAction(): void { try { $body=$this->service()->renderPublicPlaylist((string)$this->param('slug','')); } catch (Throwable $e) { http_response_code(404); echo 'Playlist not found'; exit; } $this->sendM3u($body, 'playlist.m3u'); }
    public function customDownloadAction(): void { try { $body=$this->service()->renderCustomPlaylist((string)$this->param('token','')); } catch (Throwable $e) { http_response_code(404); echo 'Playlist not found'; exit; } $this->sendM3u($body, 'my-playlist.m3u'); }

    public function shortAction(): void
    {
        $playlist=$this->service()->resolveShortCode((string)$this->param('code',''));
        if (!$playlist) { http_response_code(404); $this->render('m3u_portal/not_found',['current_page'=>'m3u-portal','layout_context'=>'m3u_portal','hide_sidebar'=>true]); return; }
        $this->redirect(url('iptv/' . (string)$playlist['slug'] . '.m3u'));
    }

    private function sendM3u(?string $body, string $filename): void
    {
        if ($body === null) { http_response_code(404); echo 'Playlist not found'; exit; }
        $this->privateHeaders(); header('Content-Type: audio/x-mpegurl; charset=UTF-8'); header('Content-Disposition: attachment; filename="'.$filename.'"'); echo $body; exit;
    }
    private function privateHeaders(): void { header('X-Robots-Tag: noindex,nofollow,noarchive', true); header('Cache-Control: no-store, private'); header('Pragma: no-cache'); header('Referrer-Policy: no-referrer'); }
    private function clientIp(): string { foreach ([(string)($_SERVER['HTTP_CF_CONNECTING_IP']??''),(string)($_SERVER['HTTP_X_REAL_IP']??''),(string)($_SERVER['REMOTE_ADDR']??'127.0.0.1')] as $ip) { if(filter_var($ip,FILTER_VALIDATE_IP)){return $ip;} } return '127.0.0.1'; }
}

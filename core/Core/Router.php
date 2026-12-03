<?php

namespace Enix\Core;

use Enix\Controllers\AuthController;
use Enix\Controllers\CategoryController;
use Enix\Controllers\EduAcademyController;
use Enix\Controllers\ForumController;
use Enix\Controllers\ForumModController;
use Enix\Controllers\ForumNotificationController;
use Enix\Controllers\ForumProfileController;
use Enix\Controllers\ForumReportController;
use Enix\Controllers\ForumSearchController;
use Enix\Controllers\ForumSubscriptionController;
use Enix\Controllers\ForumTopicController;
use Enix\Controllers\GalleryController;
use Enix\Controllers\HomeController;
use Enix\Controllers\MarketplaceController;
use Enix\Controllers\MedicalClinicController;
use Enix\Controllers\HotelResidenceController;
use Enix\Controllers\RestaurantDeliveryController;
use Enix\Controllers\AutoDealerController;
use Enix\Controllers\JobBoardController;
use Enix\Controllers\CompanyDirectoryController;
use Enix\Controllers\KnowledgeBaseController;
use Enix\Controllers\CharityFoundationController;
use Enix\Controllers\SportsLeagueController;
use Enix\Controllers\CryptoPortfolioController;
use Enix\Controllers\SaasStatusController;
use Enix\Controllers\M3uPortalController;
use Enix\Controllers\PageController;
use Enix\Controllers\PostController;
use Enix\Controllers\RssController;
use Enix\Controllers\SearchController;
use Enix\Controllers\ShowcaseController;
use Enix\Controllers\ProductVerticalController;
use Enix\Controllers\StealthAdminController;
use Enix\Controllers\ShowcaseBusinessVerticalController;
use Enix\Controllers\SitemapController;
use Enix\Controllers\SupportController;
use Enix\Controllers\TradingPortfolioController;
use Enix\Controllers\TradingAccountOnboardingController;
use Enix\Controllers\TradingPublisherController;
use Enix\Controllers\TradingConnectorController;
use Enix\Controllers\TradingCTraderController;
use Enix\Controllers\TradingExternalApiController;
use Enix\Controllers\TradingSignalsController;
use Enix\Controllers\TradingSignalsPaymentController;
use Enix\Controllers\TradingSignalsSubscriberController;
use Enix\Controllers\TradingSignalProviderGatewayController;
use Enix\Controllers\TradingSignalRealCopyController;
use Enix\Controllers\TagController;
use Enix\Controllers\UserController;
use Enix\Services\RedirectService;
use Enix\Exceptions\NotFoundException;

class Router
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function dispatch(): void
    {
        $path = $this->normalizePath();
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if (!\Enix\Modules\SiteModeIsolation::allowsPublicPath((array)$this->app->getConfig(), $path)) {
            $this->renderInactiveSiteMode();
            return;
        }

        if (class_exists('\Enix\UptimeGate\UptimeGate')) {
            $reason = \Enix\UptimeGate\UptimeGate::publicRouteBlockReason('/' . $path, $_GET);
            if ($reason !== null) {
                \Enix\UptimeGate\UptimeGate::log('router_public_route_blocked', ['path' => $path, 'reason' => $reason]);
                \Enix\UptimeGate\UptimeGate::renderPublicBlocked($reason);
                return;
            }
        }

        if ($this->shouldShowMaintenance($path)) {
            $this->renderMaintenancePage();
            return;
        }

        $redirect = $this->resolveRedirect($path);
        if ($redirect !== null) {
            \redirect($redirect['to_url'], $redirect['status_code'] ?? 301);
            return;
        }

        if ($path === '') {
            // Enix Platform 2.1.0: корень домена обслуживается стандартным HomeController,
            // как и у классических тем. Активная тема подменяет templates/<theme>/home/index.php
            // и формирует собственную главную без redirect и без дублирования данных.
            $this->run(HomeController::class, 'indexAction');
            return;
        }

        if ($path === 'enix-system-gateway') { $this->run(StealthAdminController::class, 'gatewayAction'); return; }

        if ($path === 'api/support/config' && $method === 'GET') { $this->run(SupportController::class, 'configAction'); return; }
        if ($path === 'api/support/conversations' && $method === 'POST') { $this->run(SupportController::class, 'startAction'); return; }
        if ($method === 'GET' && preg_match('#^api/support/conversations/([a-f0-9-]{36})/messages$#i', $path, $m)) { $this->run(SupportController::class, 'messagesAction', ['uuid' => strtolower($m[1])]); return; }
        if ($method === 'POST' && preg_match('#^api/support/conversations/([a-f0-9-]{36})/messages$#i', $path, $m)) { $this->run(SupportController::class, 'sendAction', ['uuid' => strtolower($m[1])]); return; }
        if ($method === 'POST' && preg_match('#^api/support/conversations/([a-f0-9-]{36})/attachments$#i', $path, $m)) { $this->run(SupportController::class, 'attachmentUploadAction', ['uuid' => strtolower($m[1])]); return; }
        if ($method === 'GET' && preg_match('#^api/support/conversations/([a-f0-9-]{36})/attachments/([a-f0-9-]{36})$#i', $path, $m)) { $this->run(SupportController::class, 'attachmentAction', ['uuid' => strtolower($m[1]), 'attachment_uuid' => strtolower($m[2])]); return; }
        if ($method === 'POST' && preg_match('#^api/support/conversations/([a-f0-9-]{36})/close$#i', $path, $m)) { $this->run(SupportController::class, 'closeAction', ['uuid' => strtolower($m[1])]); return; }
        if ($path === 'api/telegram/webhook' && $method === 'POST') { $this->run(SupportController::class, 'telegramWebhookAction'); return; }
        if ($path === 'api/trading/onboarding/v1/brokers' && $method === 'GET') { $this->run(TradingAccountOnboardingController::class, 'brokersAction'); return; }
        if ($path === 'api/trading/onboarding/v1/servers' && $method === 'GET') { $this->run(TradingAccountOnboardingController::class, 'serversAction'); return; }
        if ($path === 'api/trading/publisher/v1/snapshot' && $method === 'POST') { $this->run(TradingPublisherController::class, 'snapshotAction'); return; }
        if ($path === 'api/trading/connector/v1/jobs/claim' && $method === 'POST') { $this->run(TradingConnectorController::class, 'claimAction'); return; }
        if ($path === 'api/trading/connector/v1/jobs/submit' && $method === 'POST') { $this->run(TradingConnectorController::class, 'submitAction'); return; }
        if ($path === 'api/trading/connector/v1/jobs/fail' && $method === 'POST') { $this->run(TradingConnectorController::class, 'failAction'); return; }
        if ($path === 'api/trading/ctrader/oauth/callback' && $method === 'GET') { $this->run(TradingCTraderController::class, 'callbackAction'); return; }
        if ($path === 'api/trading/ctrader/v1/jobs/claim' && $method === 'POST') { $this->run(TradingCTraderController::class, 'claimAction'); return; }
        if ($path === 'api/trading/ctrader/v1/jobs/submit' && $method === 'POST') { $this->run(TradingCTraderController::class, 'submitAction'); return; }
        if ($path === 'api/trading/ctrader/v1/jobs/fail' && $method === 'POST') { $this->run(TradingCTraderController::class, 'failAction'); return; }
        if ($path === 'api/trading/external/v1/jobs/claim' && $method === 'POST') { $this->run(TradingExternalApiController::class, 'claimAction'); return; }
        if ($path === 'api/trading/external/v1/jobs/submit' && $method === 'POST') { $this->run(TradingExternalApiController::class, 'submitAction'); return; }
        if ($path === 'api/trading/external/v1/jobs/fail' && $method === 'POST') { $this->run(TradingExternalApiController::class, 'failAction'); return; }
        if ($path === 'api/trading/signals/payments/yookassa/webhook' && $method === 'POST') { $this->run(TradingSignalsPaymentController::class, 'webhookAction'); return; }
        if ($path === 'api/trading/signals/real/v1/provider/heartbeat' && $method === 'POST') { $this->run(TradingSignalProviderGatewayController::class, 'providerHeartbeatAction'); return; }
        if ($path === 'api/trading/signals/real/v1/provider/events' && $method === 'POST') { $this->run(TradingSignalProviderGatewayController::class, 'providerEventAction'); return; }
        if ($path === 'api/trading/signals/real/v1/agents/heartbeat' && $method === 'POST') { $this->run(TradingSignalRealCopyController::class, 'agentHeartbeatAction'); return; }
        if ($path === 'api/trading/signals/real/v1/agents/jobs/claim' && $method === 'POST') { $this->run(TradingSignalRealCopyController::class, 'agentClaimAction'); return; }
        if ($path === 'api/trading/signals/real/v1/agents/jobs/submit' && $method === 'POST') { $this->run(TradingSignalRealCopyController::class, 'agentSubmitAction'); return; }
        if ($path === 'api/trading/signals/real/v1/agents/jobs/fail' && $method === 'POST') { $this->run(TradingSignalRealCopyController::class, 'agentFailAction'); return; }
        if ($path === 'api/trading/signals/real/v1/agents/reconcile' && $method === 'POST') { $this->run(TradingSignalRealCopyController::class, 'agentReconcileAction'); return; }



        // Enix Platform 2.1.0: typed public verticals. Each route works with dedicated tables and services.
        if ($path === 'cars') { $this->run(AutoDealerController::class, 'indexAction'); return; }
        if ($method === 'POST' && preg_match('#^cars/(\d+)/(lead|test-drive)$#i', $path, $m)) { $this->run(AutoDealerController::class, 'submitAction', ['id'=>(int)$m[1], 'workflow'=>$m[2]==='test-drive'?'test_drive':'lead']); return; }
        if (preg_match('#^cars/request/([a-f0-9]{64})$#i', $path, $m)) { $this->run(AutoDealerController::class, 'tokenAction', ['token'=>strtolower($m[1])]); return; }
        if (preg_match('#^cars/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(AutoDealerController::class, 'detailAction', ['slug'=>strtolower($m[1])]); return; }

        if ($path === 'jobs') { $this->run(JobBoardController::class, 'indexAction'); return; }
        if ($method === 'POST' && preg_match('#^jobs/(\d+)/apply$#i', $path, $m)) { $this->run(JobBoardController::class, 'submitAction', ['id'=>(int)$m[1], 'workflow'=>'application']); return; }
        if (preg_match('#^jobs/application/([a-f0-9]{64})$#i', $path, $m)) { $this->run(JobBoardController::class, 'tokenAction', ['token'=>strtolower($m[1])]); return; }
        if (preg_match('#^jobs/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(JobBoardController::class, 'detailAction', ['slug'=>strtolower($m[1])]); return; }

        if ($path === 'companies') { $this->run(CompanyDirectoryController::class, 'indexAction'); return; }
        if ($method === 'POST' && preg_match('#^companies/(\d+)/review$#i', $path, $m)) { $this->run(CompanyDirectoryController::class, 'submitAction', ['id'=>(int)$m[1], 'workflow'=>'review']); return; }
        if (preg_match('#^companies/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(CompanyDirectoryController::class, 'detailAction', ['slug'=>strtolower($m[1])]); return; }

        if ($path === 'kb') { $this->run(KnowledgeBaseController::class, 'indexAction'); return; }
        if ($method === 'POST' && preg_match('#^kb/(\d+)/feedback$#i', $path, $m)) { $this->run(KnowledgeBaseController::class, 'submitAction', ['id'=>(int)$m[1], 'workflow'=>'feedback']); return; }
        if (preg_match('#^kb/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(KnowledgeBaseController::class, 'detailAction', ['slug'=>strtolower($m[1])]); return; }

        if ($path === 'charity') { $this->run(CharityFoundationController::class, 'indexAction'); return; }
        if ($method === 'POST' && preg_match('#^charity/(\d+)/(donate|volunteer)$#i', $path, $m)) { $this->run(CharityFoundationController::class, 'submitAction', ['id'=>(int)$m[1], 'workflow'=>$m[2]==='donate'?'donation':'volunteer']); return; }
        if (preg_match('#^charity/request/([a-f0-9]{64})$#i', $path, $m)) { $this->run(CharityFoundationController::class, 'tokenAction', ['token'=>strtolower($m[1])]); return; }
        if (preg_match('#^charity/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(CharityFoundationController::class, 'detailAction', ['slug'=>strtolower($m[1])]); return; }

        if ($path === 'league') { $this->run(SportsLeagueController::class, 'indexAction'); return; }
        if (preg_match('#^league/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(SportsLeagueController::class, 'detailAction', ['slug'=>strtolower($m[1])]); return; }

        if ($path === 'crypto') { $this->run(CryptoPortfolioController::class, 'indexAction'); return; }
        if (preg_match('#^crypto/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(CryptoPortfolioController::class, 'detailAction', ['slug'=>strtolower($m[1])]); return; }

        if ($path === 'status') { $this->run(SaasStatusController::class, 'indexAction'); return; }
        if ($path === 'status/subscribe' && $method === 'POST') { $this->run(SaasStatusController::class, 'submitAction', ['workflow'=>'subscribe']); return; }
        if (preg_match('#^status/subscription/([a-f0-9]{64})$#i', $path, $m)) { $this->run(SaasStatusController::class, 'tokenAction', ['token'=>strtolower($m[1])]); return; }
        if (preg_match('#^status/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(SaasStatusController::class, 'detailAction', ['slug'=>strtolower($m[1])]); return; }


        // Enix Platform 2.3.1: public storefronts for former showcase verticals. No demo-data.
        if ($path === 'photo') { $this->run(ShowcaseBusinessVerticalController::class, 'indexAction', ['vertical'=>'photo_motion']); return; }
        if ($method === 'POST' && preg_match('#^photo/package/(\d+)/book$#i', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'submitAction', ['vertical'=>'photo_motion','id'=>(int)$m[1],'workflow'=>'photo_booking']); return; }
        if ($method === 'POST' && preg_match('#^photo/session/(\d+)/book$#i', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'submitAction', ['vertical'=>'photo_motion','id'=>(int)$m[1],'workflow'=>'photo_session_booking']); return; }
        if (preg_match('#^photo/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'detailAction', ['vertical'=>'photo_motion','slug'=>strtolower($m[1])]); return; }

        if ($path === 'video') { $this->run(ShowcaseBusinessVerticalController::class, 'indexAction', ['vertical'=>'video_stream']); return; }
        if ($method === 'POST' && preg_match('#^video/(\d+)/(comment|watch-later|report)$#i', $path, $m)) { $workflow = $m[2] === 'watch-later' ? 'video_watch_later' : ($m[2] === 'report' ? 'video_report' : 'video_comment'); $this->run(ShowcaseBusinessVerticalController::class, 'submitAction', ['vertical'=>'video_stream','id'=>(int)$m[1],'workflow'=>$workflow]); return; }
        if ($method === 'POST' && preg_match('#^video/channel/(\d+)/subscribe$#i', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'submitAction', ['vertical'=>'video_stream','id'=>(int)$m[1],'workflow'=>'video_subscribe']); return; }
        if (preg_match('#^video/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'detailAction', ['vertical'=>'video_stream','slug'=>strtolower($m[1])]); return; }

        if ($path === 'realty') { $this->run(ShowcaseBusinessVerticalController::class, 'indexAction', ['vertical'=>'aurea_architecture']); return; }
        if ($method === 'POST' && preg_match('#^realty/(\d+)/(inquiry|viewing|mortgage|save)$#i', $path, $m)) { $workflow = ['viewing'=>'realty_viewing','mortgage'=>'realty_mortgage','save'=>'realty_save'][$m[2]] ?? 'realty_inquiry'; $this->run(ShowcaseBusinessVerticalController::class, 'submitAction', ['vertical'=>'aurea_architecture','id'=>(int)$m[1],'workflow'=>$workflow]); return; }
        if (preg_match('#^realty/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'detailAction', ['vertical'=>'aurea_architecture','slug'=>strtolower($m[1])]); return; }

        if ($path === 'ai') { $this->run(ShowcaseBusinessVerticalController::class, 'indexAction', ['vertical'=>'ai_nova']); return; }
        if ($method === 'POST' && preg_match('#^ai/(\d+)/(lead|trial)$#i', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'submitAction', ['vertical'=>'ai_nova','id'=>(int)$m[1],'workflow'=>$m[2] === 'trial' ? 'ai_trial' : 'ai_lead']); return; }
        if (preg_match('#^ai/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'detailAction', ['vertical'=>'ai_nova','slug'=>strtolower($m[1])]); return; }

        if ($path === 'festival') { $this->run(ShowcaseBusinessVerticalController::class, 'indexAction', ['vertical'=>'creative_festival']); return; }
        if ($method === 'POST' && preg_match('#^festival/(\d+)/(ticket|favorite)$#i', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'submitAction', ['vertical'=>'creative_festival','id'=>(int)$m[1],'workflow'=>$m[2] === 'favorite' ? 'festival_schedule_favorite' : 'festival_ticket']); return; }
        if (preg_match('#^festival/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(ShowcaseBusinessVerticalController::class, 'detailAction', ['vertical'=>'creative_festival','slug'=>strtolower($m[1])]); return; }

        if ($path === 'eco') { $this->run(MarketplaceController::class, 'indexAction'); return; }

        // Enix Platform 2.1.0: lawful M3U portal. CMS serves catalogues and playlist files only; streams are played directly by the browser.
        if ($path === 'iptv') { $this->run(M3uPortalController::class, 'indexAction'); return; }
        if ($path === 'iptv/builder') { $this->run(M3uPortalController::class, 'builderAction'); return; }
        if (preg_match('#^iptv/p/([a-z0-9_-]{3,32})$#i', $path, $m)) { $this->run(M3uPortalController::class, 'shortAction', ['code'=>strtolower($m[1])]); return; }
        if (preg_match('#^iptv/custom/([a-f0-9]{48})\.m3u$#i', $path, $m)) { $this->run(M3uPortalController::class, 'customDownloadAction', ['token'=>strtolower($m[1])]); return; }
        if (preg_match('#^iptv/custom/([a-f0-9]{48})/watch/(\d+)$#i', $path, $m)) { $this->run(M3uPortalController::class, 'customWatchAction', ['token'=>strtolower($m[1]),'id'=>(int)$m[2]]); return; }
        if (preg_match('#^iptv/custom/([a-f0-9]{48})$#i', $path, $m)) { $this->run(M3uPortalController::class, 'customAction', ['token'=>strtolower($m[1])]); return; }
        if (preg_match('#^iptv/([a-z0-9а-яё_-]+)\.m3u$#iu', $path, $m)) { $this->run(M3uPortalController::class, 'downloadAction', ['slug'=>strtolower($m[1])]); return; }
        if (preg_match('#^iptv/([a-z0-9а-яё_-]+)/watch/(\d+)$#iu', $path, $m)) { $this->run(M3uPortalController::class, 'watchAction', ['slug'=>strtolower($m[1]),'id'=>(int)$m[2]]); return; }
        if (preg_match('#^iptv/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(M3uPortalController::class, 'detailAction', ['slug'=>strtolower($m[1])]); return; }

        if ($path === 'hotel') { $this->run(HotelResidenceController::class, 'indexAction'); return; }
        if ($path === 'hotel/book' && $method === 'POST') { $this->run(HotelResidenceController::class, 'bookAction'); return; }
        if ($method === 'POST' && preg_match('#^hotel/booking/([a-f0-9]{64})/confirm$#i', $path, $m)) { $this->run(HotelResidenceController::class, 'confirmAction', ['token' => strtolower($m[1])]); return; }
        if ($method === 'POST' && preg_match('#^hotel/booking/([a-f0-9]{64})/cancel$#i', $path, $m)) { $this->run(HotelResidenceController::class, 'cancelAction', ['token' => strtolower($m[1])]); return; }
        if (preg_match('#^hotel/booking/([a-f0-9]{64})$#i', $path, $m)) { $this->run(HotelResidenceController::class, 'bookingAction', ['token' => strtolower($m[1])]); return; }
        if (preg_match('#^hotel/room/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(HotelResidenceController::class, 'roomAction', ['slug' => strtolower($m[1])]); return; }

        if ($path === 'restaurant') { $this->run(RestaurantDeliveryController::class, 'indexAction'); return; }
        if ($path === 'restaurant/order/create' && $method === 'POST') { $this->run(RestaurantDeliveryController::class, 'createOrderAction'); return; }
        if (preg_match('#^restaurant/order/([a-f0-9]{64})$#i', $path, $m)) { $this->run(RestaurantDeliveryController::class, 'orderAction', ['token' => strtolower($m[1])]); return; }
        if ($path === 'restaurant/table-book' && $method === 'POST') { $this->run(RestaurantDeliveryController::class, 'tableBookAction'); return; }
        if ($method === 'POST' && preg_match('#^restaurant/table-booking/([a-f0-9]{64})/cancel$#i', $path, $m)) { $this->run(RestaurantDeliveryController::class, 'cancelTableBookingAction', ['token' => strtolower($m[1])]); return; }
        if (preg_match('#^restaurant/table-booking/([a-f0-9]{64})$#i', $path, $m)) { $this->run(RestaurantDeliveryController::class, 'tableBookingAction', ['token' => strtolower($m[1])]); return; }

        if ($path === 'clinic') { $this->run(MedicalClinicController::class, 'indexAction'); return; }
        if ($path === 'clinic/book' && $method === 'POST') { $this->run(MedicalClinicController::class, 'bookAction'); return; }
        if ($method === 'POST' && preg_match('#^clinic/appointment/([a-f0-9]{64})/cancel$#i', $path, $m)) { $this->run(MedicalClinicController::class, 'cancelAction', ['token' => strtolower($m[1])]); return; }
        if (preg_match('#^clinic/appointment/([a-f0-9]{64})$#i', $path, $m)) { $this->run(MedicalClinicController::class, 'appointmentAction', ['token' => strtolower($m[1])]); return; }
        if (preg_match('#^clinic/doctor/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(MedicalClinicController::class, 'doctorAction', ['slug' => strtolower($m[1])]); return; }

        if ($path === 'academy') { $this->run(EduAcademyController::class, 'indexAction'); return; }
        if ($method === 'POST' && preg_match('#^academy/student/([a-f0-9]{64})/lesson/(\d+)/complete$#i', $path, $m)) { $this->run(EduAcademyController::class, 'completeLessonAction', ['token' => strtolower($m[1]), 'id' => (int)$m[2]]); return; }
        if ($method === 'POST' && preg_match('#^academy/student/([a-f0-9]{64})/quiz/(\d+)$#i', $path, $m)) { $this->run(EduAcademyController::class, 'submitQuizAction', ['token' => strtolower($m[1]), 'id' => (int)$m[2]]); return; }
        if (preg_match('#^academy/course/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(EduAcademyController::class, 'courseAction', ['slug' => strtolower($m[1])]); return; }
        if (preg_match('#^academy/student/([a-f0-9]{64})$#i', $path, $m)) { $this->run(EduAcademyController::class, 'studentAction', ['token' => strtolower($m[1])]); return; }
        if (preg_match('#^academy/certificate/([a-z0-9-]{8,96})$#i', $path, $m)) { $this->run(EduAcademyController::class, 'certificateAction', ['code' => strtoupper($m[1])]); return; }

        if (preg_match('#^showcase/(\d+)$#', $path, $m)) {
            $this->run(ShowcaseController::class, 'viewAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($path === 'trading/accounts') { $this->run(TradingAccountOnboardingController::class, 'indexAction'); return; }
        if ($path === 'trading/accounts/connect') { $this->run(TradingAccountOnboardingController::class, 'connectAction'); return; }
        if ($path === 'trading/accounts/broker-request' && $method === 'POST') { $this->run(TradingAccountOnboardingController::class, 'brokerRequestAction'); return; }
        if ($method === 'GET' && preg_match('#^trading/accounts/(\d+)/status$#', $path, $m)) { $this->run(TradingAccountOnboardingController::class, 'statusAction', ['id'=>(int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/accounts/(\d+)/retry$#', $path, $m)) { $this->run(TradingAccountOnboardingController::class, 'retryAction', ['id'=>(int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/accounts/(\d+)/ownership/start$#', $path, $m)) { $this->run(TradingAccountOnboardingController::class, 'ownershipStartAction', ['id'=>(int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/accounts/(\d+)/ownership/verify$#', $path, $m)) { $this->run(TradingAccountOnboardingController::class, 'ownershipVerifyAction', ['id'=>(int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/accounts/(\d+)/delete$#', $path, $m)) { $this->run(TradingAccountOnboardingController::class, 'deleteAction', ['id'=>(int)$m[1]]); return; }
        if (preg_match('#^trading/accounts/(\d+)$#', $path, $m)) { $this->run(TradingAccountOnboardingController::class, 'viewAction', ['id'=>(int)$m[1]]); return; }
        if ($path === 'trading' || $path === 'algo-portfolio') { $this->run(TradingPortfolioController::class, 'indexAction'); return; }
        if (preg_match('#^trading/account/(\d+)$#', $path, $m)) { $this->run(TradingPortfolioController::class, 'accountAction', ['id' => (int)$m[1]]); return; }
        if (preg_match('#^trading/portfolio/([a-z0-9_-]+)$#i', $path, $m)) { $this->run(TradingPortfolioController::class, 'portfolioAction', ['slug' => strtolower($m[1])]); return; }
        if ($path === 'trading/compare') { $this->run(TradingPortfolioController::class, 'compareAction'); return; }
        if ($path === 'trading/rating') { $this->run(TradingPortfolioController::class, 'ratingAction'); return; }
        if ($path === 'trading/signals') { $this->run(TradingSignalsController::class, 'indexAction'); return; }
        if ($path === 'trading/signals/subscriptions') { $this->run(TradingSignalsSubscriberController::class, 'indexAction'); return; }
        if ($method === 'POST' && preg_match('#^trading/signals/subscription/(\d+)/real/settings$#', $path, $m)) { $this->run(TradingSignalsSubscriberController::class, 'saveRealSettingsAction', ['id' => (int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/signals/subscription/(\d+)/real/consent$#', $path, $m)) { $this->run(TradingSignalsSubscriberController::class, 'acceptRealConsentAction', ['id' => (int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/signals/subscription/(\d+)/real/consent/revoke$#', $path, $m)) { $this->run(TradingSignalsSubscriberController::class, 'revokeRealConsentAction', ['id' => (int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/signals/subscription/(\d+)/real/agent-token$#', $path, $m)) { $this->run(TradingSignalsSubscriberController::class, 'issueRealAgentTokenAction', ['id' => (int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/signals/subscription/(\d+)/real/agent-token/(\d+)/revoke$#', $path, $m)) { $this->run(TradingSignalsSubscriberController::class, 'revokeRealAgentTokenAction', ['id' => (int)$m[1], 'token_id' => (int)$m[2]]); return; }
        if (preg_match('#^trading/signals/subscription/(\d+)/real-setup$#', $path, $m)) { $this->run(TradingSignalsSubscriberController::class, 'realSetupAction', ['id' => (int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/signals/([a-z0-9а-яё_-]+)/subscribe$#iu', $path, $m)) { $this->run(TradingSignalsPaymentController::class, 'subscribeAction', ['slug' => strtolower($m[1])]); return; }
        if ($method === 'POST' && preg_match('#^trading/signals/order/([A-Za-z0-9_-]+?)/pay$#', $path, $m)) { $this->run(TradingSignalsPaymentController::class, 'payAction', ['code' => $m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/signals/subscription/(\d+)/renew$#', $path, $m)) { $this->run(TradingSignalsPaymentController::class, 'renewAction', ['id' => (int)$m[1]]); return; }
        if ($method === 'POST' && preg_match('#^trading/signals/subscription/(\d+)/cancel$#', $path, $m)) { $this->run(TradingSignalsPaymentController::class, 'cancelAction', ['id' => (int)$m[1]]); return; }
        if (preg_match('#^trading/signals/order/([A-Za-z0-9_-]+)$#', $path, $m)) { $this->run(TradingSignalsPaymentController::class, 'orderAction', ['code' => $m[1]]); return; }
        if (preg_match('#^trading/signals/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(TradingSignalsController::class, 'productAction', ['slug' => strtolower($m[1])]); return; }
        if (preg_match('#^trading/signal-provider/([a-z0-9а-яё_-]+)$#iu', $path, $m)) { $this->run(TradingSignalsController::class, 'providerAction', ['slug' => strtolower($m[1])]); return; }

        if ($path === 'search') {
            $this->run(SearchController::class, 'indexAction');
            return;
        }

        if ($path === 'rss' || $path === 'rss.xml') {
            $this->run(RssController::class, 'indexAction');
            return;
        }

        if ($path === 'sitemap' || $path === 'sitemap.xml') {
            $this->run(SitemapController::class, 'indexAction');
            return;
        }

        if ($path === 'user/login') {
            \redirect(\url('login'), 301);
            return;
        }

        if ($path === 'login') {
            $this->run(AuthController::class, 'loginAction');
            return;
        }

        if ($path === 'logout') {
            $this->run(AuthController::class, 'logoutAction');
            return;
        }

        if ($path === 'register') {
            $this->run(AuthController::class, 'registerAction');
            return;
        }

        if ($path === 'verify-email') {
            $this->run(AuthController::class, 'verifyEmailAction');
            return;
        }

        if (preg_match('#^auth/([a-z0-9_-]+)/callback$#i', $path, $m)) {
            $this->run(AuthController::class, 'oauthCallbackAction', ['provider' => strtolower($m[1])]);
            return;
        }

        if (preg_match('#^auth/([a-z0-9_-]+)$#i', $path, $m)) {
            $this->run(AuthController::class, 'oauthAction', ['provider' => strtolower($m[1])]);
            return;
        }

        if ($path === 'profile' || $path === 'user') {
            $this->run(UserController::class, 'profileAction');
            return;
        }

        if ($path === 'messages') {
            $this->run(UserController::class, 'messagesAction');
            return;
        }

        if ($path === 'marketplace') {
            $this->run(MarketplaceController::class, 'indexAction');
            return;
        }

        if ($path === 'gallery') {
            $this->run(GalleryController::class, 'indexAction');
            return;
        }

        if (preg_match('#^gallery/download/(\d+)/([a-f0-9]{32})$#i', $path, $m)) {
            $this->run(GalleryController::class, 'downloadAction', ['id' => (int)$m[1], 'token' => strtolower($m[2])]);
            return;
        }

        if ($method === 'GET' && preg_match('#^gallery/comments/(\d+)$#i', $path, $m)) {
            $this->run(GalleryController::class, 'commentsAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($method === 'POST' && preg_match('#^gallery/comment/(\d+)$#i', $path, $m)) {
            $this->run(GalleryController::class, 'addCommentAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($method === 'POST' && preg_match('#^gallery/comment/(\d+)/delete$#i', $path, $m)) {
            $this->run(GalleryController::class, 'deleteCommentAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($path === 'marketplace/account') {
            $this->run(MarketplaceController::class, 'accountAction');
            return;
        }

        if ($path === 'marketplace/seller') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'dashboard']);
            return;
        }

        if ($path === 'marketplace/seller/products') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'products']);
            return;
        }

        if ($path === 'marketplace/seller/products/create') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'create']);
            return;
        }

        if ($path === 'marketplace/seller/files') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'files']);
            return;
        }

        if (preg_match('#^marketplace/seller/products/edit/(\d+)$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'edit', 'product_id' => (int)$m[1]]);
            return;
        }

        if ($path === 'marketplace/seller/orders') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'orders']);
            return;
        }

        if (preg_match('#^marketplace/seller/orders/(\d+)$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'order_detail', 'order_id' => (int)$m[1]]);
            return;
        }

        if ($path === 'marketplace/seller/reviews') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'reviews']);
            return;
        }

        if (preg_match('#^marketplace/seller/reviews/(\d+)$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'review_detail', 'review_id' => (int)$m[1]]);
            return;
        }

        if ($path === 'marketplace/seller/support') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'support']);
            return;
        }

        if (preg_match('#^marketplace/seller/questions/(\d+)$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'question_detail', 'question_id' => (int)$m[1]]);
            return;
        }

        if ($path === 'marketplace/seller/finance') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'finance']);
            return;
        }

        if ($path === 'marketplace/seller/coupons') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'coupons']);
            return;
        }

        if ($path === 'marketplace/seller/bundles') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'bundles']);
            return;
        }

        if ($path === 'marketplace/seller/storefront') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'storefront']);
            return;
        }

        if ($path === 'marketplace/seller/settings') {
            $this->run(MarketplaceController::class, 'sellerAction', ['seller_tab' => 'settings']);
            return;
        }

        if (preg_match('#^marketplace/author/(\d+)-([^/]+)$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'authorAction', ['author_id' => (int)$m[1], 'author_slug' => (string)$m[2]]);
            return;
        }

        if (preg_match('#^marketplace/author/(\d+)$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'authorAction', ['author_id' => (int)$m[1]]);
            return;
        }

        if ($path === 'marketplace/cart') {
            $this->run(MarketplaceController::class, 'cartAction');
            return;
        }

        if ($path === 'marketplace/checkout') {
            $this->run(MarketplaceController::class, 'checkoutAction');
            return;
        }

        if (preg_match('#^marketplace/checkout/(\d+)$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'checkoutAction', ['id' => (int)$m[1]]);
            return;
        }

        if (preg_match('#^marketplace/payment/([a-z0-9_-]+)/callback$#i', $path, $m)) {
            $this->run(MarketplaceController::class, 'paymentCallbackAction', ['gateway' => strtolower($m[1])]);
            return;
        }

        if (preg_match('#^marketplace/category/([^/]+)$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'categoryAction', ['slug' => $m[1]]);
            return;
        }

        if ($method === 'POST' && preg_match('#^marketplace/product/(\d+)(?:-[^/]+)?/buy$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'buyAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($method === 'POST' && preg_match('#^marketplace/product/(\d+)(?:-[^/]+)?/cart$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'cartAddAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($method === 'POST' && preg_match('#^marketplace/cart/(\d+)/remove$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'cartRemoveAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($method === 'POST' && preg_match('#^marketplace/product/(\d+)(?:-[^/]+)?/favorite$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'favoriteAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($method === 'POST' && preg_match('#^marketplace/product/(\d+)(?:-[^/]+)?/review$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'reviewAction', ['id' => (int)$m[1]]);
            return;
        }

        if (preg_match('#^marketplace/order/(\d+)/download/(\d+)/([a-f0-9]{40})$#i', $path, $m)) {
            $this->run(MarketplaceController::class, 'downloadAction', [
                'order_id' => (int)$m[1],
                'file_id' => (int)$m[2],
                'token' => $m[3],
            ]);
            return;
        }

        if (preg_match('#^marketplace/product/(\d+)(?:-[^/]+)?$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'viewAction', ['id' => (int)$m[1]]);
            return;
        }

        if (preg_match('#^marketplace/author/(\d+)(?:-[^/]+)?$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'authorAction', ['id' => (int)$m[1]]);
            return;
        }

        if (preg_match('#^marketplace/(\d+)(?:-[^/]+)?$#', $path, $m)) {
            $this->run(MarketplaceController::class, 'viewAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($this->dispatchForum($path, $method)) {
            return;
        }

        if ($method === 'POST' && preg_match('#^post/(\d+)/quick-edit$#', $path, $m)) {
            $this->run(PostController::class, 'quickEditAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($method === 'POST' && preg_match('#^post/(\d+)/quick-upload$#', $path, $m)) {
            $this->run(PostController::class, 'quickUploadAction', ['id' => (int)$m[1]]);
            return;
        }

        if (preg_match('#^post/(\d+)(?:-[^/]+)?$#', $path, $m)) {
            $post = $this->app->getDatabase()->findOne('posts', ['id' => (int)$m[1], 'status' => 'published']);
            if ($method === 'GET' && $post) {
                \redirect(\post_url($post), 301);
            }
            $this->run(PostController::class, 'viewAction', ['id' => (int)$m[1]]);
            return;
        }

        if (preg_match('#^post/([^/]+)$#', $path, $m)) {
            $legacySlug = urldecode((string)$m[1]);
            $post = $this->app->getDatabase()->findOne('posts', ['slug' => $legacySlug, 'status' => 'published']);
            if ($method === 'GET' && $post) {
                \redirect(\post_url($post), 301);
            }
            $this->run(PostController::class, 'viewAction', ['slug' => $legacySlug]);
            return;
        }

        if (preg_match('#^news/([^/]+)$#', $path, $m)) {
            $slug = urldecode((string)$m[1]);
            $post = $this->app->getDatabase()->findOne('posts', ['slug' => $slug, 'status' => 'published', 'content_type' => 'post']);
            if ($post) {
                $this->run(PostController::class, 'viewAction', ['slug' => $slug, 'post' => $post]);
                return;
            }
            $this->run(PostController::class, 'viewAction', ['slug' => $slug, 'content_type' => 'post']);
            return;
        }

        if (preg_match('#^page/([^/]+)$#', $path, $m)) {
            $slug = urldecode((string)$m[1]);
            $postPage = $this->app->getDatabase()->findOne('posts', ['slug' => $slug, 'status' => 'published', 'content_type' => 'page']);
            if ($postPage) {
                $this->run(PostController::class, 'viewAction', ['slug' => $slug, 'post' => $postPage]);
                return;
            }
            $this->run(PageController::class, 'viewAction', ['slug' => $slug]);
            return;
        }

        if ($path === 'tags') {
            $this->run(TagController::class, 'listAction');
            return;
        }

        if (preg_match('#^tag/([^/]+)$#', $path, $m)) {
            $this->run(TagController::class, 'viewAction', ['slug' => urldecode($m[1])]);
            return;
        }

        if ($path === 'pages') {
            $this->run(PageController::class, 'listAction');
            return;
        }

        if ($method === 'POST' && preg_match('#^comments/add/(\d+)$#', $path, $m)) {
            $this->run(PostController::class, 'addCommentAction', ['id' => (int)$m[1]]);
            return;
        }

        if (preg_match('#^comments/(\d+)$#', $path, $m)) {
            $this->run(PostController::class, 'commentsAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($method === 'POST' && preg_match('#^comments/rate/(\d+)$#', $path, $m)) {
            $this->run(PostController::class, 'rateCommentAction', ['id' => (int)$m[1]]);
            return;
        }

        if ($this->dispatchProductVertical($path, $method)) { return; }

        $category = $this->app->getDatabase()->findOne('categories', ['slug' => $path]);
        if ($category) {
            $this->run(CategoryController::class, 'viewAction', ['slug' => $path, 'category' => $category]);
            return;
        }

        $page = $this->app->getDatabase()->findOne('pages', ['slug' => $path]);
        if ($page) {
            $this->run(PageController::class, 'viewAction', ['slug' => $path, 'page' => $page]);
            return;
        }

        if (!str_contains($path, '/') && $this->isRootPostCandidate($path)) {
            // Совместимость с предыдущим коротким режимом /slug: теперь уводим на /news/slug или /page/slug.
            $post = $this->app->getDatabase()->findOne('posts', ['slug' => urldecode($path), 'status' => 'published']);
            if ($post) {
                \redirect(\post_url($post), 301);
            }
        }

        throw new NotFoundException('Public route not found: /' . $path);
    }

    /** Runtime routes for cinema/catalog/company/news/projects/landing.
     * Dedicated feature routes above retain precedence.
     */
    private function dispatchProductVertical(string $path, string $method): bool
    {
        if (preg_match('#^product-vertical-lead/([a-z0-9_-]+)/(\d+)$#', $path, $m)) {
            if ($method !== 'POST') { http_response_code(405); header('Allow: POST'); return true; }
            $this->run(ProductVerticalController::class, 'submitAction', ['vertical' => $m[1], 'id' => (int)$m[2]]);
            return true;
        }
        if (preg_match('#^product-vertical-success/([a-z0-9_-]+)$#', $path, $m)) {
            $this->run(ProductVerticalController::class, 'successAction', ['vertical' => $m[1]]);
            return true;
        }
        $catalog = new \Enix\Services\ProductVerticalCatalogService(null);
        foreach ($catalog->definitions() as $slug => $definition) {
            $base = trim((string)($definition['base_url'] ?? ''), '/');
            $detail = trim((string)($definition['detail_prefix'] ?? ''), '/');
            if (!\Enix\Modules\SiteModeIsolation::allowsProductVertical((array)$this->app->getConfig(), $slug)) { continue; }
            if ($path === $base && $base !== '') {
                if (!in_array($method, ['GET', 'HEAD'], true)) { http_response_code(405); header('Allow: GET, HEAD'); return true; }
                $this->run(ProductVerticalController::class, 'indexAction', ['vertical' => $slug]);
                return true;
            }
            if ($detail !== '' && preg_match('#^' . preg_quote($detail, '#') . '/([^/]+)$#', $path, $m)) {
                if (!in_array($method, ['GET', 'HEAD'], true)) { http_response_code(405); header('Allow: GET, HEAD'); return true; }
                $this->run(ProductVerticalController::class, 'detailAction', ['vertical' => $slug, 'slug' => urldecode($m[1])]);
                return true;
            }
        }
        return false;
    }

    private function isRootPostCandidate(string $path): bool
    {
        $slug = trim(urldecode($path));
        if ($slug === '' || str_contains($slug, '/')) {
            return false;
        }

        $reserved = [
            'admin', 'api', 'assets', 'auth', 'cache', 'comments', 'data', 'favicon.ico',
            'forum', 'gallery', 'install', 'login', 'logout', 'marketplace', 'messages',
            'news', 'page', 'post', 'profile', 'register', 'robots.txt', 'rss', 'rss.xml',
            'search', 'showcase', 'sitemap', 'sitemap.xml', 'tag', 'templates', 'uploads',
            'user', 'verify-email'
        ];

        return !in_array(mb_strtolower($slug, 'UTF-8'), $reserved, true);
    }

    private function dispatchForum(string $path, string $method): bool
    {
        if (!is_forum_enabled()) {
            return false;
        }

        if ($path === 'forum') {
            $this->run(ForumController::class, 'indexAction');
            return true;
        }

        if ($path === 'forum/search') {
            $this->run(ForumSearchController::class, 'indexAction');
            return true;
        }

        if ($path === 'forum/subscriptions') {
            $this->run(ForumSubscriptionController::class, 'indexAction');
            return true;
        }

        if ($path === 'forum/notifications') {
            $this->run(ForumNotificationController::class, 'indexAction');
            return true;
        }

        if ($path === 'forum/drafts') {
            $this->run(ForumController::class, 'draftsAction');
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/draft/(\d+)/publish$#', $path, $m)) {
            $this->run(ForumController::class, 'publishDraftAction', ['id' => (int)$m[1]]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/draft-post/(\d+)/publish$#', $path, $m)) {
            $this->run(ForumController::class, 'publishDraftPostAction', ['id' => (int)$m[1]]);
            return true;
        }

        if ($path === 'forum/mod') {
            $this->run(ForumModController::class, 'indexAction');
            return true;
        }

        if (preg_match('#^forum/user/(\d+)(?:-[^/]+)?$#', $path, $m)) {
            $this->run(ForumProfileController::class, 'viewAction', ['id' => (int)$m[1]]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/subscriptions/(topic|section)/(\d+)/delete$#', $path, $m)) {
            $this->run(ForumSubscriptionController::class, 'deleteAction', [
                'type' => $m[1],
                'id' => (int)$m[2],
            ]);
            return true;
        }

        if ($method === 'POST' && $path === 'forum/notifications/read-all') {
            $this->run(ForumNotificationController::class, 'readAllAction');
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/notifications/(\d+)/read$#', $path, $m)) {
            $this->run(ForumNotificationController::class, 'readAction', ['id' => (int)$m[1]]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/mod/queue/(\d+)/(approved|rejected)$#', $path, $m)) {
            $this->run(ForumModController::class, 'queueAction', [
                'id' => (int)$m[1],
                'decision' => $m[2],
            ]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/mod/report/(\d+)/(reviewed|resolved|dismissed)$#', $path, $m)) {
            $this->run(ForumModController::class, 'reportAction', [
                'id' => (int)$m[1],
                'status' => $m[2],
            ]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/mod/topic/(\d+)/(pin|unpin|close|open|hide|publish|delete_soft|restore|queue)$#', $path, $m)) {
            $this->run(ForumModController::class, 'topicAction', [
                'id' => (int)$m[1],
                'action_key' => $m[2],
            ]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/mod/post/(\d+)/(hide|publish|delete_soft|restore|queue)$#', $path, $m)) {
            $this->run(ForumModController::class, 'postAction', [
                'id' => (int)$m[1],
                'action_key' => $m[2],
            ]);
            return true;
        }

        if (preg_match('#^forum/topic/(\d+)(?:-[^/]+)?/reply$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'replyAction', ['id' => (int)$m[1]]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/topic/(\d+)(?:-[^/]+)?/vote$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'votePollAction', ['id' => (int)$m[1]]);
            return true;
        }

        if (preg_match('#^forum/post/(\d+)/edit$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'editPostAction', ['post_id' => (int)$m[1]]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/post/(\d+)/react$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'reactPostAction', ['post_id' => (int)$m[1]]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/topic/(\d+)(?:-[^/]+)?/subscribe$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'subscribeAction', ['id' => (int)$m[1]]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/([^/]+)/(\d+)(?:-[^/]+)?/subscribe$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'subscribeAction', [
                'section_slug' => $m[1],
                'id' => (int)$m[2],
            ]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/([^/]+)/subscribe$#', $path, $m)) {
            $this->run(ForumController::class, 'subscribeSectionAction', ['slug' => $m[1]]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/([^/]+)/mark-read$#', $path, $m)) {
            $this->run(ForumController::class, 'markSectionReadAction', ['slug' => $m[1]]);
            return true;
        }

        if (preg_match('#^forum/([^/]+)/(\d+)(?:-[^/]+)?/reply$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'replyAction', [
                'section_slug' => $m[1],
                'id' => (int)$m[2],
            ]);
            return true;
        }

        if ($method === 'POST' && preg_match('#^forum/([^/]+)/(\d+)(?:-[^/]+)?/vote$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'votePollAction', [
                'section_slug' => $m[1],
                'id' => (int)$m[2],
            ]);
            return true;
        }

        if (preg_match('#^forum/topic/(\d+)(?:-[^/]+)?/report$#', $path, $m)) {
            $this->run(ForumReportController::class, 'topicAction', ['id' => (int)$m[1]]);
            return true;
        }

        if (preg_match('#^forum/post/(\d+)/report$#', $path, $m)) {
            $this->run(ForumReportController::class, 'postAction', ['id' => (int)$m[1]]);
            return true;
        }

        if (preg_match('#^forum/attachment/(\d+)/download$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'downloadAttachmentAction', ['attachment_id' => (int)$m[1]]);
            return true;
        }

        if (preg_match('#^forum/([^/]+)/new-topic$#', $path, $m)) {
            $this->run(ForumController::class, 'newTopicAction', ['slug' => $m[1]]);
            return true;
        }

        if (preg_match('#^forum/([^/]+)/(\d+)(?:-([^/]+))?$#', $path, $m)) {
            $this->run(ForumTopicController::class, 'viewAction', [
                'section_slug' => $m[1],
                'id' => (int)$m[2],
                'topic_slug' => (string)($m[3] ?? ''),
            ]);
            return true;
        }

        if (preg_match('#^forum/([^/]+)$#', $path, $m)) {
            $this->run(ForumController::class, 'sectionAction', ['slug' => $m[1]]);
            return true;
        }

        return false;
    }


    private function renderInactiveSiteMode(): void
    {
        http_response_code(404);
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Раздел недоступен</title></head><body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#f5f7fb;color:#17233d;font-family:Arial,sans-serif"><main style="max-width:680px;margin:24px;padding:28px;background:#fff;border:1px solid #dbe4f0;border-radius:18px;box-shadow:0 14px 38px rgba(15,23,42,.08)"><h1 style="margin-top:0">Раздел не относится к активному режиму сайта</h1><p>В ENIX PLATFORM одновременно работает только один стандартный шаблон или одна профильная вертикаль.</p><p><a href="/">Вернуться на главную</a></p></main></body></html>';
    }

    private function resolveRedirect(string $path): ?array
    {
        try {
            $service = new RedirectService($this->app->getDatabase());
            return $service->findMatch($path);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function run(string $controllerClass, string $action, array $params = []): void
    {
        if (class_exists('\Enix\UptimeGate\UptimeGate')) {
            $reason = \Enix\UptimeGate\UptimeGate::controllerBlockReason($controllerClass);
            if ($reason !== null) {
                \Enix\UptimeGate\UptimeGate::log('router_controller_blocked', ['controller' => $controllerClass, 'action' => $action, 'reason' => $reason]);
                \Enix\UptimeGate\UptimeGate::renderPublicBlocked($reason);
                return;
            }
        }
        if (!class_exists($controllerClass)) {
            throw new \RuntimeException('Controller not found: ' . $controllerClass);
        }

        $controller = new $controllerClass($this->app, $params);
        if (!method_exists($controller, $action)) {
            throw new \RuntimeException('Action not found: ' . $controllerClass . '::' . $action);
        }

        $controller->{$action}();
    }

    /**
     * Проверяет публичный режим реконструкции до обычной маршрутизации.
     * Админка открывается через /admin/index.php и сюда не попадает, а /login
     * остаётся доступным, чтобы администратор мог войти и выключить режим.
     */
    private function shouldShowMaintenance(string $path): bool
    {
        if (!$this->isTruthyConfig($this->app->getConfig('site_offline', false))) {
            return false;
        }

        $allowedPaths = [
            'login',
            'logout',
            'enix-system-gateway',
            'auth/vk',
            'auth/tg',
            'auth/google',
            'auth/yandex',
            'auth/facebook',
            'auth/mailru',
            'auth/ok',
        ];

        if (in_array($path, $allowedPaths, true)) {
            return false;
        }

        if (str_starts_with($path, 'auth/')) {
            return false;
        }

        return !$this->currentSessionBelongsToAdmin();
    }

    private function isTruthyConfig(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int)$value === 1;
        }

        $value = strtolower(trim((string)$value));
        return in_array($value, ['1', 'true', 'yes', 'on', 'enabled'], true);
    }

    private function currentSessionBelongsToAdmin(): bool
    {
        if (!empty($_SESSION['admin_logged_in'])) {
            return true;
        }

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }

        $installId = (string)$this->app->getConfig('install_id', '');
        $sessionInstallId = (string)($_SESSION['session_install_id'] ?? '');
        if ($installId !== '' && ($sessionInstallId === '' || !hash_equals($installId, $sessionInstallId))) {
            return false;
        }

        try {
            $user = $this->app->getDatabase()->findOne('users', ['id' => $userId]);
        } catch (\Throwable $e) {
            return false;
        }

        if (!is_array($user) || empty($user)) {
            return false;
        }

        $expectedHash = md5((string)($user['password'] ?? '') . (string)($user['email'] ?? ''));
        $sessionHash = (string)($_SESSION['user_hash'] ?? '');
        if ($sessionHash === '' || !hash_equals($expectedHash, $sessionHash)) {
            return false;
        }

        return (int)($user['group_id'] ?? 999) === 1;
    }

    private function renderMaintenancePage(): void
    {
        http_response_code(503);
        header('Retry-After: 3600');
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex', true);

        $siteUrl = rtrim((string)$this->app->getSiteUrl(), '/');
        $logoPath = trim((string)$this->app->getConfig('site_offline_logo', ''));
        if ($logoPath === '') {
            $logoPath = 'assets/images/maintenance-logo.png';
        }
        if (!preg_match('#^https?://#i', $logoPath)) {
            $logoPath = ($siteUrl !== '' ? $siteUrl . '/' : '/') . ltrim($logoPath, '/');
        }

        try {
            $template = new Template($this->app);
            echo $template->render('maintenance', [
                'offlineMessage' => (string)$this->app->getConfig('site_offline_message', ''),
                'logoUrl' => $logoPath,
                'config' => $this->app->getConfig(),
            ]);
        } catch (\Throwable $e) {
            $message = trim((string)$this->app->getConfig('site_offline_message', ''));
            if ($message === '') {
                $message = 'Сайт находится на реконструкции. Скоро вернёмся.';
            }
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="ru"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Сайт на реконструкции</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:Arial,sans-serif;background:#f5efe4;color:#2b2b2b}.box{max-width:720px;padding:36px;text-align:center}</style></head><body><main class="box"><h1>Сайт на реконструкции</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></main></body></html>';
        }
    }

    private function normalizePath(): string
    {
        $portableRoute = trim((string)($_GET['route'] ?? ''));
        if ($portableRoute !== '') {
            return trim(rawurldecode($portableRoute), '/');
        }

        $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)(parse_url($requestUri, PHP_URL_PATH) ?: '/');
        $scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
        $scriptDir = ($scriptDir === '.' || $scriptDir === '/') ? '' : rtrim($scriptDir, '/');

        if ($scriptDir !== '' && str_starts_with($path, $scriptDir . '/')) {
            $path = substr($path, strlen($scriptDir));
        }

        return trim(rawurldecode($path), '/');
    }
}

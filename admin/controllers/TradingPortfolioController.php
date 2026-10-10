<?php
class TradingPortfolioController
{
    private AdminDb $db;
    private \Enix\Services\Trading\TradingPortfolioService $service;
    private \Enix\Services\Trading\TradingAccountOnboardingService $onboarding;
    private \Enix\Services\Trading\TradingBrokerRegistryHealthService $brokerHealth;
    private \Enix\Services\Trading\TradingPublisherService $publisher;
    private \Enix\Services\Trading\TradingServerConnectorService $connector;
    private \Enix\Services\Trading\TradingAnalyticsService $analytics;
    private \Enix\Services\Trading\TradingPortfolioComparisonService $comparison;
    private \Enix\Services\Trading\TradingCTraderOAuthService $ctrader;
    private \Enix\Services\Trading\TradingExternalApiConnectorService $external;
    private \Enix\Services\Trading\TradingSignalsCatalogService $signals;
    private \Enix\Services\Trading\TradingSignalCopyReadinessService $readiness;
    private \Enix\Services\Trading\TradingSignalSubscriptionBillingService $signalBilling;
    private \Enix\Services\Trading\TradingSignalProviderGatewayService $signalProviderGateway;
    private \Enix\Services\Trading\TradingSignalRealHealthService $signalHealth;
    private \Enix\Services\Trading\TradingSignalProviderRelayCertificationService $signalProviderRelayCertification;
    private \Enix\Services\Trading\TradingSignalSubscriberRolloutReadinessService $signalRollout;
    private \Enix\Services\Trading\TradingSignalRealCopyService $signalReal;

    public function __construct(AdminDb $db)
    {
        $this->db=$db;$core=$db->getCoreDb();
        $this->service=new \Enix\Services\Trading\TradingPortfolioService($core, ROOT_DIR);
        $this->onboarding=new \Enix\Services\Trading\TradingAccountOnboardingService($core, ROOT_DIR);
        $this->brokerHealth=new \Enix\Services\Trading\TradingBrokerRegistryHealthService($core);
        $this->publisher=new \Enix\Services\Trading\TradingPublisherService($core, ROOT_DIR);
        $this->connector=new \Enix\Services\Trading\TradingServerConnectorService($core, ROOT_DIR);
        $this->analytics=new \Enix\Services\Trading\TradingAnalyticsService($core);
        $this->comparison=new \Enix\Services\Trading\TradingPortfolioComparisonService($core, ROOT_DIR);
        $this->ctrader=new \Enix\Services\Trading\TradingCTraderOAuthService($core, ROOT_DIR);
        $this->external=new \Enix\Services\Trading\TradingExternalApiConnectorService($core, ROOT_DIR);
        $this->signals=new \Enix\Services\Trading\TradingSignalsCatalogService($core, ROOT_DIR);
        $this->readiness=new \Enix\Services\Trading\TradingSignalCopyReadinessService($core, ROOT_DIR);
        $this->signalBilling=new \Enix\Services\Trading\TradingSignalSubscriptionBillingService($core, ROOT_DIR);
        $this->signalProviderGateway=new \Enix\Services\Trading\TradingSignalProviderGatewayService($core, ROOT_DIR);
        $this->signalHealth=new \Enix\Services\Trading\TradingSignalRealHealthService($core, ROOT_DIR);
        $this->signalProviderRelayCertification=new \Enix\Services\Trading\TradingSignalProviderRelayCertificationService($core, ROOT_DIR);
        $this->signalRollout=new \Enix\Services\Trading\TradingSignalSubscriberRolloutReadinessService($core, ROOT_DIR);
        $this->signalReal=new \Enix\Services\Trading\TradingSignalRealCopyService($core, ROOT_DIR);
    }

    public function allowedActions(): array { return ['index']; }

    public function index($id=null): array
    {
        $message='';$error='';$publisherCredentials=[];$ctraderCredentials=[];$externalCredentials=[];$signalRealProviderCredentials=[];$ctraderAuthorizeUrl='';
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            try{
                $action=(string)($_POST['trading_action']??'');
                if($action==='save_portfolio'){$this->service->createPortfolio($_POST);$message='Портфолио добавлено.';}
                elseif($action==='save_robot'){$this->service->createRobot($_POST);$message='Торговый робот добавлен.';}
                elseif($action==='save_broker'){$this->service->createBroker($_POST);$message='Брокер добавлен.';}
                elseif($action==='save_server'){$this->service->createBrokerServer($_POST);$message='Торговый сервер добавлен.';}
                elseif($action==='import_broker_registry'){$r=$this->onboarding->importRegistryCsv((string)($_POST['registry_csv']??''));$message='Импорт справочника завершён: брокеров '.(int)$r['created_brokers'].', серверов '.(int)$r['created_servers'].', пропущено '.(int)$r['skipped'].'.';}
                elseif($action==='moderate_broker_registry_request'){$this->onboarding->moderateBrokerRegistryRequest((int)($_POST['request_id']??0),(string)($_POST['status']??'pending'),(int)($_SESSION['admin_id']??0),(string)($_POST['moderator_note']??''));$message='Запрос справочника обновлён.';}
                elseif($action==='resolve_broker_registry_request'){$r=$this->onboarding->resolveBrokerRegistryRequest((int)($_POST['request_id']??0),$_POST,(int)($_SESSION['admin_id']??0));$message='Запрос обработан: broker #'.(int)$r['broker_id'].', server #'.(int)$r['server_id'].'.';}
                elseif($action==='probe_broker_servers'){$r=$this->brokerHealth->probeDueServers((int)($_POST['limit']??20),2,true);$message='Health-check серверов завершён: проверено '.(int)$r['checked'].', доступно '.(int)$r['healthy'].', недоступно '.(int)$r['unreachable'].', заблокировано '.(int)$r['blocked'].', без endpoint '.(int)$r['unconfigured'].'.';}
                elseif($action==='verify_broker_server'){$this->brokerHealth->verifyServer((int)($_POST['server_id']??0),!empty($_POST['verified']),(string)($_POST['operator']??'admin'),(string)($_POST['verification_note']??''));$message='Операторская проверка торгового сервера обновлена.';}
                elseif($action==='verify_broker'){$this->brokerHealth->verifyBroker((int)($_POST['broker_id']??0),!empty($_POST['verified']));$message='Операторская проверка брокера обновлена.';}
                elseif($action==='save_account'){$this->service->createAccount($_POST);$message='Read-only счёт зарегистрирован.';}
                elseif($action==='delete_account'){$this->service->deleteAccount((int)($_POST['id']??0));$message='Счёт удалён.';}
                elseif($action==='issue_publisher_token'){$publisherCredentials=$this->publisher->issueToken((int)($_POST['account_id']??0),(string)($_POST['label']??'EA Publisher'));$message='Токен EA Publisher создан. Скопируйте token и secret сейчас: повторно секрет не показывается.';}
                elseif($action==='revoke_publisher_token'){$this->publisher->revokeToken((int)($_POST['token_id']??0));$message='Токен EA Publisher отозван.';}
                elseif($action==='mark_stale'){$message='Проверка задержек завершена. Обновлено счетов: '.$this->publisher->markStaleAccounts().'.';}
                elseif($action==='queue_server_connectors'){$message='Задания Live/Auto поставлены в очередь: '.$this->publisher->enqueueDueServerJobs().'. Передайте их внешнему read-only connector worker.';}
                elseif($action==='issue_connector_worker'){$publisherCredentials=$this->connector->issueWorkerToken((string)($_POST['label']??'Live/Auto Collector'));$message='Токен Live/Auto connector создан. Скопируйте token и secret сейчас: повторно секрет не показывается.';}
                elseif($action==='revoke_connector_worker'){$this->connector->revokeWorkerToken((int)($_POST['worker_token_id']??0));$message='Токен Live/Auto connector отозван.';}
                elseif($action==='refresh_analytics'){$message='Аналитика пересчитана для счетов: '.$this->analytics->refreshAll().'.';}
                elseif($action==='link_portfolio_account'){$this->comparison->linkAccount((int)($_POST['portfolio_id']??0),(int)($_POST['account_id']??0),(float)($_POST['weight']??1));$message='Счёт добавлен в портфель, агрегированная аналитика обновлена.';}
                elseif($action==='unlink_portfolio_account'){$this->comparison->unlinkAccount((int)($_POST['portfolio_id']??0),(int)($_POST['account_id']??0));$message='Счёт исключён из портфеля.';}
                elseif($action==='refresh_portfolio_analytics'){$message='Портфельная аналитика пересчитана: '.$this->comparison->refreshAllPortfolios().'.';}
                elseif($action==='refresh_rankings'){$rows=$this->comparison->rankAccounts(['fresh_days'=>0],false,true);$message='Рейтинг систем пересчитан. Систем: '.count($rows).'.';}
                elseif($action==='save_comparison_preset'){$this->comparison->saveComparisonPreset((string)($_POST['title']??''),$_POST,(string)($_POST['visibility']??'private'));$message='Набор фильтров сравнения сохранён.';}
                elseif($action==='save_ctrader_settings'){$this->ctrader->saveAppSettings($_POST);$message='Настройки приложения cTrader Open API сохранены. Scope принудительно ограничен режимом accounts (только чтение).';}
                elseif($action==='start_ctrader_oauth'){$oauth=$this->ctrader->beginAuthorization();$ctraderAuthorizeUrl=(string)$oauth['url'];$message='Ссылка read-only OAuth создана. Откройте её и подтвердите доступ к аккаунтам cTrader.';}
                elseif($action==='issue_ctrader_worker'){$ctraderCredentials=$this->ctrader->issueWorkerToken((string)($_POST['label']??'cTrader OAuth Collector'));$message='Токен cTrader worker-а создан. Скопируйте token и secret сейчас: повторно секрет не показывается.';}
                elseif($action==='revoke_ctrader_worker'){$this->ctrader->revokeWorkerToken((int)($_POST['worker_token_id']??0));$message='Токен cTrader worker-а отозван.';}
                elseif($action==='queue_ctrader_discovery'){$this->ctrader->queueDiscoverAccounts((int)($_POST['connection_id']??0));$message='Обнаружение cTrader-счетов поставлено в очередь.';}
                elseif($action==='queue_ctrader_sync'){$message='Задания синхронизации cTrader поставлены в очередь: '.$this->ctrader->queueSyncAccounts((int)($_POST['connection_id']??0)).'.';}
                elseif($action==='link_ctrader_account'){$this->ctrader->linkDiscoveredAccount((int)($_POST['ctrader_account_id']??0),(string)($_POST['visibility']??'private'));$message='cTrader-счёт привязан к Enix Platform и поставлен в очередь на синхронизацию.';}
                elseif($action==='revoke_ctrader_connection'){$this->ctrader->revokeConnection((int)($_POST['connection_id']??0));$message='Подключение cTrader отозвано в Enix Platform.';}
                elseif($action==='save_external_connection'){$this->external->registerConnection($_POST);$message='Внешнее read-only API-подключение создано и поставлено в очередь.';}
                elseif($action==='issue_external_worker'){$externalCredentials=$this->external->issueWorkerToken((string)($_POST['label']??'External Read-Only Collector'));$message='Токен внешнего API worker-а создан. Скопируйте token и secret сейчас: повторно секрет не показывается.';}
                elseif($action==='revoke_external_worker'){$this->external->revokeWorkerToken((int)($_POST['worker_token_id']??0));$message='Токен внешнего API worker-а отозван.';}
                elseif($action==='queue_external_sync'){$message='Задания внешних API поставлены в очередь: '.$this->external->queueSync((int)($_POST['connection_id']??0)).'.';}
                elseif($action==='revoke_external_connection'){$this->external->revokeConnection((int)($_POST['connection_id']??0));$message='Внешнее API-подключение отозвано в Enix Platform.';}
                elseif($action==='save_signal_provider'){$this->signals->createProvider($_POST);$message='Поставщик Trading Signals сохранён.';}
                elseif($action==='save_signal_product'){$this->signals->createProduct($_POST);$message='Карточка торговой стратегии сохранена.';}
                elseif($action==='save_signal_plan'){$this->signals->createPlan($_POST);$message='Тариф стратегии сохранён.';}
                elseif($action==='save_signal_review'){$this->signals->createReview($_POST);$message='Отзыв добавлен и ожидает модерации.';}
                elseif($action==='moderate_signal_review'){$this->signals->moderateReview((int)($_POST['review_id']??0),(string)($_POST['status']??'pending'));$message='Статус отзыва обновлён.';}
                elseif($action==='save_signal_subscription'){$this->signals->recordSubscription($_POST);$message='Каталожная подписка сохранена. Торговые команды не создавались.';}
                elseif($action==='save_signal_change'){$this->signals->addChangeLog($_POST);$message='Запись истории изменений опубликована.';}
                elseif($action==='set_signal_status'){$this->signals->setProductStatus((int)($_POST['product_id']??0),(string)($_POST['status']??'draft'));$message='Статус карточки стратегии обновлён.';}
                elseif($action==='refresh_signal_metrics'){$message='Метрики каталога пересчитаны: '.$this->signals->refreshAllMetrics().'.';}
                elseif($action==='save_copy_policy'){$this->readiness->createPolicy($_POST);$message='Версия политики Readiness Gate сохранена. Это не включает исполнение сделок.';}
                elseif($action==='set_copy_policy_status'){$this->readiness->setPolicyStatus((int)($_POST['policy_id']??0),(string)($_POST['status']??'draft'),(string)($_POST['reviewed_by']??''));$message='Статус политики Readiness Gate обновлён. Execution остаётся отключённым.';}
                elseif($action==='save_copy_audit'){$this->readiness->recordAudit($_POST);$message='Результат проверки readiness-аудита сохранён.';}
                elseif($action==='save_copy_consent'){$this->readiness->recordConsent($_POST);$message='Маскированное доказательство согласия сохранено. Персональные реквизиты не записывались.';}
                elseif($action==='revoke_copy_consent'){$this->readiness->revokeConsent((int)($_POST['consent_id']??0));$message='Согласие отозвано.';}
                elseif($action==='set_copy_kill_switch'){$this->readiness->setKillSwitch($_POST);$message='Блокирующее состояние Readiness Gate сохранено.';}
                elseif($action==='refresh_copy_readiness'){$message='Снимки Readiness Gate пересчитаны: '.$this->readiness->refreshAllReadiness().'. Исполнение сделок не включалось.';}
                elseif($action==='save_signal_yookassa_settings'){$this->signalBilling->saveYooKassaSettings($_POST);$message='Настройки ЮKassa для RUB-подписок сохранены.';}
                elseif($action==='confirm_signal_test_order'){$this->signalBilling->confirmTestOrder((string)($_POST['order_code']??''));$message='Тестовый RUB-заказ подтверждён, подписка активирована.';}
                elseif($action==='maintain_signal_subscriptions'){$message='Lifecycle RUB-подписок обновлён: '.$this->signalBilling->maintainSubscriptionLifecycle().'.';}
                elseif($action==='save_signal_health_settings'){$this->signalHealth->saveSettings($_POST);$message='Signals Health SLA-настройки сохранены.';}
                elseif($action==='evaluate_signal_health'){$health=$this->signalHealth->evaluateAll();$message='Signals Health проверен: provider incidents '.(int)$health['provider_incidents'].', agent incidents '.(int)$health['agent_incidents'].'.';}
                elseif($action==='review_signal_health_incident'){$this->signalHealth->reviewIncident($_POST);$message='Signals Health incident обновлён оператором.';}
                elseif($action==='resume_signal_health_scope'){$this->signalHealth->resumeAfterReview($_POST);$message='Real-only scope возобновлён после закрытия health incidents.';}
                elseif($action==='issue_signal_real_provider'){$signalRealProviderCredentials=$this->signalProviderGateway->issueProviderToken((int)($_POST['product_id']??0),(string)($_POST['label']??'Signal Provider Relay'));$message='Provider token real-only gateway создан. Скопируйте token и secret сейчас.';}
                elseif($action==='revoke_signal_real_provider'){$this->signalProviderGateway->revokeProviderToken((int)($_POST['token_id']??0));$message='Provider token real-only gateway отозван.';}
                elseif($action==='start_signal_provider_relay_certification'){$id=$this->signalProviderRelayCertification->startCertification($_POST);$message='Provider Relay read-only certification начата: #'.$id.'.';}
                elseif($action==='check_signal_provider_relay_certification'){$this->signalProviderRelayCertification->recordCheck($_POST);$message='Пункт Provider Relay certification сохранён. В БД записан только SHA-256 evidence hash.';}
                elseif($action==='finalize_signal_provider_relay_certification'){$this->signalProviderRelayCertification->finalizeCertification($_POST);$message='Provider Relay certification завершена. Это не включает реальные счета.';}
                elseif($action==='set_signal_provider_relay_certification_gate'){$this->signalProviderRelayCertification->setCertificationGate($_POST);$message='Обязательный Provider Relay certification gate обновлён.';}
                elseif($action==='expire_signal_provider_relay_certifications'){$message='Истёкшие Provider Relay сертификаты обновлены: '.$this->signalProviderRelayCertification->expireCertifications().'.';}
                elseif($action==='refresh_signal_rollout_profile'){$profile=$this->signalRollout->createOrRefreshProfile($_POST);$message='Rollout dossier обновлён: #'.(int)$profile['id'].' · '.(string)$profile['status'].'.';}
                elseif($action==='review_signal_rollout_scope'){$this->signalRollout->recordReview($_POST);$message='Пункт rollout review сохранён. В БД записан только SHA-256 evidence hash.';}
                elseif($action==='finalize_signal_rollout_bundle'){$result=$this->signalRollout->finalizeExternalReviewBundle($_POST);$message='Rollout dossier готов только для внешней проверки: '.(string)$result['status'].'. Реальные сделки не включены.';}
                elseif($action==='save_signal_real_settings'){$this->signalReal->saveGlobalSettings($_POST);$message='Глобальный controlled real-copy gate обновлён.';}
                elseif($action==='set_signal_product_real_copy'){$this->signalReal->setProductRealCopyAllowed((int)($_POST['product_id']??0),!empty($_POST['real_copy_allowed']));$message='Разрешение real-copy для стратегии обновлено.';}
                elseif($action==='set_signal_real_switch'){$this->signalReal->setSwitch($_POST);$message='Real-copy kill-switch сохранён.';}
                elseif($action==='release_signal_real_leases'){$message='Истёкшие real-copy lease возвращены в очередь: '.$this->signalReal->releaseExpiredJobs().'.';}
                elseif($action==='request_signal_rollout_production_activation'){$this->signalRollout->requestProductionActivation($_POST);}
            }catch(Throwable $e){$error=$e->getMessage();}
        }
        return array_merge($this->service->dashboard(),$this->onboarding->dashboard(),$this->brokerHealth->dashboard(),$this->publisher->dashboard(),$this->connector->dashboard(),$this->comparison->dashboard(),$this->ctrader->dashboard(),$this->external->dashboard(),$this->signals->dashboard(),$this->readiness->dashboard(),$this->signalBilling->dashboard(),$this->signalProviderGateway->dashboard(),$this->signalHealth->dashboard(),$this->signalRollout->dashboard(),$this->signalReal->dashboard(),[
            'section'=>(string)($_GET['section']??'overview'),'message'=>$message,'error'=>$error,'publisher_credentials'=>$publisherCredentials,'ctrader_credentials'=>$ctraderCredentials,'external_credentials'=>$externalCredentials,'signal_real_provider_credentials'=>$signalRealProviderCredentials,'ctrader_authorize_url'=>$ctraderAuthorizeUrl,
            'actions'=>[],
        ]);
    }
}

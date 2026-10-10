<?php
/**
 * Enix Platform 2.1.0 Algo Portfolio + Signals real-only maintenance.
 * Recommended cron: every 5 minutes.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
define('ENIX_CMS', true);
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', ROOT_DIR . '/data');

$__enixUptimeGateFile = CORE_DIR . '/UptimeGate/UptimeGate.php';
if (is_file($__enixUptimeGateFile)) {
    require_once $__enixUptimeGateFile;
    if (class_exists('\Enix\UptimeGate\UptimeGate')) {
        \Enix\UptimeGate\UptimeGate::guardEntrypoint(__FILE__, ROOT_DIR);
    }
}

require_once CORE_DIR . '/Core/ConfigVault.php';
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
try {
    $config = \Enix\Core\ConfigVault::load(DATA_DIR);
    if (!\Enix\Modules\SiteModeIsolation::allowsVertical((array)$config, 'algo_portfolio')) {
        echo json_encode(['ok' => true, 'skipped' => true, 'reason' => 'algo_portfolio is inactive'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    }
    $db = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
    $service = new \Enix\Services\Trading\TradingPublisherService($db, ROOT_DIR);
    $connector = new \Enix\Services\Trading\TradingServerConnectorService($db, ROOT_DIR);
    $onboarding = new \Enix\Services\Trading\TradingAccountOnboardingService($db, ROOT_DIR);
    $brokerHealth = new \Enix\Services\Trading\TradingBrokerRegistryHealthService($db);
    $ctrader = new \Enix\Services\Trading\TradingCTraderOAuthService($db, ROOT_DIR);
    $external = new \Enix\Services\Trading\TradingExternalApiConnectorService($db, ROOT_DIR);
    $signalProvider = new \Enix\Services\Trading\TradingSignalProviderGatewayService($db, ROOT_DIR);
    $signalBilling = new \Enix\Services\Trading\TradingSignalSubscriptionBillingService($db, ROOT_DIR);
    $signalHealth = new \Enix\Services\Trading\TradingSignalRealHealthService($db, ROOT_DIR);
    $signalProviderRelayCertification = new \Enix\Services\Trading\TradingSignalProviderRelayCertificationService($db, ROOT_DIR);
    $signalReal = new \Enix\Services\Trading\TradingSignalRealCopyService($db, ROOT_DIR);
    $result = [
        'ok' => true,
        'checked_at' => date('c'),
        'stale_accounts' => $service->markStaleAccounts(),
        'released_connector_leases' => $connector->releaseExpiredProcessingJobs(),
        'expired_account_ownership_challenges' => $onboarding->expireOwnershipChallenges(),
        'probed_broker_registry_servers' => $brokerHealth->probeDueServers(20, 2, false),
        'queued_server_connectors' => $service->enqueueDueServerJobs(),
        'released_ctrader_leases' => $ctrader->releaseExpiredProcessingJobs(),
        'pruned_ctrader_nonces' => $ctrader->pruneNonces(),
        'queued_ctrader_accounts' => $ctrader->queueSyncAccounts(),
        'released_external_leases' => $external->releaseExpiredProcessingJobs(),
        'pruned_external_nonces' => $external->pruneNonces(),
        'queued_external_accounts' => $external->queueSync(),
        'pruned_signal_real_provider_nonces' => $signalProvider->pruneNonces(),
        'refreshed_signal_subscription_lifecycle' => $signalBilling->maintainSubscriptionLifecycle(),
        'evaluated_signal_real_health' => $signalHealth->evaluateAll(),
        'expired_signal_provider_relay_certifications' => $signalProviderRelayCertification->expireCertifications(),
        'released_signal_real_leases' => $signalReal->releaseExpiredJobs(),
        'pruned_signal_real_agent_nonces' => $signalReal->pruneNonces(),
    ];
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['ok'=>false,'error'=>$e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}

<?php
namespace Enix\Services;

use Enix\Core\PlatformRelease;

/**
 * Static architecture acceptance gate for the refactored Enix Platform tree.
 *
 * This gate intentionally requires no live DB, network or writable runtime. It
 * protects the architectural invariants established by the revision pass. It
 * complements, but never replaces, install/failover/restore/update integration
 * tests and the normal ReleaseGateService.
 */
final class ArchitectureAcceptanceService
{
    private string $rootDir;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function run(): array
    {
        $app = $this->read('core/Core/Application.php');
        $productCatalog = $this->read('core/Services/ProductVerticalCatalogService.php');
        $productController = $this->read('core/Controllers/ProductVerticalController.php');
        $runtimeCatalog = $this->read('core/Services/ProductVerticalRuntimeCatalogService.php');
        $productReadiness = $this->read('core/Services/ProductVerticalReadinessService.php');
        $rssReadiness = $this->read('core/Services/RssInboundReadinessService.php');
        $databaseFactory = $this->read('core/Database/DatabaseFactory.php');
        $installer = $this->read('install/index.php');
        $coreAudit = $this->read('core/Services/CoreFinalAuditService.php');
        $releaseCli = $this->read('tools/core_release_validator.php');
        $schema = $this->read('install/schema.sql');
        preg_match('/CREATE\s+TABLE\s+`\{prefix\}posts`\s*\((.*?)\)\s*ENGINE\s*=/is', $schema, $postSchema);
        $postColumns = (string)($postSchema[1] ?? '');

        $checks = [
            'bootstrap_no_runtime_ddl' => $this->check(
                'HTTP bootstrap не изменяет схему БД',
                $app !== '' && !str_contains($app, 'ALTER TABLE') && !str_contains($app, 'ensurePostMaterialSchema'),
                'Изменение схемы допускается только через installer/MigrationRunner.'
            ),
            'application_provider_boundary' => $this->check(
                'Application использует provider-слой',
                is_file($this->path('core/Core/ApplicationServiceProvider.php')) && str_contains($app, 'ApplicationServiceProvider'),
                'Mail/RSS/Telegram/AntiSpam не должны собираться напрямую в Application.'
            ),
            'trusted_proxy_ip_policy' => $this->check(
                'Client IP вычисляется единым trusted-proxy resolver',
                is_file($this->path('core/Security/ClientIpResolver.php'))
                    && str_contains($app, 'ClientIpResolver')
                    && str_contains($productCatalog, 'ClientIpResolver'),
                'Нельзя доверять forwarded headers вне ClientIpResolver.'
            ),
            'post_schema_migration' => $this->check(
                'Post material schema включена в каноническую схему',
                preg_match("/`content_type`\\s+enum\\('post','page'\\)/i", $postColumns) === 1
                    && preg_match('/`show_on_home`\s+tinyint\(1\)/i', $postColumns) === 1
                    && is_file($this->path('core/Database/MigrationRunner.php')),
                'content_type/show_on_home не должны ремонтироваться на каждом request.'
            ),
            'maintenance_outside_http' => $this->check(
                'Пользовательское обслуживание вынесено из HTTP bootstrap',
                is_file($this->path('core/Services/UserMaintenanceService.php'))
                    && is_file($this->path('cron/user-maintenance.php'))
                    && !str_contains($app, 'cleanupInactiveUsers'),
                'Плановая очистка должна выполняться cron/worker.'
            ),
            'feature_registry_single_source' => $this->check(
                'Feature Registry является единственным реестром штатных функций',
                is_file($this->path('core/Modules/FeatureRegistry.php'))
                    && !is_file($this->path('core/Modules/BuiltinComponentRegistry.php'))
                    && !is_file($this->path('core/Modules/IntegrationRegistry.php')),
                'Пустые registry-proxy не должны возвращаться.'
            ),
            'vertical_registry_single_source' => $this->check(
                'Вертикали сведены к единому registry/definitions слою',
                is_file($this->path('core/Modules/VerticalRegistry.php'))
                    && is_file($this->path('core/Modules/VerticalContractDefinitions.php'))
                    && is_file($this->path('core/Modules/VerticalDomainDefinitions.php')),
                'UI/contract/domain metadata должны иметь канонические definitions.'
            ),
            'generic_vertical_wrappers_removed' => $this->check(
                'Пустые typed-wrapper сервисы generic-вертикалей удалены',
                $this->allMissing([
                    'core/Services/AutoDealerService.php',
                    'core/Services/CharityFoundationService.php',
                    'core/Services/CompanyDirectoryService.php',
                    'core/Services/CryptoPortfolioService.php',
                    'core/Services/JobBoardService.php',
                    'core/Services/KnowledgeBaseService.php',
                    'core/Services/SaasStatusService.php',
                    'core/Services/SportsLeagueService.php',
                ]),
                'Generic vertical runtime должен использовать StructuredVerticalService/registry.'
            ),
            'production_samples_blocked' => $this->check(
                'Preview sample_items не попадают в production public runtime',
                is_file($this->path('core/Services/ProductVerticalRuntimeCatalogService.php'))
                    && str_contains($runtimeCatalog, 'previewSamplesAllowed')
                    && str_contains($runtimeCatalog, 'product_vertical_demo_mode')
                    && str_contains($productController, 'ProductVerticalRuntimeCatalogService'),
                'Пустая production-БД должна давать empty state, а не demo records.'
            ),
            'shared_readiness_engine' => $this->check(
                'Readiness scoring централизован',
                is_file($this->path('core/Diagnostics/ReadinessEngine.php'))
                    && str_contains($productReadiness, 'ReadinessEngine')
                    && str_contains($rssReadiness, 'ReadinessEngine'),
                'Product/RSS readiness не должны иметь независимые формулы score/status.'
            ),
            'operation_safety_protocol' => $this->check(
                'Destructive operations защищены общим checkpoint-протоколом',
                $this->operationSafetyReady(),
                'Update/Restore/Factory Reset/Extension mutations/Super Cleanup должны делить global lock + verified full checkpoint.'
            ),
            'legacy_database_policy' => $this->check(
                'Legacy FileDB изолирован от новых установок',
                is_file($this->path('core/Database/LegacyDatabasePolicy.php'))
                    && str_contains($databaseFactory, 'LegacyDatabasePolicy')
                    && str_contains($installer, "['mysql', 'sqlite']"),
                'Новый install допускает только MySQL/SQLite; FileDB остаётся migration compatibility.'
            ),
            'canonical_release_identity' => $this->check(
                'Product/version идут через PlatformRelease',
                is_file($this->path('core/Core/PlatformRelease.php'))
                    && is_file($this->path('core/Services/ReleaseValidatorService.php'))
                    && str_contains($coreAudit, 'ReleaseValidatorService')
                    && str_contains($releaseCli, 'ReleaseValidatorService'),
                'RELEASE.json должен быть единым публичным источником identity/version.'
            ),
            'release_gate_present' => $this->check(
                'Единый Release Gate присутствует',
                is_file($this->path('core/Services/ReleaseGateService.php'))
                    && is_file($this->path('tools/release_gate.php')),
                'Итоговое решение о релизе не должно собираться вручную из отдельных аудиторов.'
            ),
        ];

        $passed = count(array_filter($checks, static fn(array $row): bool => !empty($row['ok'])));
        $total = count($checks);
        $failed = $total - $passed;
        $release = PlatformRelease::metadata($this->rootDir);

        return [
            'ok' => $failed === 0,
            'status' => $failed === 0 ? 'ready' : 'blocked',
            'product' => (string)$release['product'],
            'version' => (string)$release['version'],
            'score' => (int)round(($passed / max(1, $total)) * 100),
            'passed' => $passed,
            'failed' => $failed,
            'total' => $total,
            'checks' => $checks,
            'blocking_reasons' => array_values(array_map(
                static fn(array $row): string => (string)$row['title'],
                array_filter($checks, static fn(array $row): bool => empty($row['ok']))
            )),
            'generated_at' => date('c'),
        ];
    }

    /** @return array{title:string,ok:bool,policy:string} */
    private function check(string $title, bool $ok, string $policy): array
    {
        return ['title' => $title, 'ok' => $ok, 'policy' => $policy];
    }

    private function operationSafetyReady(): bool
    {
        $required = [
            'core/Operations/OperationSafetyEngine.php',
            'core/Operations/FullBackupCheckpointProvider.php',
            'core/Operations/FullBackupCheckpointRestorer.php',
            'core/Operations/UpdateSafetyService.php',
            'core/Operations/RestoreSafetyService.php',
            'core/Operations/FactoryResetSafetyService.php',
            'core/Operations/ExtensionSafetyService.php',
        ];
        foreach ($required as $relative) {
            if (!is_file($this->path($relative))) {
                return false;
            }
        }

        return str_contains($this->read('admin/controllers/UpdatesController.php'), 'UpdateSafetyService')
            && str_contains($this->read('admin/controllers/RestoreCenterController.php'), 'RestoreSafetyService')
            && str_contains($this->read('admin/controllers/FactoryResetController.php'), 'FactoryResetSafetyService')
            && str_contains($this->read('admin/controllers/ExtensionsController.php'), 'ExtensionSafetyService')
            && str_contains($this->read('core/Diagnostics/SuperCleanupService.php'), 'OperationSafetyEngine');
    }

    /** @param list<string> $paths */
    private function allMissing(array $paths): bool
    {
        foreach ($paths as $relative) {
            if (is_file($this->path($relative))) {
                return false;
            }
        }
        return true;
    }

    private function read(string $relative): string
    {
        $path = $this->path($relative);
        return is_file($path) ? (string)file_get_contents($path) : '';
    }

    private function path(string $relative): string
    {
        return $this->rootDir . '/' . ltrim($relative, '/');
    }
}

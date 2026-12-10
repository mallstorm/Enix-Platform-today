<?php

namespace Enix\Database;

use Enix\Core\ConfigVault;
use Enix\Modules\SiteModeIsolation;
use Enix\Modules\VerticalBlueprintCatalog;

/**
 * Determines which MySQL tables belong to the operational SQLite mirror.
 *
 * ENIX runs in an exclusive site mode: the core is always operational, while
 * only the currently selected vertical is allowed to participate in runtime.
 * Data of inactive verticals remains safely stored in MySQL, but it must not
 * delay recovery or inflate the emergency SQLite mirror.
 */
final class FailoverTableScope
{
    /**
     * Marketplace is available in ordinary standard-template mode as well as
     * in the eco_artisan vertical, so these tables are shared rather than
     * exclusively owned by that vertical.
     *
     * @var list<string>
     */
    private const STANDARD_SHARED_TABLES = [
        'marketplace_products',
        'marketplace_categories',
        'marketplace_product_images',
        'marketplace_product_files',
        'marketplace_orders',
        'marketplace_order_items',
        'marketplace_fulfillment_products',
        'marketplace_fulfillment_orders',
        'marketplace_fulfillment_lines',
        'marketplace_fulfillment_sellers',
        'marketplace_fulfillment_payment_notes',
        'marketplace_reviews',
        'marketplace_download_logs',
        'marketplace_product_licenses',
    ];

    /**
     * @param array<string,mixed> $databaseConfig
     * @param list<string> $mysqlTables
     * @return array{
     *   required_tables:list<string>,
     *   inactive_vertical_tables:list<string>,
     *   core_tables:list<string>,
     *   active_vertical_tables:list<string>,
     *   active_vertical:?string,
     *   site_mode:string
     * }
     */
    public static function classify(array $databaseConfig, array $mysqlTables): array
    {
        $siteConfig = self::siteConfig($databaseConfig);
        $activeVertical = SiteModeIsolation::activeVertical($siteConfig);
        $owners = self::verticalTableOwners();
        $shared = array_fill_keys(self::standardSharedTables($databaseConfig), true);

        $required = [];
        $inactive = [];
        $core = [];
        $activeTables = [];

        foreach ($mysqlTables as $rawTable) {
            $table = trim((string)$rawTable);
            if ($table === '') {
                continue;
            }

            $tableOwners = $owners[$table] ?? [];
            if ($tableOwners === [] || isset($shared[$table])) {
                $required[$table] = true;
                $core[$table] = true;
                continue;
            }

            if ($activeVertical !== null && in_array($activeVertical, $tableOwners, true)) {
                $required[$table] = true;
                $activeTables[$table] = true;
                continue;
            }

            $inactive[$table] = true;
        }

        $sort = static function (array $set): array {
            $values = array_keys($set);
            sort($values, SORT_STRING);
            return $values;
        };

        return [
            'required_tables' => $sort($required),
            'inactive_vertical_tables' => $sort($inactive),
            'core_tables' => $sort($core),
            'active_vertical_tables' => $sort($activeTables),
            'active_vertical' => $activeVertical,
            'site_mode' => $activeVertical !== null
                ? SiteModeIsolation::MODE_VERTICAL
                : SiteModeIsolation::MODE_STANDARD,
        ];
    }

    /**
     * @param array<string,mixed> $databaseConfig
     * @param list<string> $mysqlTables
     * @return list<string>
     */
    public static function requiredTables(array $databaseConfig, array $mysqlTables): array
    {
        return self::classify($databaseConfig, $mysqlTables)['required_tables'];
    }

    /** @return array<string,list<string>> */
    private static function verticalTableOwners(): array
    {
        $owners = [];
        foreach (VerticalBlueprintCatalog::all() as $slug => $blueprint) {
            foreach ((array)($blueprint['tables'] ?? []) as $rawTable) {
                $table = trim((string)$rawTable);
                if ($table === '') {
                    continue;
                }
                $owners[$table] ??= [];
                if (!in_array((string)$slug, $owners[$table], true)) {
                    $owners[$table][] = (string)$slug;
                }
            }
        }
        return $owners;
    }

    /** @param array<string,mixed> $databaseConfig @return list<string> */
    private static function standardSharedTables(array $databaseConfig): array
    {
        $tables = self::STANDARD_SHARED_TABLES;
        foreach ((array)($databaseConfig['failover_standard_shared_tables'] ?? []) as $rawTable) {
            $table = trim((string)$rawTable);
            if ($table !== '') {
                $tables[] = $table;
            }
        }
        $tables = array_values(array_unique($tables));
        sort($tables, SORT_STRING);
        return $tables;
    }

    /** @param array<string,mixed> $databaseConfig @return array<string,mixed> */
    private static function siteConfig(array $databaseConfig): array
    {
        $explicit = $databaseConfig['failover_site_config'] ?? null;
        if (is_array($explicit)) {
            return $explicit;
        }

        if (isset($databaseConfig['template']) || isset($databaseConfig['active_vertical']) || isset($databaseConfig['site_mode'])) {
            return $databaseConfig;
        }

        if (defined('DATA_DIR')) {
            static $cached = null;
            if (is_array($cached)) {
                return $cached;
            }
            try {
                $loaded = ConfigVault::load((string)DATA_DIR);
                if (is_array($loaded)) {
                    $cached = $loaded;
                    return $cached;
                }
            } catch (\Throwable $e) {
                // Recovery must remain available even if the outer config file
                // cannot be read. Unknown tables are treated as core below.
            }
        }

        return [];
    }
}

<?php
namespace Enix\Import;

use Enix\Import\Adapters\DleDbAdapter;
use Enix\Import\Adapters\WordPressWxrAdapter;
use Enix\Import\Adapters\JoomlaDbAdapter;
use Enix\Import\Adapters\GhostJsonAdapter;
use Enix\Import\Adapters\DrupalJsonApiAdapter;
use Enix\Import\Adapters\ModxDbAdapter;
use Enix\Import\Adapters\GravArchiveAdapter;
use Enix\Import\Adapters\HugoArchiveAdapter;
use Enix\Import\Adapters\JekyllArchiveAdapter;
use Enix\Import\Adapters\InstantCmsDbAdapter;
use Enix\Import\Adapters\WooCommerceCsvAdapter;
use Enix\Import\Adapters\OpenCartDbAdapter;
use Enix\Import\Adapters\PrestaShopDbAdapter;
use Enix\Import\Adapters\PhpBbDbAdapter;
use Enix\Import\Adapters\MyBbDbAdapter;
use Enix\Import\Adapters\SmfDbAdapter;
use Enix\Import\Adapters\EnixJsonAdapter;
use Enix\Import\Adapters\BitrixDbAdapter;
use Enix\Import\Adapters\Typo3DbAdapter;
use Enix\Import\Adapters\XenForoDbAdapter;
use Enix\Import\Adapters\InvisionDbAdapter;
use Enix\Import\Adapters\SqlDumpAutoAdapter;
use Enix\Import\Adapters\WordPressSqlAdapter;
use Enix\Import\Adapters\WooCommerceSqlAdapter;
use Enix\Import\Adapters\DrupalSqlAdapter;

class ImportCatalog
{
    /** @return array<string, ImportAdapterInterface> */
    public static function adapters(): array
    {
        $items = [
            new DleDbAdapter(), new WordPressWxrAdapter(), new WordPressSqlAdapter(), new JoomlaDbAdapter(), new GhostJsonAdapter(),
            new DrupalJsonApiAdapter(), new DrupalSqlAdapter(), new ModxDbAdapter(), new GravArchiveAdapter(), new HugoArchiveAdapter(),
            new JekyllArchiveAdapter(), new InstantCmsDbAdapter(), new WooCommerceCsvAdapter(), new WooCommerceSqlAdapter(), new OpenCartDbAdapter(),
            new PrestaShopDbAdapter(), new PhpBbDbAdapter(), new MyBbDbAdapter(), new SmfDbAdapter(), new XenForoDbAdapter(),
            new InvisionDbAdapter(), new BitrixDbAdapter(), new Typo3DbAdapter(), new SqlDumpAutoAdapter(), new EnixJsonAdapter(),
        ];
        $result = [];
        foreach ($items as $adapter) $result[$adapter->key()] = $adapter;
        return $result;
    }

    public static function get(string $key): ?ImportAdapterInterface
    {
        return self::adapters()[$key] ?? null;
    }

    public static function iconAssetFor(string $key): string
    {
        $aliases = [
            'wordpress_sql' => 'wordpress_sql',
            'drupal_sql' => 'drupal_sql',
            'woocommerce_sql' => 'woocommerce_sql',
        ];
        $key = $aliases[$key] ?? $key;
        return preg_replace('/[^a-z0-9_-]/', '', strtolower($key)) ?: 'sql_backup_auto';
    }

    public static function grouped(): array
    {
        $groups = [
            'cms' => ['title' => 'CMS сайтов', 'items' => []],
            'static' => ['title' => 'Статические генераторы', 'items' => []],
            'marketplace' => ['title' => 'Магазины и каталоги', 'items' => []],
            'forum' => ['title' => 'Форумные движки', 'items' => []],
            'universal' => ['title' => 'Универсальные источники', 'items' => []],
        ];
        foreach (self::adapters() as $key => $adapter) {
            $group = isset($groups[$adapter->group()]) ? $adapter->group() : 'universal';
            $groups[$group]['items'][$key] = [
                'key' => $key,
                'name' => $adapter->label(),
                'description' => $adapter->description(),
                'icon' => $adapter->icon(),
                'icon_asset' => self::iconAssetFor($key),
                'source_kind' => $adapter->sourceKind(),
            ];
        }
        return $groups;
    }
}

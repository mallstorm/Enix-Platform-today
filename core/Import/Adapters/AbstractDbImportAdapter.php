<?php
namespace Enix\Import\Adapters;

use Enix\Import\ExternalMysqliSource;
use Enix\Import\SqlDumpSource;
use Enix\Import\TableSourceInterface;

abstract class AbstractDbImportAdapter extends AbstractImportAdapter
{
    public function sourceKind(): string { return 'sql_dump'; }
    public function acceptedExtensions(): array { return ['sql', 'gz', 'zip']; }
    protected function db(array $source): TableSourceInterface
    {
        if (($source['table_source'] ?? null) instanceof TableSourceInterface) return $source['table_source'];
        return (($source['mode'] ?? 'dump') === 'database') ? new ExternalMysqliSource($source) : new SqlDumpSource($source);
    }
    protected function enabled(array $options, string $key): bool { return !array_key_exists($key, $options) || !empty($options[$key]); }
}

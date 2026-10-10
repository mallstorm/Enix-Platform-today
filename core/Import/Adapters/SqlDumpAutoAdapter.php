<?php
namespace Enix\Import\Adapters;

use Enix\Import\ImportCatalog;
use Enix\Import\SqlDumpDetector;
use Enix\Import\SqlDumpSource;
use RuntimeException;

class SqlDumpAutoAdapter extends AbstractImportAdapter
{
    public function key(): string { return 'sql_backup_auto'; }
    public function label(): string { return 'SQL-бэкап: автоопределение CMS'; }
    public function group(): string { return 'universal'; }
    public function description(): string { return 'Загрузите .sql, .sql.gz или .zip: Enix Platform определит движок и префикс таблиц, затем безопасно извлечёт сущности без выполнения SQL.'; }
    public function icon(): string { return 'SQL'; }
    public function sourceKind(): string { return 'file'; }
    public function acceptedExtensions(): array { return ['sql','gz','zip']; }
    public function defaultPrefix(): string { return ''; }

    public function extract(array $source, array $options = []): array
    {
        $dump = new SqlDumpSource($source);
        $detected = SqlDumpDetector::detect($dump);
        $key = (string)$detected['adapter_key'];
        $adapter = ImportCatalog::get($key);
        if (!$adapter || $adapter === $this) throw new RuntimeException('Для найденной CMS не подключён SQL-адаптер.');
        $package = $adapter->extract(['table_source'=>$dump,'mode'=>'dump','prefix'=>(string)$detected['prefix']], $options);
        $package['metadata']['detected_adapter'] = $key;
        $package['metadata']['detected_label'] = (string)$detected['label'];
        $package['metadata']['detected_prefix'] = (string)$detected['prefix'];
        array_unshift($package['warnings'], 'Автоопределение SQL-бэкапа: ' . $detected['label'] . '; префикс таблиц: ' . ((string)$detected['prefix'] !== '' ? (string)$detected['prefix'] : 'без префикса') . '.');
        return $package;
    }
}

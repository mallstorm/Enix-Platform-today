<?php
namespace Enix\Import\Adapters;

class EnixJsonAdapter extends AbstractImportAdapter
{
    public function key(): string { return 'enix_json'; }
    public function label(): string { return 'JSON Enix Import'; }
    public function group(): string { return 'universal'; }
    public function description(): string { return 'Универсальный JSON-манифест Enix Platform: публикации, страницы, товары и форумные сущности.'; }
    public function icon(): string { return 'JSON'; }
    public function sourceKind(): string { return 'file'; }
    public function acceptedExtensions(): array { return ['json']; }
    public function extract(array $source, array $options = []): array
    {
        $data = $this->readJsonFile($source);
        $package = $this->package(['format' => 'enix-import-json', 'version' => (string)($data['version'] ?? '1')]);
        foreach (array_keys($package) as $key) {
            if (in_array($key, ['metadata','warnings'], true)) continue;
            $package[$key] = isset($data[$key]) && is_array($data[$key]) ? array_slice($data[$key], 0, $this->limit($options)) : [];
        }
        foreach ((array)($data['warnings'] ?? []) as $warning) $package['warnings'][] = (string)$warning;
        return $package;
    }
}

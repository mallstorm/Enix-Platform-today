<?php
namespace EnixExtension\AiContentCenter;

interface AiProviderClientInterface
{
    public function providerId(): string;
    public function providerTitle(): string;
    public function interact(string $input, array $options = []): array;
    public function testConnection(): array;
    /** @return array<int,string> */
    public function listAvailableTextModels(): array;
    /** @return array<int,array<string,mixed>> */
    public function listAvailableModelCatalog(): array;
}

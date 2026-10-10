<?php
namespace Enix\Import;

interface ImportAdapterInterface
{
    public function key(): string;
    public function label(): string;
    public function group(): string;
    public function description(): string;
    public function icon(): string;
    public function sourceKind(): string;
    public function acceptedExtensions(): array;
    public function defaultPrefix(): string;
    public function extract(array $source, array $options = []): array;
}

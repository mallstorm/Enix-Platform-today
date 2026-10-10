<?php
namespace Enix\Import;

interface TableSourceInterface
{
    public function exists(string $name): bool;
    public function rows(string $table, int $limit = 5000): array;
}

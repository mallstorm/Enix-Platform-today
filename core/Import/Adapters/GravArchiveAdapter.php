<?php
namespace Enix\Import\Adapters;
class GravArchiveAdapter extends FlatFileArchiveAdapter { public function key(): string{return 'grav';} public function label(): string{return 'Grav';} public function group(): string{return 'cms';} public function description(): string{return 'ZIP каталога user/pages: Markdown-страницы, публикации и таксономии.';} public function icon(): string{return 'GR';} protected function formatName(): string{return 'grav';} protected function isPage(string $name,array $meta): bool{return !str_contains(strtolower($name),'/blog/');} }

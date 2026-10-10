<?php
namespace Enix\Import\Adapters;
class JekyllArchiveAdapter extends FlatFileArchiveAdapter { public function key(): string{return 'jekyll';} public function label(): string{return 'Jekyll';} public function group(): string{return 'static';} public function description(): string{return 'ZIP проекта: публикации из _posts и Markdown-страницы с YAML frontmatter.';} public function icon(): string{return 'J';} protected function formatName(): string{return 'jekyll';} protected function isPage(string $name,array $meta): bool{return !str_contains(strtolower($name),'_posts/');} }

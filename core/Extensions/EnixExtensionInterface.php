<?php
/**
 * ENIX PLATFORM 1.8.x — базовый контракт внешнего расширения.
 */
namespace Enix\Extensions;

interface EnixExtensionInterface
{
    public function id(): string;
    public function title(): string;
    public function register(ExtensionRegistry $registry): void;
}

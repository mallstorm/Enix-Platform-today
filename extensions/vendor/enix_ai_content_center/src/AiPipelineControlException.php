<?php
namespace EnixExtension\AiContentCenter;

final class AiPipelineControlException extends \RuntimeException
{
    public function __construct(public readonly string $controlAction, string $message)
    {
        parent::__construct($message, 499);
    }
}

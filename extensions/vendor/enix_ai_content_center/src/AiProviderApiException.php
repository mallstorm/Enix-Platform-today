<?php
namespace EnixExtension\AiContentCenter;

use RuntimeException;
use Throwable;

class AiProviderApiException extends RuntimeException
{
    public function __construct(
        string $message,
        int $statusCode=0,
        public readonly string $providerId='',
        public readonly string $errorType='',
        public readonly string $providerCode='',
        public readonly int $retryAfterSeconds=0,
        ?Throwable $previous=null
    ) {
        parent::__construct($message,$statusCode,$previous);
    }
}

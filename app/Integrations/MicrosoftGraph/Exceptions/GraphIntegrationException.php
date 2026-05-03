<?php

namespace App\Integrations\MicrosoftGraph\Exceptions;

use RuntimeException;

class GraphIntegrationException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $statusCode = 0,
        public readonly bool $retryable = false,
        public readonly array $details = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }
}

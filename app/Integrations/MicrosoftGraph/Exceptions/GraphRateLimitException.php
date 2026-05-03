<?php

namespace App\Integrations\MicrosoftGraph\Exceptions;

class GraphRateLimitException extends GraphIntegrationException
{
    public function __construct(
        string $message = 'Graph rate limit reached.',
        string $errorCode = 'GRAPH_RATE_LIMITED',
        int $statusCode = 429,
        public readonly ?int $retryAfterSeconds = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            message: $message,
            errorCode: $errorCode,
            statusCode: $statusCode,
            retryable: true,
            previous: $previous,
        );
    }
}

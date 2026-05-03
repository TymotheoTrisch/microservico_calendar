<?php

namespace App\Integrations\MicrosoftGraph\Exceptions;

class GraphTimeoutException extends GraphIntegrationException
{
    public function __construct(
        string $message = 'Graph request timeout.',
        string $errorCode = 'GRAPH_TIMEOUT',
        int $statusCode = 408,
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

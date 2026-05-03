<?php

namespace App\Integrations\MicrosoftGraph\Exceptions;

class GraphTransientException extends GraphIntegrationException
{
    public function __construct(
        string $message = 'Graph transient error occurred.',
        string $errorCode = 'GRAPH_TRANSIENT_ERROR',
        int $statusCode = 503,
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

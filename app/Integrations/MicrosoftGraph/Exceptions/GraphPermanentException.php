<?php

namespace App\Integrations\MicrosoftGraph\Exceptions;

class GraphPermanentException extends GraphIntegrationException
{
    public function __construct(
        string $message = 'Graph permanent error occurred.',
        string $errorCode = 'GRAPH_PERMANENT_ERROR',
        int $statusCode = 400,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            message: $message,
            errorCode: $errorCode,
            statusCode: $statusCode,
            retryable: false,
            previous: $previous,
        );
    }
}

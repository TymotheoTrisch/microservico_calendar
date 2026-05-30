<?php

namespace App\Integrations\MicrosoftGraph\Exceptions;

class GraphDeltaTokenExpiredException extends GraphIntegrationException
{
    public function __construct(
        string $message = 'Microsoft Graph delta token expired.',
        string $errorCode = 'GRAPH_DELTA_TOKEN_EXPIRED',
        int $statusCode = 410,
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

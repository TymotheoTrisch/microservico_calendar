<?php

namespace App\Integrations\MicrosoftGraph\Exceptions;

class GraphAuthenticationException extends GraphIntegrationException
{
    public function __construct(
        string $message = 'Graph authentication failed.',
        string $errorCode = 'GRAPH_AUTHENTICATION_FAILED',
        int $statusCode = 401,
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

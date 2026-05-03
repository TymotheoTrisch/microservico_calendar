<?php

namespace App\Infrastructure\Logging;

use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Support\Context\RequestContextStore;
use Monolog\LogRecord;

class RequestContextLogProcessor
{
    public function __construct(
        private readonly RequestContextStore $requestContextStore,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $this->requestContextStore->context();
        $sanitizedContext = $this->sensitiveDataSanitizer->sanitizeLogContext($record->context);

        $defaults = [
            'request_id' => $context->requestId,
            'correlation_id' => $context->correlationId,
            'source_system' => $context->sourceSystem,
            'operation_type' => $sanitizedContext['operation_type'] ?? null,
            'entity_type' => $sanitizedContext['entity_type'] ?? null,
            'entity_id' => $sanitizedContext['entity_id'] ?? null,
            'provider' => $sanitizedContext['provider'] ?? null,
            'status' => $sanitizedContext['status'] ?? null,
            'duration_ms' => $sanitizedContext['duration_ms'] ?? null,
            'error_code' => $sanitizedContext['error_code'] ?? null,
            'error_message' => $this->sensitiveDataSanitizer->sanitizeMessage(
                is_string($sanitizedContext['error_message'] ?? null)
                    ? $sanitizedContext['error_message']
                    : null,
            ),
        ];

        return $record->with(
            message: $this->sensitiveDataSanitizer->sanitizeMessage($record->message) ?? $record->message,
            context: $sanitizedContext,
            extra: $this->sensitiveDataSanitizer->sanitizeLogContext(array_merge($defaults, $record->extra)),
        );
    }
}

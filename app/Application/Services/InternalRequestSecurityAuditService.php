<?php

namespace App\Application\Services;

use App\Application\Contracts\AuditLogRepositoryInterface;
use App\Domain\Shared\Entities\AuditLog;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Support\Context\RequestContextStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class InternalRequestSecurityAuditService
{
    public function __construct(
        private readonly AuditLogRepositoryInterface $auditLogRepository,
        private readonly RequestContextStore $requestContextStore,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
    ) {
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        Request $request,
        string $operationType,
        string $status,
        string $errorCode,
        string $message,
        ?string $sourceSystem = null,
        array $metadata = [],
    ): void {
        try {
            $context = $this->requestContextStore->context();
            $resolvedSourceSystem = $sourceSystem
                ?? $request->attributes->get('source_system')
                ?? $request->headers->get('X-Source-System')
                ?? 'unknown';

            $this->auditLogRepository->create(new AuditLog(
                id: (string) Str::uuid(),
                requestId: $context->requestId,
                correlationId: $context->correlationId,
                sourceSystem: is_string($resolvedSourceSystem) && trim($resolvedSourceSystem) !== ''
                    ? trim($resolvedSourceSystem)
                    : 'unknown',
                operationType: $operationType,
                entityType: 'api_request',
                entityId: null,
                provider: null,
                status: $status,
                durationMs: null,
                errorCode: $errorCode,
                errorMessage: $this->sensitiveDataSanitizer->sanitizeMessage($message),
                metadata: $this->sensitiveDataSanitizer->maskArray(array_merge([
                    'method' => $request->method(),
                    'path' => $request->getPathInfo(),
                    'route' => $request->route()?->uri() ?? $request->path(),
                    'client_ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'consumer_id' => $request->attributes->get('consumer_id'),
                    'entra_app_id' => $request->attributes->get('entra_app_id'),
                ], $metadata)),
                createdAt: now()->toImmutable(),
            ));
        } catch (\Throwable $throwable) {
            if (app()->environment('testing')) {
                return;
            }

            Log::warning('Failed to persist internal security audit log.', [
                'operation_type' => $operationType,
                'status' => $status,
                'error_code' => $errorCode,
            ]);
        }
    }
}

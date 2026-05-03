<?php

namespace App\Support\Http;

use App\Application\Services\InternalRequestAbuseMonitor;
use App\Application\Services\InternalRequestSecurityAuditService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InternalSecurityFailureResponder
{
    public function __construct(
        private readonly InternalRequestAbuseMonitor $abuseMonitor,
        private readonly InternalRequestSecurityAuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function deny(
        Request $request,
        string $operationType,
        string $failureType,
        string $message,
        string $errorCode,
        int $status,
        ?string $sourceSystem = null,
        array $metadata = [],
        bool $countAgainstInvalidLimiter = true,
    ): Response {
        if ($countAgainstInvalidLimiter) {
            $retryAfter = $this->abuseMonitor->registerInvalidAttempt($request, $failureType);

            if ($retryAfter !== null) {
                $this->auditService->record(
                    request: $request,
                    operationType: 'security.rate_limit',
                    status: 'blocked',
                    errorCode: 'INTERNAL_RATE_LIMIT_EXCEEDED',
                    message: 'The internal rate limit was exceeded for this consumer.',
                    sourceSystem: $sourceSystem,
                    metadata: array_merge($metadata, [
                        'failure_type' => $failureType,
                        'retry_after' => $retryAfter,
                    ]),
                );

                $response = ApiErrorResponse::make(
                    request: $request,
                    message: 'The internal rate limit was exceeded for this consumer.',
                    errorCode: 'INTERNAL_RATE_LIMIT_EXCEEDED',
                    status: 429,
                );
                $response->headers->set('Retry-After', (string) $retryAfter);

                return $response;
            }
        }

        $this->auditService->record(
            request: $request,
            operationType: $operationType,
            status: 'blocked',
            errorCode: $errorCode,
            message: $message,
            sourceSystem: $sourceSystem,
            metadata: $metadata,
        );

        return ApiErrorResponse::make(
            request: $request,
            message: $message,
            errorCode: $errorCode,
            status: $status,
        );
    }

    public function enforceAuthenticatedRateLimit(Request $request, string $consumerId): ?Response
    {
        $retryAfter = $this->abuseMonitor->registerAuthenticatedRequest($request, $consumerId);

        if ($retryAfter === null) {
            return null;
        }

        $this->auditService->record(
            request: $request,
            operationType: 'security.rate_limit',
            status: 'blocked',
            errorCode: 'INTERNAL_RATE_LIMIT_EXCEEDED',
            message: 'The internal rate limit was exceeded for this consumer.',
            sourceSystem: $consumerId,
            metadata: [
                'failure_type' => 'authenticated_request_rate_limit',
                'retry_after' => $retryAfter,
            ],
        );

        $response = ApiErrorResponse::make(
            request: $request,
            message: 'The internal rate limit was exceeded for this consumer.',
            errorCode: 'INTERNAL_RATE_LIMIT_EXCEEDED',
            status: 429,
        );
        $response->headers->set('Retry-After', (string) $retryAfter);

        return $response;
    }
}

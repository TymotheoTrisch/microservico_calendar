<?php

namespace App\Application\Services;

use App\Application\Contracts\AuditLogRepositoryInterface;
use App\Application\Contracts\IntegrationErrorRepositoryInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\Shared\Entities\AuditLog;
use App\Domain\Shared\Entities\IntegrationError;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Integrations\MicrosoftGraph\Clients\GraphExceptionClassifier;
use App\Integrations\MicrosoftGraph\Exceptions\GraphIntegrationException;
use App\Support\Context\RequestContextStore;
use Illuminate\Support\Str;
use Throwable;

class GraphEventSyncFailureService
{
    public function __construct(
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        private readonly IntegrationErrorRepositoryInterface $integrationErrorRepository,
        private readonly AuditLogRepositoryInterface $auditLogRepository,
        private readonly RequestContextStore $requestContextStore,
        private readonly GraphExceptionClassifier $exceptionClassifier,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
    ) {
    }

    public function recordFailure(
        string $syncJobId,
        string $eventId,
        string $sourceSystem,
        string $operationType,
        Throwable $throwable,
    ): void {
        $syncJob = $this->syncJobWriteRepository->findById($syncJobId);

        if ($syncJob !== null && $syncJob->status === 'completed') {
            return;
        }

        $graphException = $throwable instanceof GraphIntegrationException
            ? $throwable
            : $this->exceptionClassifier->classify($throwable);

        $errorMessage = $this->sanitizeMessage($graphException->getMessage());

        $this->syncJobWriteRepository->markFailed(
            syncJobId: $syncJobId,
            errorCode: $graphException->errorCode,
            errorMessage: $errorMessage,
        );

        $this->integrationErrorRepository->create(new IntegrationError(
            id: (string) Str::uuid(),
            provider: 'microsoft_graph',
            operationType: $operationType,
            entityType: 'calendar_event',
            entityId: $eventId,
            sourceSystem: $sourceSystem,
            errorCode: $graphException->errorCode,
            errorMessage: $errorMessage,
            payload: $this->sensitiveDataSanitizer->maskArray(['sync_job_id' => $syncJobId]),
            retryable: $graphException->isRetryable(),
            occurredAt: now()->toImmutable(),
            resolvedAt: null,
            createdAt: now()->toImmutable(),
            updatedAt: now()->toImmutable(),
        ));

        $context = $this->requestContextStore->context();

        $this->auditLogRepository->create(new AuditLog(
            id: (string) Str::uuid(),
            requestId: $context->requestId,
            correlationId: $context->correlationId,
            sourceSystem: $sourceSystem,
            operationType: $operationType,
            entityType: 'calendar_event',
            entityId: $eventId,
            provider: 'microsoft_graph',
            status: 'failed',
            durationMs: null,
            errorCode: $graphException->errorCode,
            errorMessage: $errorMessage,
            metadata: $this->sensitiveDataSanitizer->maskArray(['sync_job_id' => $syncJobId]),
            createdAt: now()->toImmutable(),
        ));
    }

    private function sanitizeMessage(string $message): string
    {
        $sanitized = $this->sensitiveDataSanitizer->sanitizeMessage($message) ?? '';

        if ($sanitized === '') {
            return 'Graph synchronization failed.';
        }

        return $sanitized;
    }
}

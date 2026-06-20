<?php

namespace App\Application\Services;

use App\Application\Contracts\AuditLogRepositoryInterface;
use App\Domain\Shared\Entities\AuditLog;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use App\Support\Context\RequestContextStore;
use Illuminate\Support\Str;

class GraphSyncAuditWriter
{
    public function __construct(
        private readonly AuditLogRepositoryInterface $auditLogRepository,
        private readonly RequestContextStore $requestContextStore,
        private readonly SensitiveDataSanitizer $sensitiveDataSanitizer,
    ) {
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function write(
        string $sourceSystem,
        string $operationType,
        string $entityType,
        ?string $entityId,
        string $status,
        ?int $durationMs = null,
        ?string $errorCode = null,
        ?string $errorMessage = null,
        ?array $metadata = null,
    ): void {
        $context = $this->requestContextStore->context();

        $this->auditLogRepository->create(new AuditLog(
            id: (string) Str::uuid(),
            requestId: $context->requestId,
            correlationId: $context->correlationId,
            sourceSystem: $sourceSystem,
            operationType: $operationType,
            entityType: $entityType,
            entityId: $entityId,
            provider: 'microsoft_graph',
            status: $status,
            durationMs: $durationMs,
            errorCode: $errorCode,
            errorMessage: $this->sensitiveDataSanitizer->sanitizeMessage($errorMessage),
            metadata: $this->sensitiveDataSanitizer->maskArray($metadata),
            createdAt: now()->toImmutable(),
        ));
    }

    public function elapsedMs(int $startedAt): int
    {
        return max(0, (int) ((hrtime(true) - $startedAt) / 1_000_000));
    }
}

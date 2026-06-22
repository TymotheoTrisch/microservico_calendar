<?php

namespace App\Application\Services;

final class SyncRequestAuditWriter
{
    public function __construct(private readonly AuditTrailService $auditTrailService)
    {
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $sourceSystem,
        string $operationType,
        string $entityType,
        string $entityId,
        string $status,
        int $startedAt,
        array $metadata = [],
        string $provider = 'microsoft_graph',
    ): void {
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: $operationType,
            entityType: $entityType,
            entityId: $entityId,
            status: $status,
            provider: $provider,
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: $metadata,
        );
    }
}

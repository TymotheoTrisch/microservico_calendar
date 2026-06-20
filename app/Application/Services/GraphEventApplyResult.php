<?php

namespace App\Application\Services;

final readonly class GraphEventApplyResult
{
    /**
     * @param  array<string, mixed>|null  $auditMetadata
     */
    public function __construct(
        public int $processedCount,
        public string $action,
        public ?string $calendarEventId = null,
        public ?string $skipReason = null,
        public ?array $auditMetadata = null,
        public bool $projectedReadModel = false,
    ) {
    }
}

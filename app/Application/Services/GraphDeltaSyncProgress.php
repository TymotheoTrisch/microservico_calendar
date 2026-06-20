<?php

namespace App\Application\Services;

final class GraphDeltaSyncProgress
{
    public int $processedCount = 0;

    public int $deltaItemCount = 0;

    public int $hydrationGetCount = 0;

    public int $pageCount = 0;

    public function __construct(
        public ?string $latestDeltaToken,
    ) {
    }
}

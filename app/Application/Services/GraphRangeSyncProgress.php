<?php

namespace App\Application\Services;

final class GraphRangeSyncProgress
{
    public int $processedCount = 0;

    public int $hydrationGetCount = 0;

    public int $rangeItemCount = 0;
}

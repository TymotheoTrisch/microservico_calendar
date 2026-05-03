<?php

namespace App\Application\DTOs;

final readonly class SyncOperationAccepted
{
    public function __construct(
        public string $syncJobId,
        public string $operation,
        public string $status,
    ) {
    }
}

<?php

namespace App\Application\DTOs;

final readonly class ConsumerConfigSyncResult
{
    /**
     * @param  array<int, string>  $createdConsumers
     * @param  array<int, string>  $updatedConsumers
     * @param  array<int, string>  $disabledConsumers
     * @param  array<int, string>  $unchangedConsumers
     * @param  array<int, string>  $warnings
     */
    public function __construct(
        public bool $dryRun,
        public int $consumersRead,
        public array $createdConsumers,
        public array $updatedConsumers,
        public array $disabledConsumers,
        public array $unchangedConsumers,
        public array $warnings = [],
    ) {
    }
}

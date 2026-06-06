<?php

namespace App\Application\Auth\DTOs;

use App\Infrastructure\Persistence\Models\ApiConsumerCredentialModel;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;

final readonly class TrustedApplicationContext
{
    /**
     * @param  array<int, string>  $permissions
     * @param  array<int, string>  $scopes
     */
    public function __construct(
        public ApiConsumerCredentialModel $credential,
        public ApiConsumerModel $consumer,
        public string $sourceSystem,
        public array $permissions,
        public array $scopes,
    ) {}
}

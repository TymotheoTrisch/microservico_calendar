<?php

namespace App\Application\Auth\DTOs;

use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Infrastructure\Persistence\Models\AuthSessionModel;

final readonly class AppSessionContext
{
    public function __construct(
        public AuthSessionModel $session,
        public ApiConsumerModel $consumer,
        public OperationalActor $actor,
    ) {}
}

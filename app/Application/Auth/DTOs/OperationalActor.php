<?php

namespace App\Application\Auth\DTOs;

final readonly class OperationalActor
{
    /**
     * @param  array<int, string>  $permissions
     * @param  array<int, string>  $scopes
     * @param  array<string, mixed>  $actorMetadata
     */
    public function __construct(
        public string $subjectType,
        public ?string $subjectId,
        public ?string $apiConsumerId,
        public ?string $consumerId,
        public ?string $calendarAccountId,
        public ?string $ownerEmail,
        public ?string $sourceSystem,
        public string $authMode,
        public array $permissions,
        public array $scopes,
        public array $operations,
        public array $actorMetadata = [],
    ) {}
}

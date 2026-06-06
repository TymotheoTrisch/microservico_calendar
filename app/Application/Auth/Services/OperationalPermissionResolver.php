<?php

namespace App\Application\Auth\Services;

use App\Application\Auth\DTOs\OperationalActor;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;

class OperationalPermissionResolver
{
    public function actorForServiceConsumer(ApiConsumerModel $consumer): OperationalActor
    {
        $consumer->loadMissing(['scopes', 'operations']);

        return new OperationalActor(
            subjectType: 'trusted_service',
            subjectId: (string) $consumer->id,
            apiConsumerId: (string) $consumer->id,
            consumerId: (string) $consumer->consumer_id,
            calendarAccountId: null,
            ownerEmail: null,
            sourceSystem: (string) $consumer->source_system,
            authMode: 'trusted_application',
            permissions: $consumer->operations->pluck('operation')->map(fn ($value): string => (string) $value)->values()->all(),
            scopes: $consumer->scopes->pluck('scope')->map(fn ($value): string => (string) $value)->values()->all(),
            operations: $consumer->operations->pluck('operation')->map(fn ($value): string => (string) $value)->values()->all(),
            actorMetadata: [
                'consumer_id' => (string) $consumer->consumer_id,
                'display_name' => (string) $consumer->display_name,
            ],
        );
    }
}

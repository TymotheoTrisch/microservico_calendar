<?php

namespace App\Infrastructure\Persistence\Mappers;

use App\Domain\Shared\Entities\SyncCheckpoint;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use DateTimeImmutable;

class SyncCheckpointModelMapper
{
    public function toDomain(SyncCheckpointModel $model): SyncCheckpoint
    {
        return new SyncCheckpoint(
            id: (string) $model->getAttribute('id'),
            calendarAccountId: $model->getAttribute('calendar_account_id'),
            provider: (string) $model->getAttribute('provider'),
            checkpointKey: (string) $model->getAttribute('checkpoint_key'),
            checkpointToken: $model->getAttribute('checkpoint_token'),
            syncedAt: $model->getAttribute('synced_at') !== null
                ? DateTimeImmutable::createFromInterface($model->getAttribute('synced_at'))
                : null,
            metadata: $model->getAttribute('metadata'),
            createdAt: DateTimeImmutable::createFromInterface($model->getAttribute('created_at')),
            updatedAt: DateTimeImmutable::createFromInterface($model->getAttribute('updated_at')),
        );
    }
}

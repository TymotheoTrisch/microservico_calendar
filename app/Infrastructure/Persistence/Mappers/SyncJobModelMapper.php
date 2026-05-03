<?php

namespace App\Infrastructure\Persistence\Mappers;

use App\Domain\Shared\Entities\SyncJob;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use DateTimeImmutable;

class SyncJobModelMapper
{
    public function toDomain(SyncJobModel $model): SyncJob
    {
        return new SyncJob(
            id: (string) $model->getAttribute('id'),
            jobType: (string) $model->getAttribute('job_type'),
            sourceSystem: $model->getAttribute('source_system'),
            status: (string) $model->getAttribute('status'),
            provider: $model->getAttribute('provider'),
            calendarAccountId: $model->getAttribute('calendar_account_id'),
            startedAt: $model->getAttribute('started_at') !== null
                ? DateTimeImmutable::createFromInterface($model->getAttribute('started_at'))
                : null,
            finishedAt: $model->getAttribute('finished_at') !== null
                ? DateTimeImmutable::createFromInterface($model->getAttribute('finished_at'))
                : null,
            checkpointToken: $model->getAttribute('checkpoint_token'),
            processedCount: (int) $model->getAttribute('processed_count'),
            failedCount: (int) $model->getAttribute('failed_count'),
            errorCode: $model->getAttribute('error_code'),
            errorMessage: $model->getAttribute('error_message'),
            payload: $model->getAttribute('payload'),
            createdAt: DateTimeImmutable::createFromInterface($model->getAttribute('created_at')),
            updatedAt: DateTimeImmutable::createFromInterface($model->getAttribute('updated_at')),
        );
    }
}

<?php

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Domain\Shared\Entities\SyncJob;
use App\Infrastructure\Persistence\Mappers\SyncJobModelMapper;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Support\Str;

class EloquentSyncJobWriteRepository implements SyncJobWriteRepositoryInterface
{
    public function __construct(
        private readonly SyncJobModelMapper $mapper,
    ) {
    }

    public function createPending(
        string $jobType,
        string $sourceSystem,
        string $provider,
        ?array $payload = null,
        ?string $calendarAccountId = null,
    ): SyncJob {
        $model = new SyncJobModel();
        $model->id = (string) Str::uuid();
        $model->job_type = $jobType;
        $model->source_system = $sourceSystem;
        $model->status = 'pending';
        $model->provider = $provider;
        $model->calendar_account_id = $calendarAccountId;
        $model->started_at = null;
        $model->finished_at = null;
        $model->processed_count = 0;
        $model->failed_count = 0;
        $model->error_code = null;
        $model->error_message = null;
        $model->payload = $payload;
        $model->save();
        $model->refresh();

        return $this->mapper->toDomain($model);
    }

    public function findById(string $syncJobId): ?SyncJob
    {
        $model = SyncJobModel::query()->find($syncJobId);

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findActiveByTypeAndCalendarAccount(string $jobType, string $calendarAccountId): ?SyncJob
    {
        $model = SyncJobModel::query()
            ->where('job_type', $jobType)
            ->where('calendar_account_id', $calendarAccountId)
            ->whereIn('status', ['pending', 'processing'])
            ->latest('created_at')
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function findActiveByTypesAndCalendarAccount(array $jobTypes, string $calendarAccountId): array
    {
        return SyncJobModel::query()
            ->whereIn('job_type', $jobTypes)
            ->where('calendar_account_id', $calendarAccountId)
            ->whereIn('status', ['pending', 'processing'])
            ->orderBy('created_at')
            ->get()
            ->map(fn (SyncJobModel $model): SyncJob => $this->mapper->toDomain($model))
            ->all();
    }

    public function markProcessing(string $syncJobId): void
    {
        SyncJobModel::query()
            ->where('id', $syncJobId)
            ->update([
                'status' => 'processing',
                'started_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function markCompleted(string $syncJobId, int $processedCount = 1, ?string $checkpointToken = null): void
    {
        SyncJobModel::query()
            ->where('id', $syncJobId)
            ->update([
                'status' => 'completed',
                'finished_at' => now(),
                'processed_count' => $processedCount,
                'failed_count' => 0,
                'checkpoint_token' => $checkpointToken,
                'error_code' => null,
                'error_message' => null,
                'updated_at' => now(),
            ]);
    }

    public function markFailed(string $syncJobId, string $errorCode, string $errorMessage, int $failedCount = 1): void
    {
        SyncJobModel::query()
            ->where('id', $syncJobId)
            ->update([
                'status' => 'failed',
                'finished_at' => now(),
                'failed_count' => $failedCount,
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
                'updated_at' => now(),
            ]);
    }
}

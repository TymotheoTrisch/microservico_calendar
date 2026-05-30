<?php

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\SyncCheckpointRepositoryInterface;
use App\Domain\Shared\Entities\SyncCheckpoint;
use App\Infrastructure\Persistence\Mappers\SyncCheckpointModelMapper;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use DateTimeImmutable;
use Illuminate\Support\Str;

class EloquentSyncCheckpointRepository implements SyncCheckpointRepositoryInterface
{
    public function __construct(
        private readonly SyncCheckpointModelMapper $mapper,
    ) {
    }

    public function findByProviderAndKey(string $provider, string $checkpointKey): ?SyncCheckpoint
    {
        $model = SyncCheckpointModel::query()
            ->where('provider', $provider)
            ->where('checkpoint_key', $checkpointKey)
            ->first();

        return $model !== null ? $this->mapper->toDomain($model) : null;
    }

    public function invalidate(
        string $provider,
        string $checkpointKey,
        ?string $calendarAccountId,
        string $reason,
        ?array $metadata = null,
    ): SyncCheckpoint {
        return $this->upsert(
            provider: $provider,
            checkpointKey: $checkpointKey,
            calendarAccountId: $calendarAccountId,
            checkpointToken: null,
            syncedAt: new DateTimeImmutable(),
            metadata: array_merge($metadata ?? [], [
                'checkpoint_status' => 'expired',
                'invalidated_reason' => $reason,
                'invalidated_at' => now()->toAtomString(),
            ]),
        );
    }

    public function upsert(
        string $provider,
        string $checkpointKey,
        ?string $calendarAccountId,
        ?string $checkpointToken,
        ?DateTimeImmutable $syncedAt,
        ?array $metadata = null,
    ): SyncCheckpoint {
        $model = SyncCheckpointModel::query()
            ->where('provider', $provider)
            ->where('checkpoint_key', $checkpointKey)
            ->first();

        if ($model === null) {
            $model = new SyncCheckpointModel();
            $model->id = (string) Str::uuid();
            $model->provider = $provider;
            $model->checkpoint_key = $checkpointKey;
        }

        $model->calendar_account_id = $calendarAccountId;
        $model->checkpoint_token = $checkpointToken;
        $model->synced_at = $syncedAt?->format(\DateTimeInterface::ATOM);
        $model->metadata = $metadata;
        $model->save();
        $model->refresh();

        return $this->mapper->toDomain($model);
    }
}

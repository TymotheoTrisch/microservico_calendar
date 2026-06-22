<?php

namespace App\Application\Services;

use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Application\DTOs\SyncAccountRecoveryResult;
use App\Domain\Shared\Entities\SyncJob;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Integrations\MicrosoftGraph\Clients\GraphRateLimitGuard;
use App\Support\Enums\SyncJobType;
use Illuminate\Support\Facades\DB;

final class SyncRecoveryService
{
    public function __construct(
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        private readonly SyncAdministrationAccountResolver $accountResolver,
        private readonly SyncRequestAuditWriter $auditWriter,
        private readonly GraphRateLimitGuard $graphRateLimitGuard,
        private readonly SyncCheckpointLifecycleService $syncCheckpointLifecycleService,
    ) {
    }

    public function recoverAccountSync(
        string $calendarAccountReference,
        string $sourceSystem,
        bool $clearRateLimit = true,
        bool $failActiveJobs = true,
        bool $force = false,
        ?int $minAgeSeconds = null,
    ): SyncAccountRecoveryResult {
        $startedAt = hrtime(true);
        $account = $this->accountResolver->requireAccount($calendarAccountReference, $sourceSystem);
        $this->accountResolver->authorizeAccount($account, 'sync.recover');
        $effectiveMinAgeSeconds = max(0, $minAgeSeconds ?? (int) config('services.sync.stale_job_seconds', 300));
        $rateLimitBucketsCleared = 0;
        $rateLimitIdentifiersCleared = [];

        if ($clearRateLimit) {
            foreach ($this->rateLimitIdentifiers($account->ownerEmail, $account->providerAccountId) as $identifier) {
                $cleared = $this->graphRateLimitGuard->clear($sourceSystem, $identifier);
                $rateLimitBucketsCleared += $cleared;

                if ($cleared > 0) {
                    $rateLimitIdentifiersCleared[] = $identifier;
                }
            }
        }

        $failedSyncJobIds = [];

        if ($failActiveJobs) {
            foreach ($this->activeAccountSyncJobs($account->id) as $syncJob) {
                if (! $force && ! $this->syncJobIsStale($syncJob, $effectiveMinAgeSeconds)) {
                    continue;
                }

                $this->syncJobWriteRepository->markFailed(
                    syncJobId: $syncJob->id,
                    errorCode: 'SYNC_ADMIN_RECOVERY',
                    errorMessage: 'Sync job was marked failed by the sync account recovery endpoint.',
                );
                $failedSyncJobIds[] = $syncJob->id;
            }
        }

        $checkpointCleared = false;
        $checkpointKey = sprintf('calendar_account:%s', $account->id);
        $checkpoint = $this->syncCheckpointLifecycleService->get('microsoft_graph', $checkpointKey);

        if ($checkpoint !== null && ($checkpoint->metadata['checkpoint_status'] ?? null) === 'expired') {
            $this->syncCheckpointLifecycleService->invalidate(
                provider: 'microsoft_graph',
                checkpointKey: $checkpointKey,
                calendarAccountId: $account->id,
                reason: 'SYNC_ADMIN_RECOVERY',
                metadata: array_merge($checkpoint->metadata ?? [], [
                    'recovered_by_admin' => true,
                    'sync_account_recovery_at' => now()->toAtomString(),
                ]),
            );
            $checkpointCleared = true;
        }

        CalendarAccountModel::query()
            ->where('id', $account->id)
            ->update([
                'requires_resync' => $checkpointCleared ? false : DB::raw('requires_resync'),
                'checkpoint_status' => $checkpointCleared ? 'reset' : DB::raw('checkpoint_status'),
                'last_sync_error_code' => $checkpointCleared ? null : DB::raw('last_sync_error_code'),
                'last_sync_error_message' => $checkpointCleared ? null : DB::raw('last_sync_error_message'),
                'updated_at' => now(),
            ]);

        $activeSyncJobIds = array_map(
            static fn (SyncJob $syncJob): string => $syncJob->id,
            $this->activeAccountSyncJobs($account->id),
        );

        $this->auditWriter->record($sourceSystem, 'sync_account_recovery', 'calendar_account', $account->id, 'completed', $startedAt, [
            'clear_rate_limit' => $clearRateLimit,
            'fail_active_jobs' => $failActiveJobs,
            'force' => $force,
            'min_age_seconds' => $effectiveMinAgeSeconds,
            'rate_limit_buckets_cleared' => $rateLimitBucketsCleared,
            'failed_sync_job_ids' => $failedSyncJobIds,
            'active_sync_job_ids' => $activeSyncJobIds,
            'expired_checkpoint_reset' => $checkpointCleared,
        ]);

        return new SyncAccountRecoveryResult(
            calendarAccountId: $account->id,
            ownerEmail: $account->ownerEmail,
            operation: 'sync_account_recovery',
            force: $force,
            minAgeSeconds: $effectiveMinAgeSeconds,
            rateLimitBucketsCleared: $rateLimitBucketsCleared,
            rateLimitIdentifiersCleared: $rateLimitIdentifiersCleared,
            activeSyncJobsMarkedFailed: count($failedSyncJobIds),
            failedSyncJobIds: $failedSyncJobIds,
            activeSyncJobsRemaining: count($activeSyncJobIds),
            activeSyncJobIds: $activeSyncJobIds,
        );
    }

    /**
     * @return array<int, SyncJob>
     */
    private function activeAccountSyncJobs(string $calendarAccountId): array
    {
        return $this->syncJobWriteRepository->findActiveByTypesAndCalendarAccount(
            [
                SyncJobType::SYNC_FULL_ACCOUNT->value,
                SyncJobType::SYNC_INCREMENTAL_ACCOUNT->value,
                SyncJobType::SYNC_RANGE_ACCOUNT->value,
            ],
            $calendarAccountId,
        );
    }

    private function syncJobIsStale(SyncJob $syncJob, int $minAgeSeconds): bool
    {
        $referenceAt = $syncJob->status === 'processing'
            ? ($syncJob->startedAt ?? $syncJob->updatedAt)
            : $syncJob->createdAt;

        return $referenceAt->getTimestamp() <= now()->subSeconds($minAgeSeconds)->getTimestamp();
    }

    /**
     * @return array<int, string>
     */
    private function rateLimitIdentifiers(string $ownerEmail, ?string $providerAccountId): array
    {
        return array_values(array_unique(array_filter([
            $providerAccountId,
            $ownerEmail,
        ], static fn (?string $identifier): bool => $identifier !== null && $identifier !== '')));
    }
}

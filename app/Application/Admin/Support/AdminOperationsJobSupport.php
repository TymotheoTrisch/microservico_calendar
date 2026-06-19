<?php

namespace App\Application\Admin\Support;

use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class AdminOperationsJobSupport
{
    public function __construct(
        private AdminOperationsReadModelMapper $mapper,
    ) {
    }

    public function jobsSummary(Builder $query): array
    {
        $pendingStatuses = ['pending', 'processing', 'queued', 'running'];
        $failedStatuses = ['failed', 'permanent_error'];
        $acknowledgedExpression = DB::connection()->getDriverName() === 'pgsql'
            ? "(payload->'admin_acknowledgement'->>'acknowledged_at') is not null"
            : "json_extract(payload, '$.admin_acknowledgement.acknowledged_at') is not null";
        $statusSummary = (clone $query)
            ->selectRaw(
                'count(*) as total, '.
                'sum(case when status in (?, ?, ?, ?) then 1 else 0 end) as pending, '.
                'sum(case when status in (?, ?) then 1 else 0 end) as failed_total, '.
                'sum(case when status in (?, ?) and '.$acknowledgedExpression.' then 1 else 0 end) as acknowledged_failed',
                [...$pendingStatuses, ...$failedStatuses, ...$failedStatuses],
            )
            ->first();
        $acknowledgedFailed = (int) ($statusSummary?->getAttribute('acknowledged_failed') ?? 0);
        $failedTotal = (int) ($statusSummary?->getAttribute('failed_total') ?? 0);
        $failed = max(0, $failedTotal - $acknowledgedFailed);

        return [
            'total' => (int) ($statusSummary?->getAttribute('total') ?? 0),
            'pending' => (int) ($statusSummary?->getAttribute('pending') ?? 0),
            'failed' => $failed,
            'acknowledged_failed' => $acknowledgedFailed,
            'reprocessable' => $failed,
        ];
    }

    public static function eventIdFromPayload(mixed $payload): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $eventId = $payload['event_id'] ?? $payload['calendar_event_id'] ?? null;

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    public function integrationErrorsForJob(SyncJobModel $job, ?string $eventId, string $accountId): Collection
    {
        return IntegrationErrorModel::query()
            ->where(function (Builder $query) use ($job, $eventId, $accountId): void {
                $query->where('payload->sync_job_id', $job->getAttribute('id'));

                if ($eventId !== null) {
                    $query->orWhere(fn (Builder $query) => $query->where('entity_type', 'calendar_event')->where('entity_id', $eventId));
                }

                if ($accountId !== '') {
                    $query->orWhere(fn (Builder $query) => $query->where('entity_type', 'calendar_account')->where('entity_id', $accountId));
                }
            })
            ->orderByDesc('occurred_at')
            ->limit(20)
            ->get();
    }

    public function auditLogsForJob(SyncJobModel $job, ?string $eventId, string $accountId): Collection
    {
        return AuditLogModel::query()
            ->where(function (Builder $query) use ($job, $eventId, $accountId): void {
                $query->where('metadata->sync_job_id', $job->getAttribute('id'))
                    ->orWhere('entity_id', $job->getAttribute('id'));

                if ($eventId !== null) {
                    $query->orWhere(fn (Builder $query) => $query->where('entity_type', 'calendar_event')->where('entity_id', $eventId));
                }

                if ($accountId !== '') {
                    $query->orWhere(fn (Builder $query) => $query->where('entity_type', 'calendar_account')->where('entity_id', $accountId));
                }
            })
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();
    }

    public function jobRecommendedAction(SyncJobModel $job): string
    {
        if ($this->isExpiredDeltaTokenFailure(
            (string) $job->getAttribute('error_code'),
            (string) $job->getAttribute('error_message'),
        )) {
            return 'run_full_sync';
        }

        return match ((string) $job->getAttribute('status')) {
            'failed' => 'reprocess_failed_job',
            'pending', 'processing' => 'wait_for_worker',
            'completed' => 'none',
            default => 'inspect_job',
        };
    }

    public function isExpiredDeltaTokenFailure(?string $errorCode, ?string $errorMessage): bool
    {
        if ($errorCode === 'GRAPH_DELTA_TOKEN_EXPIRED') {
            return true;
        }

        $message = mb_strtolower((string) $errorMessage);

        return $errorCode === 'GRAPH_PERMANENT_ERROR'
            && (str_contains($message, 'syncstatenotfound')
                || str_contains($message, 'sync state generation')
                || str_contains($message, 'deltatoken')
                || str_contains($message, 'delta token'));
    }
}

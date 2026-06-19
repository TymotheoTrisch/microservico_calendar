<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\Support\AdminOperationsPaginator;
use App\Application\Admin\Support\AdminSchemaInspector;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Exceptions\SyncJobNotFoundException;
use App\Support\Utils\OperationalDateTimeFormatter;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AdminJobsQuery extends AdminOperationsQuerySupport
{
    public function list(array $filters): array
    {
        $query = $this->jobsBaseQuery($filters);

        foreach (['status', 'job_type', 'source_system', 'provider', 'calendar_account_id'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (in_array(($filters['status'] ?? ''), ['failed', 'permanent_error'], true)) {
            if (($filters['acknowledgement_status'] ?? '') === 'acknowledged') {
                $query->whereNotNull('payload->admin_acknowledgement->acknowledged_at');
            } elseif (($filters['acknowledgement_status'] ?? '') === 'unacknowledged') {
                $query->whereNull('payload->admin_acknowledgement->acknowledged_at');
            }
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(cast(id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(job_type) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_message) like ?', ['%'.$search.'%']);
            });
        }

        $summary = $this->jobsSummary(clone $query);
        $page = $this->paginator->paginate(
            $query->select($this->syncJobListColumns())->orderByDesc('updated_at')->orderByDesc('created_at'),
            $filters,
            fn (SyncJobModel $job): array => $this->mapSyncJob($job, false),
        );

        return $page + ['summary' => $summary];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(string $syncJobId): array
    {
        $job = SyncJobModel::query()->with('account')->find($syncJobId);

        if (! $job instanceof SyncJobModel || ! $this->canReadJob($job)) {
            throw new SyncJobNotFoundException($syncJobId);
        }

        $payload = $job->getAttribute('payload');
        $eventId = $this->eventIdFromPayload($payload);
        $accountId = (string) ($job->getAttribute('calendar_account_id') ?? (is_array($payload) ? ($payload['calendar_account_id'] ?? '') : ''));
        $event = $eventId !== null ? CalendarEventModel::withTrashed()->find($eventId) : null;
        $account = $job->account instanceof CalendarAccountModel
            ? $job->account
            : ($accountId !== '' ? CalendarAccountModel::withTrashed()->find($accountId) : null);
        $errors = $this->integrationErrorsForJob($job, $eventId, $accountId);
        $auditLogs = $this->auditLogsForJob($job, $eventId, $accountId);

        return [
            'job' => $this->mapSyncJob($job),
            'related_event' => $event instanceof CalendarEventModel ? [
                'id' => $event->getAttribute('id'),
                'title' => $event->getAttribute('title'),
                'owner_email' => $event->getAttribute('owner_email'),
                'source_system' => $event->getAttribute('source_system'),
                'status' => $event->getAttribute('status'),
                'starts_at' => $this->formatEventDate($event->getAttribute('starts_at')),
                'ends_at' => $this->formatEventDate($event->getAttribute('ends_at')),
                'deleted_at' => $this->formatDate($event->getAttribute('deleted_at')),
            ] : null,
            'related_account' => $account instanceof CalendarAccountModel ? [
                'id' => $account->getAttribute('id'),
                'owner_email' => $account->getAttribute('owner_email'),
                'sync_enabled' => (bool) $account->getAttribute('sync_enabled'),
                'last_synced_at' => $this->formatDate($account->getAttribute('last_synced_at')),
                'team_code' => $account->getAttribute('team_code'),
                'sector_code' => $account->getAttribute('sector_code'),
            ] : null,
            'integration_errors' => $errors->map(fn (IntegrationErrorModel $error): array => [
                'id' => $error->getAttribute('id'),
                'operation_type' => $error->getAttribute('operation_type'),
                'entity_type' => $error->getAttribute('entity_type'),
                'entity_id' => $error->getAttribute('entity_id'),
                'error_code' => $error->getAttribute('error_code'),
                'error_message' => $this->sanitizer->sanitizeMessage($error->getAttribute('error_message')),
                'retryable' => (bool) $error->getAttribute('retryable'),
                'occurred_at' => $this->formatDate($error->getAttribute('occurred_at')),
                'payload' => $this->sanitizer->maskArray($error->getAttribute('payload')),
            ])->values()->all(),
            'audit_logs' => $auditLogs->map(fn (AuditLogModel $log): array => [
                'id' => $log->getAttribute('id'),
                'operation_type' => $log->getAttribute('operation_type'),
                'entity_type' => $log->getAttribute('entity_type'),
                'entity_id' => $log->getAttribute('entity_id'),
                'status' => $log->getAttribute('status'),
                'error_code' => $log->getAttribute('error_code'),
                'error_message' => $this->sanitizer->sanitizeMessage($log->getAttribute('error_message')),
                'metadata' => $this->sanitizer->maskArray($log->getAttribute('metadata')),
                'created_at' => $this->formatDate($log->getAttribute('created_at')),
            ])->values()->all(),
            'timeline' => $this->jobTimeline($job, $errors, $auditLogs),
            'recommended_action' => $this->jobRecommendedAction($job),
        ];
    }
}

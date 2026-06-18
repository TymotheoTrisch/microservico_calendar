<?php

namespace App\Application\Admin\Support;

use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use Illuminate\Support\Collection;

final readonly class AdminOperationsReadModelMapper
{
    public function __construct(
        private SensitiveDataSanitizer $sanitizer,
        private AdminOperationFormatters $formatters,
    ) {
    }

    public function auditLog(AuditLogModel $log, bool $includeMetadata = false): array
    {
        $payload = [
            'id' => $log->getAttribute('id'),
            'request_id' => $log->getAttribute('request_id'),
            'correlation_id' => $log->getAttribute('correlation_id'),
            'source_system' => $log->getAttribute('source_system'),
            'operation_type' => $log->getAttribute('operation_type'),
            'entity_type' => $log->getAttribute('entity_type'),
            'entity_id' => $log->getAttribute('entity_id'),
            'provider' => $log->getAttribute('provider'),
            'status' => $log->getAttribute('status'),
            'duration_ms' => $log->getAttribute('duration_ms'),
            'error_code' => $log->getAttribute('error_code'),
            'error_message' => $this->sanitizer->sanitizeMessage($log->getAttribute('error_message')),
            'created_at' => $this->formatters->date($log->getAttribute('created_at')),
        ];

        if ($includeMetadata) {
            $payload['metadata'] = $this->sanitizer->maskArray($log->getAttribute('metadata'));
        }

        return $payload;
    }

    public function syncStatusAccount(
        CalendarAccountModel $account,
        ?SyncJobModel $latestJob,
        ?SyncCheckpointModel $checkpoint,
    ): array {
        return [
            'id' => $account->getAttribute('id'),
            'owner_email' => $account->getAttribute('owner_email'),
            'provider' => $account->getAttribute('provider'),
            'provider_account_id' => $account->getAttribute('provider_account_id'),
            'provider_calendar_id' => $account->getAttribute('provider_calendar_id'),
            'sync_enabled' => (bool) $account->getAttribute('sync_enabled'),
            'last_synced_at' => $this->formatters->date($account->getAttribute('last_synced_at')),
            'last_successful_sync_at' => $this->formatters->date($account->getAttribute('last_successful_sync_at') ?? $account->getAttribute('last_synced_at')),
            'last_failed_sync_at' => $this->formatters->date($account->getAttribute('last_failed_sync_at')),
            'requires_resync' => (bool) $account->getAttribute('requires_resync'),
            'checkpoint_status' => $account->getAttribute('checkpoint_status') ?? 'unknown',
            'sync_mode' => $account->getAttribute('sync_mode'),
            'last_sync_error_code' => $account->getAttribute('last_sync_error_code'),
            'last_sync_error_message' => $this->sanitizer->sanitizeMessage($account->getAttribute('last_sync_error_message')),
            'checkpoint' => $this->checkpoint($checkpoint),
            'team_code' => $account->getAttribute('team_code'),
            'team_name' => $account->getAttribute('team_name'),
            'sector_code' => $account->getAttribute('sector_code'),
            'sector_name' => $account->getAttribute('sector_name'),
            'leader_email' => $account->getAttribute('leader_email'),
            'organization_resolution_status' => $account->getAttribute('organization_resolution_status'),
            'organization_resolution_source' => $account->getAttribute('organization_resolution_source'),
            'organization_resolved_at' => $this->formatters->date($account->getAttribute('organization_resolved_at')),
            'created_at' => $this->formatters->date($account->getAttribute('created_at')),
            'updated_at' => $this->formatters->date($account->getAttribute('updated_at')),
            'latest_job' => $this->syncJob($latestJob, false),
        ];
    }

    public function syncJob(?SyncJobModel $job, bool $includePayload = true): ?array
    {
        if (! $job instanceof SyncJobModel) {
            return null;
        }

        return [
            'id' => $job->getAttribute('id'),
            'job_type' => $job->getAttribute('job_type'),
            'source_system' => $job->getAttribute('source_system'),
            'status' => $job->getAttribute('status'),
            'provider' => $job->getAttribute('provider'),
            'calendar_account_id' => $job->getAttribute('calendar_account_id'),
            'queue' => $job->getAttribute('queue'),
            'attempts' => (int) ($job->getAttribute('attempts') ?? 0),
            'started_at' => $this->formatters->date($job->getAttribute('started_at')),
            'finished_at' => $this->formatters->date($job->getAttribute('finished_at')),
            'processed_count' => (int) $job->getAttribute('processed_count'),
            'failed_count' => (int) $job->getAttribute('failed_count'),
            'error_code' => $job->getAttribute('error_code'),
            'error_message' => $this->sanitizer->sanitizeMessage($job->getAttribute('error_message')),
            'acknowledged_at' => $this->jobAcknowledgedAt($job),
            'payload' => $includePayload ? $this->sanitizer->maskArray($job->getAttribute('payload')) : null,
            'created_at' => $this->formatters->date($job->getAttribute('created_at')),
            'updated_at' => $this->formatters->date($job->getAttribute('updated_at')),
        ];
    }

    public function isJobAcknowledged(SyncJobModel $job): bool
    {
        return $this->jobAcknowledgedAt($job) !== null;
    }

    public function jobAcknowledgedAt(SyncJobModel $job): ?string
    {
        $payload = $job->getAttribute('payload');
        $acknowledgement = is_array($payload) ? ($payload['admin_acknowledgement'] ?? null) : null;
        $acknowledgedAt = is_array($acknowledgement) ? ($acknowledgement['acknowledged_at'] ?? null) : null;

        return is_string($acknowledgedAt) && $acknowledgedAt !== ''
            ? $this->formatters->date($acknowledgedAt)
            : null;
    }

    public function checkpoint(?SyncCheckpointModel $checkpoint): ?array
    {
        if (! $checkpoint instanceof SyncCheckpointModel) {
            return null;
        }

        return [
            'provider' => $checkpoint->getAttribute('provider'),
            'checkpoint_key' => $checkpoint->getAttribute('checkpoint_key'),
            'checkpoint_status' => $checkpoint->getAttribute('metadata')['checkpoint_status'] ?? 'valid',
            'has_token' => is_string($checkpoint->getAttribute('checkpoint_token')) && trim((string) $checkpoint->getAttribute('checkpoint_token')) !== '',
            'synced_at' => $this->formatters->date($checkpoint->getAttribute('synced_at')),
            'updated_at' => $this->formatters->date($checkpoint->getAttribute('updated_at')),
        ];
    }

    public function relatedAccount(?CalendarAccountModel $account): ?array
    {
        if (! $account instanceof CalendarAccountModel) {
            return null;
        }

        return [
            'id' => $account->getAttribute('id'),
            'owner_email' => $account->getAttribute('owner_email'),
            'display_name' => $account->getAttribute('display_name'),
        ];
    }

    /**
     * @param  Collection<int, IntegrationErrorModel>  $errors
     * @param  Collection<int, AuditLogModel>  $auditLogs
     * @return array<int, array<string, mixed>>
     */
    public function jobTimeline(SyncJobModel $job, Collection $errors, Collection $auditLogs): array
    {
        $items = [];

        foreach (['created_at' => 'Job criado', 'started_at' => 'Job em processamento', 'finished_at' => 'Job finalizado'] as $field => $title) {
            $timestamp = $this->formatters->date($job->getAttribute($field));

            if ($timestamp !== null) {
                $items[] = [
                    'timestamp' => $timestamp,
                    'type' => $field,
                    'severity' => $job->getAttribute('status') === 'failed' && $field === 'finished_at' ? 'error' : 'info',
                    'title' => $title,
                    'description' => (string) $job->getAttribute('job_type'),
                    'reference_id' => (string) $job->getAttribute('id'),
                    'metadata' => ['status' => $job->getAttribute('status')],
                ];
            }
        }

        foreach ($errors as $error) {
            $items[] = [
                'timestamp' => $this->formatters->date($error->getAttribute('occurred_at')) ?? $this->formatters->date($error->getAttribute('created_at')),
                'type' => 'integration_error',
                'severity' => 'error',
                'title' => 'Erro de integração',
                'description' => $this->sanitizer->sanitizeMessage($error->getAttribute('error_message')),
                'reference_id' => (string) $error->getAttribute('id'),
                'metadata' => ['error_code' => $error->getAttribute('error_code')],
            ];
        }

        foreach ($auditLogs as $log) {
            $items[] = [
                'timestamp' => $this->formatters->date($log->getAttribute('created_at')),
                'type' => 'audit_log',
                'severity' => $log->getAttribute('status') === 'failed' ? 'error' : 'info',
                'title' => (string) $log->getAttribute('operation_type'),
                'description' => (string) $log->getAttribute('status'),
                'reference_id' => (string) $log->getAttribute('id'),
                'metadata' => $this->sanitizer->maskArray($log->getAttribute('metadata')),
            ];
        }

        usort($items, static fn (array $a, array $b): int => strcmp((string) ($b['timestamp'] ?? ''), (string) ($a['timestamp'] ?? '')));

        return $items;
    }
}

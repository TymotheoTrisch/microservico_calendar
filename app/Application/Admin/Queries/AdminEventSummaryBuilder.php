<?php

namespace App\Application\Admin\Queries;

use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;

final class AdminEventSummaryBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function summary(?array $diagnostics, object $event, ?EventLinkModel $eventLink, ?SyncJobModel $job, ?IntegrationErrorModel $error, ?SyncJobModel $accountSyncJob): array
    {
        $activeGraphLink = $eventLink !== null && in_array((string) $eventLink->getAttribute('link_status'), ['linked', 'updated'], true);
        $pendingOperation = in_array((string) ($diagnostics['operation_state'] ?? ''), ['pending', 'processing'], true);
        $accountSyncFailed = $accountSyncJob !== null && (string) $accountSyncJob->getAttribute('status') === 'failed';
        $failure = $this->failureState($diagnostics, $job, $error);

        return [
            'current_state' => $diagnostics['operation_state'] ?? $diagnostics['state'] ?? $event->status,
            'has_active_graph_link' => $activeGraphLink,
            'has_pending_operation' => $pendingOperation,
            'has_failed_operation' => $failure['active'],
            'has_residual_failure' => $failure['residual'],
            'failure_source' => $failure['source'],
            'failure_state' => $failure['state'],
            'failure_code' => $failure['code'],
            'account_sync_failed' => $accountSyncFailed,
            'account_sync_error_code' => $accountSyncJob?->getAttribute('error_code'),
            'recommended_action' => $this->recommendedAction($event, $diagnostics, $activeGraphLink, $pendingOperation, $failure['active'], $job, $accountSyncJob),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $diagnostics
     * @return array{active: bool, residual: bool, source: string|null, state: string, code: string|null}
     */
    private function failureState(?array $diagnostics, ?SyncJobModel $job, ?IntegrationErrorModel $error): array
    {
        $operationState = (string) ($diagnostics['operation_state'] ?? '');

        if (in_array($operationState, ['failed', 'retrying'], true)) {
            return [
                'active' => true,
                'residual' => false,
                'source' => 'publication_diagnostics',
                'state' => 'active',
                'code' => $diagnostics['operation_error_code'] ?? $diagnostics['error_code'] ?? null,
            ];
        }

        if ($job instanceof SyncJobModel && ! $this->isAccountSyncJob($job)) {
            if ((string) $job->getAttribute('status') === 'failed') {
                return [
                    'active' => true,
                    'residual' => false,
                    'source' => 'sync_job',
                    'state' => 'active',
                    'code' => $job->getAttribute('error_code'),
                ];
            }

            if ($error instanceof IntegrationErrorModel && (string) $job->getAttribute('status') === 'completed') {
                return [
                    'active' => false,
                    'residual' => true,
                    'source' => 'integration_error',
                    'state' => 'residual',
                    'code' => $error->getAttribute('error_code'),
                ];
            }
        }

        if ($error instanceof IntegrationErrorModel) {
            return [
                'active' => true,
                'residual' => false,
                'source' => 'integration_error',
                'state' => 'active',
                'code' => $error->getAttribute('error_code'),
            ];
        }

        return [
            'active' => false,
            'residual' => false,
            'source' => null,
            'state' => 'none',
            'code' => null,
        ];
    }

    private function recommendedAction(object $event, ?array $diagnostics, bool $activeGraphLink, bool $pendingOperation, bool $failedOperation, ?SyncJobModel $job, ?SyncJobModel $accountSyncJob): string
    {
        if ($event->deletedAt !== null || ($diagnostics['state'] ?? null) === 'deleted') {
            return 'event_already_deleted';
        }

        if ($pendingOperation) {
            return 'wait_for_worker';
        }

        if ($failedOperation && $job !== null && (string) $job->getAttribute('status') === 'failed') {
            return 'reprocess_failed_job';
        }

        if ($accountSyncJob !== null && $this->isExpiredDeltaTokenFailure(
            (string) $accountSyncJob->getAttribute('error_code'),
            (string) $accountSyncJob->getAttribute('error_message'),
        )) {
            return 'run_full_sync';
        }

        if (! $activeGraphLink && ($diagnostics['graph_link_status'] ?? null) === 'missing') {
            return 'repair_missing_graph_link';
        }

        return $failedOperation ? 'check_publication_error' : 'none';
    }

    private function isExpiredDeltaTokenFailure(?string $errorCode, ?string $errorMessage): bool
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

    private function isAccountSyncJob(SyncJobModel $job): bool
    {
        return in_array((string) $job->getAttribute('job_type'), ['sync_full_account', 'sync_incremental_account', 'sync_range_account'], true);
    }
}

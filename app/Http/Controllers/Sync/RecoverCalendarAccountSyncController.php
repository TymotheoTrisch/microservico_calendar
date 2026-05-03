<?php

namespace App\Http\Controllers\Sync;

use App\Application\Services\SyncAdministrationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecoverCalendarAccountSyncController extends Controller
{
    public function __invoke(
        Request $request,
        SyncAdministrationService $syncAdministrationService,
        string $calendarAccountId,
    ): JsonResponse {
        $validated = $request->validate([
            'clear_rate_limit' => ['sometimes', 'boolean'],
            'fail_active_jobs' => ['sometimes', 'boolean'],
            'force' => ['sometimes', 'boolean'],
            'min_age_seconds' => ['sometimes', 'integer', 'min:0', 'max:86400'],
        ]);

        $result = $syncAdministrationService->recoverAccountSync(
            calendarAccountReference: $calendarAccountId,
            sourceSystem: (string) $request->attributes->get('source_system', 'unknown'),
            clearRateLimit: (bool) ($validated['clear_rate_limit'] ?? true),
            failActiveJobs: (bool) ($validated['fail_active_jobs'] ?? true),
            force: (bool) ($validated['force'] ?? false),
            minAgeSeconds: array_key_exists('min_age_seconds', $validated) ? (int) $validated['min_age_seconds'] : null,
        );

        return response()->json([
            'success' => true,
            'data' => [
                'calendar_account_id' => $result->calendarAccountId,
                'owner_email' => $result->ownerEmail,
                'operation' => $result->operation,
                'force' => $result->force,
                'min_age_seconds' => $result->minAgeSeconds,
                'rate_limit_buckets_cleared' => $result->rateLimitBucketsCleared,
                'rate_limit_identifiers_cleared' => $result->rateLimitIdentifiersCleared,
                'active_sync_jobs_marked_failed' => $result->activeSyncJobsMarkedFailed,
                'failed_sync_job_ids' => $result->failedSyncJobIds,
                'active_sync_jobs_remaining' => $result->activeSyncJobsRemaining,
                'active_sync_job_ids' => $result->activeSyncJobIds,
            ],
        ]);
    }
}

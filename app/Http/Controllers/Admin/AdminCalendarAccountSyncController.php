<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminOperationalActionService;
use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Application\DTOs\SyncOperationAccepted;
use App\Application\Services\SyncAdministrationService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminCalendarAccountSyncController extends Controller
{
    public function __construct(
        private readonly AdminOperationalActionService $actions,
        private readonly SyncAdministrationService $sync,
        private readonly AdminSecurityAuditService $audit,
    ) {
    }

    public function full(Request $request, string $id): JsonResponse
    {
        return $this->dispatchSyncAction(
            request: $request,
            accountId: $id,
            operation: 'sync_full',
            callback: fn (CalendarAccountModel $account): SyncOperationAccepted => $this->sync->requestFullSync(
                (string) $account->getAttribute('id'),
                $this->sourceSystem($account),
            ),
        );
    }

    public function incremental(Request $request, string $id): JsonResponse
    {
        return $this->dispatchSyncAction(
            request: $request,
            accountId: $id,
            operation: 'sync_incremental',
            callback: fn (CalendarAccountModel $account): SyncOperationAccepted => $this->sync->requestIncrementalSync(
                (string) $account->getAttribute('id'),
                $this->sourceSystem($account),
            ),
        );
    }

    public function range(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);

        return $this->dispatchSyncAction(
            request: $request,
            accountId: $id,
            operation: 'sync_range',
            callback: fn (CalendarAccountModel $account): SyncOperationAccepted => $this->sync->requestRangeSync(
                (string) $account->getAttribute('id'),
                $this->sourceSystem($account),
                (string) $validated['starts_at'],
                (string) $validated['ends_at'],
            ),
            extraMetadata: [
                'starts_at' => $validated['starts_at'],
                'ends_at' => $validated['ends_at'],
            ],
        );
    }

    public function recover(Request $request, string $id): JsonResponse
    {
        try {
            $account = $this->actions->accountById($id);
            $result = $this->sync->recoverAccountSync(
                calendarAccountReference: (string) $account->getAttribute('id'),
                sourceSystem: $this->sourceSystem($account),
                clearRateLimit: true,
                failActiveJobs: true,
                force: false,
            );

            $this->audit->record(
                request: $request,
                operation: 'admin_calendar_account_recover',
                status: 'completed',
                entityType: 'calendar_account',
                entityId: $id,
                metadata: [
                    'owner_email' => $account->getAttribute('owner_email'),
                    'active_sync_jobs_marked_failed' => $result->activeSyncJobsMarkedFailed,
                    'active_sync_jobs_remaining' => $result->activeSyncJobsRemaining,
                ],
            );

            return AdminApiResponse::data($request, [
                'operation' => 'recover',
                'account_id' => $result->calendarAccountId,
                'owner_email' => $result->ownerEmail,
                'sync_job_id' => null,
                'status' => 'completed',
                'next_step' => 'A conta foi recuperada localmente. Solicite um sync incremental ou range se precisar atualizar dados Graph.',
                'active_sync_jobs_marked_failed' => $result->activeSyncJobsMarkedFailed,
            ], 202);
        } catch (\InvalidArgumentException $exception) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.calendar_account_not_found',
                message: 'A conta de calendario solicitada nao foi encontrada.',
                status: 404,
                details: ['reason' => $exception->getMessage()],
            );
        }
    }

    /**
     * @param  callable(CalendarAccountModel): SyncOperationAccepted  $callback
     * @param  array<string, mixed>  $extraMetadata
     */
    private function dispatchSyncAction(Request $request, string $accountId, string $operation, callable $callback, array $extraMetadata = []): JsonResponse
    {
        try {
            $account = $this->actions->accountById($accountId);
            $accepted = $callback($account);

            $this->audit->record(
                request: $request,
                operation: 'admin_calendar_account_'.$operation,
                status: $accepted->status,
                entityType: 'calendar_account',
                entityId: $accountId,
                metadata: array_merge([
                    'owner_email' => $account->getAttribute('owner_email'),
                    'sync_job_id' => $accepted->syncJobId,
                    'source_system' => $this->sourceSystem($account),
                ], $extraMetadata),
            );

            return AdminApiResponse::data($request, [
                'operation' => $operation,
                'account_id' => $accountId,
                'owner_email' => $account->getAttribute('owner_email'),
                'sync_job_id' => $accepted->syncJobId,
                'status' => $accepted->status,
                'next_step' => 'Acompanhe o job em Jobs e recarregue o status de sincronizacao.',
            ], 202);
        } catch (\InvalidArgumentException $exception) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.calendar_account_not_found',
                message: 'A conta de calendario solicitada nao foi encontrada.',
                status: 404,
                details: ['reason' => $exception->getMessage()],
            );
        }
    }

    private function sourceSystem(CalendarAccountModel $account): string
    {
        return (string) ($account->getAttribute('source_system') ?: 'calendar_global');
    }
}

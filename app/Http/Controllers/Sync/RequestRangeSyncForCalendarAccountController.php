<?php

namespace App\Http\Controllers\Sync;

use App\Application\Services\SyncAdministrationService;
use App\Http\Controllers\Controller;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RequestRangeSyncForCalendarAccountController extends Controller
{
    public function __invoke(
        Request $request,
        SyncAdministrationService $syncAdministrationService,
        string $calendarAccountId,
    ): JsonResponse {
        $validated = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);

        try {
            $accepted = $syncAdministrationService->requestRangeSync(
                calendarAccountReference: $calendarAccountId,
                sourceSystem: (string) $request->attributes->get('source_system', 'unknown'),
                startsAt: (string) $validated['starts_at'],
                endsAt: (string) $validated['ends_at'],
            );
        } catch (CalendarAccountNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Conta Outlook nao cadastrada no microservico. Cadastre a conta antes de solicitar sync.',
                'error_code' => 'CALENDAR_ACCOUNT_NOT_REGISTERED',
                'details' => [$exception->getMessage()],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'sync_job_id' => $accepted->syncJobId,
                'operation' => $accepted->operation,
                'status' => $accepted->status,
                'starts_at' => (string) $validated['starts_at'],
                'ends_at' => (string) $validated['ends_at'],
            ],
        ], 202);
    }
}

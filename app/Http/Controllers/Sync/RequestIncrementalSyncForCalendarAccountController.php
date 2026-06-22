<?php

namespace App\Http\Controllers\Sync;

use App\Application\Services\SyncAdministrationService;
use App\Http\Controllers\Controller;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RequestIncrementalSyncForCalendarAccountController extends Controller
{
    public function __invoke(
        Request $request,
        SyncAdministrationService $syncAdministrationService,
        string $calendarAccountId,
    ): JsonResponse {
        try {
            $accepted = $syncAdministrationService->requestIncrementalSync(
                calendarAccountReference: $calendarAccountId,
                sourceSystem: (string) $request->attributes->get('source_system', 'unknown'),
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
            ],
        ], 202);
    }
}

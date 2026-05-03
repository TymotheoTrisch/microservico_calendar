<?php

namespace App\Http\Controllers\Sync;

use App\Application\Services\SyncAdministrationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RequestIncrementalSyncForCalendarAccountController extends Controller
{
    public function __invoke(
        Request $request,
        SyncAdministrationService $syncAdministrationService,
        string $calendarAccountId,
    ): JsonResponse {
        $accepted = $syncAdministrationService->requestIncrementalSync(
            calendarAccountReference: $calendarAccountId,
            sourceSystem: (string) $request->attributes->get('source_system', 'unknown'),
        );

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

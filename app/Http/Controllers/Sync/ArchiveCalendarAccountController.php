<?php

namespace App\Http\Controllers\Sync;

use App\Application\Services\CalendarAccountAdministrationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArchiveCalendarAccountController extends Controller
{
    public function __invoke(
        Request $request,
        CalendarAccountAdministrationService $calendarAccountAdministrationService,
        string $calendarAccountId,
    ): JsonResponse {
        $archived = $calendarAccountAdministrationService->archiveCalendarAccount(
            calendarAccountReference: $calendarAccountId,
            sourceSystem: (string) $request->attributes->get('source_system', 'unknown'),
        );

        return response()->json([
            'success' => true,
            'data' => [
                'calendar_account_id' => $archived->calendarAccountId,
                'owner_email' => $archived->ownerEmail,
                'sync_enabled' => $archived->syncEnabled,
                'status' => $archived->status,
                'operation' => $archived->operation,
                'archived_at' => $archived->archivedAt,
            ],
        ]);
    }
}

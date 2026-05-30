<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Services\CalendarEventReconciliationService;
use App\Application\Services\AuditTrailService;
use App\Http\Controllers\Controller;
use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AnalyzeAdminReconciliationEventController extends Controller
{
    public function __construct(
        private readonly CalendarEventReconciliationService $reconciliation,
        private readonly AuditTrailService $auditTrail,
        private readonly AdminCalendarAccessService $calendarAccess,
    ) {
    }

    public function __invoke(Request $request, string $eventId): JsonResponse
    {
        if (! $this->calendarAccess->canReadEvent($eventId)) {
            return AdminApiResponse::error($request, 'admin.event_not_found', 'O evento solicitado nao foi encontrado.', 404);
        }

        try {
            $analysis = $this->reconciliation->analyzeEvent($eventId);
        } catch (CalendarEventNotFoundException) {
            return AdminApiResponse::error($request, 'admin.event_not_found', 'O evento solicitado nao foi encontrado.', 404);
        }

        $this->auditTrail->record(
            sourceSystem: 'admin_panel',
            operationType: 'reconciliation_analyzed',
            entityType: 'calendar_event',
            entityId: $eventId,
            status: 'completed',
            provider: 'microsoft_graph',
            metadata: [
                'findings_count' => count($analysis['findings'] ?? []),
                'summary' => $analysis['summary'] ?? [],
            ],
        );

        return AdminApiResponse::data($request, $analysis);
    }
}

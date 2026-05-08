<?php

namespace App\Http\Controllers\Admin;

use App\Application\Services\EventTelemetryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GetAdminEventTelemetryRequest;
use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;

final class GetAdminEventTelemetryController extends Controller
{
    public function __construct(private readonly EventTelemetryService $telemetry)
    {
    }

    public function __invoke(GetAdminEventTelemetryRequest $request, string $eventId): JsonResponse
    {
        try {
            return AdminApiResponse::data($request, $this->telemetry->telemetryForAdmin(
                eventId: $eventId,
                limit: (int) ($request->validated()['limit'] ?? 20),
                includePayload: $request->boolean('include_payload', false),
                includeAudit: $request->boolean('include_audit', true),
                includeErrors: $request->boolean('include_errors', true),
            ));
        } catch (CalendarEventNotFoundException) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.event_not_found',
                message: 'O evento solicitado nao foi encontrado.',
                status: 404,
            );
        }
    }
}

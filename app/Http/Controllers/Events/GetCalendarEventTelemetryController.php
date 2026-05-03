<?php

namespace App\Http\Controllers\Events;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Services\EventTelemetryService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GetCalendarEventTelemetryController extends Controller
{
    public function __invoke(Request $request, EventTelemetryService $eventTelemetryService, string $eventId): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'include_payload' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
            'include_audit' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
            'include_errors' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
        ]);

        /** @var AuthenticatedConsumer $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');

        return response()->json([
            'success' => true,
            'data' => $eventTelemetryService->telemetry(
                eventId: $eventId,
                consumer: $consumer,
                limit: (int) ($validated['limit'] ?? 20),
                includePayload: $request->boolean('include_payload', false),
                includeAudit: $request->boolean('include_audit', true),
                includeErrors: $request->boolean('include_errors', true),
            ),
        ]);
    }
}

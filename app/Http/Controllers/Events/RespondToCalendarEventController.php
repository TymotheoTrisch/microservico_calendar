<?php

namespace App\Http\Controllers\Events;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Services\CalendarGlobalEventActionRequestService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\RespondToCalendarEventRequest;
use Illuminate\Http\JsonResponse;

class RespondToCalendarEventController extends Controller
{
    public function __invoke(
        RespondToCalendarEventRequest $request,
        CalendarGlobalEventActionRequestService $service,
        string $eventId,
    ): JsonResponse {
        /** @var AuthenticatedConsumer $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');

        $accepted = $service->requestRespond(
            eventId: $eventId,
            input: $request->toInput(),
            consumer: $consumer,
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

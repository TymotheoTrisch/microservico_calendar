<?php

namespace App\Http\Controllers\Events;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Handlers\UpdateCalendarEventHandler;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\UpdateCalendarEventRequest;
use App\Http\Resources\CanonicalCalendarEventResource;
use Illuminate\Http\JsonResponse;

class UpdateCalendarEventController extends Controller
{
    public function __invoke(
        UpdateCalendarEventRequest $request,
        UpdateCalendarEventHandler $handler,
        string $eventId,
    ): JsonResponse {
        /** @var AuthenticatedConsumer $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');

        $event = $handler->handle($eventId, $request->toInput(), $consumer);

        return response()->json([
            'success' => true,
            'data' => (new CanonicalCalendarEventResource($event))->resolve($request),
        ]);
    }
}

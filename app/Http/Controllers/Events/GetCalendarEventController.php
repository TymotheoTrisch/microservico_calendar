<?php

namespace App\Http\Controllers\Events;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Handlers\GetCalendarEventHandler;
use App\Http\Controllers\Controller;
use App\Http\Resources\CanonicalCalendarEventResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GetCalendarEventController extends Controller
{
    public function __invoke(
        Request $request,
        GetCalendarEventHandler $handler,
        string $eventId,
    ): JsonResponse {
        /** @var AuthenticatedConsumer $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');

        $event = $handler->handle($eventId, $consumer);

        return response()->json([
            'success' => true,
            'data' => (new CanonicalCalendarEventResource($event))->resolve($request),
        ]);
    }
}

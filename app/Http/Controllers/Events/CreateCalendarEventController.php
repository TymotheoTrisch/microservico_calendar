<?php

namespace App\Http\Controllers\Events;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Handlers\CreateCalendarEventHandler;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\CreateCalendarEventRequest;
use App\Http\Resources\CanonicalCalendarEventResource;
use Illuminate\Http\JsonResponse;

class CreateCalendarEventController extends Controller
{
    public function __invoke(CreateCalendarEventRequest $request, CreateCalendarEventHandler $handler): JsonResponse
    {
        /** @var AuthenticatedConsumer $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');

        $event = $handler->handle(
            input: $request->toInput(),
            consumer: $consumer,
        );

        return response()->json([
            'success' => true,
            'data' => (new CanonicalCalendarEventResource($event))->resolve($request),
        ], 201);
    }
}

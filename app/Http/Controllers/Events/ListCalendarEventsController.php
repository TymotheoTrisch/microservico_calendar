<?php

namespace App\Http\Controllers\Events;

use App\Application\Handlers\ListCalendarEventsHandler;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Services\CalendarAccountReferenceResolver;
use App\Application\Services\CalendarSearchFilterExistenceValidator;
use App\Application\Services\ConsumerAuthorizationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\ListCalendarEventsRequest;
use App\Http\Resources\CanonicalCalendarEventResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class ListCalendarEventsController extends Controller
{
    public function __invoke(
        ListCalendarEventsRequest $request,
        ListCalendarEventsHandler $handler,
        CalendarAccountReferenceResolver $calendarAccountReferenceResolver,
        CalendarSearchFilterExistenceValidator $filterExistenceValidator,
        ConsumerAuthorizationService $consumerAuthorizationService,
    ): JsonResponse
    {
        /** @var AuthenticatedConsumer $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');
        $filters = $request->toFilters(
            calendarAccountReferenceResolver: $calendarAccountReferenceResolver,
            sourceSystem: (string) $request->attributes->get('source_system', 'unknown'),
        );
        $filterExistenceValidator->validate($filters);
        $items = $handler->handle($consumerAuthorizationService->applyReadConstraints($consumer, $filters));

        return response()->json([
            'success' => true,
            'data' => [
                'items' => CanonicalCalendarEventResource::collection(new Collection($items))->resolve($request),
            ],
        ]);
    }
}

<?php

namespace App\Http\Controllers\CalendarView;

use App\Application\Handlers\GetCalendarViewHandler;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Services\CalendarAccountReferenceResolver;
use App\Application\Services\CalendarSearchFilterExistenceValidator;
use App\Application\Services\ConsumerAuthorizationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\CalendarView\GetCalendarViewRequest;
use App\Http\Resources\CalendarViewResource;
use Illuminate\Http\JsonResponse;

class GetCalendarViewController extends Controller
{
    public function __invoke(
        GetCalendarViewRequest $request,
        GetCalendarViewHandler $handler,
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
        $view = $handler->handle(
            $consumerAuthorizationService->applyReadConstraints($consumer, $filters),
            includePublicationDetails: $request->projection() !== 'calendar',
        );

        return response()->json([
            'success' => true,
            'data' => (new CalendarViewResource($view))->resolve($request),
        ]);
    }
}

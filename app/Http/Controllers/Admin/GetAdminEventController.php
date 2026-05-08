<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminEventQuery;
use App\Http\Controllers\Controller;
use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GetAdminEventController extends Controller
{
    public function __construct(private readonly AdminEventQuery $events)
    {
    }

    public function __invoke(Request $request, string $eventId): JsonResponse
    {
        try {
            return AdminApiResponse::data($request, $this->events->detail($eventId));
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

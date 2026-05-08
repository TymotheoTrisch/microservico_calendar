<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminOperationalActionService;
use App\Http\Controllers\Controller;
use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RepairAdminEventPublicationController extends Controller
{
    public function __construct(private readonly AdminOperationalActionService $actions)
    {
    }

    public function __invoke(Request $request, string $eventId): JsonResponse
    {
        try {
            return AdminApiResponse::data($request, $this->actions->unsafeRepairPublicationResponse($eventId), 422);
        } catch (CalendarEventNotFoundException) {
            return AdminApiResponse::error($request, 'admin.event_not_found', 'O evento solicitado nao foi encontrado.', 404);
        }
    }
}

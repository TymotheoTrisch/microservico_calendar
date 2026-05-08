<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminOperationalActionService;
use App\Http\Controllers\Controller;
use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReprocessAdminEventController extends Controller
{
    public function __construct(private readonly AdminOperationalActionService $actions)
    {
    }

    public function __invoke(Request $request, string $eventId): JsonResponse
    {
        try {
            return AdminApiResponse::data($request, $this->actions->reprocessEvent($eventId), 202);
        } catch (CalendarEventNotFoundException) {
            return AdminApiResponse::error($request, 'admin.event_not_found', 'O evento solicitado nao foi encontrado.', 404);
        } catch (\InvalidArgumentException $exception) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.event_reprocess_not_available',
                message: 'Nao ha job falho reprocessavel para este evento.',
                status: 422,
                details: ['reason' => $exception->getMessage()],
            );
        }
    }
}

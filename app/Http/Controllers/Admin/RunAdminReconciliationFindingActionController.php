<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Services\CalendarEventReconciliationService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RunAdminReconciliationFindingActionController extends Controller
{
    public function __construct(
        private readonly CalendarEventReconciliationService $reconciliation,
        private readonly AdminCalendarAccessService $calendarAccess,
    )
    {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $finding = CalendarEventReconciliationFindingModel::query()->find($id);

        if (! $finding instanceof CalendarEventReconciliationFindingModel || ! $this->canWriteFinding($finding)) {
            return AdminApiResponse::error($request, 'admin.reconciliation_finding_not_found', 'O finding solicitado nao foi encontrado.', 404);
        }

        try {
            $result = $this->reconciliation->runFindingAction($finding);
        } catch (\InvalidArgumentException $exception) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.reconciliation_action_not_available',
                message: 'A acao de reconciliacao nao pode ser executada com os dados atuais.',
                status: 422,
                details: ['reason' => $exception->getMessage()],
            );
        }

        $status = (($result['status'] ?? $result['result']['status'] ?? null) === 'blocked') ? 422 : 202;

        return AdminApiResponse::data($request, $result, $status);
    }

    private function canWriteFinding(CalendarEventReconciliationFindingModel $finding): bool
    {
        $accountId = (string) ($finding->getAttribute('calendar_account_id') ?? '');

        if ($accountId !== '' && $this->calendarAccess->canWriteAccount($accountId)) {
            return true;
        }

        $eventId = (string) ($finding->getAttribute('calendar_event_id') ?? '');

        return $eventId !== '' && $this->calendarAccess->canWriteEvent($eventId);
    }
}

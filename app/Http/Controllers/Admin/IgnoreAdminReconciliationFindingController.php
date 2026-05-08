<?php

namespace App\Http\Controllers\Admin;

use App\Application\Services\CalendarEventReconciliationService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\CalendarEventReconciliationFindingModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IgnoreAdminReconciliationFindingController extends Controller
{
    public function __construct(private readonly CalendarEventReconciliationService $reconciliation)
    {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $finding = CalendarEventReconciliationFindingModel::query()->find($id);

        if (! $finding instanceof CalendarEventReconciliationFindingModel) {
            return AdminApiResponse::error($request, 'admin.reconciliation_finding_not_found', 'O finding solicitado nao foi encontrado.', 404);
        }

        return AdminApiResponse::data($request, $this->reconciliation->ignoreFinding($finding, $validated['reason'] ?? null));
    }
}

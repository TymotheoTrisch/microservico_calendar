<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminReconciliationQuery;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListAdminReconciliationAlertsController extends Controller
{
    public function __construct(private readonly AdminReconciliationQuery $query)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'max:30'],
            'severity' => ['sometimes', 'string', 'max:20'],
            'alert_code' => ['sometimes', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return AdminApiResponse::data($request, $this->query->alerts($filters));
    }
}

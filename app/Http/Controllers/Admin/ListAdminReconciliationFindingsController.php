<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminReconciliationQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminReconciliationFindingsRequest;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;

final class ListAdminReconciliationFindingsController extends Controller
{
    public function __construct(private readonly AdminReconciliationQuery $query)
    {
    }

    public function __invoke(ListAdminReconciliationFindingsRequest $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->query->findings($request->filters()));
    }
}

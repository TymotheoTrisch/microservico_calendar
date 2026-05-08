<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminReconciliationQuery;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GetAdminReconciliationSummaryController extends Controller
{
    public function __construct(private readonly AdminReconciliationQuery $query)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->query->summary());
    }
}

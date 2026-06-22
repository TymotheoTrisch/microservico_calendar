<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminAuditQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminOperationsRequest;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;

final class ListAdminAuditLogsController extends Controller
{
    public function __construct(private readonly AdminAuditQuery $audit)
    {
    }

    public function __invoke(ListAdminOperationsRequest $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->audit->logs($request->filters()));
    }
}

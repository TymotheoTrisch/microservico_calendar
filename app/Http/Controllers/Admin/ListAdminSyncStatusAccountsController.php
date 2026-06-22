<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminSyncStatusQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminOperationsRequest;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;

final class ListAdminSyncStatusAccountsController extends Controller
{
    public function __construct(private readonly AdminSyncStatusQuery $syncStatus)
    {
    }

    public function __invoke(ListAdminOperationsRequest $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->syncStatus->accounts($request->filters()));
    }
}

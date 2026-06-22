<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminOperationsQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminOperationsRequest;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;

final class ListAdminCalendarAccountOptionsController extends Controller
{
    public function __construct(private readonly AdminOperationsQuery $operations)
    {
    }

    public function __invoke(ListAdminOperationsRequest $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->operations->accountOptions($request->filters()));
    }
}

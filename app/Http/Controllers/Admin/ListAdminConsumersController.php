<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminConsumersQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminOperationsRequest;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;

final class ListAdminConsumersController extends Controller
{
    public function __construct(private readonly AdminConsumersQuery $consumers)
    {
    }

    public function __invoke(ListAdminOperationsRequest $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->consumers->list($request->filters()));
    }
}

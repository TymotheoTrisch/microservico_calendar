<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminEventQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminEventsRequest;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;

final class ListAdminEventsController extends Controller
{
    public function __construct(private readonly AdminEventQuery $events)
    {
    }

    public function __invoke(ListAdminEventsRequest $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->events->paginate($request->filters()));
    }
}

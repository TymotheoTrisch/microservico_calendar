<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminDashboardQuery;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminDashboardController extends Controller
{
    public function __construct(private readonly AdminDashboardQuery $dashboard)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->dashboard->summary());
    }
}

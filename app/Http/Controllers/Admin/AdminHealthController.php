<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminHealthQuery;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminHealthController extends Controller
{
    public function __construct(private readonly AdminHealthQuery $health)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->health->current());
    }
}

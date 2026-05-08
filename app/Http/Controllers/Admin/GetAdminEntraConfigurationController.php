<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminOperationsQuery;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GetAdminEntraConfigurationController extends Controller
{
    public function __construct(private readonly AdminOperationsQuery $operations)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->operations->entraConfiguration());
    }
}

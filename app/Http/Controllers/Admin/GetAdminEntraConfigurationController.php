<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminEntraConfigurationQuery;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GetAdminEntraConfigurationController extends Controller
{
    public function __construct(private readonly AdminEntraConfigurationQuery $entraConfiguration)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->entraConfiguration->get());
    }
}

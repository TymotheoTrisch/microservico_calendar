<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminUserManagementService;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListAdminSecurityUsersController extends Controller
{
    public function __construct(private readonly AdminUserManagementService $users)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        return AdminApiResponse::data($request, $this->users->listUsers($request->query()));
    }
}

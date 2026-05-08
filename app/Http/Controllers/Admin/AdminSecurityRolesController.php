<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminUserManagementService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\AdminRoleModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class AdminSecurityRolesController extends Controller
{
    public function __construct(private readonly AdminUserManagementService $users)
    {
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $role = $this->users->getRole($id);

        if ($role === null) {
            return AdminApiResponse::error($request, 'admin.role_not_found', 'Role administrativa nao encontrada.', 404);
        }

        return AdminApiResponse::data($request, $role);
    }

    public function updatePermissions(Request $request, string $id): JsonResponse
    {
        $role = AdminRoleModel::query()->with('permissions')->find($id);

        if (! $role instanceof AdminRoleModel) {
            return AdminApiResponse::error($request, 'admin.role_not_found', 'Role administrativa nao encontrada.', 404);
        }

        $validated = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string'],
        ]);

        try {
            $updated = $this->users->updateRolePermissions($role, $validated['permissions'], $request);
        } catch (RuntimeException $exception) {
            return AdminApiResponse::error($request, 'admin.role_invalid_permissions', $exception->getMessage(), 422);
        }

        return AdminApiResponse::data($request, $this->users->serializeRole($updated));
    }
}

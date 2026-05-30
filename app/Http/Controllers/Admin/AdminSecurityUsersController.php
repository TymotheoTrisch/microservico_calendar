<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminUserManagementService;
use App\Application\Admin\DTOs\AdminActor;
use App\Domain\Admin\Policies\AdminPermissionCatalog;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class AdminSecurityUsersController extends Controller
{
    public function __construct(private readonly AdminUserManagementService $users)
    {
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $user = $this->users->getUser($id);

        if ($user === null) {
            return AdminApiResponse::error($request, 'admin.user_not_found', 'Usuario administrativo nao encontrado.', 404);
        }

        return AdminApiResponse::data($request, $user);
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeOptionalInputs($request, ['name', 'password', 'calendar_account_id', 'calendar_access_profile']);

        if ($denied = $this->authorizePayloadFields($request, ['roles', 'calendar_account_id', 'calendar_access_profile'])) {
            return $denied;
        }

        $validated = $request->validate([
            'email' => ['required', 'email', 'unique:admin_users,email'],
            'name' => ['nullable', 'string', 'max:160'],
            'password' => ['nullable', 'string', 'min:12'],
            'status' => ['nullable', 'in:active,disabled'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string'],
            'must_change_password' => ['nullable', 'boolean'],
            'calendar_account_id' => ['nullable', 'uuid', 'exists:calendar_accounts,id'],
            'calendar_access_profile' => ['nullable', 'string', 'exists:admin_calendar_access_profiles,code'],
        ]);

        try {
            $user = $this->users->createUser($validated, $request);
        } catch (RuntimeException $exception) {
            return AdminApiResponse::error($request, 'admin.user_invalid', $exception->getMessage(), 422);
        }

        return AdminApiResponse::data($request, $this->users->serializeUser($user), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->normalizeOptionalInputs($request, ['calendar_account_id', 'calendar_access_profile']);

        if ($denied = $this->authorizePayloadFields($request, ['roles', 'calendar_account_id', 'calendar_access_profile'])) {
            return $denied;
        }

        $user = AdminUserModel::query()->with(['roles.permissions'])->find($id);

        if (! $user instanceof AdminUserModel) {
            return AdminApiResponse::error($request, 'admin.user_not_found', 'Usuario administrativo nao encontrado.', 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'status' => ['sometimes', 'in:active,disabled'],
            'roles' => ['sometimes', 'array'],
            'roles.*' => ['string'],
            'must_change_password' => ['sometimes', 'boolean'],
            'calendar_account_id' => ['sometimes', 'nullable', 'uuid', 'exists:calendar_accounts,id'],
            'calendar_access_profile' => ['sometimes', 'nullable', 'string', 'exists:admin_calendar_access_profiles,code'],
        ]);

        try {
            $updated = $this->users->updateUser($user, $validated, $request);
        } catch (RuntimeException $exception) {
            return AdminApiResponse::error($request, 'admin.user_update_blocked', $exception->getMessage(), 422);
        }

        return AdminApiResponse::data($request, $this->users->serializeUser($updated));
    }

    public function resetPassword(Request $request, string $id): JsonResponse
    {
        $user = AdminUserModel::query()->with(['roles.permissions'])->find($id);

        if (! $user instanceof AdminUserModel) {
            return AdminApiResponse::error($request, 'admin.user_not_found', 'Usuario administrativo nao encontrado.', 404);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:12'],
            'must_change_password' => ['nullable', 'boolean'],
        ]);

        $updated = $this->users->resetPassword($user, $validated['password'], (bool) ($validated['must_change_password'] ?? true), $request);

        return AdminApiResponse::data($request, $this->users->serializeUser($updated));
    }

    public function disable(Request $request, string $id): JsonResponse
    {
        return $this->setStatus($request, $id, 'disabled');
    }

    public function enable(Request $request, string $id): JsonResponse
    {
        return $this->setStatus($request, $id, 'active');
    }

    private function setStatus(Request $request, string $id, string $status): JsonResponse
    {
        $user = AdminUserModel::query()->with(['roles.permissions'])->find($id);

        if (! $user instanceof AdminUserModel) {
            return AdminApiResponse::error($request, 'admin.user_not_found', 'Usuario administrativo nao encontrado.', 404);
        }

        try {
            $updated = $this->users->setStatus($user, $status, $request);
        } catch (RuntimeException $exception) {
            return AdminApiResponse::error($request, 'admin.user_update_blocked', $exception->getMessage(), 422);
        }

        return AdminApiResponse::data($request, $this->users->serializeUser($updated));
    }

    /**
     * @param  array<int, string>  $fields
     */
    private function normalizeOptionalInputs(Request $request, array $fields): void
    {
        $updates = [];

        foreach ($fields as $field) {
            if ($request->has($field) && trim((string) $request->input($field)) === '') {
                $updates[$field] = null;
            }
        }

        if ($updates !== []) {
            $request->merge($updates);
        }
    }

    /**
     * @param  array<int, string>  $fields
     */
    private function authorizePayloadFields(Request $request, array $fields): ?JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');
        $permissions = $actor instanceof AdminActor ? $actor->permissions : [];

        if (in_array('roles', $fields, true) && $request->has('roles') && ! in_array(AdminPermissionCatalog::ROLES_MANAGE, $permissions, true)) {
            return AdminApiResponse::error($request, 'admin.permission_denied', 'Ajustar roles administrativas requer admin.roles.manage.', 403);
        }

        $changesCalendarAccess = ($request->has('calendar_account_id') || $request->has('calendar_access_profile'))
            && (in_array('calendar_account_id', $fields, true) || in_array('calendar_access_profile', $fields, true));

        if ($changesCalendarAccess && ! in_array(AdminPermissionCatalog::CALENDAR_ACCESS_MANAGE, $permissions, true)) {
            return AdminApiResponse::error($request, 'admin.permission_denied', 'Ajustar vinculo ou perfil de calendario requer admin.calendar_access.manage.', 403);
        }

        return null;
    }
}

<?php

namespace App\Application\Admin\Actions;

use App\Domain\Admin\Policies\AdminPermissionCatalog;
use App\Infrastructure\Persistence\Models\AdminRoleModel;
use App\Infrastructure\Persistence\Models\AdminRolePermissionModel;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class AdminUserManagementService
{
    public function __construct(
        private readonly AdminAuthTokenService $auth,
        private readonly AdminSecurityAuditService $audit,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
        private readonly AdminCalendarAccessService $calendarAccess,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: array<int, array<string, mixed>>, pagination: array<string, int>}
     */
    public function listUsers(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));

        $query = AdminUserModel::query()
            ->with(['roles.permissions', 'calendarAccount', 'calendarAccess.profile'])
            ->orderBy('email');

        if (isset($filters['email']) && trim((string) $filters['email']) !== '') {
            $query->where('email', 'like', '%'.mb_strtolower(trim((string) $filters['email'])).'%');
        }

        if (isset($filters['status']) && trim((string) $filters['status']) !== '') {
            $query->where('status', trim((string) $filters['status']));
        }

        if (isset($filters['role']) && trim((string) $filters['role']) !== '') {
            $role = trim((string) $filters['role']);
            $query->whereHas('roles', static fn ($roles) => $roles->where('name', $role));
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()->map(fn (AdminUserModel $user): array => $this->serializeUser($user))->values()->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    public function getUser(string $id): ?array
    {
        $user = AdminUserModel::query()
            ->with(['roles.permissions', 'calendarAccount', 'calendarAccess.profile'])
            ->find($id);

        return $user instanceof AdminUserModel ? $this->serializeUser($user) : null;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function createUser(array $input, Request $request): AdminUserModel
    {
        $this->auth->syncDefaultRoles();

        return DB::transaction(function () use ($input, $request): AdminUserModel {
            $roles = $this->rolesByName((array) ($input['roles'] ?? []));
            $user = AdminUserModel::query()->create([
                'id' => (string) Str::uuid(),
                'email' => mb_strtolower((string) $input['email']),
                'name' => $this->nameFromInput($input),
                'status' => (string) ($input['status'] ?? 'active'),
                'disabled_at' => (string) ($input['status'] ?? 'active') === 'disabled' ? now() : null,
                'calendar_account_id' => $this->calendarAccountIdFromInput($input),
                'password_hash' => isset($input['password']) && $input['password'] !== '' ? Hash::make((string) $input['password']) : null,
                'password_changed_at' => isset($input['password']) && $input['password'] !== '' ? now() : null,
                'must_change_password' => (bool) ($input['must_change_password'] ?? false),
                'failed_login_attempts' => 0,
            ]);

            $this->syncUserRoles($user, $roles);
            $this->applyCalendarAccessInput($user, $input);
            $this->audit->record($request, 'admin_user_created', 'success', 'admin_user', (string) $user->id, metadata: [
                'email' => $user->email,
                'roles' => $roles->pluck('name')->values()->all(),
                'calendar_account_id' => $user->getAttribute('calendar_account_id'),
                'calendar_access_profile' => $input['calendar_access_profile'] ?? null,
            ]);

            return $user->fresh(['roles.permissions', 'calendarAccount', 'calendarAccess.profile']);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function updateUser(AdminUserModel $user, array $input, Request $request): AdminUserModel
    {
        $this->auth->syncDefaultRoles();

        return DB::transaction(function () use ($user, $input, $request): AdminUserModel {
            $beforeRoles = $user->roles()->pluck('name')->values()->all();
            $roles = array_key_exists('roles', $input) ? $this->rolesByName((array) $input['roles']) : null;
            $nextStatus = (string) ($input['status'] ?? $user->status);

            $this->assertPlatformAdminWouldRemain($user, $nextStatus, $roles?->pluck('name')->values()->all());

            $updates = [];

            foreach (['name', 'status', 'must_change_password'] as $field) {
                if (array_key_exists($field, $input)) {
                    $updates[$field] = $input[$field];
                }
            }

            if (array_key_exists('calendar_account_id', $input)) {
                $updates['calendar_account_id'] = $this->calendarAccountIdFromInput($input);
            }

            if (array_key_exists('status', $updates)) {
                $updates['disabled_at'] = (string) $updates['status'] === 'disabled' ? now() : null;
            }

            if ($updates !== []) {
                try {
                    $user->forceFill($updates)->save();
                } catch (Throwable) {
                    throw new RuntimeException('Calendar account ja esta vinculada a outro usuario administrativo.');
                }
            }

            $this->applyCalendarAccessInput($user, $input);

            if ($roles !== null) {
                $this->syncUserRoles($user, $roles);
                $afterRoles = $roles->pluck('name')->values()->all();

                if ($beforeRoles !== $afterRoles) {
                    $this->audit->record($request, 'admin_roles_changed', 'success', 'admin_user', (string) $user->id, metadata: [
                        'before' => $beforeRoles,
                        'after' => $afterRoles,
                    ]);
                }
            }

            $this->audit->record($request, 'admin_user_updated', 'success', 'admin_user', (string) $user->id, metadata: [
                'email' => $user->email,
                'fields' => array_keys($updates),
                'calendar_access_profile' => $input['calendar_access_profile'] ?? null,
            ]);

            return $user->fresh(['roles.permissions', 'calendarAccount', 'calendarAccess.profile']);
        });
    }

    public function resetPassword(AdminUserModel $user, string $password, bool $mustChangePassword, Request $request): AdminUserModel
    {
        $user->forceFill([
            'password_hash' => Hash::make($password),
            'password_changed_at' => now(),
            'must_change_password' => $mustChangePassword,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        $this->audit->record($request, 'admin_password_reset', 'success', 'admin_user', (string) $user->id, metadata: [
            'email' => $user->email,
            'must_change_password' => $mustChangePassword,
        ]);

        return $user->fresh(['roles.permissions']);
    }

    public function setStatus(AdminUserModel $user, string $status, Request $request): AdminUserModel
    {
        $this->assertPlatformAdminWouldRemain($user, $status, null);

        $user->forceFill([
            'status' => $status,
            'disabled_at' => $status === 'disabled' ? now() : null,
        ])->save();

        $this->audit->record(
            $request,
            $status === 'active' ? 'admin_user_enabled' : 'admin_user_disabled',
            'success',
            'admin_user',
            (string) $user->id,
            metadata: ['email' => $user->email],
        );

        return $user->fresh(['roles.permissions']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listRoles(): array
    {
        $this->auth->syncDefaultRoles();

        return AdminRoleModel::query()
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(fn (AdminRoleModel $role): array => $this->serializeRole($role))
            ->values()
            ->all();
    }

    public function getRole(string $id): ?array
    {
        $role = AdminRoleModel::query()->with('permissions')->find($id);

        return $role instanceof AdminRoleModel ? $this->serializeRole($role) : null;
    }

    /**
     * @param  array<int, string>  $permissions
     */
    public function updateRolePermissions(AdminRoleModel $role, array $permissions, Request $request): AdminRoleModel
    {
        $valid = AdminPermissionCatalog::all();
        $permissions = array_values(array_unique(array_filter(array_map('strval', $permissions))));
        $invalid = array_values(array_diff($permissions, $valid));

        if ($invalid !== []) {
            throw new RuntimeException('Invalid permissions: '.implode(', ', $invalid));
        }

        DB::transaction(function () use ($role, $permissions): void {
            AdminRolePermissionModel::query()->where('role_id', $role->id)->delete();

            foreach ($permissions as $permission) {
                AdminRolePermissionModel::query()->create([
                    'id' => (string) Str::uuid(),
                    'role_id' => $role->id,
                    'permission' => $permission,
                    'created_at' => now(),
                ]);
            }
        });

        $this->audit->record($request, 'admin_roles_changed', 'success', 'admin_role', (string) $role->id, metadata: [
            'role' => $role->name,
            'permissions' => $permissions,
        ]);

        return $role->fresh('permissions');
    }

    public function serializeUser(AdminUserModel $user): array
    {
        $user->loadMissing(['roles.permissions', 'calendarAccount', 'calendarAccess.profile']);
        $roles = $user->roles->pluck('name')->map(static fn ($role): string => (string) $role)->values()->all();
        $permissions = $user->roles
            ->flatMap(fn (AdminRoleModel $role) => $role->permissions->pluck('permission'))
            ->map(static fn ($permission): string => (string) $permission)
            ->unique()
            ->values()
            ->all();

        return [
            'id' => (string) $user->id,
            'email' => (string) $user->email,
            'name' => (string) $user->name,
            'status' => (string) $user->status,
            'roles' => $roles,
            'permissions' => $permissions === [] ? AdminPermissionCatalog::permissionsForRoles($roles) : $permissions,
            'entra_object_id' => $user->entra_object_id,
            'entra_tenant_id' => $user->entra_tenant_id,
            'calendar_account_id' => $user->calendar_account_id,
            'calendar_account' => $this->serializeCalendarAccount($user->calendarAccount),
            'calendar_access_profile' => $this->calendarAccess->serializeProfile($user->calendarAccess?->profile),
            'calendar_access_permissions' => $this->calendarAccess->serializeProfile($user->calendarAccess?->profile)['permissions'] ?? [],
            'calendar_access_explanation' => 'Este perfil controla quais contas Outlook este usuario pode visualizar ou operar.',
            'has_local_password' => trim((string) $user->password_hash) !== '',
            'must_change_password' => (bool) $user->must_change_password,
            'last_login_at' => $this->dateTimeFormatter->format($user->last_login_at),
            'password_changed_at' => $this->dateTimeFormatter->format($user->password_changed_at),
            'failed_login_attempts' => (int) $user->failed_login_attempts,
            'locked_until' => $this->dateTimeFormatter->format($user->locked_until),
            'disabled_at' => $this->dateTimeFormatter->format($user->disabled_at),
            'created_at' => $this->dateTimeFormatter->format($user->created_at),
            'updated_at' => $this->dateTimeFormatter->format($user->updated_at),
        ];
    }

    public function serializeRole(AdminRoleModel $role): array
    {
        return [
            'id' => (string) $role->id,
            'name' => (string) $role->name,
            'display_name' => (string) $role->display_name,
            'description' => (string) $role->description,
            'permissions' => $role->permissions->pluck('permission')->map(static fn ($permission): string => (string) $permission)->values()->all(),
            'created_at' => $this->dateTimeFormatter->format($role->created_at),
            'updated_at' => $this->dateTimeFormatter->format($role->updated_at),
        ];
    }

    private function rolesByName(array $roleNames)
    {
        $roleNames = array_values(array_unique(array_filter(array_map(static fn ($role): string => trim((string) $role), $roleNames))));

        if ($roleNames === []) {
            $roleNames = ['operations_viewer'];
        }

        $roles = AdminRoleModel::query()->whereIn('name', $roleNames)->get();
        $missing = array_values(array_diff($roleNames, $roles->pluck('name')->all()));

        if ($missing !== []) {
            throw new RuntimeException('Unknown roles: '.implode(', ', $missing));
        }

        return $roles;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function nameFromInput(array $input): string
    {
        $name = trim((string) ($input['name'] ?? ''));

        if ($name !== '') {
            return $name;
        }

        return mb_strtolower((string) $input['email']);
    }

    private function syncUserRoles(AdminUserModel $user, $roles): void
    {
        $sync = [];

        foreach ($roles as $role) {
            $sync[$role->id] = ['id' => (string) Str::uuid(), 'created_at' => now()];
        }

        $user->roles()->sync($sync);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function calendarAccountIdFromInput(array $input): ?string
    {
        if (! array_key_exists('calendar_account_id', $input)) {
            return null;
        }

        $value = trim((string) ($input['calendar_account_id'] ?? ''));

        if ($value === '') {
            return null;
        }

        if (! Schema::hasColumn('admin_users', 'calendar_account_id') || ! CalendarAccountModel::query()->whereKey($value)->exists()) {
            throw new RuntimeException('Calendar account vinculada nao foi encontrada.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function applyCalendarAccessInput(AdminUserModel $user, array $input): void
    {
        if (! array_key_exists('calendar_access_profile', $input)) {
            return;
        }

        $profileCode = $input['calendar_access_profile'] === null ? null : trim((string) $input['calendar_access_profile']);
        $this->calendarAccess->setUserProfile((string) $user->id, $profileCode === '' ? null : $profileCode);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeCalendarAccount(mixed $account): ?array
    {
        if (! $account instanceof CalendarAccountModel) {
            return null;
        }

        return [
            'id' => (string) $account->id,
            'owner_email' => (string) $account->owner_email,
            'provider' => (string) $account->provider,
            'source_system' => (string) $account->source_system,
            'team_code' => $account->team_code,
            'team_name' => $account->team_name,
            'sector_code' => $account->sector_code,
            'sector_name' => $account->sector_name,
        ];
    }

    /**
     * @param  array<int, string>|null  $nextRoles
     */
    private function assertPlatformAdminWouldRemain(AdminUserModel $changedUser, string $nextStatus, ?array $nextRoles): void
    {
        $activePlatformAdmins = AdminUserModel::query()
            ->where('status', 'active')
            ->whereNull('disabled_at')
            ->whereHas('roles', static fn ($roles) => $roles->where('name', 'platform_admin'))
            ->pluck('id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        $hasCurrently = in_array((string) $changedUser->id, $activePlatformAdmins, true);

        if (! $hasCurrently) {
            return;
        }

        $willRemainActive = $nextStatus === 'active';
        $willKeepRole = $nextRoles === null || in_array('platform_admin', $nextRoles, true);
        $remaining = array_values(array_diff($activePlatformAdmins, [(string) $changedUser->id]));

        if ($remaining === [] && (! $willRemainActive || ! $willKeepRole)) {
            throw new RuntimeException('Cannot remove the last active platform_admin.');
        }
    }
}

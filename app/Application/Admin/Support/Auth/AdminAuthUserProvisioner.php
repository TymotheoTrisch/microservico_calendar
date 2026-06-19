<?php

namespace App\Application\Admin\Support\Auth;

use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Domain\Admin\Policies\AdminPermissionCatalog;
use App\Infrastructure\Persistence\Models\AdminRoleModel;
use App\Infrastructure\Persistence\Models\AdminRolePermissionModel;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class AdminAuthUserProvisioner
{
    public function syncDefaultRoles(): int
    {
        $count = 0;

        DB::transaction(function () use (&$count): void {
            foreach (AdminPermissionCatalog::defaultRoles() as $name => $definition) {
                $role = AdminRoleModel::query()->updateOrCreate(
                    ['name' => $name],
                    [
                        'display_name' => $definition['display_name'],
                        'description' => $definition['description'],
                    ],
                );

                AdminRolePermissionModel::query()->where('role_id', $role->id)->delete();

                foreach ($definition['permissions'] as $permission) {
                    AdminRolePermissionModel::query()->create([
                        'id' => (string) Str::uuid(),
                        'role_id' => $role->id,
                        'permission' => $permission,
                        'created_at' => now(),
                    ]);
                }

                $count++;
            }
        });

        return $count;
    }

    public function ensureDefaultRolesExist(): void
    {
        DB::transaction(function (): void {
            foreach (AdminPermissionCatalog::defaultRoles() as $name => $definition) {
                $role = AdminRoleModel::query()->firstOrCreate(
                    ['name' => $name],
                    [
                        'id' => (string) Str::uuid(),
                        'display_name' => $definition['display_name'],
                        'description' => $definition['description'],
                    ],
                );

                if (! $role->wasRecentlyCreated) {
                    continue;
                }

                foreach ($definition['permissions'] as $permission) {
                    AdminRolePermissionModel::query()->create([
                        'id' => (string) Str::uuid(),
                        'role_id' => $role->id,
                        'permission' => $permission,
                        'created_at' => now(),
                    ]);
                }
            }
        });
    }

    public function bootstrapUser(string $email, string $name, ?string $entraObjectId, string $role, ?string $password = null, bool $active = true, bool $mustChangePassword = false): AdminUserModel
    {
        $this->ensureDefaultRolesExist();

        return DB::transaction(function () use ($email, $name, $entraObjectId, $role, $password, $active, $mustChangePassword): AdminUserModel {
            $attributes = [
                'entra_object_id' => $entraObjectId ?: null,
                'entra_tenant_id' => (string) config('admin.entra.tenant_id') ?: null,
                'name' => $name,
                'status' => $active ? 'active' : 'disabled',
                'disabled_at' => $active ? null : now(),
                'must_change_password' => $mustChangePassword,
            ];

            if ($password !== null && $password !== '') {
                $attributes['password_hash'] = Hash::make($password);
                $attributes['password_changed_at'] = now();
                $attributes['failed_login_attempts'] = 0;
                $attributes['locked_until'] = null;
            }

            $user = AdminUserModel::query()->updateOrCreate(
                ['email' => mb_strtolower($email)],
                $attributes,
            );

            $roleModel = AdminRoleModel::query()->firstOrCreate(
                ['name' => $role],
                [
                    'id' => (string) Str::uuid(),
                    'display_name' => $role,
                    'description' => 'Custom administrative role without default permissions.',
                ],
            );
            $user->roles()->syncWithoutDetaching([$roleModel->id => ['id' => (string) Str::uuid(), 'created_at' => now()]]);

            return $user->fresh(['roles.permissions']);
        });
    }

    public function ensureBootstrapUser(string $email, string $name, ?AdminEntraJwtClaims $claims = null): AdminUserModel
    {
        $roles = array_values(array_map('strval', (array) config('admin.auth.bootstrap_roles', ['platform_admin'])));
        $primaryRole = $roles[0] ?? 'platform_admin';
        $user = $this->bootstrapUser($email, $name, $claims?->objectId, $primaryRole);

        if (count($roles) > 1) {
            $roleModels = AdminRoleModel::query()->whereIn('name', $roles)->get();
            $sync = [];

            foreach ($roleModels as $roleModel) {
                $sync[$roleModel->id] = ['id' => (string) Str::uuid(), 'created_at' => now()];
            }

            $user->roles()->sync($sync);
            $user = $user->fresh(['roles.permissions']);
        }

        if ($claims !== null) {
            $user->forceFill([
                'entra_object_id' => $claims->objectId,
                'entra_tenant_id' => $claims->tenantId,
            ])->save();
        }

        return $user->fresh(['roles.permissions']);
    }
}

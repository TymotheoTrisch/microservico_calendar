<?php

namespace App\Application\Admin\Support\Auth;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\DTOs\AdminActor;
use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Domain\Admin\Policies\AdminPermissionCatalog;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\AdminRoleModel;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use Illuminate\Support\Str;

final class AdminAuthActorFactory
{
    public function __construct(private readonly AdminCalendarAccessService $calendarAccess)
    {
    }

    public function fromUser(AdminUserModel $user, string $authMode = 'local_bootstrap'): AdminActor
    {
        $roles = $user->roles->pluck('name')->map(static fn ($role): string => (string) $role)->values()->all();
        $permissions = $user->roles
            ->flatMap(fn (AdminRoleModel $role) => $role->permissions->pluck('permission'))
            ->map(static fn ($permission): string => (string) $permission)
            ->filter(static fn (string $permission): bool => in_array($permission, AdminPermissionCatalog::all(), true))
            ->unique()
            ->values()
            ->all();

        if ($permissions === []) {
            $permissions = AdminPermissionCatalog::permissionsForRoles($roles);
        }

        $this->sortPermissions($permissions);

        return new AdminActor(
            (string) $user->id,
            (string) $user->email,
            (string) $user->name,
            $roles,
            $permissions,
            (bool) $user->must_change_password,
            null,
            $authMode,
            null,
        );
    }

    public function fromCalendarAccount(CalendarAccountModel $account): AdminActor
    {
        $profile = $this->calendarAccess->profileForAccount($account);
        $permissions = $this->calendarAccess->adminPermissionsForProfile($profile);
        $this->sortPermissions($permissions);

        return new AdminActor(
            (string) $account->id,
            (string) $account->owner_email,
            $this->displayNameFromAccount($account),
            ['calendar_account'],
            $permissions,
            false,
            (string) $account->id,
            'entra_calendar_account',
            $profile instanceof AdminCalendarAccessProfileModel ? (string) $profile->code : null,
        );
    }

    public function displayNameFromClaims(AdminEntraJwtClaims $claims, string $currentDisplayName = ''): string
    {
        $claimName = trim($claims->name);

        if ($this->isUsableDisplayName($claimName, $claims->email)) {
            return $claimName;
        }

        if ($this->isUsableDisplayName($currentDisplayName, $claims->email)) {
            return trim($currentDisplayName);
        }

        return $this->displayNameFromEmail($claims->email);
    }

    public function displayNameFromAccount(CalendarAccountModel $account): string
    {
        $email = (string) $account->owner_email;
        $displayName = trim((string) $account->display_name);

        return $this->isUsableDisplayName($displayName, $email)
            ? $displayName
            : $this->displayNameFromEmail($email);
    }

    public function isBootstrapEmail(string $email): bool
    {
        return hash_equals(Str::lower((string) config('admin.auth.bootstrap_email', '')), Str::lower($email));
    }

    public function isBootstrapUser(AdminUserModel $user): bool
    {
        return $this->isBootstrapEmail((string) $user->email);
    }

    public function calendarAccountSessionIsValid(mixed $account): bool
    {
        return $account instanceof CalendarAccountModel
            && (bool) $account->getAttribute('panel_access_enabled')
            && (string) ($account->getAttribute('panel_access_status') ?: 'active') === 'active'
            && $this->calendarAccess->profileForAccount($account) instanceof AdminCalendarAccessProfileModel;
    }

    private function isUsableDisplayName(string $name, string $email): bool
    {
        return trim($name) !== '' && mb_strtolower(trim($name)) !== mb_strtolower(trim($email));
    }

    private function displayNameFromEmail(string $email): string
    {
        $localPart = trim((string) str($email)->before('@'));

        if ($localPart === '') {
            return 'Admin';
        }

        return str($localPart)
            ->replace(['.', '_', '-'], ' ')
            ->squish()
            ->title()
            ->toString();
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function sortPermissions(array &$permissions): void
    {
        $catalogOrder = array_flip(AdminPermissionCatalog::all());
        usort($permissions, static fn (string $left, string $right): int => ($catalogOrder[$left] ?? 999) <=> ($catalogOrder[$right] ?? 999));
    }
}

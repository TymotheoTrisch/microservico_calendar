<?php

namespace App\Application\Admin\Actions;

use App\Application\Admin\DTOs\AdminActor;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\AdminUserCalendarAccessModel;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class AdminCalendarAccessService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function profiles(): array
    {
        if (! Schema::hasTable('admin_calendar_access_profiles')) {
            return [];
        }

        return AdminCalendarAccessProfileModel::query()
            ->orderBy('code')
            ->get()
            ->map(fn (AdminCalendarAccessProfileModel $profile): array => $this->serializeProfile($profile))
            ->values()
            ->all();
    }

    public function profileForUser(AdminUserModel|string $user): ?AdminCalendarAccessProfileModel
    {
        if (! Schema::hasTable('admin_user_calendar_access') || ! Schema::hasTable('admin_calendar_access_profiles')) {
            return null;
        }

        $userId = $user instanceof AdminUserModel ? (string) $user->id : $user;
        $profileId = AdminUserCalendarAccessModel::query()
            ->where('user_id', $userId)
            ->value('profile_id');

        return is_string($profileId) && $profileId !== ''
            ? AdminCalendarAccessProfileModel::query()->find($profileId)
            : null;
    }

    public function setUserProfile(string $userId, ?string $profileCode): ?AdminCalendarAccessProfileModel
    {
        if (! Schema::hasTable('admin_user_calendar_access') || ! Schema::hasTable('admin_calendar_access_profiles')) {
            throw new RuntimeException('Admin user calendar access tables are not migrated.');
        }

        if ($profileCode === null || trim($profileCode) === '') {
            AdminUserCalendarAccessModel::query()->where('user_id', $userId)->delete();

            return null;
        }

        $profile = AdminCalendarAccessProfileModel::query()
            ->where('code', trim($profileCode))
            ->first();

        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            throw new InvalidArgumentException('Calendar access profile not found.');
        }

        AdminUserCalendarAccessModel::query()->updateOrCreate(
            ['user_id' => $userId],
            [
                'id' => (string) (AdminUserCalendarAccessModel::query()->where('user_id', $userId)->value('id') ?: Str::uuid()),
                'profile_id' => $profile->id,
                'updated_at' => now(),
            ],
        );

        return $profile;
    }

    public function applyReadableAccounts(Builder $query, ?AdminActor $actor = null): Builder
    {
        if ($this->canReadAll($actor)) {
            return $query;
        }

        $ids = $this->readableAccountIds($actor);

        return $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('id', $ids);
    }

    public function applyReadableEvents(Builder $query, ?AdminActor $actor = null): Builder
    {
        if ($this->canReadAll($actor)) {
            return $query;
        }

        $ids = $this->readableAccountIds($actor);

        return $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('calendar_account_id', $ids);
    }

    public function canReadEvent(string $eventId, ?AdminActor $actor = null): bool
    {
        $event = CalendarEventModel::withTrashed()->find($eventId);

        return $event instanceof CalendarEventModel
            && $this->canReadAccount((string) $event->getAttribute('calendar_account_id'), $actor);
    }

    public function canReadAccount(string $accountId, ?AdminActor $actor = null): bool
    {
        if ($this->canReadAll($actor)) {
            return CalendarAccountModel::withTrashed()->where('id', $accountId)->exists();
        }

        return in_array($accountId, $this->readableAccountIds($actor), true);
    }

    public function canReadAll(?AdminActor $actor = null): bool
    {
        $user = $this->user($actor);

        if (! $user instanceof AdminUserModel) {
            return false;
        }

        if ($this->isPlatformAdmin($user)) {
            return true;
        }

        return (bool) $this->profileForUser($user)?->getAttribute('can_read_all');
    }

    public function canWriteAll(?AdminActor $actor = null): bool
    {
        $user = $this->user($actor);

        if (! $user instanceof AdminUserModel) {
            return false;
        }

        if ($this->isPlatformAdmin($user)) {
            return true;
        }

        return (bool) $this->profileForUser($user)?->getAttribute('can_write_all');
    }

    public function canWriteEvent(string $eventId, ?AdminActor $actor = null): bool
    {
        $event = CalendarEventModel::withTrashed()->find($eventId);

        return $event instanceof CalendarEventModel
            && $this->canWriteAccount((string) $event->getAttribute('calendar_account_id'), $actor);
    }

    public function canWriteAccount(string $accountId, ?AdminActor $actor = null): bool
    {
        if ($this->canWriteAll($actor)) {
            return CalendarAccountModel::withTrashed()->where('id', $accountId)->exists();
        }

        return in_array($accountId, $this->writableAccountIds($actor), true);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeProfile(?AdminCalendarAccessProfileModel $profile): array
    {
        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            return [
                'code' => null,
                'name' => 'Sem perfil de calendario',
                'description' => 'Nenhum acesso a contas Outlook foi concedido por perfil de calendario.',
            ];
        }

        return [
            'id' => (string) $profile->id,
            'code' => (string) $profile->code,
            'name' => (string) $profile->name,
            'description' => (string) $profile->description,
            'permissions' => $this->permissionsForProfile($profile),
            'can_read_own' => (bool) $profile->can_read_own,
            'can_write_own' => (bool) $profile->can_write_own,
            'can_read_team' => (bool) $profile->can_read_team,
            'can_write_team' => (bool) $profile->can_write_team,
            'can_read_sector' => (bool) $profile->can_read_sector,
            'can_write_sector' => (bool) $profile->can_write_sector,
            'can_read_all' => (bool) $profile->can_read_all,
            'can_write_all' => (bool) $profile->can_write_all,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function accountGovernance(CalendarAccountModel $targetAccount, ?AdminActor $actor = null): array
    {
        $adminUsers = AdminUserModel::query()
            ->with(['roles.permissions', 'calendarAccount', 'calendarAccess.profile'])
            ->where('status', 'active')
            ->whereNull('disabled_at')
            ->orderBy('email')
            ->get();
        $readers = [];
        $writers = [];

        foreach ($adminUsers as $adminUser) {
            $access = $this->accessForAdminUser($adminUser, $targetAccount);

            if ($access['can_read']) {
                $readers[] = $access;
            }

            if ($access['can_write']) {
                $writers[] = $access;
            }
        }

        return [
            'current_admin' => [
                'can_read' => $this->canReadAccount((string) $targetAccount->getAttribute('id'), $actor),
                'can_write' => $this->canWriteAccount((string) $targetAccount->getAttribute('id'), $actor),
                'reason' => $this->accessReasonForActor($targetAccount, $actor),
            ],
            'readers' => $readers,
            'writers' => $writers,
            'model' => 'Governanca aplicada em admin_users.calendar_account_id + admin_user_calendar_access.profile_id. Calendar accounts sao recursos Outlook, nao usuarios administrativos.',
        ];
    }

    /**
     * @return array<int, string>
     */
    public function readableAccountIds(?AdminActor $actor = null): array
    {
        return $this->accountIdsFor($actor, 'read');
    }

    /**
     * @return array<int, string>
     */
    public function writableAccountIds(?AdminActor $actor = null): array
    {
        return $this->accountIdsFor($actor, 'write');
    }

    public function accessReasonForActor(CalendarAccountModel $targetAccount, ?AdminActor $actor = null): string
    {
        $user = $this->user($actor);

        if (! $user instanceof AdminUserModel) {
            return 'Sem ator administrativo autenticado.';
        }

        $access = $this->accessForAdminUser($user, $targetAccount);

        return $access['reason'];
    }

    /**
     * @return array<int, string>
     */
    private function accountIdsFor(?AdminActor $actor, string $mode): array
    {
        $user = $this->user($actor);

        if (! $user instanceof AdminUserModel) {
            return [];
        }

        $profile = $this->profileForUser($user);

        if ($this->isPlatformAdmin($user) || $this->profileCan($profile, $mode, 'all')) {
            return CalendarAccountModel::query()->pluck('id')->map(static fn ($id): string => (string) $id)->all();
        }

        $source = $user->calendarAccount instanceof CalendarAccountModel
            ? $user->calendarAccount
            : null;

        if (! $source instanceof CalendarAccountModel) {
            return [];
        }

        $query = CalendarAccountModel::query()->where(function (Builder $scope) use ($source, $profile, $mode): void {
            $hasRule = false;

            if ($this->profileCan($profile, $mode, 'own')) {
                $scope->orWhere('id', $source->getAttribute('id'));
                $hasRule = true;
            }

            if ($this->profileCan($profile, $mode, 'team') && trim((string) $source->getAttribute('team_code')) !== '') {
                $scope->orWhere('team_code', $source->getAttribute('team_code'));
                $hasRule = true;
            }

            if ($this->profileCan($profile, $mode, 'sector') && trim((string) $source->getAttribute('sector_code')) !== '') {
                $scope->orWhere('sector_code', $source->getAttribute('sector_code'));
                $hasRule = true;
            }

            if (! $hasRule) {
                $scope->whereRaw('1 = 0');
            }
        });

        return $query->pluck('id')->map(static fn ($id): string => (string) $id)->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function accessForAdminUser(AdminUserModel $adminUser, CalendarAccountModel $targetAccount): array
    {
        $profile = $this->profileForUser($adminUser);
        $source = $adminUser->calendarAccount instanceof CalendarAccountModel ? $adminUser->calendarAccount : null;
        $readSources = [];
        $writeSources = [];

        if ($this->isPlatformAdmin($adminUser)) {
            $readSources[] = 'platform_admin';
            $writeSources[] = 'platform_admin';
        }

        if ($this->profileCan($profile, 'read', 'all')) {
            $readSources[] = 'global';
        }

        if ($this->profileCan($profile, 'write', 'all')) {
            $writeSources[] = 'global';
        }

        if ($source instanceof CalendarAccountModel) {
            if ($this->sameAccount($source, $targetAccount) && $this->profileCan($profile, 'read', 'own')) {
                $readSources[] = 'own';
            }

            if ($this->sameAccount($source, $targetAccount) && $this->profileCan($profile, 'write', 'own')) {
                $writeSources[] = 'own';
            }

            if ($this->sameSnapshot($source, $targetAccount, 'team_code') && $this->profileCan($profile, 'read', 'team')) {
                $readSources[] = 'team';
            }

            if ($this->sameSnapshot($source, $targetAccount, 'team_code') && $this->profileCan($profile, 'write', 'team')) {
                $writeSources[] = 'team';
            }

            if ($this->sameSnapshot($source, $targetAccount, 'sector_code') && $this->profileCan($profile, 'read', 'sector')) {
                $readSources[] = 'sector';
            }

            if ($this->sameSnapshot($source, $targetAccount, 'sector_code') && $this->profileCan($profile, 'write', 'sector')) {
                $writeSources[] = 'sector';
            }
        }

        $readSources = array_values(array_unique($readSources));
        $writeSources = array_values(array_unique($writeSources));

        return [
            'admin_user_id' => (string) $adminUser->id,
            'admin_email' => (string) $adminUser->email,
            'linked_calendar_account_id' => $source?->getAttribute('id'),
            'linked_owner_email' => $source?->getAttribute('owner_email'),
            'profile' => $this->serializeProfile($profile),
            'can_read' => $readSources !== [],
            'can_write' => $writeSources !== [],
            'read_sources' => $readSources,
            'write_sources' => $writeSources,
            'reason' => $this->reason($readSources !== [] ? $readSources : $writeSources, $source, $targetAccount, $adminUser),
        ];
    }

    private function actor(): ?AdminActor
    {
        $actor = request()?->attributes->get('admin_actor');

        return $actor instanceof AdminActor ? $actor : null;
    }

    private function user(?AdminActor $actor = null): ?AdminUserModel
    {
        $actor ??= $this->actor();

        if (! $actor instanceof AdminActor) {
            return null;
        }

        return AdminUserModel::query()
            ->with(['roles.permissions', 'calendarAccount', 'calendarAccess.profile'])
            ->find($actor->id);
    }

    private function isPlatformAdmin(AdminUserModel $user): bool
    {
        return $user->roles->contains(static fn ($role): bool => (string) $role->name === 'platform_admin');
    }

    private function profileCan(?AdminCalendarAccessProfileModel $profile, string $mode, string $scope): bool
    {
        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            return false;
        }

        $column = sprintf('can_%s_%s', $mode, $scope);

        return (bool) $profile->getAttribute($column);
    }

    private function sameAccount(CalendarAccountModel $sourceAccount, CalendarAccountModel $targetAccount): bool
    {
        return (string) $sourceAccount->getAttribute('id') === (string) $targetAccount->getAttribute('id');
    }

    private function sameSnapshot(CalendarAccountModel $sourceAccount, CalendarAccountModel $targetAccount, string $field): bool
    {
        $source = trim((string) $sourceAccount->getAttribute($field));
        $target = trim((string) $targetAccount->getAttribute($field));

        return $source !== '' && $source === $target;
    }

    /**
     * @return array<int, string>
     */
    private function permissionsForProfile(AdminCalendarAccessProfileModel $profile): array
    {
        $permissions = [];

        foreach (['own', 'team', 'sector', 'global' => 'all'] as $label => $scope) {
            $scopeName = is_string($label) ? $label : $scope;

            if ($this->profileCan($profile, 'read', $scope)) {
                $permissions[] = "calendar.accounts.read.{$scopeName}";
                $permissions[] = "calendar.events.read.{$scopeName}";
                $permissions[] = "calendar.telemetry.read.{$scopeName}";
            }

            if ($this->profileCan($profile, 'write', $scope)) {
                $permissions[] = "calendar.accounts.write.{$scopeName}";
                $permissions[] = "calendar.events.write.{$scopeName}";
                $permissions[] = "calendar.sync.execute.{$scopeName}";
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * @param  array<int, string>  $sources
     */
    private function reason(array $sources, ?CalendarAccountModel $source, CalendarAccountModel $target, AdminUserModel $user): string
    {
        if (in_array('platform_admin', $sources, true)) {
            return 'Acesso global por role administrativa platform_admin.';
        }

        if (in_array('global', $sources, true)) {
            return 'Acesso global por perfil de calendario.';
        }

        if (! $source instanceof CalendarAccountModel) {
            return 'Sem acesso: usuario administrativo nao possui calendar_account vinculada.';
        }

        if (in_array('own', $sources, true)) {
            return 'Acesso proprio: a conta Outlook vinculada ao usuario administrativo e esta conta.';
        }

        if (in_array('team', $sources, true)) {
            return 'Acesso por equipe: usuario e conta Outlook pertencem a mesma equipe.';
        }

        if (in_array('sector', $sources, true)) {
            return 'Acesso por setor: usuario e conta Outlook pertencem ao mesmo setor.';
        }

        return sprintf('Sem acesso de calendario para %s sobre %s.', $user->email, $target->getAttribute('owner_email'));
    }
}

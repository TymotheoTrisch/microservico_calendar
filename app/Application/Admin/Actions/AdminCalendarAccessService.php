<?php

namespace App\Application\Admin\Actions;

use App\Application\Admin\DTOs\AdminActor;
use App\Domain\Admin\Policies\AdminPermissionCatalog;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

final class AdminCalendarAccessService
{
    private const TECHNICAL_ROLE_CODES = [
        'platform_admin',
        'security_admin',
        'sync_operator',
        'operations_viewer',
        'platform_admin_all',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function profiles(): array
    {
        if (! Schema::hasTable('admin_calendar_access_profiles')) {
            return [];
        }

        return $this->calendarProfileQuery()
            ->orderBy('code')
            ->get()
            ->map(fn (AdminCalendarAccessProfileModel $profile): array => $this->serializeProfile($profile))
            ->values()
            ->all();
    }

    public function profileForAccount(CalendarAccountModel|string $account): ?AdminCalendarAccessProfileModel
    {
        if (! Schema::hasTable('calendar_accounts')
            || ! Schema::hasTable('admin_calendar_access_profiles')
            || ! Schema::hasColumn('calendar_accounts', 'calendar_access_profile_id')) {
            return null;
        }

        $accountModel = $account instanceof CalendarAccountModel
            ? $account
            : CalendarAccountModel::query()->find($account);

        if (! $accountModel instanceof CalendarAccountModel) {
            return null;
        }

        $profileId = $accountModel->getAttribute('calendar_access_profile_id');

        return is_string($profileId) && $profileId !== ''
            ? AdminCalendarAccessProfileModel::query()->find($profileId)
            : null;
    }

    public function setAccountProfile(string $accountId, ?string $profileCode): ?AdminCalendarAccessProfileModel
    {
        if (! Schema::hasColumn('calendar_accounts', 'calendar_access_profile_id') || ! Schema::hasTable('admin_calendar_access_profiles')) {
            throw new RuntimeException('Calendar account access fields are not migrated.');
        }

        $account = CalendarAccountModel::query()->find($accountId);

        if (! $account instanceof CalendarAccountModel) {
            throw new InvalidArgumentException('Calendar account not found.');
        }

        if ($profileCode === null || trim($profileCode) === '') {
            $account->forceFill(['calendar_access_profile_id' => null])->save();

            return null;
        }

        $profile = $this->calendarProfileQuery()
            ->where('code', trim($profileCode))
            ->first();

        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            throw new InvalidArgumentException('Calendar access profile not found.');
        }

        $account->forceFill(['calendar_access_profile_id' => $profile->id])->save();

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
        $actor ??= $this->actor();

        if ($actor instanceof AdminActor && $actor->authMode === 'entra_calendar_account' && $actor->calendarAccountId !== null) {
            return (bool) $this->profileForAccount($actor->calendarAccountId)?->getAttribute('can_read_all');
        }

        if ($this->actorHasPlatformAdminRole($actor)) {
            return true;
        }

        return false;
    }

    public function canWriteAll(?AdminActor $actor = null): bool
    {
        $actor ??= $this->actor();

        if ($actor instanceof AdminActor && $actor->authMode === 'entra_calendar_account' && $actor->calendarAccountId !== null) {
            return (bool) $this->profileForAccount($actor->calendarAccountId)?->getAttribute('can_write_all');
        }

        if ($this->actorHasPlatformAdminRole($actor)) {
            return true;
        }

        return false;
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
        $accounts = CalendarAccountModel::query()
            ->with('accessProfile')
            ->where('panel_access_enabled', true)
            ->where('panel_access_status', 'active')
            ->orderBy('owner_email')
            ->get();
        $readers = [];
        $writers = [];

        foreach ($accounts as $account) {
            $access = $this->accessForCalendarAccount($account, $targetAccount);

            if ($access['can_read']) {
                $readers[] = $access;
            }

            if ($access['can_write']) {
                $writers[] = $access;
            }
        }

        return [
            'current_operator_access' => $this->currentOperatorAccess($targetAccount, $actor),
            'current_admin' => [
                'can_read' => $this->canReadAccount((string) $targetAccount->getAttribute('id'), $actor),
                'can_write' => $this->canWriteAccount((string) $targetAccount->getAttribute('id'), $actor),
                'reason' => $this->accessReasonForActor($targetAccount, $actor),
            ],
            'readers' => $readers,
            'writers' => $writers,
            'panel_access' => [
                'enabled' => (bool) $targetAccount->getAttribute('panel_access_enabled'),
                'status' => (string) ($targetAccount->getAttribute('panel_access_status') ?: 'active'),
                'profile' => $this->serializeProfile($this->profileForAccount($targetAccount)),
                'notes' => $targetAccount->getAttribute('panel_access_notes'),
                'last_panel_login_at' => $targetAccount->getAttribute('last_panel_login_at'),
            ],
            'model' => 'Governanca aplicada em calendar_accounts.panel_access_enabled + calendar_accounts.calendar_access_profile_id. Admin users ficam restritos a acesso local/bootstrap tecnico.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function currentOperatorAccess(CalendarAccountModel $targetAccount, ?AdminActor $actor = null): array
    {
        $actor ??= $this->actor();

        if ($this->actorHasPlatformAdminRole($actor)) {
            return [
                'can_read' => $this->canReadAccount((string) $targetAccount->getAttribute('id'), $actor),
                'can_operate' => $this->canWriteAccount((string) $targetAccount->getAttribute('id'), $actor),
                'reason' => 'Acesso global concedido pela role tecnica platform_admin.',
                'source' => 'platform_admin',
            ];
        }

        if ($actor instanceof AdminActor && $actor->authMode === 'entra_calendar_account' && $actor->calendarAccountId !== null) {
            $sourceAccount = CalendarAccountModel::query()->find($actor->calendarAccountId);

            if (! $sourceAccount instanceof CalendarAccountModel) {
                return [
                    'can_read' => false,
                    'can_operate' => false,
                    'reason' => 'Sem acesso: conta Outlook da sessao nao foi localizada.',
                    'source' => 'none',
                ];
            }

            $access = $this->accessForCalendarAccount($sourceAccount, $targetAccount);

            return [
                'can_read' => (bool) $access['can_read'],
                'can_operate' => (bool) $access['can_write'],
                'reason' => (string) $access['reason'],
                'source' => $this->operatorSourceFrom($access),
            ];
        }

        return [
            'can_read' => false,
            'can_operate' => false,
            'reason' => 'Sem acesso: acesso local/bootstrap sem role tecnica global nao possui escopo funcional de calendario.',
            'source' => 'none',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function panelAccess(CalendarAccountModel $account): array
    {
        return [
            'enabled' => (bool) $account->getAttribute('panel_access_enabled'),
            'status' => (string) ($account->getAttribute('panel_access_status') ?: 'active'),
            'calendar_profile' => $this->serializeProfile($this->profileForAccount($account)),
            'notes' => $account->getAttribute('panel_access_notes'),
            'entra_object_id' => $account->getAttribute('entra_object_id'),
            'tenant_id' => $account->getAttribute('entra_tenant_id'),
            'last_panel_login_at' => $account->getAttribute('last_panel_login_at'),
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
        $actor ??= $this->actor();

        if ($actor instanceof AdminActor && $actor->authMode === 'entra_calendar_account' && $actor->calendarAccountId !== null) {
            $source = CalendarAccountModel::query()->find($actor->calendarAccountId);

            return $source instanceof CalendarAccountModel
                ? $this->accessForCalendarAccount($source, $targetAccount)['reason']
                : 'Sem acesso: conta Outlook da sessao nao foi localizada.';
        }

        if ($this->actorHasPlatformAdminRole($actor)) {
            return 'Acesso global por role tecnica platform_admin.';
        }

        return 'Sem acesso: acesso local/bootstrap sem role tecnica global nao possui escopo funcional de calendario.';
    }

    /**
     * @return array<int, string>
     */
    private function accountIdsFor(?AdminActor $actor, string $mode): array
    {
        $actor ??= $this->actor();

        if ($actor instanceof AdminActor && $actor->authMode === 'entra_calendar_account' && $actor->calendarAccountId !== null) {
            $source = CalendarAccountModel::query()->find($actor->calendarAccountId);
            $profile = $source instanceof CalendarAccountModel ? $this->profileForAccount($source) : null;

            return $source instanceof CalendarAccountModel
                ? $this->accountIdsForSource($source, $profile, $mode)
                : [];
        }

        if ($this->actorHasPlatformAdminRole($actor)) {
            return CalendarAccountModel::query()->pluck('id')->map(static fn ($id): string => (string) $id)->all();
        }

        return [];
    }

    /**
     * @return array<int, string>
     */
    private function accountIdsForSource(CalendarAccountModel $source, ?AdminCalendarAccessProfileModel $profile, string $mode): array
    {
        if ($this->profileCan($profile, $mode, 'all')) {
            return CalendarAccountModel::query()->pluck('id')->map(static fn ($id): string => (string) $id)->all();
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
    private function accessForCalendarAccount(CalendarAccountModel $source, CalendarAccountModel $targetAccount): array
    {
        $profile = $this->profileForAccount($source);
        $readSources = [];
        $writeSources = [];

        if ($this->profileCan($profile, 'read', 'all')) {
            $readSources[] = 'global_calendar_profile';
        }

        if ($this->profileCan($profile, 'write', 'all')) {
            $writeSources[] = 'global_calendar_profile';
        }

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

        $readSources = array_values(array_unique($readSources));
        $writeSources = array_values(array_unique($writeSources));

        return [
            'calendar_account_id' => (string) $source->id,
            'owner_email' => (string) $source->owner_email,
            'profile' => $this->serializeProfile($profile),
            'can_read' => $readSources !== [],
            'can_write' => $writeSources !== [],
            'read_sources' => $readSources,
            'write_sources' => $writeSources,
            'reason' => $this->reasonForAccount($readSources !== [] ? $readSources : $writeSources, $source, $targetAccount),
        ];
    }

    private function actor(): ?AdminActor
    {
        $actor = request()?->attributes->get('admin_actor');

        return $actor instanceof AdminActor ? $actor : null;
    }

    private function actorHasPlatformAdminRole(?AdminActor $actor): bool
    {
        $actor ??= $this->actor();

        return $actor instanceof AdminActor && in_array('platform_admin', $actor->roles, true);
    }

    public function profileCan(?AdminCalendarAccessProfileModel $profile, string $mode, string $scope): bool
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
    public function permissionsForProfile(AdminCalendarAccessProfileModel $profile): array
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
                $permissions[] = "calendar.sync.recover.{$scopeName}";
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * @return array<int, string>
     */
    public function adminPermissionsForProfile(?AdminCalendarAccessProfileModel $profile): array
    {
        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            return [
                AdminPermissionCatalog::DASHBOARD_READ,
                AdminPermissionCatalog::HEALTH_READ,
            ];
        }

        $permissions = [
            AdminPermissionCatalog::DASHBOARD_READ,
            AdminPermissionCatalog::HEALTH_READ,
            AdminPermissionCatalog::EVENTS_READ,
            AdminPermissionCatalog::EVENTS_INSPECT,
            AdminPermissionCatalog::RECONCILIATION_READ,
            AdminPermissionCatalog::GRAPH_READ,
            AdminPermissionCatalog::JOBS_READ,
            AdminPermissionCatalog::AUDIT_READ,
            AdminPermissionCatalog::SYNC_READ,
        ];

        if ($this->profileCan($profile, 'write', 'own')
            || $this->profileCan($profile, 'write', 'team')
            || $this->profileCan($profile, 'write', 'sector')
            || $this->profileCan($profile, 'write', 'all')) {
            $permissions[] = AdminPermissionCatalog::EVENTS_REPROCESS;
            $permissions[] = AdminPermissionCatalog::EVENTS_REHYDRATE;
            $permissions[] = AdminPermissionCatalog::RECONCILIATION_EXECUTE;
            $permissions[] = AdminPermissionCatalog::JOBS_RETRY;
            $permissions[] = AdminPermissionCatalog::SYNC_EXECUTE;
        }

        return array_values(array_unique($permissions));
    }

    /**
     * @param  array<int, string>  $sources
     */
    private function reasonForAccount(array $sources, CalendarAccountModel $source, CalendarAccountModel $target): string
    {
        if (in_array('global_calendar_profile', $sources, true)) {
            return 'Acesso global por perfil de calendario da conta Outlook.';
        }

        if (in_array('own', $sources, true)) {
            return 'Acesso proprio: a conta Outlook autenticada e esta conta.';
        }

        if (in_array('team', $sources, true)) {
            return 'Acesso por equipe: contas Outlook pertencem a mesma equipe.';
        }

        if (in_array('sector', $sources, true)) {
            return 'Acesso por setor: contas Outlook pertencem ao mesmo setor.';
        }

        return sprintf('Sem acesso de calendario para %s sobre %s.', $source->getAttribute('owner_email'), $target->getAttribute('owner_email'));
    }

    /**
     * @return Builder<AdminCalendarAccessProfileModel>
     */
    private function calendarProfileQuery(): Builder
    {
        return AdminCalendarAccessProfileModel::query()
            ->whereNotIn('code', self::TECHNICAL_ROLE_CODES)
            ->where('code', 'not like', 'platform_%');
    }

    /**
     * @param  array<string, mixed>  $access
     */
    private function operatorSourceFrom(array $access): string
    {
        $sources = array_values(array_unique(array_merge(
            $access['write_sources'] ?? [],
            $access['read_sources'] ?? [],
        )));

        foreach (['global_calendar_profile', 'own', 'team', 'sector'] as $source) {
            if (in_array($source, $sources, true)) {
                return $source;
            }
        }

        return 'none';
    }
}

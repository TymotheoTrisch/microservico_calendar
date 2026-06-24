<?php

namespace App\Application\Admin\Support;

use App\Application\Admin\DTOs\AdminActor;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AdminCalendarAccountScopeResolver
{
    public function __construct(
        private readonly AdminCalendarAccessProfileService $profiles,
        private readonly AdminCalendarAccessPermissionMapper $permissions,
        private readonly AdminCalendarAccessReadModelMapper $readModels,
    ) {
    }

    public function applyReadableAccounts(Builder $query, ?AdminActor $actor = null): Builder
    {
        if ($this->canReadAll($actor)) {
            return $query;
        }

        return $this->applyAccountIdScope($query, 'id', 'read', $actor);
    }

    public function applyReadableEvents(Builder $query, ?AdminActor $actor = null): Builder
    {
        if ($this->canReadAll($actor)) {
            return $query;
        }

        return $this->applyAccountIdScope($query, 'calendar_account_id', 'read', $actor);
    }

    public function applyReadableAccountIdScope(Builder $query, string $column, ?AdminActor $actor = null): Builder
    {
        if ($this->canReadAll($actor)) {
            return $query;
        }

        return $this->applyAccountIdScope($query, $column, 'read', $actor);
    }

    public function applyWritableAccountIdScope(Builder $query, string $column, ?AdminActor $actor = null): Builder
    {
        if ($this->canWriteAll($actor)) {
            return $query;
        }

        return $this->applyAccountIdScope($query, $column, 'write', $actor);
    }

    public function applyReadableEventIdScope(Builder $query, string $column, ?AdminActor $actor = null): Builder
    {
        if ($this->canReadAll($actor)) {
            return $query;
        }

        return $this->applyIdSubqueryScope($query, $column, $this->readableEventsQuery($actor));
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

        return $this->applyAccountIdScope(
            CalendarAccountModel::query()->where('id', $accountId),
            'id',
            'read',
            $actor,
        )->exists();
    }

    public function canReadAll(?AdminActor $actor = null): bool
    {
        $actor ??= $this->actor();

        if ($actor instanceof AdminActor && $actor->authMode === 'entra_calendar_account' && $actor->calendarAccountId !== null) {
            return (bool) $this->profiles->profileForAccount($actor->calendarAccountId)?->getAttribute('can_read_all');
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
            return (bool) $this->profiles->profileForAccount($actor->calendarAccountId)?->getAttribute('can_write_all');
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

        return $this->applyAccountIdScope(
            CalendarAccountModel::query()->where('id', $accountId),
            'id',
            'write',
            $actor,
        )->exists();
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

    /**
     * @return array<string, mixed>
     */
    public function currentOperatorAccess(CalendarAccountModel $targetAccount, ?AdminActor $actor = null): array
    {
        $actor ??= $this->actor();

        if ($this->actorHasPlatformAdminRole($actor)) {
            return [
                'can_read' => true,
                'can_operate' => true,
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
     * @return array<string, mixed>
     */
    public function accessForCalendarAccount(CalendarAccountModel $source, CalendarAccountModel $targetAccount): array
    {
        $profile = $this->profiles->profileForAccount($source);
        $readSources = [];
        $writeSources = [];

        if ($this->permissions->profileCan($profile, 'read', 'all')) {
            $readSources[] = 'global_calendar_profile';
        }

        if ($this->permissions->profileCan($profile, 'write', 'all')) {
            $writeSources[] = 'global_calendar_profile';
        }

        if ($this->sameAccount($source, $targetAccount) && $this->permissions->profileCan($profile, 'read', 'own')) {
            $readSources[] = 'own';
        }

        if ($this->sameAccount($source, $targetAccount) && $this->permissions->profileCan($profile, 'write', 'own')) {
            $writeSources[] = 'own';
        }

        if ($this->sameSnapshot($source, $targetAccount, 'team_code') && $this->permissions->profileCan($profile, 'read', 'team')) {
            $readSources[] = 'team';
        }

        if ($this->sameSnapshot($source, $targetAccount, 'team_code') && $this->permissions->profileCan($profile, 'write', 'team')) {
            $writeSources[] = 'team';
        }

        if ($this->sameSnapshot($source, $targetAccount, 'sector_code') && $this->permissions->profileCan($profile, 'read', 'sector')) {
            $readSources[] = 'sector';
        }

        if ($this->sameSnapshot($source, $targetAccount, 'sector_code') && $this->permissions->profileCan($profile, 'write', 'sector')) {
            $writeSources[] = 'sector';
        }

        $readSources = array_values(array_unique($readSources));
        $writeSources = array_values(array_unique($writeSources));

        return [
            'calendar_account_id' => (string) $source->id,
            'owner_email' => (string) $source->owner_email,
            'profile' => $this->readModels->serializeProfile($profile),
            'can_read' => $readSources !== [],
            'can_write' => $writeSources !== [],
            'read_sources' => $readSources,
            'write_sources' => $writeSources,
            'reason' => $this->reasonForAccount($readSources !== [] ? $readSources : $writeSources, $source, $targetAccount),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function accountIdsFor(?AdminActor $actor, string $mode): array
    {
        $actor ??= $this->actor();

        if ($this->actorHasPlatformAdminRole($actor)) {
            return CalendarAccountModel::query()->pluck('id')->map(static fn ($id): string => (string) $id)->all();
        }

        if ($actor instanceof AdminActor && $actor->authMode === 'entra_calendar_account' && $actor->calendarAccountId !== null) {
            $source = CalendarAccountModel::query()->find($actor->calendarAccountId);
            $profile = $source instanceof CalendarAccountModel ? $this->profiles->profileForAccount($source) : null;

            return $source instanceof CalendarAccountModel
                ? $this->accountScopeQueryForSource($source, $profile, $mode)->pluck('id')->map(static fn ($id): string => (string) $id)->all()
                : [];
        }

        return [];
    }

    /**
     * @return Builder<CalendarAccountModel>
     */
    private function accountScopeQueryForSource(CalendarAccountModel $source, ?AdminCalendarAccessProfileModel $profile, string $mode): Builder
    {
        if ($this->permissions->profileCan($profile, $mode, 'all')) {
            return CalendarAccountModel::query();
        }

        return CalendarAccountModel::query()->where(function (Builder $scope) use ($source, $profile, $mode): void {
            $hasRule = false;

            if ($this->permissions->profileCan($profile, $mode, 'own')) {
                $scope->orWhere('id', $source->getAttribute('id'));
                $hasRule = true;
            }

            if ($this->permissions->profileCan($profile, $mode, 'team') && trim((string) $source->getAttribute('team_code')) !== '') {
                $scope->orWhere('team_code', $source->getAttribute('team_code'));
                $hasRule = true;
            }

            if ($this->permissions->profileCan($profile, $mode, 'sector') && trim((string) $source->getAttribute('sector_code')) !== '') {
                $scope->orWhere('sector_code', $source->getAttribute('sector_code'));
                $hasRule = true;
            }

            if (! $hasRule) {
                $scope->whereRaw('1 = 0');
            }
        });
    }

    private function applyAccountIdScope(Builder $query, string $column, string $mode, ?AdminActor $actor = null): Builder
    {
        $actor ??= $this->actor();

        if ($actor instanceof AdminActor && $actor->authMode === 'entra_calendar_account' && $actor->calendarAccountId !== null) {
            $source = CalendarAccountModel::query()->find($actor->calendarAccountId);
            $profile = $source instanceof CalendarAccountModel ? $this->profiles->profileForAccount($source) : null;

            if (! $source instanceof CalendarAccountModel) {
                return $query->whereRaw('1 = 0');
            }

            return $this->applyIdSubqueryScope($query, $column, $this->accountScopeQueryForSource($source, $profile, $mode));
        }

        if ($this->actorHasPlatformAdminRole($actor)) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * @return Builder<CalendarEventModel>
     */
    private function readableEventsQuery(?AdminActor $actor = null): Builder
    {
        return $this->applyReadableEvents(CalendarEventModel::query(), $actor);
    }

    private function actor(): ?AdminActor
    {
        $actor = request()?->attributes->get('admin_actor');

        return $actor instanceof AdminActor ? $actor : null;
    }

    /**
     * @param  Builder<CalendarAccountModel|CalendarEventModel>  $subquery
     */
    private function applyIdSubqueryScope(Builder $query, string $column, Builder $subquery): Builder
    {
        if (! str_contains($column, '->')) {
            return $query->whereIn($column, $subquery->select('id'));
        }

        return $query->whereIn(DB::raw($this->jsonTextSelector($column)), $subquery->selectRaw('cast(id as text)'));
    }

    private function jsonTextSelector(string $column): string
    {
        [$root, $key] = explode('->', $column, 2);

        $root = preg_replace('/[^A-Za-z0-9_]/', '', $root) ?: 'payload';
        $key = preg_replace('/[^A-Za-z0-9_]/', '', $key) ?: 'id';

        return sprintf('"%s"->>\'%s\'', $root, $key);
    }

    private function actorHasPlatformAdminRole(?AdminActor $actor): bool
    {
        $actor ??= $this->actor();

        return $actor instanceof AdminActor && in_array('platform_admin', $actor->roles, true);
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

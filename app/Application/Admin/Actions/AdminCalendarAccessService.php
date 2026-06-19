<?php

namespace App\Application\Admin\Actions;

use App\Application\Admin\DTOs\AdminActor;
use App\Application\Admin\Support\AdminCalendarAccessGovernanceQuery;
use App\Application\Admin\Support\AdminCalendarAccessPermissionMapper;
use App\Application\Admin\Support\AdminCalendarAccessProfileService;
use App\Application\Admin\Support\AdminCalendarAccessReadModelMapper;
use App\Application\Admin\Support\AdminCalendarAccountScopeResolver;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use Illuminate\Database\Eloquent\Builder;

final class AdminCalendarAccessService
{
    public function __construct(
        private readonly AdminCalendarAccessProfileService $profiles,
        private readonly AdminCalendarAccountScopeResolver $scope,
        private readonly AdminCalendarAccessGovernanceQuery $governance,
        private readonly AdminCalendarAccessPermissionMapper $permissions,
        private readonly AdminCalendarAccessReadModelMapper $readModels,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function profiles(): array
    {
        return array_map(
            fn (AdminCalendarAccessProfileModel $profile): array => $this->readModels->serializeProfile($profile),
            $this->profiles->profileModels(),
        );
    }

    public function profileForAccount(CalendarAccountModel|string $account): ?AdminCalendarAccessProfileModel
    {
        return $this->profiles->profileForAccount($account);
    }

    public function setAccountProfile(string $accountId, ?string $profileCode): ?AdminCalendarAccessProfileModel
    {
        return $this->profiles->setAccountProfile($accountId, $profileCode);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createProfile(array $attributes): AdminCalendarAccessProfileModel
    {
        return $this->profiles->createProfile($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateProfile(string $profileId, array $attributes): AdminCalendarAccessProfileModel
    {
        return $this->profiles->updateProfile($profileId, $attributes);
    }

    public function applyReadableAccounts(Builder $query, ?AdminActor $actor = null): Builder
    {
        return $this->scope->applyReadableAccounts($query, $actor);
    }

    public function applyReadableEvents(Builder $query, ?AdminActor $actor = null): Builder
    {
        return $this->scope->applyReadableEvents($query, $actor);
    }

    public function applyReadableAccountIdScope(Builder $query, string $column, ?AdminActor $actor = null): Builder
    {
        return $this->scope->applyReadableAccountIdScope($query, $column, $actor);
    }

    public function applyWritableAccountIdScope(Builder $query, string $column, ?AdminActor $actor = null): Builder
    {
        return $this->scope->applyWritableAccountIdScope($query, $column, $actor);
    }

    public function applyReadableEventIdScope(Builder $query, string $column, ?AdminActor $actor = null): Builder
    {
        return $this->scope->applyReadableEventIdScope($query, $column, $actor);
    }

    public function canReadEvent(string $eventId, ?AdminActor $actor = null): bool
    {
        return $this->scope->canReadEvent($eventId, $actor);
    }

    public function canReadAccount(string $accountId, ?AdminActor $actor = null): bool
    {
        return $this->scope->canReadAccount($accountId, $actor);
    }

    public function canReadAll(?AdminActor $actor = null): bool
    {
        return $this->scope->canReadAll($actor);
    }

    public function canWriteAll(?AdminActor $actor = null): bool
    {
        return $this->scope->canWriteAll($actor);
    }

    public function canWriteEvent(string $eventId, ?AdminActor $actor = null): bool
    {
        return $this->scope->canWriteEvent($eventId, $actor);
    }

    public function canWriteAccount(string $accountId, ?AdminActor $actor = null): bool
    {
        return $this->scope->canWriteAccount($accountId, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeProfile(?AdminCalendarAccessProfileModel $profile): array
    {
        return $this->readModels->serializeProfile($profile);
    }

    /**
     * @return array<string, mixed>
     */
    public function accountGovernance(
        CalendarAccountModel $targetAccount,
        ?AdminActor $actor = null,
        ?iterable $operatorAccounts = null,
        int $entryLimit = 25,
    ): array {
        return $this->governance->accountGovernance($targetAccount, $actor, $operatorAccounts, $entryLimit);
    }

    /**
     * @return array<string, mixed>
     */
    public function currentOperatorAccess(CalendarAccountModel $targetAccount, ?AdminActor $actor = null): array
    {
        return $this->scope->currentOperatorAccess($targetAccount, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function panelAccess(CalendarAccountModel $account): array
    {
        return $this->readModels->panelAccess($account);
    }

    /**
     * @return array<int, string>
     */
    public function readableAccountIds(?AdminActor $actor = null): array
    {
        return $this->scope->readableAccountIds($actor);
    }

    /**
     * @return array<int, string>
     */
    public function writableAccountIds(?AdminActor $actor = null): array
    {
        return $this->scope->writableAccountIds($actor);
    }

    public function accessReasonForActor(CalendarAccountModel $targetAccount, ?AdminActor $actor = null): string
    {
        return $this->scope->accessReasonForActor($targetAccount, $actor);
    }

    public function profileCan(?AdminCalendarAccessProfileModel $profile, string $mode, string $scope): bool
    {
        return $this->permissions->profileCan($profile, $mode, $scope);
    }

    /**
     * @return array<int, string>
     */
    public function permissionsForProfile(AdminCalendarAccessProfileModel $profile): array
    {
        return $this->permissions->permissionsForProfile($profile);
    }

    /**
     * @return array<int, string>
     */
    public function adminPermissionsForProfile(?AdminCalendarAccessProfileModel $profile): array
    {
        return $this->permissions->adminPermissionsForProfile($profile);
    }
}

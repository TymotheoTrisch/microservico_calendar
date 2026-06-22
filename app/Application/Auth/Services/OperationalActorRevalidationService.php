<?php

namespace App\Application\Auth\Services;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Auth\DTOs\OperationalActor;
use App\Application\Auth\Exceptions\AppSessionException;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;

class OperationalActorRevalidationService
{
    public function __construct(
        private readonly OperationalPermissionResolver $permissionResolver,
        private readonly AdminCalendarAccessService $calendarAccess,
    ) {}

    public function revalidate(AuthSessionModel $session, ApiConsumerModel $consumer): OperationalActor
    {
        if (! (bool) $consumer->enabled) {
            throw AppSessionException::denied('APP_SESSION_CONSUMER_DISABLED');
        }

        if ((string) $session->subject_type === 'trusted_service') {
            $actor = $this->permissionResolver->actorForServiceConsumer($consumer);

            if ($actor->scopes === [] && $actor->operations === []) {
                throw AppSessionException::denied('APP_SESSION_ACTOR_DISABLED');
            }

            return $actor;
        }

        if ((string) $session->subject_type !== 'calendar_account' || $session->calendar_account_id === null) {
            throw AppSessionException::denied('APP_SESSION_ACTOR_DISABLED');
        }

        $account = CalendarAccountModel::withTrashed()->find((string) $session->calendar_account_id);

        if (! $account instanceof CalendarAccountModel || $account->trashed() || ! (bool) $account->sync_enabled) {
            throw AppSessionException::denied('APP_SESSION_ACTOR_DISABLED');
        }

        $profile = $this->calendarAccess->profileForAccount($account);
        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            throw AppSessionException::denied('APP_SESSION_ACTOR_PROFILE_MISSING');
        }

        $permissions = $this->calendarAccess->permissionsForProfile($profile);
        if ($permissions === []) {
            throw AppSessionException::denied('APP_SESSION_ACTOR_PROFILE_MISSING');
        }
        $metadata = is_array($session->actor_metadata) ? $session->actor_metadata : [];

        return new OperationalActor(
            subjectType: 'calendar_account',
            subjectId: (string) $account->id,
            apiConsumerId: (string) $consumer->id,
            consumerId: (string) $consumer->consumer_id,
            calendarAccountId: (string) $account->id,
            ownerEmail: (string) $account->owner_email,
            sourceSystem: (string) $session->source_system,
            authMode: 'trusted_application_user',
            permissions: $permissions,
            scopes: $this->scopesFromPermissions($permissions),
            operations: $this->operationsFromPermissions($permissions),
            actorMetadata: array_merge($metadata, [
                'consumer_id' => (string) $consumer->consumer_id,
                'calendar_account_id' => (string) $account->id,
                'owner_email' => (string) $account->owner_email,
                'display_name' => $account->display_name !== null ? (string) $account->display_name : null,
                'calendar_access_profile' => (string) $profile->code,
            ]),
        );
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    public function scopesFromPermissions(array $permissions): array
    {
        $scopes = [];

        if ($this->hasPermissionFragment($permissions, '.read.')) {
            array_push($scopes, 'events.read', 'sync.read');
        }

        if ($this->hasPermissionFragment($permissions, '.write.')) {
            array_push($scopes, 'events.write', 'sync.admin', 'events.respond', 'events.cancel', 'events.forward');
        }

        return array_values(array_unique($scopes));
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    public function operationsFromPermissions(array $permissions): array
    {
        $operations = [];

        if ($this->hasPermissionFragment($permissions, '.read.')) {
            array_push($operations, 'events.read', 'sync.read', 'telemetry.read');
        }

        if ($this->hasPermissionFragment($permissions, '.write.')) {
            array_push(
                $operations,
                'events.create',
                'events.update',
                'events.delete',
                'events.respond',
                'events.cancel',
                'events.forward',
                'sync.full',
                'sync.incremental',
                'sync.range',
                'sync.recover',
                'sync.account.archive',
                'sync.job.reprocess',
            );
        }

        return array_values(array_unique($operations));
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function hasPermissionFragment(array $permissions, string $fragment): bool
    {
        foreach ($permissions as $permission) {
            if (str_contains($permission, $fragment)) {
                return true;
            }
        }

        return false;
    }
}

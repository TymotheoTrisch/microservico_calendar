<?php

namespace App\Application\Auth\Services;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\DTOs\AdminActor;
use App\Application\Auth\DTOs\OperationalActor;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\ConsumerResourcePolicy;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;

class OperationalActorToAuthenticatedConsumerAdapter
{
    public function __construct(
        private readonly AdminCalendarAccessService $calendarAccess,
    ) {}

    public function fromLocalActor(OperationalActor $actor, ApiConsumerModel $consumer): AuthenticatedConsumer
    {
        $consumer->loadMissing(['scopes', 'operations', 'grants']);

        if ($actor->subjectType === 'calendar_account') {
            return $this->fromCalendarAccountActor($actor, $consumer);
        }

        $operations = match ($actor->subjectType) {
            'trusted_service' => $this->readOperations($actor),
            'test_consumer' => $actor->operations,
            default => $actor->operations !== [] ? $actor->operations : ['__none__'],
        };

        return new AuthenticatedConsumer(
            consumerId: $actor->consumerId ?? (string) $consumer->consumer_id,
            sourceSystem: (string) ($actor->sourceSystem ?? $consumer->source_system),
            scopes: $actor->scopes,
            signingSecrets: [],
            allowedIps: [],
            allowedCidrs: [],
            capabilities: array_filter(
                (array) ($actor->actorMetadata['capabilities'] ?? []),
                static fn (mixed $enabled): bool => is_bool($enabled),
            ),
            resourcePolicy: new ConsumerResourcePolicy(
                allowAllAccounts: (bool) $consumer->allow_all_accounts,
                allowedOwnerEmails: $consumer->grants->where('grant_type', 'owner_email')->pluck('grant_value')->values()->all(),
                allowedTeamCodes: $consumer->grants->where('grant_type', 'team_code')->pluck('grant_value')->values()->all(),
                allowedSectorCodes: $consumer->grants->where('grant_type', 'sector_code')->pluck('grant_value')->values()->all(),
                allowedEventSources: $consumer->grants->where('grant_type', 'event_source')->pluck('grant_value')->values()->all(),
                allowedOperations: $operations,
            ),
            entraAppId: (string) $consumer->entra_app_id,
        );
    }

    private function fromCalendarAccountActor(OperationalActor $actor, ApiConsumerModel $consumer): AuthenticatedConsumer
    {
        $account = $actor->calendarAccountId !== null
            ? CalendarAccountModel::query()->find($actor->calendarAccountId)
            : null;

        if (! $account instanceof CalendarAccountModel) {
            return $this->emptyCalendarAccountConsumer($actor, $consumer);
        }

        $profile = $this->calendarAccess->profileForAccount($account);
        $adminActor = new AdminActor(
            id: $actor->calendarAccountId ?? 'operational-user',
            email: $actor->ownerEmail ?? (string) $account->owner_email,
            name: $actor->ownerEmail ?? (string) $account->owner_email,
            roles: [],
            permissions: $actor->permissions,
            calendarAccountId: (string) $account->id,
            authMode: 'entra_calendar_account',
            accessProfile: $profile !== null ? (string) $profile->code : null,
        );

        $allowAllAccounts = $this->calendarAccess->canReadAll($adminActor);
        $allowAllWriteAccounts = $this->calendarAccess->canWriteAll($adminActor);
        $allowedOwnerEmails = $allowAllAccounts ? [] : $this->ownerEmailsForAccountIds($this->calendarAccess->readableAccountIds($adminActor));
        $allowedWriteOwnerEmails = $allowAllWriteAccounts ? [] : $this->ownerEmailsForAccountIds($this->calendarAccess->writableAccountIds($adminActor));

        return new AuthenticatedConsumer(
            consumerId: $actor->consumerId ?? (string) $consumer->consumer_id,
            sourceSystem: (string) ($actor->sourceSystem ?? $consumer->source_system),
            scopes: $actor->scopes,
            signingSecrets: [],
            allowedIps: [],
            allowedCidrs: [],
            capabilities: [],
            resourcePolicy: new ConsumerResourcePolicy(
                allowAllAccounts: $allowAllAccounts,
                allowedOwnerEmails: $allowedOwnerEmails,
                allowedTeamCodes: [],
                allowedSectorCodes: [],
                allowedEventSources: [],
                allowedOperations: $actor->operations !== [] ? $actor->operations : ['__none__'],
                allowAllWriteAccounts: $allowAllWriteAccounts,
                allowedWriteOwnerEmails: $allowedWriteOwnerEmails,
                allowedWriteTeamCodes: [],
                allowedWriteSectorCodes: [],
            ),
            entraAppId: (string) $consumer->entra_app_id,
        );
    }

    private function emptyCalendarAccountConsumer(OperationalActor $actor, ApiConsumerModel $consumer): AuthenticatedConsumer
    {
        return new AuthenticatedConsumer(
            consumerId: $actor->consumerId ?? (string) $consumer->consumer_id,
            sourceSystem: (string) ($actor->sourceSystem ?? $consumer->source_system),
            scopes: $actor->scopes,
            resourcePolicy: new ConsumerResourcePolicy(
                allowAllAccounts: false,
                allowedOperations: ['__none__'],
            ),
            entraAppId: (string) $consumer->entra_app_id,
        );
    }

    /**
     * @return array<int, string>
     */
    private function readOperations(OperationalActor $actor): array
    {
        $operations = array_values(array_intersect($actor->operations, ['events.read', 'sync.read', 'telemetry.read']));

        return $operations !== [] ? $operations : ['__none__'];
    }

    /**
     * @param  array<int, string>  $accountIds
     * @return array<int, string>
     */
    private function ownerEmailsForAccountIds(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }

        return CalendarAccountModel::query()
            ->whereIn('id', $accountIds)
            ->pluck('owner_email')
            ->map(static fn ($email): string => mb_strtolower(trim((string) $email)))
            ->filter(static fn (string $email): bool => $email !== '')
            ->values()
            ->all();
    }
}

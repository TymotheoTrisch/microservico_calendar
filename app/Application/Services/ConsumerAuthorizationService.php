<?php

namespace App\Application\Services;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ConsumerAuthorizationService
{
    public function applyReadConstraints(
        AuthenticatedConsumer $consumer,
        CalendarEventQueryFilters $filters,
    ): CalendarEventQueryFilters {
        $policy = $consumer->resourcePolicy;
        $hasAccountGrant = $policy->allowedOwnerEmails !== []
            || $policy->allowedTeamCodes !== []
            || $policy->allowedSectorCodes !== [];

        return new CalendarEventQueryFilters(
            sourceSystem: $filters->sourceSystem,
            eventType: $filters->eventType,
            status: $filters->status,
            calendarAccountId: $filters->calendarAccountId,
            ownerEmail: $filters->ownerEmail,
            teamCode: $filters->teamCode,
            sectorCode: $filters->sectorCode,
            startsAt: $filters->startsAt,
            endsAt: $filters->endsAt,
            allowedSourceSystems: $policy->allowedEventSources,
            allowedOwnerEmails: $policy->allowAllAccounts ? [] : $policy->allowedOwnerEmails,
            allowedTeamCodes: $policy->allowAllAccounts ? [] : $policy->allowedTeamCodes,
            allowedSectorCodes: $policy->allowAllAccounts ? [] : $policy->allowedSectorCodes,
            forceEmpty: ! $policy->allowAllAccounts && ! $hasAccountGrant,
        );
    }

    /**
     * @param  array<string, mixed>  $accountStatus
     */
    public function canAccessAccountStatus(AuthenticatedConsumer $consumer, array $accountStatus): bool
    {
        $policy = $consumer->resourcePolicy;

        if ($policy->allowAllAccounts) {
            return true;
        }

        return $this->matches($this->normalizeEmail($accountStatus['owner_email'] ?? null), $policy->allowedOwnerEmails)
            || $this->matches($this->normalizeCode($accountStatus['team_code'] ?? null), $policy->allowedTeamCodes)
            || $this->matches($this->normalizeCode($accountStatus['sector_code'] ?? null), $policy->allowedSectorCodes);
    }

    public function canAccessAccount(AuthenticatedConsumer $consumer, CalendarAccount $account): bool
    {
        $policy = $consumer->resourcePolicy;

        if ($policy->allowAllAccounts) {
            return true;
        }

        return $this->matches($this->normalizeEmail($account->ownerEmail), $policy->allowedOwnerEmails)
            || $this->matches($this->normalizeCode($account->teamCode), $policy->allowedTeamCodes)
            || $this->matches($this->normalizeCode($account->sectorCode), $policy->allowedSectorCodes);
    }

    public function canAccessEvent(AuthenticatedConsumer $consumer, CalendarEvent $event): bool
    {
        $policy = $consumer->resourcePolicy;

        if ($policy->allowedEventSources !== [] && ! in_array($event->sourceSystem, $policy->allowedEventSources, true)) {
            return false;
        }

        if ($policy->allowAllAccounts) {
            return true;
        }

        return $this->matches($this->normalizeEmail($event->ownerEmail), $policy->allowedOwnerEmails)
            || $this->matches($this->normalizeCode($event->teamCode), $policy->allowedTeamCodes)
            || $this->matches($this->normalizeCode($event->sectorCode), $policy->allowedSectorCodes);
    }

    public function canCreateForOwner(AuthenticatedConsumer $consumer, string $ownerEmail): bool
    {
        $policy = $consumer->resourcePolicy;

        if ($policy->allowAllAccounts) {
            return true;
        }

        return $this->matches($this->normalizeEmail($ownerEmail), $policy->allowedOwnerEmails);
    }

    public function assertCanAccessAccount(
        AuthenticatedConsumer $consumer,
        CalendarAccount $account,
        ?string $operation = null,
    ): void {
        if ($this->operationAllowed($consumer, $operation) && $this->canAccessAccount($consumer, $account)) {
            return;
        }

        throw new AccessDeniedHttpException('The authenticated consumer is not allowed to access this calendar account.');
    }

    public function assertCanAccessEvent(
        AuthenticatedConsumer $consumer,
        CalendarEvent $event,
        ?string $operation = null,
    ): void {
        if ($this->operationAllowed($consumer, $operation) && $this->canAccessEvent($consumer, $event)) {
            return;
        }

        throw new AccessDeniedHttpException('The authenticated consumer is not allowed to access this calendar event.');
    }

    public function assertCanCreateForOwner(
        AuthenticatedConsumer $consumer,
        string $ownerEmail,
        ?string $operation = null,
    ): void {
        if ($this->operationAllowed($consumer, $operation) && $this->canCreateForOwner($consumer, $ownerEmail)) {
            return;
        }

        throw new AccessDeniedHttpException('The authenticated consumer is not allowed to create events for this owner.');
    }

    private function operationAllowed(AuthenticatedConsumer $consumer, ?string $operation): bool
    {
        return $operation === null || $consumer->resourcePolicy->operationAllowed($operation);
    }

    /**
     * @param  array<int, string>  $allowedValues
     */
    private function matches(?string $value, array $allowedValues): bool
    {
        return $value !== null && in_array($value, $allowedValues, true);
    }

    private function normalizeEmail(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }

    private function normalizeCode(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }
}

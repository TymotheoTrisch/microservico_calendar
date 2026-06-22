<?php

namespace App\Application\Services;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Support\Exceptions\CalendarAccountNotFoundException;

final class SyncAdministrationAccountResolver
{
    public function __construct(
        private readonly CalendarAccountReferenceResolver $calendarAccountReferenceResolver,
        private readonly ConsumerAuthorizationService $consumerAuthorizationService,
    ) {
    }

    public function requireAccount(
        string $calendarAccountReference,
        string $sourceSystem,
    ): CalendarAccount {
        $account = $this->calendarAccountReferenceResolver->resolveReference(
            reference: $calendarAccountReference,
            sourceSystem: $sourceSystem,
            requireExistingUuid: true,
        );

        if ($account !== null) {
            return $account;
        }

        throw new CalendarAccountNotFoundException($calendarAccountReference);
    }

    public function authorizeAccount(CalendarAccount $account, string $operation): void
    {
        $consumer = request()?->attributes->get('authenticated_consumer');

        if (! $consumer instanceof AuthenticatedConsumer) {
            return;
        }

        $this->consumerAuthorizationService->assertCanAccessAccount($consumer, $account, $operation);
    }
}

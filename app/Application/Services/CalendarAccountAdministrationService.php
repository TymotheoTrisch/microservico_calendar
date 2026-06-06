<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\DTOs\ArchivedCalendarAccountOutput;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use Illuminate\Support\Str;

class CalendarAccountAdministrationService
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly CalendarAccountReferenceResolver $calendarAccountReferenceResolver,
        private readonly AuditTrailService $auditTrailService,
    ) {
    }

    public function archiveCalendarAccount(string $calendarAccountReference, string $sourceSystem): ArchivedCalendarAccountOutput
    {
        $startedAt = hrtime(true);

        $account = $this->calendarAccountReferenceResolver->resolveReference(
            reference: $calendarAccountReference,
            sourceSystem: $sourceSystem,
            bootstrapByOwnerEmail: false,
            requireExistingUuid: true,
        );

        if ($account === null) {
            $account = $this->resolveArchivedReference($calendarAccountReference);
        }

        if ($account === null) {
            throw new CalendarAccountNotFoundException($calendarAccountReference);
        }

        $this->authorizeAccount($account, 'sync.account.archive');

        $archivedAccount = $this->calendarAccountRepository->archive($account->id);

        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'calendar_account_archive',
            entityType: 'calendar_account',
            entityId: $archivedAccount->id,
            status: 'completed',
            provider: $archivedAccount->provider,
            durationMs: (int) ((hrtime(true) - $startedAt) / 1_000_000),
            metadata: [
                'owner_email' => $archivedAccount->ownerEmail,
                'sync_enabled' => $archivedAccount->syncEnabled,
                'deleted_at' => $archivedAccount->deletedAt?->format(\DateTimeInterface::ATOM),
            ],
        );

        return new ArchivedCalendarAccountOutput(
            calendarAccountId: $archivedAccount->id,
            ownerEmail: $archivedAccount->ownerEmail,
            syncEnabled: $archivedAccount->syncEnabled,
            status: 'archived',
            operation: 'archive_calendar_account',
            archivedAt: $archivedAccount->deletedAt?->format(\DateTimeInterface::ATOM) ?? now()->toAtomString(),
        );
    }

    private function resolveArchivedReference(string $calendarAccountReference): ?\App\Domain\CalendarAccount\Entities\CalendarAccount
    {
        $reference = trim($calendarAccountReference);

        if ($reference === '') {
            return null;
        }

        if (Str::isUuid($reference)) {
            return $this->calendarAccountRepository->findByIdIncludingArchived($reference);
        }

        $normalizedOwnerEmail = $this->calendarAccountReferenceResolver->normalizeOwnerEmail($reference);

        if ($normalizedOwnerEmail === null) {
            return null;
        }

        return $this->calendarAccountRepository->findByOwnerEmailIncludingArchived($normalizedOwnerEmail);
    }

    private function authorizeAccount(
        \App\Domain\CalendarAccount\Entities\CalendarAccount $account,
        string $operation,
    ): void {
        $consumer = request()?->attributes->get('authenticated_consumer');

        if (! $consumer instanceof AuthenticatedConsumer) {
            return;
        }

        app(ConsumerAuthorizationService::class)->assertCanAccessAccount($consumer, $account, $operation);
    }
}

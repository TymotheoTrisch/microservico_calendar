<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\DTOs\OrganizationContextInput;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CalendarAccountReferenceResolver
{
    public function __construct(
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly CalendarAccountProvisioningService $calendarAccountProvisioningService,
    ) {
    }

    public function resolveInput(
        ?string $calendarAccountId,
        ?string $ownerEmail,
        string $sourceSystem,
        bool $bootstrapByOwnerEmail = false,
        bool $requireExistingCalendarAccountId = false,
        ?OrganizationContextInput $organizationContext = null,
    ): ?CalendarAccount {
        $normalizedCalendarAccountId = $this->normalizeNullableString($calendarAccountId);
        $normalizedOwnerEmail = $this->normalizeOwnerEmail($ownerEmail);
        $accountById = null;

        if ($normalizedCalendarAccountId !== null) {
            $accountById = $this->calendarAccountRepository->findById($normalizedCalendarAccountId);

            if ($accountById === null && $requireExistingCalendarAccountId) {
                throw new CalendarAccountNotFoundException($normalizedCalendarAccountId);
            }

            if ($accountById !== null && $organizationContext !== null) {
                $accountById = $this->calendarAccountProvisioningService->refreshOrganizationSnapshot(
                    calendarAccount: $accountById,
                    sourceSystem: $sourceSystem,
                    organizationContext: $organizationContext,
                );
            }
        }

        $accountByEmail = null;

        if ($normalizedOwnerEmail !== null) {
            $accountByEmail = $bootstrapByOwnerEmail
                ? $this->calendarAccountProvisioningService->findOrCreateByOwnerEmail(
                    ownerEmail: $normalizedOwnerEmail,
                    sourceSystem: $sourceSystem,
                    organizationContext: $organizationContext,
                )
                : $this->calendarAccountRepository->findByOwnerEmail($normalizedOwnerEmail);
        }

        if ($normalizedCalendarAccountId !== null && $normalizedOwnerEmail !== null) {
            if ($accountById === null || $accountByEmail === null || $accountById->id !== $accountByEmail->id) {
                throw ValidationException::withMessages([
                    'owner_email' => ['The informed owner_email does not match the provided calendar_account_id.'],
                ]);
            }
        }

        return $accountById ?? $accountByEmail;
    }

    public function resolveReference(
        string $reference,
        string $sourceSystem,
        bool $bootstrapByOwnerEmail = false,
        bool $requireExistingUuid = true,
        ?OrganizationContextInput $organizationContext = null,
    ): ?CalendarAccount {
        $reference = trim($reference);

        if ($reference === '') {
            return null;
        }

        if (Str::isUuid($reference)) {
            return $this->resolveInput(
                calendarAccountId: $reference,
                ownerEmail: null,
                sourceSystem: $sourceSystem,
                bootstrapByOwnerEmail: false,
                requireExistingCalendarAccountId: $requireExistingUuid,
                organizationContext: $organizationContext,
            );
        }

        $normalizedOwnerEmail = $this->normalizeOwnerEmail($reference);

        if ($normalizedOwnerEmail === null) {
            if ($requireExistingUuid) {
                throw new CalendarAccountNotFoundException($reference);
            }

            return null;
        }

        return $this->resolveInput(
            calendarAccountId: null,
            ownerEmail: $normalizedOwnerEmail,
            sourceSystem: $sourceSystem,
            bootstrapByOwnerEmail: $bootstrapByOwnerEmail,
            requireExistingCalendarAccountId: false,
            organizationContext: $organizationContext,
        );
    }

    public function normalizeOwnerEmail(?string $ownerEmail): ?string
    {
        $ownerEmail = $this->normalizeNullableString($ownerEmail);

        if ($ownerEmail === null) {
            return null;
        }

        $normalizedOwnerEmail = mb_strtolower($ownerEmail);

        return filter_var($normalizedOwnerEmail, FILTER_VALIDATE_EMAIL) !== false
            ? $normalizedOwnerEmail
            : null;
    }
    private function normalizeNullableString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalizedValue = trim($value);

        return $normalizedValue !== '' ? $normalizedValue : null;
    }
}

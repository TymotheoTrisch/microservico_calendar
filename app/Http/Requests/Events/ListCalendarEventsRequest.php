<?php

namespace App\Http\Requests\Events;

use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\Services\CalendarAccountReferenceResolver;
use App\Domain\CalendarEvent\Enums\CalendarEventStatus;
use App\Domain\CalendarEvent\Enums\EventType;
use DateTimeImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCalendarEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source_system' => ['sometimes', 'string', 'max:100'],
            'event_type' => ['sometimes', 'string', Rule::in(array_column(EventType::cases(), 'value'))],
            'status' => ['sometimes', 'string', Rule::in(array_column(CalendarEventStatus::cases(), 'value'))],
            'calendar_account_id' => ['sometimes', 'uuid'],
            'owner_email' => ['sometimes', 'email', 'max:190'],
            'team_code' => ['sometimes', 'string', 'max:80'],
            'sector_code' => ['sometimes', 'string', 'max:80'],
            'starts_at' => ['sometimes', 'date'],
            'ends_at' => ['sometimes', 'date'],
        ];
    }

    public function toFilters(
        CalendarAccountReferenceResolver $calendarAccountReferenceResolver,
        string $sourceSystem,
    ): CalendarEventQueryFilters
    {
        $validated = $this->validated();
        $calendarAccount = $calendarAccountReferenceResolver->resolveInput(
            calendarAccountId: $validated['calendar_account_id'] ?? null,
            ownerEmail: $validated['owner_email'] ?? null,
            sourceSystem: $sourceSystem,
            bootstrapByOwnerEmail: false,
        );
        $ownerEmail = array_key_exists('owner_email', $validated)
            ? $calendarAccountReferenceResolver->normalizeOwnerEmail($validated['owner_email'])
            : null;

        return new CalendarEventQueryFilters(
            sourceSystem: $validated['source_system'] ?? null,
            eventType: array_key_exists('event_type', $validated)
                ? EventType::from($validated['event_type'])
                : null,
            status: array_key_exists('status', $validated)
                ? CalendarEventStatus::from($validated['status'])
                : null,
            calendarAccountId: $calendarAccount?->id,
            ownerEmail: $calendarAccount?->ownerEmail ?? $ownerEmail,
            teamCode: $this->normalizeOrganizationCode($validated['team_code'] ?? null),
            sectorCode: $this->normalizeOrganizationCode($validated['sector_code'] ?? null),
            startsAt: array_key_exists('starts_at', $validated)
                ? new DateTimeImmutable($validated['starts_at'])
                : null,
            endsAt: array_key_exists('ends_at', $validated)
                ? new DateTimeImmutable($validated['ends_at'])
                : null,
        );
    }

    private function normalizeOrganizationCode(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }
}

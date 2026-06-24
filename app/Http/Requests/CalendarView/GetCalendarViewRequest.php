<?php

namespace App\Http\Requests\CalendarView;

use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\Services\CalendarAccountReferenceResolver;
use DateTimeImmutable;
use Illuminate\Foundation\Http\FormRequest;

class GetCalendarViewRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'starts_at' => $this->normalizeDate((string) $this->query('starts_at', '')),
            'ends_at' => $this->normalizeDate((string) $this->query('ends_at', '')),
        ]);
    }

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
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'calendar_account_id' => ['sometimes', 'uuid'],
            'owner_email' => ['sometimes', 'email', 'max:190'],
            'team_code' => ['sometimes', 'string', 'max:80'],
            'sector_code' => ['sometimes', 'string', 'max:80'],
            'projection' => ['sometimes', 'string', 'in:full,calendar'],
        ];
    }

    public function projection(): string
    {
        $projection = $this->validated('projection');

        return is_string($projection) && $projection !== '' ? $projection : 'full';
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
        );
        $ownerEmail = array_key_exists('owner_email', $validated)
            ? $calendarAccountReferenceResolver->normalizeOwnerEmail($validated['owner_email'])
            : null;

        return new CalendarEventQueryFilters(
            calendarAccountId: $calendarAccount?->id ?? ($validated['calendar_account_id'] ?? null),
            ownerEmail: $calendarAccount?->ownerEmail ?? $ownerEmail,
            teamCode: $this->normalizeOrganizationCode($validated['team_code'] ?? null),
            sectorCode: $this->normalizeOrganizationCode($validated['sector_code'] ?? null),
            startsAt: new DateTimeImmutable($validated['starts_at']),
            endsAt: new DateTimeImmutable($validated['ends_at']),
        );
    }

    private function normalizeDate(string $value): string
    {
        return str_replace(' ', '+', trim($value));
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

<?php

namespace App\Http\Requests\Events;

use App\Http\Requests\Events\Concerns\ValidatesCalendarEventInput;
use App\Http\Requests\Events\Concerns\ValidatesEventRecurrence;
use App\Application\DTOs\OrganizationContextInput;
use App\Application\DTOs\UpdateCalendarEventInput;
use App\Domain\CalendarEvent\Enums\EventType;
use DateTimeImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCalendarEventRequest extends FormRequest
{
    use ValidatesCalendarEventInput;
    use ValidatesEventRecurrence;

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
            'event_type' => ['sometimes', 'string', Rule::in(array_column(EventType::cases(), 'value'))],
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'description_format' => ['sometimes', 'string', Rule::in(['text', 'html'])],
            'starts_at' => ['sometimes', 'date'],
            'ends_at' => ['sometimes', 'date'],
            'timezone' => ['sometimes', 'string', 'max:80', $this->ianaTimezoneRule()],
            'is_all_day' => ['sometimes', 'boolean'],
            'external_reference' => ['sometimes', 'nullable', 'string', 'max:191'],
            'metadata' => ['sometimes', 'nullable', 'array'],
            'response_requested' => ['sometimes', 'boolean'],
            'allow_new_time_proposals' => ['sometimes', 'boolean'],
            'hide_attendees' => ['sometimes', 'boolean'],
            'importance' => ['sometimes', 'string', Rule::in(['low', 'normal', 'high'])],
            'sensitivity' => ['sometimes', 'string', Rule::in(['normal', 'personal', 'private', 'confidential'])],
            'show_as' => ['sometimes', 'string', Rule::in(['free', 'tentative', 'busy', 'oof', 'working_elsewhere', 'unknown'])],
            'location' => ['sometimes', 'nullable', 'array'],
            'location.display_name' => ['required_with:location', 'string', 'max:255'],
            'location.address' => ['sometimes', 'nullable', 'array'],
            'location.address.street' => ['sometimes', 'nullable', 'string', 'max:255'],
            'location.address.city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'location.address.state' => ['sometimes', 'nullable', 'string', 'max:120'],
            'location.address.postal_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'location.address.country_or_region' => ['sometimes', 'nullable', 'string', 'max:120'],
            'locations' => ['sometimes', 'nullable', 'array'],
            'locations.*.display_name' => ['required', 'string', 'max:255'],
            'locations.*.address' => ['sometimes', 'nullable', 'array'],
            'locations.*.address.street' => ['sometimes', 'nullable', 'string', 'max:255'],
            'locations.*.address.city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'locations.*.address.state' => ['sometimes', 'nullable', 'string', 'max:120'],
            'locations.*.address.postal_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'locations.*.address.country_or_region' => ['sometimes', 'nullable', 'string', 'max:120'],
            'attendees' => ['sometimes', 'nullable', 'array'],
            'attendees.*.email' => ['required', 'email', 'max:190'],
            'attendees.*.name' => ['sometimes', 'nullable', 'string', 'max:190'],
            'attendees.*.type' => ['sometimes', 'string', Rule::in(['required', 'optional'])],
            'is_online_meeting' => ['sometimes', 'boolean'],
            'online_meeting_provider' => ['sometimes', 'string', Rule::in(['teams_for_business', 'skype_for_business', 'skype_for_consumer', 'unknown'])],
            ...$this->recurrenceRules(),
            'organization' => ['sometimes', 'array'],
            'organization.team_code' => ['sometimes', 'nullable', 'string', 'max:80'],
            'organization.team_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'organization.sector_code' => ['sometimes', 'nullable', 'string', 'max:80'],
            'organization.sector_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'organization.leader_email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'organization.external_identifiers' => ['sometimes', 'nullable', 'array'],
        ];
    }

    public function toInput(): UpdateCalendarEventInput
    {
        $validated = $this->validated();

        return new UpdateCalendarEventInput(
            eventType: array_key_exists('event_type', $validated)
                ? EventType::from($validated['event_type'])
                : null,
            title: $validated['title'] ?? null,
            description: $validated['description'] ?? null,
            startsAt: array_key_exists('starts_at', $validated)
                ? new DateTimeImmutable($validated['starts_at'])
                : null,
            endsAt: array_key_exists('ends_at', $validated)
                ? new DateTimeImmutable($validated['ends_at'])
                : null,
            timezone: $validated['timezone'] ?? null,
            isAllDay: array_key_exists('is_all_day', $validated)
                ? (bool) $validated['is_all_day']
                : null,
            externalReference: $validated['external_reference'] ?? null,
            metadata: $validated['metadata'] ?? null,
            descriptionFormat: $validated['description_format'] ?? null,
            responseRequested: $validated['response_requested'] ?? null,
            allowNewTimeProposals: $validated['allow_new_time_proposals'] ?? null,
            hideAttendees: $validated['hide_attendees'] ?? null,
            importance: $validated['importance'] ?? null,
            sensitivity: $validated['sensitivity'] ?? null,
            showAs: $validated['show_as'] ?? null,
            location: array_key_exists('location', $validated)
                ? $this->normalizeLocation($validated['location'])
                : null,
            locations: array_key_exists('locations', $validated)
                ? $this->normalizeLocations($validated['locations'])
                : null,
            attendees: array_key_exists('attendees', $validated)
                ? $this->normalizeAttendees($validated['attendees'])
                : null,
            isOnlineMeeting: $validated['is_online_meeting'] ?? null,
            onlineMeetingProvider: $validated['online_meeting_provider'] ?? null,
            recurrence: array_key_exists('recurrence', $validated)
                ? $this->normalizeRecurrence($validated['recurrence'])
                : null,
            organization: $this->toOrganizationContext($validated['organization'] ?? null),
            providedFields: array_keys($validated),
        );
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateCalendarEventInput($validator);
        $this->validateRecurrencePayload($validator);
    }

    /**
     * @param  array<string, mixed>|null  $organization
     */
    private function toOrganizationContext(?array $organization): ?OrganizationContextInput
    {
        if ($organization === null) {
            return null;
        }

        return new OrganizationContextInput(
            teamCode: $organization['team_code'] ?? null,
            teamName: $organization['team_name'] ?? null,
            sectorCode: $organization['sector_code'] ?? null,
            sectorName: $organization['sector_name'] ?? null,
            leaderEmail: $organization['leader_email'] ?? null,
            externalIdentifiers: $organization['external_identifiers'] ?? null,
        );
    }

    /**
     * @param  array<string, mixed>|null  $location
     * @return array<string, mixed>|null
     */
    private function normalizeLocation(?array $location): ?array
    {
        if ($location === null) {
            return null;
        }

        return [
            'display_name' => $location['display_name'],
            'address' => $location['address'] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $locations
     * @return array<int, array<string, mixed>>|null
     */
    private function normalizeLocations(?array $locations): ?array
    {
        if ($locations === null) {
            return null;
        }

        return array_map(
            fn (array $location): array => [
                'display_name' => $location['display_name'],
                'address' => $location['address'] ?? null,
            ],
            $locations,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @return array<int, array<string, mixed>>|null
     */
    private function normalizeAttendees(?array $attendees): ?array
    {
        if ($attendees === null) {
            return null;
        }

        return array_map(
            fn (array $attendee): array => [
                'email' => $attendee['email'],
                'name' => $attendee['name'] ?? null,
                'type' => $attendee['type'] ?? 'required',
            ],
            $attendees,
        );
    }
}

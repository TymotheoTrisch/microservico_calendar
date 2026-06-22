<?php

namespace App\Integrations\MicrosoftGraph\Mappers;

use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Integrations\MicrosoftGraph\DTOs\GraphCreateEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeleteEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphUpdateEventRequest;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use App\Integrations\MicrosoftGraph\Support\MicrosoftGraphCategoryCatalog;
use App\Support\Utils\CalendarEventGraphMetadata;
use App\Support\Utils\WindowsTimeZoneMapper;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Log;
use Microsoft\Graph\Generated\Models\Attendee;
use Microsoft\Graph\Generated\Models\AttendeeType;
use Microsoft\Graph\Generated\Models\BodyType;
use Microsoft\Graph\Generated\Models\DateTimeTimeZone;
use Microsoft\Graph\Generated\Models\EmailAddress;
use Microsoft\Graph\Generated\Models\Event;
use Microsoft\Graph\Generated\Models\FreeBusyStatus;
use Microsoft\Graph\Generated\Models\Importance;
use Microsoft\Graph\Generated\Models\ItemBody;
use Microsoft\Graph\Generated\Models\Location;
use Microsoft\Graph\Generated\Models\OnlineMeetingProviderType;
use Microsoft\Graph\Generated\Models\PhysicalAddress;
use Microsoft\Graph\Generated\Models\Sensitivity;

class MicrosoftGraphEventMapper
{
    public function __construct(
        private readonly MicrosoftGraphCategoryCatalog $categoryCatalog,
        private readonly WindowsTimeZoneMapper $timeZoneMapper,
    ) {
    }

    public function toCreateRequest(CalendarEvent $event, CalendarAccount $account): GraphCreateEventRequest
    {
        $isAllDay = $this->shouldPublishAsAllDay($event);
        [$startDate, $endDate] = $this->toGraphRange($event->startsAt, $event->endsAt, $event->timezone, $isAllDay);

        return new GraphCreateEventRequest(
            userId: $this->resolveUserId($account),
            calendarId: $account->providerCalendarId,
            subject: $event->title,
            body: $event->description,
            categories: $this->resolveCategories($event),
            startDate: $startDate,
            endDate: $endDate,
            timeZone: $event->timezone,
            isAllDay: $isAllDay,
            location: $event->location,
            attendees: $event->attendees,
            sourceSystem: $event->sourceSystem,
            descriptionFormat: CalendarEventGraphMetadata::string($event->metadata, 'description_format', 'text') ?? 'text',
            responseRequested: CalendarEventGraphMetadata::bool($event->metadata, 'response_requested', true) ?? true,
            allowNewTimeProposals: CalendarEventGraphMetadata::bool($event->metadata, 'allow_new_time_proposals', true) ?? true,
            hideAttendees: CalendarEventGraphMetadata::bool($event->metadata, 'hide_attendees', false) ?? false,
            importance: CalendarEventGraphMetadata::string($event->metadata, 'importance', 'normal') ?? 'normal',
            sensitivity: CalendarEventGraphMetadata::string($event->metadata, 'sensitivity', 'normal') ?? 'normal',
            showAs: $this->resolveShowAs($event),
            locations: CalendarEventGraphMetadata::list($event->metadata, 'locations'),
            isOnlineMeeting: CalendarEventGraphMetadata::bool($event->metadata, 'is_online_meeting', false) ?? false,
            onlineMeetingProvider: CalendarEventGraphMetadata::string($event->metadata, 'online_meeting_provider', 'unknown') ?? 'unknown',
            recurrence: CalendarEventGraphMetadata::map($event->metadata, 'recurrence'),
        );
    }

    public function toUpdateRequest(
        CalendarEvent $event,
        CalendarAccount $account,
        string $providerEventId,
    ): GraphUpdateEventRequest {
        $isAllDay = $this->shouldPublishAsAllDay($event);
        [$startDate, $endDate] = $this->toGraphRange($event->startsAt, $event->endsAt, $event->timezone, $isAllDay);

        return new GraphUpdateEventRequest(
            userId: $this->resolveUserId($account),
            calendarId: $account->providerCalendarId,
            providerEventId: $providerEventId,
            subject: $event->title,
            body: $event->description,
            categories: $this->resolveCategories($event),
            startDate: $startDate,
            endDate: $endDate,
            timeZone: $event->timezone,
            isAllDay: $isAllDay,
            location: $event->location,
            attendees: $event->attendees,
            sourceSystem: $event->sourceSystem,
            descriptionFormat: CalendarEventGraphMetadata::string($event->metadata, 'description_format', 'text') ?? 'text',
            responseRequested: CalendarEventGraphMetadata::bool($event->metadata, 'response_requested', true) ?? true,
            allowNewTimeProposals: CalendarEventGraphMetadata::bool($event->metadata, 'allow_new_time_proposals', true) ?? true,
            hideAttendees: CalendarEventGraphMetadata::bool($event->metadata, 'hide_attendees', false) ?? false,
            importance: CalendarEventGraphMetadata::string($event->metadata, 'importance', 'normal') ?? 'normal',
            sensitivity: CalendarEventGraphMetadata::string($event->metadata, 'sensitivity', 'normal') ?? 'normal',
            showAs: $this->resolveShowAs($event),
            locations: CalendarEventGraphMetadata::list($event->metadata, 'locations'),
            isOnlineMeeting: CalendarEventGraphMetadata::bool($event->metadata, 'is_online_meeting', false) ?? false,
            onlineMeetingProvider: CalendarEventGraphMetadata::string($event->metadata, 'online_meeting_provider', 'unknown') ?? 'unknown',
            recurrence: CalendarEventGraphMetadata::map($event->metadata, 'recurrence'),
        );
    }

    public function toDeleteRequest(
        CalendarAccount $account,
        string $providerEventId,
        string $sourceSystem,
    ): GraphDeleteEventRequest {
        return new GraphDeleteEventRequest(
            userId: $this->resolveUserId($account),
            calendarId: $account->providerCalendarId,
            providerEventId: $providerEventId,
            sourceSystem: $sourceSystem,
        );
    }

    /**
     * @return array{provider_event_id: string, etag: ?string, web_link: ?string}
     */
    public function toLinkData(GraphEventResponse $response): array
    {
        return [
            'provider_event_id' => $response->providerEventId,
            'etag' => $response->etag,
            'web_link' => $response->webLink,
        ];
    }

    public function toGraphEvent(GraphCreateEventRequest|GraphUpdateEventRequest $request): Event
    {
        $event = new Event();
        $event->setOdataType(null);
        $event->setSubject($request->subject);
        $event->setIsAllDay($request->isAllDay);
        $event->setStart($this->buildDateTimeTimeZone($request->startDate, $request->timeZone, $request->isAllDay));
        $event->setEnd($this->buildDateTimeTimeZone($request->endDate, $request->timeZone, $request->isAllDay));

        if ($request->body !== null) {
            $body = new ItemBody();
            $body->setContentType(new BodyType($this->toGraphDescriptionFormat($request->descriptionFormat)));
            $body->setContent($request->body);
            $event->setBody($body);
        }

        if ($request->categories !== null && $request->categories !== []) {
            $event->setCategories($request->categories);
        }

        if (method_exists($event, 'setResponseRequested')) {
            $event->setResponseRequested($request->responseRequested);
        }

        if (method_exists($event, 'setAllowNewTimeProposals')) {
            $event->setAllowNewTimeProposals($request->allowNewTimeProposals);
        }

        if (method_exists($event, 'setHideAttendees')) {
            $event->setHideAttendees($request->hideAttendees);
        }

        if (method_exists($event, 'setImportance')) {
            $event->setImportance(new Importance($request->importance));
        }

        if (method_exists($event, 'setSensitivity')) {
            $event->setSensitivity(new Sensitivity($request->sensitivity));
        }

        if (method_exists($event, 'setShowAs')) {
            $event->setShowAs(new FreeBusyStatus($this->toGraphShowAs($request->showAs)));
        }

        if (method_exists($event, 'setIsOnlineMeeting')) {
            $event->setIsOnlineMeeting($request->isOnlineMeeting);
        }

        if (method_exists($event, 'setOnlineMeetingProvider')) {
            $event->setOnlineMeetingProvider(new OnlineMeetingProviderType(
                $this->toGraphOnlineMeetingProvider($request->onlineMeetingProvider),
            ));
        }

        $event->setLocation($this->toGraphLocation($request->location));
        $event->setAttendees($this->toGraphAttendees($request->attendees));

        if (method_exists($event, 'setLocations')) {
            $event->setLocations($this->toGraphLocations($request->locations));
        }

        if (method_exists($event, 'setRecurrence') && ! is_array($request->recurrence)) {
            $event->setRecurrence($request->recurrence);
        }

        return $event;
    }

    /**
     * @return array<string, mixed>
     */
    public function toGraphPayload(GraphCreateEventRequest|GraphUpdateEventRequest $request): array
    {
        $payload = [
            'subject' => $request->subject,
            'isAllDay' => $request->isAllDay,
            'start' => [
                'dateTime' => $request->startDate,
                'timeZone' => $request->timeZone,
            ],
            'end' => [
                'dateTime' => $request->endDate,
                'timeZone' => $request->timeZone,
            ],
        ];

        if ($request->body !== null) {
            $payload['body'] = [
                'contentType' => $this->toGraphDescriptionFormat($request->descriptionFormat),
                'content' => $request->body,
            ];
        }

        if ($request->categories !== null && $request->categories !== []) {
            $payload['categories'] = array_values($request->categories);
        }

        $payload['responseRequested'] = $request->responseRequested;
        $payload['allowNewTimeProposals'] = $request->allowNewTimeProposals;
        $payload['hideAttendees'] = $request->hideAttendees;
        $payload['importance'] = $request->importance;
        $payload['sensitivity'] = $request->sensitivity;
        $payload['showAs'] = $this->toGraphShowAs($request->showAs);
        $payload['isOnlineMeeting'] = $request->isOnlineMeeting;
        $payload['onlineMeetingProvider'] = $this->toGraphOnlineMeetingProvider($request->onlineMeetingProvider);

        $location = $this->toGraphLocationPayload($request->location);

        if ($location !== null) {
            $payload['location'] = $location;
        } elseif ($request instanceof GraphUpdateEventRequest) {
            $payload['location'] = null;
        }

        $locations = $this->toGraphLocationsPayload($request->locations);

        if ($locations !== null) {
            $payload['locations'] = $locations;
        } elseif ($request instanceof GraphUpdateEventRequest) {
            $payload['locations'] = [];
        }

        $attendees = $this->toGraphAttendeesPayload($request->attendees);

        if ($attendees !== null) {
            $payload['attendees'] = $attendees;
        } elseif ($request instanceof GraphUpdateEventRequest) {
            $payload['attendees'] = [];
        }

        $recurrence = $this->toGraphRecurrencePayload($request->recurrence);

        if ($recurrence !== null) {
            $payload['recurrence'] = $recurrence;
        } elseif ($request instanceof GraphUpdateEventRequest) {
            $payload['recurrence'] = null;
        }

        return $payload;
    }

    public function fromGraphEvent(Event $event): GraphEventResponse
    {
        $start = $event->getStart();
        $end = $event->getEnd();
        $additionalData = method_exists($event, 'getAdditionalData') ? (array) $event->getAdditionalData() : [];
        $isDeleted = array_key_exists('@removed', $additionalData);
        $originalStartTimezone = method_exists($event, 'getOriginalStartTimeZone') ? $event->getOriginalStartTimeZone() : null;
        $originalEndTimezone = method_exists($event, 'getOriginalEndTimeZone') ? $event->getOriginalEndTimeZone() : null;
        $timezoneInfo = $this->resolveGraphTimezoneInfo(
            $start?->getTimeZone(),
            $end?->getTimeZone(),
            $originalStartTimezone,
            $originalEndTimezone,
        );

        $this->logGraphDateTimeTimeZone(
            providerEventId: (string) $event->getId(),
            startDateTime: $start?->getDateTime(),
            startTimezone: $start?->getTimeZone(),
            endDateTime: $end?->getDateTime(),
            endTimezone: $end?->getTimeZone(),
            originalStartTimezone: $originalStartTimezone,
            originalEndTimezone: $originalEndTimezone,
            timezoneResolution: $timezoneInfo['resolution'],
        );

        return new GraphEventResponse(
            providerEventId: (string) $event->getId(),
            etag: $event->getChangeKey(),
            webLink: $event->getWebLink(),
            subject: $event->getSubject(),
            body: $event->getBody()?->getContent(),
            descriptionFormat: $this->normalizeDescriptionFormat($event->getBody()?->getContentType()?->value()),
            startsAt: $this->normalizeGraphDateTimeValue($start?->getDateTime(), $start?->getTimeZone(), $timezoneInfo['timezone']),
            endsAt: $this->normalizeGraphDateTimeValue($end?->getDateTime(), $end?->getTimeZone(), $timezoneInfo['timezone']),
            timezone: $timezoneInfo['timezone'],
            isAllDay: (bool) ($event->getIsAllDay() ?? false),
            isDeleted: $isDeleted,
            categories: $this->normalizeCategories($event->getCategories()),
            responseRequested: (bool) ($event->getResponseRequested() ?? true),
            allowNewTimeProposals: (bool) ($event->getAllowNewTimeProposals() ?? true),
            hideAttendees: (bool) ($event->getHideAttendees() ?? false),
            importance: $this->normalizeOptionalString($this->enumValue($event->getImportance())),
            sensitivity: $this->normalizeOptionalString($this->enumValue($event->getSensitivity())),
            showAs: $this->fromGraphShowAs($this->enumValue($event->getShowAs())),
            location: $this->normalizeLocation($event->getLocation()),
            locations: $this->normalizeLocations($event->getLocations()),
            attendees: $this->normalizeAttendees($event->getAttendees()),
            isOnlineMeeting: (bool) ($event->getIsOnlineMeeting() ?? false),
            onlineMeetingProvider: $this->fromGraphOnlineMeetingProvider($this->enumValue($event->getOnlineMeetingProvider())),
            onlineMeeting: $this->normalizeOnlineMeeting($event->getOnlineMeeting()),
            recurrence: $this->normalizeRecurrence($event->getRecurrence()),
            responseStatus: $this->normalizeResponseStatus($event->getResponseStatus()),
            organizer: $this->normalizeOrganizer($event->getOrganizer()),
            isOrganizer: $event->getIsOrganizer(),
            graphStartTimezone: $this->normalizeOptionalString($start?->getTimeZone()),
            graphEndTimezone: $this->normalizeOptionalString($end?->getTimeZone()),
            originalStartTimezone: $this->normalizeOptionalString($originalStartTimezone),
            originalEndTimezone: $this->normalizeOptionalString($originalEndTimezone),
            timezoneResolution: $timezoneInfo['resolution'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function fromGraphPayload(array $payload): GraphEventResponse
    {
        $start = is_array($payload['start'] ?? null) ? $payload['start'] : [];
        $end = is_array($payload['end'] ?? null) ? $payload['end'] : [];
        $body = is_array($payload['body'] ?? null) ? $payload['body'] : [];
        $timezoneInfo = $this->resolveGraphTimezoneInfo(
            $start['timeZone'] ?? null,
            $end['timeZone'] ?? null,
            $payload['originalStartTimeZone'] ?? null,
            $payload['originalEndTimeZone'] ?? null,
        );

        $this->logGraphDateTimeTimeZone(
            providerEventId: (string) ($payload['id'] ?? ''),
            startDateTime: $start['dateTime'] ?? null,
            startTimezone: $start['timeZone'] ?? null,
            endDateTime: $end['dateTime'] ?? null,
            endTimezone: $end['timeZone'] ?? null,
            originalStartTimezone: $payload['originalStartTimeZone'] ?? null,
            originalEndTimezone: $payload['originalEndTimeZone'] ?? null,
            timezoneResolution: $timezoneInfo['resolution'],
        );

        return new GraphEventResponse(
            providerEventId: (string) ($payload['id'] ?? ''),
            etag: $this->normalizeOptionalString($payload['changeKey'] ?? ($payload['@odata.etag'] ?? null)),
            webLink: $this->normalizeOptionalString($payload['webLink'] ?? null),
            subject: $this->normalizeOptionalString($payload['subject'] ?? null),
            body: $this->normalizeOptionalString($body['content'] ?? null),
            descriptionFormat: $this->normalizeDescriptionFormat($body['contentType'] ?? null),
            startsAt: $this->normalizeGraphDateTimeValue($start['dateTime'] ?? null, $start['timeZone'] ?? null, $timezoneInfo['timezone']),
            endsAt: $this->normalizeGraphDateTimeValue($end['dateTime'] ?? null, $end['timeZone'] ?? null, $timezoneInfo['timezone']),
            timezone: $timezoneInfo['timezone'],
            isAllDay: (bool) ($payload['isAllDay'] ?? false),
            isDeleted: array_key_exists('@removed', $payload),
            categories: $this->normalizeCategories(is_array($payload['categories'] ?? null) ? $payload['categories'] : null),
            responseRequested: (bool) ($payload['responseRequested'] ?? true),
            allowNewTimeProposals: (bool) ($payload['allowNewTimeProposals'] ?? true),
            hideAttendees: (bool) ($payload['hideAttendees'] ?? false),
            importance: $this->normalizeOptionalString($payload['importance'] ?? null),
            sensitivity: $this->normalizeOptionalString($payload['sensitivity'] ?? null),
            showAs: $this->fromGraphShowAs($payload['showAs'] ?? null),
            location: $this->normalizeLocationPayload(is_array($payload['location'] ?? null) ? $payload['location'] : null),
            locations: $this->normalizeLocationsPayload(is_array($payload['locations'] ?? null) ? $payload['locations'] : null),
            attendees: $this->normalizeAttendeesPayload(is_array($payload['attendees'] ?? null) ? $payload['attendees'] : null),
            isOnlineMeeting: (bool) ($payload['isOnlineMeeting'] ?? false),
            onlineMeetingProvider: $this->fromGraphOnlineMeetingProvider($payload['onlineMeetingProvider'] ?? null),
            onlineMeeting: $this->normalizeOnlineMeetingPayload(is_array($payload['onlineMeeting'] ?? null) ? $payload['onlineMeeting'] : null),
            recurrence: $this->normalizeRecurrencePayload(is_array($payload['recurrence'] ?? null) ? $payload['recurrence'] : null),
            responseStatus: $this->normalizeResponseStatusPayload(is_array($payload['responseStatus'] ?? null) ? $payload['responseStatus'] : null),
            organizer: $this->normalizeOrganizerPayload(is_array($payload['organizer'] ?? null) ? $payload['organizer'] : null),
            isOrganizer: array_key_exists('isOrganizer', $payload) ? (bool) $payload['isOrganizer'] : null,
            graphStartTimezone: $this->normalizeOptionalString($start['timeZone'] ?? null),
            graphEndTimezone: $this->normalizeOptionalString($end['timeZone'] ?? null),
            originalStartTimezone: $this->normalizeOptionalString($payload['originalStartTimeZone'] ?? null),
            originalEndTimezone: $this->normalizeOptionalString($payload['originalEndTimeZone'] ?? null),
            timezoneResolution: $timezoneInfo['resolution'],
        );
    }

    private function resolveUserId(CalendarAccount $account): string
    {
        $userId = $account->providerAccountId ?? $account->ownerEmail;

        if (trim($userId) === '') {
            throw new GraphPermanentException(
                message: 'Calendar account cannot be routed to Microsoft Graph user.',
                errorCode: 'GRAPH_ACCOUNT_ROUTING_FAILED',
                statusCode: 422,
            );
        }

        return $userId;
    }

    private function shouldPublishAsAllDay(CalendarEvent $event): bool
    {
        return $event->isAllDay;
    }

    private function resolveShowAs(CalendarEvent $event): string
    {
        return CalendarEventGraphMetadata::string($event->metadata, 'show_as', 'busy') ?? 'busy';
    }

    /**
     * @return array<int, string>|null
     */
    private function resolveCategories(CalendarEvent $event): ?array
    {
        return $this->categoryCatalog->categoriesForEvent($event->eventType, $event->sourceSystem);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function toGraphRange(
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        string $timeZone,
        bool $isAllDay,
    ): array
    {
        if (! $isAllDay) {
            $zone = $this->resolveTimeZone($timeZone);

            return [
                $startsAt->setTimezone($zone)->format('Y-m-d\TH:i:s'),
                $endsAt->setTimezone($zone)->format('Y-m-d\TH:i:s'),
            ];
        }

        $startDate = $startsAt->setTime(0, 0)->format('Y-m-d');
        $endDateCandidate = $endsAt->setTime(0, 0);

        if ($endDateCandidate <= $startsAt->setTime(0, 0)) {
            $endDateCandidate = $startsAt->setTime(0, 0)->add(new DateInterval('P1D'));
        }

        return [$startDate, $endDateCandidate->format('Y-m-d')];
    }

    private function buildDateTimeTimeZone(string $date, string $timeZone, bool $isAllDay): DateTimeTimeZone
    {
        $value = new DateTimeTimeZone();
        $value->setDateTime($isAllDay ? $date.'T00:00:00' : $date);
        $value->setTimeZone($timeZone);

        return $value;
    }

    /**
     * @param  array<string, mixed>|null  $location
     */
    private function toGraphLocation(?array $location): ?Location
    {
        if ($location === null) {
            return null;
        }

        $displayName = trim((string) ($location['display_name'] ?? ''));

        if ($displayName === '') {
            return null;
        }

        $graphLocation = new Location();
        $graphLocation->setDisplayName($displayName);

        $address = $location['address'] ?? null;

        if (is_array($address)) {
            $physicalAddress = new PhysicalAddress();
            $physicalAddress->setStreet($this->normalizeOptionalString($address['street'] ?? null));
            $physicalAddress->setCity($this->normalizeOptionalString($address['city'] ?? null));
            $physicalAddress->setState($this->normalizeOptionalString($address['state'] ?? null));
            $physicalAddress->setPostalCode($this->normalizeOptionalString($address['postal_code'] ?? null));
            $physicalAddress->setCountryOrRegion($this->normalizeOptionalString($address['country_or_region'] ?? null));
            $graphLocation->setAddress($physicalAddress);
        }

        return $graphLocation;
    }

    /**
     * @param  array<string, mixed>|null  $location
     * @return array<string, mixed>|null
     */
    private function toGraphLocationPayload(?array $location): ?array
    {
        if ($location === null) {
            return null;
        }

        $displayName = trim((string) ($location['display_name'] ?? ''));

        if ($displayName === '') {
            return null;
        }

        $payload = ['displayName' => $displayName];
        $address = $location['address'] ?? null;

        if (is_array($address)) {
            $normalizedAddress = array_filter([
                'street' => $this->normalizeOptionalString($address['street'] ?? null),
                'city' => $this->normalizeOptionalString($address['city'] ?? null),
                'state' => $this->normalizeOptionalString($address['state'] ?? null),
                'postalCode' => $this->normalizeOptionalString($address['postal_code'] ?? null),
                'countryOrRegion' => $this->normalizeOptionalString($address['country_or_region'] ?? null),
            ], static fn (mixed $value): bool => $value !== null);

            if ($normalizedAddress !== []) {
                $payload['address'] = $normalizedAddress;
            }
        }

        return $payload;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $locations
     * @return array<int, Location>|null
     */
    private function toGraphLocations(?array $locations): ?array
    {
        if ($locations === null) {
            return null;
        }

        $normalized = [];

        foreach ($locations as $location) {
            $graphLocation = $this->toGraphLocation(is_array($location) ? $location : null);

            if ($graphLocation !== null) {
                $normalized[] = $graphLocation;
            }
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $locations
     * @return array<int, array<string, mixed>>|null
     */
    private function toGraphLocationsPayload(?array $locations): ?array
    {
        if ($locations === null) {
            return null;
        }

        $normalized = [];

        foreach ($locations as $location) {
            $payload = $this->toGraphLocationPayload(is_array($location) ? $location : null);

            if ($payload !== null) {
                $normalized[] = $payload;
            }
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @return array<int, Attendee>|null
     */
    private function toGraphAttendees(?array $attendees): ?array
    {
        if ($attendees === null) {
            return null;
        }

        $normalized = [];

        foreach ($attendees as $attendee) {
            if (! is_array($attendee)) {
                continue;
            }

            $email = trim((string) ($attendee['email'] ?? ''));

            if ($email === '') {
                continue;
            }

            $emailAddress = new EmailAddress();
            $emailAddress->setAddress($email);
            $emailAddress->setName($this->normalizeOptionalString($attendee['name'] ?? null));

            $graphAttendee = new Attendee();
            $graphAttendee->setEmailAddress($emailAddress);
            $graphAttendee->setType(new AttendeeType($this->normalizeAttendeeType($attendee['type'] ?? null)));

            $normalized[] = $graphAttendee;
        }

        return $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @return array<int, array<string, mixed>>|null
     */
    private function toGraphAttendeesPayload(?array $attendees): ?array
    {
        if ($attendees === null) {
            return null;
        }

        $normalized = [];

        foreach ($attendees as $attendee) {
            if (! is_array($attendee)) {
                continue;
            }

            $email = trim((string) ($attendee['email'] ?? ''));

            if ($email === '') {
                continue;
            }

            $payload = [
                'emailAddress' => [
                    'address' => $email,
                ],
                'type' => $this->normalizeAttendeeType($attendee['type'] ?? null),
            ];

            $name = $this->normalizeOptionalString($attendee['name'] ?? null);

            if ($name !== null) {
                $payload['emailAddress']['name'] = $name;
            }

            $normalized[] = $payload;
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeLocation(?Location $location): ?array
    {
        if ($location === null) {
            return null;
        }

        $displayName = trim((string) ($location->getDisplayName() ?? ''));

        if ($displayName === '') {
            return null;
        }

        $address = $location->getAddress();
        $normalizedAddress = null;

        if ($address !== null) {
            $normalizedAddress = array_filter([
                'street' => $this->normalizeOptionalString($address->getStreet()),
                'city' => $this->normalizeOptionalString($address->getCity()),
                'state' => $this->normalizeOptionalString($address->getState()),
                'postal_code' => $this->normalizeOptionalString($address->getPostalCode()),
                'country_or_region' => $this->normalizeOptionalString($address->getCountryOrRegion()),
            ], static fn (mixed $value): bool => $value !== null);

            if ($normalizedAddress === []) {
                $normalizedAddress = null;
            }
        }

        return [
            'display_name' => $displayName,
            'address' => $normalizedAddress,
        ];
    }

    /**
     * @param  array<int, Location>|null  $locations
     * @return array<int, array<string, mixed>>|null
     */
    private function normalizeLocations(?array $locations): ?array
    {
        if ($locations === null || $locations === []) {
            return null;
        }

        $normalized = [];

        foreach ($locations as $location) {
            if (! $location instanceof Location) {
                continue;
            }

            $normalizedLocation = $this->normalizeLocation($location);

            if ($normalizedLocation !== null) {
                $normalized[] = $normalizedLocation;
            }
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @param  array<int, Attendee>|null  $attendees
     * @return array<int, array<string, mixed>>|null
     */
    private function normalizeAttendees(?array $attendees): ?array
    {
        if ($attendees === null || $attendees === []) {
            return null;
        }

        $normalized = [];

        foreach ($attendees as $attendee) {
            if (! $attendee instanceof Attendee) {
                continue;
            }

            $emailAddress = $attendee->getEmailAddress();
            $email = trim((string) ($emailAddress?->getAddress() ?? ''));

            if ($email === '') {
                continue;
            }

            $normalized[] = [
                'email' => $email,
                'name' => $this->normalizeOptionalString($emailAddress?->getName()),
                'type' => $this->normalizeAttendeeType($attendee->getType()?->value()),
            ];
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @param  array<string, mixed>|null  $location
     * @return array<string, mixed>|null
     */
    private function normalizeLocationPayload(?array $location): ?array
    {
        if ($location === null) {
            return null;
        }

        $displayName = trim((string) ($location['displayName'] ?? ''));

        if ($displayName === '') {
            return null;
        }

        $address = is_array($location['address'] ?? null) ? $location['address'] : null;
        $normalizedAddress = null;

        if ($address !== null) {
            $normalizedAddress = array_filter([
                'street' => $this->normalizeOptionalString($address['street'] ?? null),
                'city' => $this->normalizeOptionalString($address['city'] ?? null),
                'state' => $this->normalizeOptionalString($address['state'] ?? null),
                'postal_code' => $this->normalizeOptionalString($address['postalCode'] ?? null),
                'country_or_region' => $this->normalizeOptionalString($address['countryOrRegion'] ?? null),
            ], static fn (mixed $value): bool => $value !== null);

            if ($normalizedAddress === []) {
                $normalizedAddress = null;
            }
        }

        return [
            'display_name' => $displayName,
            'address' => $normalizedAddress,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $locations
     * @return array<int, array<string, mixed>>|null
     */
    private function normalizeLocationsPayload(?array $locations): ?array
    {
        if ($locations === null || $locations === []) {
            return null;
        }

        $normalized = [];

        foreach ($locations as $location) {
            if (! is_array($location)) {
                continue;
            }

            $normalizedLocation = $this->normalizeLocationPayload($location);

            if ($normalizedLocation !== null) {
                $normalized[] = $normalizedLocation;
            }
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @param  array<string, mixed>|null  $recurrence
     * @return array<string, mixed>|null
     */
    private function toGraphRecurrencePayload(?array $recurrence): ?array
    {
        if ($recurrence === null) {
            return null;
        }

        $pattern = is_array($recurrence['pattern'] ?? null) ? $recurrence['pattern'] : null;
        $range = is_array($recurrence['range'] ?? null) ? $recurrence['range'] : null;

        if ($pattern === null || $range === null) {
            return null;
        }

        return [
            'pattern' => array_filter([
                'type' => $this->toGraphRecurrencePatternType($pattern['type'] ?? null),
                'interval' => $pattern['interval'] ?? null,
                'month' => $pattern['month'] ?? null,
                'dayOfMonth' => $pattern['day_of_month'] ?? null,
                'daysOfWeek' => $pattern['days_of_week'] ?? null,
                'firstDayOfWeek' => $pattern['first_day_of_week'] ?? null,
                'index' => $pattern['index'] ?? null,
            ], static fn (mixed $value): bool => $value !== null),
            'range' => array_filter([
                'type' => $this->toGraphRecurrenceRangeType($range['type'] ?? null),
                'startDate' => $range['start_date'] ?? null,
                'endDate' => $range['end_date'] ?? null,
                'numberOfOccurrences' => $range['number_of_occurrences'] ?? null,
                'recurrenceTimeZone' => $range['recurrence_time_zone'] ?? null,
            ], static fn (mixed $value): bool => $value !== null),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $recurrence
     * @return array<string, mixed>|null
     */
    private function normalizeRecurrencePayload(?array $recurrence): ?array
    {
        if ($recurrence === null) {
            return null;
        }

        $pattern = is_array($recurrence['pattern'] ?? null) ? $recurrence['pattern'] : null;
        $range = is_array($recurrence['range'] ?? null) ? $recurrence['range'] : null;

        if ($pattern === null || $range === null) {
            return null;
        }

        return [
            'pattern' => array_filter([
                'type' => $this->fromGraphRecurrencePatternType($pattern['type'] ?? null),
                'interval' => $pattern['interval'] ?? null,
                'month' => $pattern['month'] ?? null,
                'day_of_month' => $pattern['dayOfMonth'] ?? null,
                'days_of_week' => $pattern['daysOfWeek'] ?? null,
                'first_day_of_week' => $this->normalizeOptionalString($pattern['firstDayOfWeek'] ?? null),
                'index' => $this->normalizeOptionalString($pattern['index'] ?? null),
            ], static fn (mixed $value): bool => $value !== null),
            'range' => array_filter([
                'type' => $this->fromGraphRecurrenceRangeType($range['type'] ?? null),
                'start_date' => $this->normalizeOptionalString($range['startDate'] ?? null),
                'end_date' => $this->normalizeOptionalString($range['endDate'] ?? null),
                'number_of_occurrences' => $range['numberOfOccurrences'] ?? null,
                'recurrence_time_zone' => $this->normalizeOptionalString($range['recurrenceTimeZone'] ?? null),
            ], static fn (mixed $value): bool => $value !== null),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeRecurrence(mixed $recurrence): ?array
    {
        if ($recurrence === null) {
            return null;
        }

        if (is_array($recurrence)) {
            return $this->normalizeRecurrencePayload($recurrence);
        }

        if (! method_exists($recurrence, 'getPattern') || ! method_exists($recurrence, 'getRange')) {
            return null;
        }

        $pattern = $recurrence->getPattern();
        $range = $recurrence->getRange();

        if ($pattern === null || $range === null) {
            return null;
        }

        return [
            'pattern' => array_filter([
                'type' => $this->fromGraphRecurrencePatternType($this->enumValue($pattern->getType())),
                'interval' => $pattern->getInterval(),
                'month' => $pattern->getMonth(),
                'day_of_month' => $pattern->getDayOfMonth(),
                'days_of_week' => method_exists($pattern, 'getDaysOfWeek') ? $pattern->getDaysOfWeek() : null,
                'first_day_of_week' => $this->normalizeOptionalString($this->enumValue(method_exists($pattern, 'getFirstDayOfWeek') ? $pattern->getFirstDayOfWeek() : null)),
                'index' => $this->normalizeOptionalString($this->enumValue(method_exists($pattern, 'getIndex') ? $pattern->getIndex() : null)),
            ], static fn (mixed $value): bool => $value !== null),
            'range' => array_filter([
                'type' => $this->fromGraphRecurrenceRangeType($this->enumValue($range->getType())),
                'start_date' => $this->normalizeOptionalString($range->getStartDate()),
                'end_date' => $this->normalizeOptionalString($range->getEndDate()),
                'number_of_occurrences' => method_exists($range, 'getNumberOfOccurrences') ? $range->getNumberOfOccurrences() : null,
                'recurrence_time_zone' => $this->normalizeOptionalString(method_exists($range, 'getRecurrenceTimeZone') ? $range->getRecurrenceTimeZone() : null),
            ], static fn (mixed $value): bool => $value !== null),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeResponseStatus(mixed $responseStatus): ?array
    {
        if ($responseStatus === null || ! method_exists($responseStatus, 'getResponse')) {
            return null;
        }

        return array_filter([
            'response' => $this->normalizeOptionalString($this->enumValue($responseStatus->getResponse())),
            'time' => $this->normalizeOptionalString($responseStatus->getTime()?->format(\DateTimeInterface::ATOM)),
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>|null  $responseStatus
     * @return array<string, mixed>|null
     */
    private function normalizeResponseStatusPayload(?array $responseStatus): ?array
    {
        if ($responseStatus === null) {
            return null;
        }

        return array_filter([
            'response' => $this->normalizeOptionalString($responseStatus['response'] ?? null),
            'time' => $this->normalizeOptionalString($responseStatus['time'] ?? null),
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeOrganizer(mixed $organizer): ?array
    {
        if ($organizer === null || ! method_exists($organizer, 'getEmailAddress')) {
            return null;
        }

        $emailAddress = $organizer->getEmailAddress();
        $email = $this->normalizeOptionalString($emailAddress?->getAddress());

        if ($email === null) {
            return null;
        }

        return [
            'email' => $email,
            'name' => $this->normalizeOptionalString($emailAddress?->getName()),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $organizer
     * @return array<string, mixed>|null
     */
    private function normalizeOrganizerPayload(?array $organizer): ?array
    {
        if ($organizer === null) {
            return null;
        }

        $emailAddress = is_array($organizer['emailAddress'] ?? null) ? $organizer['emailAddress'] : null;
        $email = $this->normalizeOptionalString($emailAddress['address'] ?? null);

        if ($email === null) {
            return null;
        }

        return [
            'email' => $email,
            'name' => $this->normalizeOptionalString($emailAddress['name'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeOnlineMeeting(mixed $onlineMeeting): ?array
    {
        if ($onlineMeeting === null || ! method_exists($onlineMeeting, 'getJoinUrl')) {
            return null;
        }

        return array_filter([
            'join_url' => $this->normalizeOptionalString($onlineMeeting->getJoinUrl()),
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>|null  $onlineMeeting
     * @return array<string, mixed>|null
     */
    private function normalizeOnlineMeetingPayload(?array $onlineMeeting): ?array
    {
        if ($onlineMeeting === null) {
            return null;
        }

        return array_filter([
            'join_url' => $this->normalizeOptionalString($onlineMeeting['joinUrl'] ?? null),
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @return array<int, array<string, mixed>>|null
     */
    private function normalizeAttendeesPayload(?array $attendees): ?array
    {
        if ($attendees === null || $attendees === []) {
            return null;
        }

        $normalized = [];

        foreach ($attendees as $attendee) {
            if (! is_array($attendee)) {
                continue;
            }

            $emailAddress = is_array($attendee['emailAddress'] ?? null) ? $attendee['emailAddress'] : [];
            $email = trim((string) ($emailAddress['address'] ?? ''));

            if ($email === '') {
                continue;
            }

            $normalized[] = [
                'email' => $email,
                'name' => $this->normalizeOptionalString($emailAddress['name'] ?? null),
                'type' => $this->normalizeAttendeeType($attendee['type'] ?? null),
            ];
        }

        return $normalized === [] ? null : $normalized;
    }

    private function resolveTimeZone(string $timeZone): DateTimeZone
    {
        return $this->timeZoneMapper->resolve($timeZone);
    }

    private function normalizeGraphDateTimeValue(mixed $dateTime, mixed $graphTimezone, ?string $eventTimezone): ?string
    {
        $value = $this->normalizeOptionalString($dateTime);

        if ($value === null || $this->hasExplicitOffset($value)) {
            return $value;
        }

        $sourceTimezone = $this->normalizeOptionalString($graphTimezone);

        if ($sourceTimezone === null || mb_strtoupper($sourceTimezone) !== 'UTC') {
            return $value;
        }

        try {
            return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
                ->setTimezone($this->resolveTimeZone($eventTimezone ?? 'UTC'))
                ->format(DATE_ATOM);
        } catch (\Throwable) {
            return $value;
        }
    }

    private function hasExplicitOffset(string $value): bool
    {
        return preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', trim($value)) === 1;
    }

    private function normalizeOptionalString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = trim($value);

        return $normalized === '' ? null : $normalized;
    }

    /**
     * @return array{timezone: ?string, resolution: string}
     */
    private function resolveGraphTimezoneInfo(
        mixed $startTimezone,
        mixed $endTimezone,
        mixed $originalStartTimezone = null,
        mixed $originalEndTimezone = null,
    ): array {
        $start = $this->normalizeOptionalString($startTimezone);
        $end = $this->normalizeOptionalString($endTimezone);
        $originalStart = $this->normalizeOptionalString($originalStartTimezone);
        $originalEnd = $this->normalizeOptionalString($originalEndTimezone);
        $candidate = null;
        $candidateSource = 'missing';

        if (($start === null || mb_strtoupper($start) === 'UTC') && $originalStart !== null) {
            $candidate = $originalStart;
            $candidateSource = 'original_start';
        } elseif ($start !== null) {
            $candidate = $start;
            $candidateSource = 'start';
        } elseif (($end === null || mb_strtoupper($end) === 'UTC') && $originalEnd !== null) {
            $candidate = $originalEnd;
            $candidateSource = 'original_end';
        } else {
            $candidate = $end ?? $originalStart ?? $originalEnd;
            $candidateSource = $end !== null ? 'end' : ($originalStart !== null ? 'original_start' : ($originalEnd !== null ? 'original_end' : 'missing'));
        }

        $iana = $this->timeZoneMapper->toIana($candidate);

        if ($iana !== null) {
            return [
                'timezone' => $iana,
                'resolution' => $iana === $candidate
                    ? 'iana_'.$candidateSource
                    : 'windows_mapped_'.$candidateSource,
            ];
        }

        return [
            'timezone' => 'UTC',
            'resolution' => $candidate === null ? 'fallback_missing_utc' : 'fallback_unknown_timezone_utc',
        ];
    }

    private function logGraphDateTimeTimeZone(
        string $providerEventId,
        mixed $startDateTime,
        mixed $startTimezone,
        mixed $endDateTime,
        mixed $endTimezone,
        mixed $originalStartTimezone,
        mixed $originalEndTimezone,
        string $timezoneResolution,
    ): void {
        $hasNonIanaTimezone = $this->timeZoneMapper->toIana($this->normalizeOptionalString($startTimezone)) !== $this->normalizeOptionalString($startTimezone)
            || $this->timeZoneMapper->toIana($this->normalizeOptionalString($endTimezone)) !== $this->normalizeOptionalString($endTimezone);

        if (! $hasNonIanaTimezone && ! str_starts_with($timezoneResolution, 'fallback_')) {
            return;
        }

        Log::debug('Microsoft Graph event timezone payload resolved.', [
            'provider_event_id' => $providerEventId,
            'start_date_time' => $this->normalizeOptionalString($startDateTime),
            'start_timezone' => $this->normalizeOptionalString($startTimezone),
            'end_date_time' => $this->normalizeOptionalString($endDateTime),
            'end_timezone' => $this->normalizeOptionalString($endTimezone),
            'original_start_timezone' => $this->normalizeOptionalString($originalStartTimezone),
            'original_end_timezone' => $this->normalizeOptionalString($originalEndTimezone),
            'timezone_resolution' => $timezoneResolution,
        ]);
    }

    private function normalizeDescriptionFormat(mixed $value): string
    {
        $normalized = is_string($value) ? mb_strtolower(trim($value)) : '';

        return $normalized === 'html' ? 'html' : 'text';
    }

    private function normalizeAttendeeType(mixed $value): string
    {
        $normalized = is_string($value) ? mb_strtolower(trim($value)) : '';

        return $normalized === AttendeeType::OPTIONAL
            ? AttendeeType::OPTIONAL
            : AttendeeType::REQUIRED;
    }

    /**
     * @param  array<int, string>|null  $categories
     * @return array<int, string>|null
     */
    private function normalizeCategories(?array $categories): ?array
    {
        if ($categories === null || $categories === []) {
            return null;
        }

        $normalized = array_values(array_filter(
            array_map(
                fn (mixed $category): string => is_string($category) ? trim($category) : '',
                $categories,
            ),
            fn (string $category): bool => $category !== '',
        ));

        return $normalized === [] ? null : $normalized;
    }

    private function toGraphDescriptionFormat(string $value): string
    {
        return mb_strtolower(trim($value)) === 'html'
            ? BodyType::HTML
            : BodyType::TEXT;
    }

    private function toGraphShowAs(?string $value): string
    {
        return match ($value) {
            'working_elsewhere' => 'workingElsewhere',
            default => $value ?? 'busy',
        };
    }

    private function fromGraphShowAs(mixed $value): ?string
    {
        return match ($this->normalizeOptionalString($this->enumValue($value))) {
            'workingElsewhere' => 'working_elsewhere',
            default => $this->normalizeOptionalString($this->enumValue($value)),
        };
    }

    private function toGraphOnlineMeetingProvider(?string $value): string
    {
        return match ($value) {
            'teams_for_business' => 'teamsForBusiness',
            'skype_for_business' => 'skypeForBusiness',
            'skype_for_consumer' => 'skypeForConsumer',
            default => 'unknown',
        };
    }

    private function fromGraphOnlineMeetingProvider(mixed $value): ?string
    {
        return match ($this->normalizeOptionalString($this->enumValue($value))) {
            'teamsForBusiness' => 'teams_for_business',
            'skypeForBusiness' => 'skype_for_business',
            'skypeForConsumer' => 'skype_for_consumer',
            'unknown' => 'unknown',
            default => null,
        };
    }

    private function toGraphRecurrencePatternType(mixed $value): ?string
    {
        $normalized = $this->normalizeOptionalString($value);

        return match ($normalized) {
            'absolute_monthly' => 'absoluteMonthly',
            'relative_monthly' => 'relativeMonthly',
            'absolute_yearly' => 'absoluteYearly',
            'relative_yearly' => 'relativeYearly',
            default => $normalized,
        };
    }

    private function toGraphRecurrenceRangeType(mixed $value): ?string
    {
        $normalized = $this->normalizeOptionalString($value);

        return match ($normalized) {
            'end_date' => 'endDate',
            'no_end' => 'noEnd',
            default => $normalized,
        };
    }

    private function fromGraphRecurrencePatternType(mixed $value): ?string
    {
        $normalized = $this->normalizeOptionalString($this->enumValue($value));

        return match ($normalized) {
            'absoluteMonthly' => 'absolute_monthly',
            'relativeMonthly' => 'relative_monthly',
            'absoluteYearly' => 'absolute_yearly',
            'relativeYearly' => 'relative_yearly',
            default => $normalized,
        };
    }

    private function fromGraphRecurrenceRangeType(mixed $value): ?string
    {
        $normalized = $this->normalizeOptionalString($this->enumValue($value));

        return match ($normalized) {
            'endDate' => 'end_date',
            'noEnd' => 'no_end',
            default => $normalized,
        };
    }

    private function enumValue(mixed $value): mixed
    {
        if (is_object($value) && method_exists($value, 'value')) {
            return $value->value();
        }

        return $value;
    }
}

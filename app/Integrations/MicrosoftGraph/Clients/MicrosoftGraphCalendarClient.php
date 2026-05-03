<?php

namespace App\Integrations\MicrosoftGraph\Clients;

use App\Application\Contracts\GraphCategoryProvisionerInterface;
use App\Application\Contracts\GraphEventActionProviderInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Integrations\MicrosoftGraph\Auth\MicrosoftGraphServiceClientFactory;
use App\Integrations\MicrosoftGraph\DTOs\GraphCreateEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeleteEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphEnsureCategoryRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphForwardEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphListEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphRespondToEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphCancelEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphUpdateEventRequest;
use App\Integrations\MicrosoftGraph\Mappers\MicrosoftGraphEventMapper;
use GuzzleHttp\Client as GuzzleClient;
use Microsoft\Graph\Generated\Models\CategoryColor;
use Microsoft\Graph\Generated\Models\Event;
use Microsoft\Graph\Generated\Models\OutlookCategory;
use Microsoft\Graph\GraphServiceClient;

class MicrosoftGraphCalendarClient implements GraphEventProviderInterface, GraphEventActionProviderInterface, GraphCategoryProvisionerInterface
{
    private const EVENT_SELECT_FIELDS = [
        'id',
        'changeKey',
        'subject',
        'body',
        'start',
        'end',
        'isAllDay',
        'categories',
        'responseRequested',
        'allowNewTimeProposals',
        'hideAttendees',
        'importance',
        'sensitivity',
        'showAs',
        'location',
        'locations',
        'attendees',
        'isOnlineMeeting',
        'onlineMeetingProvider',
        'onlineMeeting',
        'recurrence',
        'responseStatus',
        'organizer',
        'isOrganizer',
        'webLink',
        'originalStartTimeZone',
        'originalEndTimeZone',
    ];

    private ?GraphServiceClient $graphServiceClient = null;

    private ?GuzzleClient $httpClient = null;

    public function __construct(
        private readonly MicrosoftGraphServiceClientFactory $graphServiceClientFactory,
        private readonly MicrosoftGraphEventMapper $eventMapper,
        private readonly GraphRetryExecutor $retryExecutor,
        private readonly GraphRateLimitGuard $rateLimitGuard,
        private readonly MicrosoftGraphCalendarRequestConfigurationFactory $requestConfigurationFactory,
    ) {
    }

    public function createAllDayEvent(GraphCreateEventRequest $request): GraphEventResponse
    {
        $result = $this->runWithResilience(
            operation: function () use ($request): array {
                return $this->sendJsonRequest(
                    method: 'POST',
                    path: $this->eventsPath($request->userId, $request->calendarId),
                    payload: $this->eventMapper->toGraphPayload($request),
                );
            },
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );

        return $this->eventMapper->fromGraphPayload($result);
    }

    public function updateEvent(GraphUpdateEventRequest $request): GraphEventResponse
    {
        $result = $this->runWithResilience(
            operation: function () use ($request): array {
                return $this->sendJsonRequest(
                    method: 'PATCH',
                    path: $this->eventPath($request->userId, $request->calendarId, $request->providerEventId),
                    payload: $this->eventMapper->toGraphPayload($request),
                );
            },
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );

        return $this->eventMapper->fromGraphPayload($result);
    }

    public function deleteEvent(GraphDeleteEventRequest $request): void
    {
        $this->runWithResilience(
            operation: function () use ($request): void {
                $this->sendJsonRequest(
                    method: 'DELETE',
                    path: $this->eventPath($request->userId, $request->calendarId, $request->providerEventId),
                );
            },
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );
    }

    public function getEvent(GraphGetEventRequest $request): GraphEventResponse
    {
        return $this->runWithResilience(
            operation: fn () => $this->eventMapper->fromGraphPayload($this->sendJsonRequest(
                method: 'GET',
                path: $this->selectedEventPath($request->userId, $request->calendarId, $request->providerEventId),
                headers: $this->graphReadHeaders(),
            )),
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );
    }

    public function respondToEvent(GraphRespondToEventRequest $request): void
    {
        $actionPath = match ($request->action) {
            'accept' => 'accept',
            'decline' => 'decline',
            'tentative' => 'tentativelyAccept',
            default => throw new \InvalidArgumentException(sprintf('Unsupported response action [%s].', $request->action)),
        };

        $payload = [
            'comment' => $request->comment,
            'sendResponse' => $request->sendResponse,
        ];

        if ($request->proposedNewTime !== null) {
            $payload['proposedNewTime'] = [
                'start' => [
                    'dateTime' => $request->proposedNewTime['starts_at'],
                    'timeZone' => $request->proposedNewTime['timezone'],
                ],
                'end' => [
                    'dateTime' => $request->proposedNewTime['ends_at'],
                    'timeZone' => $request->proposedNewTime['timezone'],
                ],
            ];
        }

        $this->runWithResilience(
            operation: function () use ($request, $actionPath, $payload): void {
                $this->sendJsonRequest(
                    method: 'POST',
                    path: $this->eventActionPath($request->userId, $request->calendarId, $request->providerEventId, $actionPath),
                    payload: $payload,
                );
            },
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );
    }

    public function cancelCalendarEvent(GraphCancelEventRequest $request): void
    {
        $this->runWithResilience(
            operation: function () use ($request): void {
                $this->sendJsonRequest(
                    method: 'POST',
                    path: $this->eventActionPath($request->userId, $request->calendarId, $request->providerEventId, 'cancel'),
                    payload: [
                        'comment' => $request->comment,
                    ],
                );
            },
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );
    }

    public function forwardEvent(GraphForwardEventRequest $request): void
    {
        $this->runWithResilience(
            operation: function () use ($request): void {
                $this->sendJsonRequest(
                    method: 'POST',
                    path: $this->eventActionPath($request->userId, $request->calendarId, $request->providerEventId, 'forward'),
                    payload: [
                        'comment' => $request->comment,
                        'toRecipients' => array_map(
                            static fn (array $recipient): array => [
                                'emailAddress' => array_filter([
                                    'address' => $recipient['email'] ?? null,
                                    'name' => $recipient['name'] ?? null,
                                ], static fn (mixed $value): bool => is_string($value) && trim($value) !== ''),
                            ],
                            $request->recipients,
                        ),
                    ],
                );
            },
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );
    }

    public function ensureCategoryExists(GraphEnsureCategoryRequest $request): void
    {
        $response = $this->runWithResilience(
            operation: fn () => $this->client()
                ->users()
                ->byUserId($request->userId)
                ->outlook()
                ->masterCategories()
                ->get()
                ->wait(),
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );

        foreach ($response->getValue() ?? [] as $category) {
            if (mb_strtolower((string) $category->getDisplayName()) === mb_strtolower($request->displayName)) {
                return;
            }
        }

        $category = new OutlookCategory();
        $category->setDisplayName($request->displayName);

        if ($request->color !== null && trim($request->color) !== '') {
            $category->setColor(new CategoryColor($request->color));
        }

        $this->runWithResilience(
            operation: fn () => $this->client()
                ->users()
                ->byUserId($request->userId)
                ->outlook()
                ->masterCategories()
                ->post($category)
                ->wait(),
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );
    }

    /**
     * @return array<int, GraphEventResponse>
     */
    public function listEventsByRange(GraphListEventsRequest $request): array
    {
        $items = [];

        if ($request->calendarId !== null) {
            $configuration = $this->requestConfigurationFactory->makeAccountCalendarViewConfiguration(
                startDateTime: $request->startDateTime,
                endDateTime: $request->endDateTime,
                top: $request->top,
            );

            $response = $this->runWithResilience(
                operation: fn () => $this->client()
                    ->users()
                    ->byUserId($request->userId)
                    ->calendars()
                    ->byCalendarId($request->calendarId)
                    ->calendarView()
                    ->get($configuration)
                    ->wait(),
                sourceSystem: $request->sourceSystem,
                accountIdentifier: $request->userId,
            );

            foreach ($response->getValue() ?? [] as $event) {
                $items[] = $this->eventMapper->fromGraphEvent($event);
            }

            $nextLink = $response->getOdataNextLink();

            while ($nextLink !== null && $nextLink !== '') {
                $pagedResponse = $this->runWithResilience(
                    operation: fn () => $this->client()
                        ->users()
                        ->byUserId($request->userId)
                        ->calendars()
                        ->byCalendarId($request->calendarId)
                        ->calendarView()
                        ->withUrl($nextLink)
                        ->get()
                        ->wait(),
                    sourceSystem: $request->sourceSystem,
                    accountIdentifier: $request->userId,
                );

                foreach ($pagedResponse->getValue() ?? [] as $event) {
                    $items[] = $this->eventMapper->fromGraphEvent($event);
                }

                $nextLink = $pagedResponse->getOdataNextLink();
            }

            return $items;
        }

        $configuration = $this->requestConfigurationFactory->makeUserCalendarViewConfiguration(
            startDateTime: $request->startDateTime,
            endDateTime: $request->endDateTime,
            top: $request->top,
        );

        $response = $this->runWithResilience(
            operation: fn () => $this->client()
                ->users()
                ->byUserId($request->userId)
                ->calendarView()
                ->get($configuration)
                ->wait(),
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );

        foreach ($response->getValue() ?? [] as $event) {
            $items[] = $this->eventMapper->fromGraphEvent($event);
        }

        $nextLink = $response->getOdataNextLink();

        while ($nextLink !== null && $nextLink !== '') {
            $pagedResponse = $this->runWithResilience(
                operation: fn () => $this->client()
                    ->users()
                    ->byUserId($request->userId)
                    ->calendarView()
                    ->withUrl($nextLink)
                    ->get()
                    ->wait(),
                sourceSystem: $request->sourceSystem,
                accountIdentifier: $request->userId,
            );

            foreach ($pagedResponse->getValue() ?? [] as $event) {
                $items[] = $this->eventMapper->fromGraphEvent($event);
            }

            $nextLink = $pagedResponse->getOdataNextLink();
        }

        return $items;
    }

    public function listDeltaEvents(GraphDeltaEventsRequest $request): GraphDeltaEventsResponse
    {
        if ($request->calendarId !== null) {
            $response = $this->runWithResilience(
                operation: function () use ($request) {
                    if ($request->checkpointToken !== null) {
                        return $this->client()
                            ->users()
                            ->byUserId($request->userId)
                            ->calendars()
                            ->byCalendarId($request->calendarId)
                            ->calendarView()
                            ->delta()
                            ->withUrl($request->checkpointToken)
                            ->get()
                            ->wait();
                    }

                    $configuration = $this->requestConfigurationFactory->makeAccountCalendarDeltaConfiguration(
                        startDateTime: $request->startDateTime,
                        endDateTime: $request->endDateTime,
                        top: $request->top,
                        select: self::EVENT_SELECT_FIELDS,
                    );

                    return $this->client()
                        ->users()
                        ->byUserId($request->userId)
                        ->calendars()
                        ->byCalendarId($request->calendarId)
                        ->calendarView()
                        ->delta()
                        ->get($configuration)
                        ->wait();
                },
                sourceSystem: $request->sourceSystem,
                accountIdentifier: $request->userId,
            );

            $items = [];
            $hydrationGetCount = 0;
            foreach ($response->getValue() ?? [] as $event) {
                [$mappedEvent, $hydrated] = $this->mapDeltaEvent($event, $request);
                $items[] = $mappedEvent;

                if ($hydrated) {
                    $hydrationGetCount++;
                }
            }

            return new GraphDeltaEventsResponse(
                items: $items,
                nextToken: $response->getOdataNextLink(),
                deltaToken: $response->getOdataDeltaLink(),
                rawItemCount: count($items),
                hydrationGetCount: $hydrationGetCount,
            );
        }

        $response = $this->runWithResilience(
            operation: function () use ($request) {
                if ($request->checkpointToken !== null) {
                    return $this->client()
                        ->users()
                        ->byUserId($request->userId)
                        ->calendarView()
                        ->delta()
                        ->withUrl($request->checkpointToken)
                        ->get()
                        ->wait();
                }

                $configuration = $this->requestConfigurationFactory->makeUserCalendarDeltaConfiguration(
                    startDateTime: $request->startDateTime,
                    endDateTime: $request->endDateTime,
                    top: $request->top,
                    select: self::EVENT_SELECT_FIELDS,
                );

                return $this->client()
                    ->users()
                    ->byUserId($request->userId)
                    ->calendarView()
                    ->delta()
                    ->get($configuration)
                    ->wait();
            },
            sourceSystem: $request->sourceSystem,
            accountIdentifier: $request->userId,
        );

        $items = [];
        $hydrationGetCount = 0;
        foreach ($response->getValue() ?? [] as $event) {
            [$mappedEvent, $hydrated] = $this->mapDeltaEvent($event, $request);
            $items[] = $mappedEvent;

            if ($hydrated) {
                $hydrationGetCount++;
            }
        }

        return new GraphDeltaEventsResponse(
            items: $items,
            nextToken: $response->getOdataNextLink(),
            deltaToken: $response->getOdataDeltaLink(),
            rawItemCount: count($items),
            hydrationGetCount: $hydrationGetCount,
        );
    }

    private function client(): GraphServiceClient
    {
        if ($this->graphServiceClient === null) {
            $this->graphServiceClient = $this->graphServiceClientFactory->make();
        }

        return $this->graphServiceClient;
    }

    private function httpClient(): GuzzleClient
    {
        if ($this->httpClient === null) {
            $this->httpClient = new GuzzleClient([
                'base_uri' => $this->graphServiceClientFactory->graphApiBaseUrl().'/',
                'timeout' => $this->graphServiceClientFactory->timeoutSeconds(),
                'connect_timeout' => $this->graphServiceClientFactory->timeoutSeconds(),
            ]);
        }

        return $this->httpClient;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function sendJsonRequest(string $method, string $path, ?array $payload = null, array $headers = []): array
    {
        $accessToken = $this->graphServiceClientFactory
            ->makeAccessTokenProvider()
            ->getAuthorizationTokenAsync($this->graphServiceClientFactory->graphApiBaseUrl())
            ->wait();

        $options = [
            'headers' => array_replace([
                'Authorization' => 'Bearer '.$accessToken,
                'Accept' => 'application/json',
            ], $headers),
        ];

        if ($payload !== null) {
            $options['json'] = $payload;
        }

        $response = $this->httpClient()->request($method, ltrim($path, '/'), $options);
        $body = trim((string) $response->getBody());

        if ($body === '') {
            return [];
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private function eventsPath(string $userId, ?string $calendarId): string
    {
        $userSegment = rawurlencode($userId);

        if ($calendarId !== null && trim($calendarId) !== '') {
            return sprintf(
                '/users/%s/calendars/%s/events',
                $userSegment,
                rawurlencode($calendarId),
            );
        }

        return sprintf('/users/%s/events', $userSegment);
    }

    private function eventPath(string $userId, ?string $calendarId, string $providerEventId): string
    {
        return sprintf(
            '%s/%s',
            $this->eventsPath($userId, $calendarId),
            rawurlencode($providerEventId),
        );
    }

    private function eventActionPath(string $userId, ?string $calendarId, string $providerEventId, string $action): string
    {
        return sprintf(
            '%s/%s',
            $this->eventPath($userId, $calendarId, $providerEventId),
            $action,
        );
    }

    private function selectedEventPath(string $userId, ?string $calendarId, string $providerEventId): string
    {
        return $this->eventPath($userId, $calendarId, $providerEventId).'?'.http_build_query(
            ['$select' => implode(',', self::EVENT_SELECT_FIELDS)],
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
    }

    /**
     * @return array<string, string>
     */
    private function graphReadHeaders(): array
    {
        $timezone = trim((string) config('app.timezone', 'UTC'));

        if ($timezone === '') {
            return [];
        }

        return ['Prefer' => sprintf('outlook.timezone="%s"', $timezone)];
    }

    /**
     * @return array{0: GraphEventResponse, 1: bool}
     */
    private function mapDeltaEvent(Event $event, GraphDeltaEventsRequest $request): array
    {
        $deltaEvent = $this->eventMapper->fromGraphEvent($event);

        if ($deltaEvent->isDeleted || $deltaEvent->providerEventId === '') {
            return [$deltaEvent, false];
        }

        if (! self::requiresDeltaHydration($deltaEvent)) {
            return [$deltaEvent, false];
        }

        $hydratedEvent = $this->getEvent(new GraphGetEventRequest(
            userId: $request->userId,
            calendarId: $request->calendarId,
            providerEventId: $deltaEvent->providerEventId,
            sourceSystem: $request->sourceSystem,
        ));

        return [$hydratedEvent, true];
    }

    public static function requiresDeltaHydration(GraphEventResponse $event): bool
    {
        if ($event->isDeleted || $event->providerEventId === '') {
            return false;
        }

        return $event->subject === null
            || trim($event->subject) === ''
            || $event->startsAt === null
            || trim($event->startsAt) === ''
            || $event->endsAt === null
            || trim($event->endsAt) === ''
            || $event->organizer === null
            || $event->etag === null
            || $event->webLink === null;
    }

    /**
     * @template TResult
     * @param  callable(): TResult  $operation
     * @return TResult
     */
    private function runWithResilience(callable $operation, string $sourceSystem, string $accountIdentifier): mixed
    {
        $this->rateLimitGuard->enforce($sourceSystem, $accountIdentifier);

        return $this->retryExecutor->run($operation);
    }
}

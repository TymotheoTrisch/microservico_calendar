<?php

namespace App\Application\Contracts;

use App\Integrations\MicrosoftGraph\DTOs\GraphCreateEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeltaEventsResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphDeleteEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use App\Integrations\MicrosoftGraph\DTOs\GraphGetEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphListEventsRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphUpdateEventRequest;

interface GraphEventProviderInterface
{
    public function createAllDayEvent(GraphCreateEventRequest $request): GraphEventResponse;

    public function updateEvent(GraphUpdateEventRequest $request): GraphEventResponse;

    public function deleteEvent(GraphDeleteEventRequest $request): void;

    public function getEvent(GraphGetEventRequest $request): GraphEventResponse;

    /**
     * @return array<int, GraphEventResponse>
     */
    public function listEventsByRange(GraphListEventsRequest $request): array;

    public function listDeltaEvents(GraphDeltaEventsRequest $request): GraphDeltaEventsResponse;
}

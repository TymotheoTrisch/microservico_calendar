<?php

namespace App\Application\Contracts;

use App\Integrations\MicrosoftGraph\DTOs\GraphCancelEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphForwardEventRequest;
use App\Integrations\MicrosoftGraph\DTOs\GraphRespondToEventRequest;

interface GraphEventActionProviderInterface
{
    public function respondToEvent(GraphRespondToEventRequest $request): void;

    public function cancelCalendarEvent(GraphCancelEventRequest $request): void;

    public function forwardEvent(GraphForwardEventRequest $request): void;
}

<?php

namespace App\Application\Services;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Infrastructure\Persistence\Models\EventLinkModel;
use App\Support\Exceptions\CalendarEventNotFoundException;

class EventTelemetryService
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly ConsumerAuthorizationService $consumerAuthorizationService,
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly EventTelemetryRecordsQuery $recordsQuery,
        private readonly EventTelemetryReadModelBuilder $readModelBuilder,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function telemetry(
        string $eventId,
        AuthenticatedConsumer $consumer,
        int $limit = 20,
        bool $includePayload = false,
        bool $includeAudit = true,
        bool $includeErrors = true,
    ): array {
        $limit = max(1, min(100, $limit));
        $event = $this->calendarEventRepository->findByIdIncludingDeleted($eventId);
        $eventLink = $event !== null ? $this->recordsQuery->eventLink($eventId) : null;

        if ($event === null || ! $this->isCalendarGlobalTelemetryEvent($event->sourceSystem, $eventLink)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        if (! $this->consumerAuthorizationService->canAccessEvent($consumer, $event)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        return $this->readModelBuilder->build($event, $eventLink, $limit, $includePayload, $includeAudit, $includeErrors);
    }

    /**
     * @return array<string, mixed>
     */
    public function telemetryForAdmin(
        string $eventId,
        int $limit = 20,
        bool $includePayload = false,
        bool $includeAudit = true,
        bool $includeErrors = true,
    ): array {
        $event = $this->calendarEventRepository->findByIdIncludingDeleted($eventId);

        if ($event === null || ! $this->calendarAccess->canReadEvent($eventId)) {
            throw new CalendarEventNotFoundException($eventId);
        }

        return $this->readModelBuilder->build($event, $this->recordsQuery->eventLink($eventId), $limit, $includePayload, $includeAudit, $includeErrors);
    }

    private function isCalendarGlobalTelemetryEvent(string $sourceSystem, ?EventLinkModel $eventLink): bool
    {
        if ($sourceSystem === 'calendar_global') {
            return true;
        }

        return $sourceSystem === 'microsoft_graph' && $eventLink !== null;
    }
}

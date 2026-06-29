<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Domain\CalendarEvent\Entities\EventLink;
use App\Integrations\MicrosoftGraph\DTOs\GraphEventResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GraphEventApplyService
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
        private readonly CalendarEventReadModelProjector $calendarEventReadModelProjector,
        private readonly GraphSyncAuditWriter $auditWriter,
        private readonly GraphEventImportMapper $eventImportMapper,
    ) {
    }

    public function apply(CalendarAccount $account, string $sourceSystem, GraphEventResponse $graphEvent): GraphEventApplyResult
    {
        $lockKey = sprintf('graph:event-apply:%s:%s', $account->id, hash('sha256', $graphEvent->providerEventId));

        return Cache::lock($lockKey, 30)->block(
            10,
            fn (): GraphEventApplyResult => $this->applyWithProviderEventLock($account, $sourceSystem, $graphEvent),
        );
    }

    private function applyWithProviderEventLock(CalendarAccount $account, string $sourceSystem, GraphEventResponse $graphEvent): GraphEventApplyResult
    {
        $existingLink = $this->eventLinkRepository->findByProviderEventId('microsoft_graph', $graphEvent->providerEventId);
        $existingEvent = $existingLink !== null
            ? $this->calendarEventRepository->findById($existingLink->calendarEventId)
            : $this->calendarEventRepository->findByCalendarAccountAndExternalReference(
                $account->id,
                $graphEvent->providerEventId,
            );

        if ($existingLink === null && $existingEvent !== null && $existingEvent->sourceSystem !== 'microsoft_graph') {
            $metadata = [
                'provider_event_id' => $graphEvent->providerEventId,
                'matched_source_system' => $existingEvent->sourceSystem,
            ];
            $this->auditWriter->write(
                sourceSystem: $sourceSystem,
                operationType: 'graph_delta_ignored_ambiguous_external_reference',
                entityType: 'calendar_event',
                entityId: $existingEvent->id,
                status: 'ignored',
                metadata: $metadata,
            );

            return new GraphEventApplyResult(
                processedCount: 0,
                action: 'ignored',
                calendarEventId: $existingEvent->id,
                skipReason: 'ambiguous_external_reference',
                auditMetadata: $metadata,
            );
        }

        if ($this->shouldIgnoreReimportForDeletedInternalEvent($existingLink, $existingEvent, $graphEvent->providerEventId)) {
            $metadata = [
                'provider_event_id' => $graphEvent->providerEventId,
                'link_status' => $existingLink?->linkStatus,
            ];
            $this->auditWriter->write(
                sourceSystem: $sourceSystem,
                operationType: 'graph_delta_ignored_deleted_internal_event',
                entityType: 'calendar_event',
                entityId: $existingLink?->calendarEventId,
                status: 'ignored',
                metadata: $metadata,
            );

            return new GraphEventApplyResult(
                processedCount: 0,
                action: 'ignored',
                calendarEventId: $existingLink?->calendarEventId,
                skipReason: 'deleted_internal_event',
                auditMetadata: $metadata,
            );
        }

        if ($graphEvent->isDeleted) {
            return DB::transaction(fn (): GraphEventApplyResult => $this->applyDeletedEvent($existingLink, $existingEvent, $graphEvent));
        }

        return DB::transaction(function () use ($account, $sourceSystem, $graphEvent, $existingEvent): GraphEventApplyResult {
            $mapping = $this->eventImportMapper->map($account, $graphEvent, $existingEvent);

            $savedEvent = $existingEvent === null
                ? $this->calendarEventRepository->create($mapping->event)
                : $this->calendarEventRepository->update($mapping->event);

            $this->eventLinkRepository->upsert(
                calendarEventId: $savedEvent->id,
                provider: 'microsoft_graph',
                providerEventId: $graphEvent->providerEventId,
                linkStatus: $existingEvent === null ? 'linked' : 'updated',
                lastSyncedAt: now()->toAtomString(),
            );

            $this->calendarEventReadModelProjector->project($savedEvent);

            if ($mapping->timezoneFallback) {
                $this->auditWriter->write(
                    sourceSystem: $sourceSystem,
                    operationType: 'graph_timezone_unmapped',
                    entityType: 'calendar_event',
                    entityId: $savedEvent->id,
                    status: 'completed',
                    metadata: $mapping->timezoneAuditMetadata,
                );
            }

            return new GraphEventApplyResult(
                processedCount: 1,
                action: $existingEvent === null ? 'created' : 'updated',
                calendarEventId: $savedEvent->id,
                auditMetadata: $mapping->timezoneFallback ? $mapping->timezoneAuditMetadata : null,
                projectedReadModel: true,
            );
        });
    }

    private function applyDeletedEvent(?EventLink $existingLink, ?CalendarEvent $existingEvent, GraphEventResponse $graphEvent): GraphEventApplyResult
    {
        if ($existingLink === null || $existingEvent === null) {
            return new GraphEventApplyResult(
                processedCount: 0,
                action: 'ignored',
                calendarEventId: $existingLink?->calendarEventId,
                skipReason: 'deleted_without_active_linked_event',
            );
        }

        $this->calendarEventRepository->softDelete($existingEvent->id);
        $this->calendarEventReadModelProjector->markDeleted($existingEvent->id);
        $this->eventLinkRepository->upsert(
            calendarEventId: $existingEvent->id,
            provider: 'microsoft_graph',
            providerEventId: $graphEvent->providerEventId,
            linkStatus: 'deleted',
            lastSyncedAt: now()->toAtomString(),
        );

        return new GraphEventApplyResult(
            processedCount: 1,
            action: 'deleted',
            calendarEventId: $existingEvent->id,
            projectedReadModel: true,
        );
    }

    private function shouldIgnoreReimportForDeletedInternalEvent(
        ?EventLink $existingLink,
        ?CalendarEvent $existingEvent,
        string $providerEventId,
    ): bool {
        if ($existingLink === null || $existingEvent !== null || $existingLink->linkStatus !== 'deleted') {
            return false;
        }

        $deletedLinkedEvent = $this->calendarEventRepository->findByIdIncludingDeleted($existingLink->calendarEventId);

        if ($deletedLinkedEvent === null || $deletedLinkedEvent->deletedAt === null) {
            return false;
        }

        if ($deletedLinkedEvent->sourceSystem === 'microsoft_graph') {
            return false;
        }

        return $deletedLinkedEvent->externalReference === $providerEventId;
    }
}

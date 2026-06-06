<?php

namespace App\Application\Services;

use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\CancelCalendarEventInput;
use App\Application\DTOs\ForwardCalendarEventInput;
use App\Application\DTOs\RespondToCalendarEventInput;
use App\Application\DTOs\SyncOperationAccepted;
use App\Application\Auth\DTOs\OperationalActor;
use App\Domain\CalendarEvent\Entities\CalendarEvent;
use App\Jobs\DispatchCancelCalendarGlobalGraphEventJob;
use App\Jobs\DispatchForwardCalendarGlobalGraphEventJob;
use App\Jobs\DispatchRespondCalendarGlobalGraphEventJob;
use App\Support\Utils\CalendarEventGraphMetadata;
use Illuminate\Validation\ValidationException;

class CalendarGlobalEventActionRequestService
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $calendarEventRepository,
        private readonly CalendarAccountRepositoryInterface $calendarAccountRepository,
        private readonly EventLinkRepositoryInterface $eventLinkRepository,
        private readonly SyncJobWriteRepositoryInterface $syncJobWriteRepository,
        private readonly AuditTrailService $auditTrailService,
        private readonly ConsumerAuthorizationService $consumerAuthorizationService,
    ) {
    }

    public function requestRespond(
        string $eventId,
        RespondToCalendarEventInput $input,
        AuthenticatedConsumer $consumer,
        string $sourceSystem,
    ): SyncOperationAccepted {
        $event = $this->requireGraphReadyEvent($eventId);
        $account = $this->requireCalendarAccount($event);
        $this->consumerAuthorizationService->assertCanAccessEvent($consumer, $event, 'events.respond');
        $this->assertOwnerEmailMatches($input->ownerEmail, $account->ownerEmail);
        $providerEventId = $this->requireProviderEventId($event->id);
        $this->assertRespondEligibility($event, $account->ownerEmail, $input);
        $jobSourceSystem = $event->sourceSystem;

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_calendar_global_respond',
            sourceSystem: $jobSourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $event->id,
                'calendar_account_id' => $account->id,
                'provider_event_id' => $providerEventId,
                'owner_email' => $account->ownerEmail,
                'action' => $input->action,
                'comment' => $input->comment,
                'send_response' => $input->sendResponse,
                'proposed_new_time' => $input->proposedNewTime,
            ],
            calendarAccountId: $account->id,
        );

        DispatchRespondCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $jobSourceSystem);
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'calendar_global_respond_request',
            entityType: 'calendar_event',
            entityId: $event->id,
            status: 'pending',
            provider: 'microsoft_graph',
            metadata: $this->operationalAuditMetadata('events.respond', $event, $account, [
                'sync_job_id' => $syncJob->id,
                'provider_event_id' => $providerEventId,
                'job_source_system' => $jobSourceSystem,
                'action' => $input->action,
            ]),
        );

        return new SyncOperationAccepted($syncJob->id, 'graph_calendar_global_respond', 'pending');
    }

    public function requestCancel(
        string $eventId,
        CancelCalendarEventInput $input,
        AuthenticatedConsumer $consumer,
        string $sourceSystem,
    ): SyncOperationAccepted {
        $event = $this->requireGraphReadyEvent($eventId);
        $account = $this->requireCalendarAccount($event);
        $this->consumerAuthorizationService->assertCanAccessEvent($consumer, $event, 'events.cancel');
        $this->assertOwnerEmailMatches($input->ownerEmail, $account->ownerEmail);
        $providerEventId = $this->requireProviderEventId($event->id);
        $jobSourceSystem = $event->sourceSystem;

        if (! $this->isOrganizer($event, $account->ownerEmail)) {
            throw ValidationException::withMessages([
                'event_id' => ['Only the event organizer can cancel this event.'],
            ]);
        }

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_calendar_global_cancel',
            sourceSystem: $jobSourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'event_id' => $event->id,
                'calendar_account_id' => $account->id,
                'provider_event_id' => $providerEventId,
                'owner_email' => $account->ownerEmail,
                'comment' => $input->comment,
            ],
            calendarAccountId: $account->id,
        );

        DispatchCancelCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $jobSourceSystem);
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'calendar_global_cancel_request',
            entityType: 'calendar_event',
            entityId: $event->id,
            status: 'pending',
            provider: 'microsoft_graph',
            metadata: $this->operationalAuditMetadata('events.cancel', $event, $account, [
                'sync_job_id' => $syncJob->id,
                'provider_event_id' => $providerEventId,
                'job_source_system' => $jobSourceSystem,
            ]),
        );

        return new SyncOperationAccepted($syncJob->id, 'graph_calendar_global_cancel', 'pending');
    }

    public function requestForward(
        string $eventId,
        ForwardCalendarEventInput $input,
        AuthenticatedConsumer $consumer,
        string $sourceSystem,
    ): SyncOperationAccepted {
        $event = $this->requireGraphReadyEvent($eventId);
        $account = $this->requireCalendarAccount($event);
        $this->consumerAuthorizationService->assertCanAccessEvent($consumer, $event, 'events.forward');
        $this->assertOwnerEmailMatches($input->ownerEmail, $account->ownerEmail);
        $providerEventId = $this->requireProviderEventId($event->id);
        $this->assertForwardEligibility($event, $account->ownerEmail);
        $this->assertForwardRecipients($input, $account->ownerEmail);
        $jobSourceSystem = $event->sourceSystem;

        $syncJob = $this->syncJobWriteRepository->createPending(
            jobType: 'graph_calendar_global_forward',
            sourceSystem: $jobSourceSystem,
            provider: 'microsoft_graph',
            payload: [
                'operation' => 'forward_invitation',
                'attendees_mutation' => false,
                'event_id' => $event->id,
                'calendar_account_id' => $account->id,
                'provider_event_id' => $providerEventId,
                'owner_email' => $account->ownerEmail,
                'comment' => $input->comment,
                'recipients' => $input->recipients,
            ],
            calendarAccountId: $account->id,
        );

        DispatchForwardCalendarGlobalGraphEventJob::dispatch($event->id, $syncJob->id, $jobSourceSystem);
        $this->auditTrailService->record(
            sourceSystem: $sourceSystem,
            operationType: 'calendar_global_forward_request',
            entityType: 'calendar_event',
            entityId: $event->id,
            status: 'pending',
            provider: 'microsoft_graph',
            metadata: $this->operationalAuditMetadata('events.forward', $event, $account, [
                'sync_job_id' => $syncJob->id,
                'provider_event_id' => $providerEventId,
                'job_source_system' => $jobSourceSystem,
                'recipient_count' => count($input->recipients),
            ]),
        );

        return new SyncOperationAccepted($syncJob->id, 'graph_calendar_global_forward', 'pending');
    }

    private function requireGraphReadyEvent(string $eventId): CalendarEvent
    {
        $event = $this->calendarEventRepository->findById($eventId);

        if ($event === null) {
            throw new \App\Support\Exceptions\CalendarEventNotFoundException($eventId);
        }

        if ($event->sourceSystem !== 'calendar_global') {
            throw ValidationException::withMessages([
                'event_id' => ['Only events created by calendar_global support this operation.'],
            ]);
        }

        return $event;
    }

    private function requireCalendarAccount(CalendarEvent $event): \App\Domain\CalendarAccount\Entities\CalendarAccount
    {
        if ($event->calendarAccountId === null) {
            throw ValidationException::withMessages([
                'calendar_account_id' => ['The event must be associated with a calendar account.'],
            ]);
        }

        $account = $this->calendarAccountRepository->findById($event->calendarAccountId);

        if ($account === null) {
            throw new \App\Support\Exceptions\CalendarAccountNotFoundException($event->calendarAccountId);
        }

        return $account;
    }

    private function requireProviderEventId(string $eventId): string
    {
        $link = $this->eventLinkRepository->findByEventAndProvider($eventId, 'microsoft_graph');

        if ($link === null || trim($link->providerEventId) === '' || ! in_array($link->linkStatus, ['linked', 'updated'], true)) {
            throw ValidationException::withMessages([
                'event_id' => ['The event does not have an active Microsoft Graph link.'],
            ]);
        }

        return $link->providerEventId;
    }

    private function assertOwnerEmailMatches(?string $providedOwnerEmail, string $accountOwnerEmail): void
    {
        if ($providedOwnerEmail === null || trim($providedOwnerEmail) === '') {
            return;
        }

        if (mb_strtolower(trim($providedOwnerEmail)) === mb_strtolower(trim($accountOwnerEmail))) {
            return;
        }

        throw ValidationException::withMessages([
            'owner_email' => ['The informed owner_email does not match the event calendar account owner.'],
        ]);
    }

    private function assertRespondEligibility(
        CalendarEvent $event,
        string $accountOwnerEmail,
        RespondToCalendarEventInput $input,
    ): void {
        if (CalendarEventGraphMetadata::bool($event->metadata, 'response_requested', true) === false) {
            throw ValidationException::withMessages([
                'event_id' => ['This event is not requesting attendee responses.'],
            ]);
        }

        $mailboxRole = $this->mailboxRole($event, $accountOwnerEmail);

        if ($mailboxRole === 'organizer') {
            throw ValidationException::withMessages([
                'event_id' => ['The event organizer cannot respond to their own event.'],
            ]);
        }

        if ($this->attendeeEmails($event->attendees) === []) {
            throw ValidationException::withMessages([
                'attendees' => ['The event must have attendees before it can be responded to.'],
            ]);
        }

        if ($mailboxRole === 'unrelated') {
            throw ValidationException::withMessages([
                'owner_email' => ['The calendar account owner is not a participant of this event.'],
            ]);
        }

        if (
            $input->proposedNewTime !== null
            && CalendarEventGraphMetadata::bool($event->metadata, 'allow_new_time_proposals', true) === false
        ) {
            throw ValidationException::withMessages([
                'proposed_new_time' => ['Proposed new time is not allowed for this event.'],
            ]);
        }
    }

    private function assertForwardEligibility(CalendarEvent $event, string $accountOwnerEmail): void
    {
        if ($this->organizerEmail($event) === null && $this->attendeeEmails($event->attendees) === []) {
            throw ValidationException::withMessages([
                'event_id' => ['The event must have organizer or attendees before it can be forwarded.'],
            ]);
        }

        if ($this->mailboxRole($event, $accountOwnerEmail) === 'unrelated') {
            throw ValidationException::withMessages([
                'owner_email' => ['The calendar account owner is not a participant of this event.'],
            ]);
        }
    }

    private function assertForwardRecipients(ForwardCalendarEventInput $input, string $accountOwnerEmail): void
    {
        $ownerEmail = $this->normalizeEmail($accountOwnerEmail);
        $seen = [];

        foreach ($input->recipients as $index => $recipient) {
            $email = $this->normalizeEmail($recipient['email'] ?? null);

            if ($email === null) {
                continue;
            }

            if ($email === $ownerEmail) {
                throw ValidationException::withMessages([
                    "recipients.{$index}.email" => ['Forward recipients must not include the calendar account owner.'],
                ]);
            }

            if (isset($seen[$email])) {
                throw ValidationException::withMessages([
                    "recipients.{$index}.email" => ['Forward recipients must not contain duplicate emails.'],
                ]);
            }

            $seen[$email] = true;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $attendees
     * @return array<int, string>
     */
    private function attendeeEmails(?array $attendees): array
    {
        if ($attendees === null) {
            return [];
        }

        $emails = [];

        foreach ($attendees as $attendee) {
            if (! is_array($attendee)) {
                continue;
            }

            $email = $this->normalizeEmail($attendee['email'] ?? null);

            if ($email !== null) {
                $emails[] = $email;
            }
        }

        return array_values(array_unique($emails));
    }

    private function mailboxRole(CalendarEvent $event, string $accountOwnerEmail): string
    {
        if ($this->organizerEmail($event) === $this->normalizeEmail($accountOwnerEmail)) {
            return 'organizer';
        }

        if (in_array($this->normalizeEmail($accountOwnerEmail), $this->attendeeEmails($event->attendees), true)) {
            return 'attendee';
        }

        return 'unrelated';
    }

    private function organizerEmail(CalendarEvent $event): ?string
    {
        $organizer = CalendarEventGraphMetadata::map($event->metadata, 'organizer');

        return is_array($organizer) ? $this->normalizeEmail($organizer['email'] ?? null) : null;
    }

    private function normalizeEmail(mixed $email): ?string
    {
        if (! is_string($email)) {
            return null;
        }

        $normalized = mb_strtolower(trim($email));

        return $normalized !== '' ? $normalized : null;
    }

    private function isOrganizer(CalendarEvent $event, ?string $accountOwnerEmail): bool
    {
        $isOrganizer = CalendarEventGraphMetadata::bool($event->metadata, 'is_organizer');

        if ($isOrganizer === true) {
            return true;
        }

        $organizer = CalendarEventGraphMetadata::map($event->metadata, 'organizer');
        $organizerEmail = is_array($organizer) ? mb_strtolower(trim((string) ($organizer['email'] ?? ''))) : '';
        $ownerEmail = $accountOwnerEmail !== null ? mb_strtolower(trim($accountOwnerEmail)) : '';

        return $organizerEmail !== '' && $organizerEmail === $ownerEmail;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function operationalAuditMetadata(
        string $operation,
        CalendarEvent $event,
        \App\Domain\CalendarAccount\Entities\CalendarAccount $account,
        array $extra = [],
    ): array {
        $request = request();
        $actor = $request?->attributes->get('operational_actor');

        return array_merge([
            'auth_mode' => $request?->attributes->get('auth_mode'),
            'subject_type' => $request?->attributes->get('subject_type'),
            'api_consumer_id' => $actor instanceof OperationalActor ? $actor->apiConsumerId : null,
            'consumer_id' => $request?->attributes->get('consumer_id'),
            'source_system' => $request?->attributes->get('source_system'),
            'actor_calendar_account_id' => $request?->attributes->get('actor_calendar_account_id'),
            'actor_owner_email' => $request?->attributes->get('actor_owner_email'),
            'target_calendar_account_id' => $account->id,
            'target_owner_email' => $account->ownerEmail,
            'event_id' => $event->id,
            'operation' => $operation,
            'request_id' => $request?->attributes->get('request_id'),
        ], $extra);
    }
}

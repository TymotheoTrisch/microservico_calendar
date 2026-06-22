<?php

namespace App\Application\Services;

use App\Application\DTOs\AuthenticatedConsumer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ConsumerSecurityAuditService
{
    public function __construct(
        private readonly InternalRequestSecurityAuditService $auditService,
    ) {
    }

    public function recordOutcome(Request $request, Response $response): void
    {
        $consumer = $request->attributes->get('authenticated_consumer');

        if (! $consumer instanceof AuthenticatedConsumer) {
            return;
        }

        $statusCode = $response->getStatusCode();
        $payload = $this->decodeJsonResponse($response);
        $errorCode = is_array($payload) && is_string($payload['error_code'] ?? null)
            ? $payload['error_code']
            : ($statusCode >= 400 ? 'REQUEST_DENIED' : 'REQUEST_ALLOWED');
        $operation = $this->operationFor($request);

        $this->auditService->record(
            request: $request,
            operationType: 'consumer_request_authorization',
            status: $statusCode < 400 ? 'allowed' : 'denied',
            errorCode: $errorCode,
            message: $statusCode < 400
                ? 'The authenticated consumer request was allowed.'
                : 'The authenticated consumer request was denied.',
            sourceSystem: $consumer->sourceSystem,
            metadata: [
                'consumer_id' => $consumer->consumerId,
                'entra_app_id' => $consumer->entraAppId,
                'source_system' => $consumer->sourceSystem,
                'auth_mode' => $this->stringAttribute($request, 'auth_mode'),
                'subject_type' => $this->stringAttribute($request, 'subject_type'),
                'api_consumer_id' => $this->stringAttribute($request, 'authenticated_consumer_model.id'),
                'actor_calendar_account_id' => $this->stringAttribute($request, 'actor_calendar_account_id'),
                'actor_owner_email' => $this->stringAttribute($request, 'actor_owner_email'),
                'method' => $request->method(),
                'path' => $request->getPathInfo(),
                'route' => $request->route()?->uri() ?? $request->path(),
                'operation' => $operation,
                'target' => $this->targetFor($request),
                'allowed' => $statusCode < 400,
                'deny_reason' => $statusCode < 400 ? null : $errorCode,
                'http_status' => $statusCode,
            ],
        );
    }

    public function recordException(Request $request, Throwable $throwable): void
    {
        $consumer = $request->attributes->get('authenticated_consumer');

        if (! $consumer instanceof AuthenticatedConsumer) {
            return;
        }

        $statusCode = $throwable instanceof HttpExceptionInterface ? $throwable->getStatusCode() : 500;

        $this->auditService->record(
            request: $request,
            operationType: 'consumer_request_authorization',
            status: 'denied',
            errorCode: $this->errorCodeForThrowable($throwable),
            message: 'The authenticated consumer request was denied.',
            sourceSystem: $consumer->sourceSystem,
            metadata: [
                'consumer_id' => $consumer->consumerId,
                'entra_app_id' => $consumer->entraAppId,
                'source_system' => $consumer->sourceSystem,
                'auth_mode' => $this->stringAttribute($request, 'auth_mode'),
                'subject_type' => $this->stringAttribute($request, 'subject_type'),
                'api_consumer_id' => $this->stringAttribute($request, 'authenticated_consumer_model.id'),
                'actor_calendar_account_id' => $this->stringAttribute($request, 'actor_calendar_account_id'),
                'actor_owner_email' => $this->stringAttribute($request, 'actor_owner_email'),
                'method' => $request->method(),
                'path' => $request->getPathInfo(),
                'route' => $request->route()?->uri() ?? $request->path(),
                'operation' => $this->operationFor($request),
                'target' => $this->targetFor($request),
                'allowed' => false,
                'deny_reason' => $this->errorCodeForThrowable($throwable),
                'http_status' => $statusCode,
            ],
        );
    }

    /**
     * @return array<string, string|null>
     */
    private function targetFor(Request $request): array
    {
        $eventId = $this->routeParameter($request, 'eventId');
        $eventTarget = $eventId !== null ? $this->eventTarget($eventId) : [];
        $calendarAccountId = $this->routeParameter($request, 'calendarAccountId')
            ?? $this->stringValue($request->input('calendar_account_id', $request->query('calendar_account_id')));
        $accountTarget = $calendarAccountId !== null ? $this->accountTarget($calendarAccountId) : [];
        $syncJobId = $this->routeParameter($request, 'syncJobId');
        $syncJobTarget = $syncJobId !== null ? $this->syncJobTarget($syncJobId) : [];

        return [
            'event_id' => $eventId,
            'sync_job_id' => $syncJobId,
            'owner_email' => $this->stringValue($request->input('owner_email', $request->query('owner_email'))),
            'calendar_account_id' => $calendarAccountId,
            'target_calendar_account_id' => $eventTarget['calendar_account_id']
                ?? $accountTarget['calendar_account_id']
                ?? $syncJobTarget['calendar_account_id']
                ?? null,
            'target_owner_email' => $eventTarget['owner_email']
                ?? $accountTarget['owner_email']
                ?? $syncJobTarget['owner_email']
                ?? null,
            'team_code' => $this->stringValue($request->input('team_code', $request->query('team_code'))),
            'sector_code' => $this->stringValue($request->input('sector_code', $request->query('sector_code'))),
        ];
    }

    private function operationFor(Request $request): string
    {
        $operation = $request->attributes->get('consumer_operation');

        if (is_string($operation) && trim($operation) !== '') {
            return trim($operation);
        }

        return match ($request->method().' '.$request->route()?->uri()) {
            'GET api/events' => 'events.read',
            'GET api/events/{eventId}' => 'events.read',
            'GET api/events/{eventId}/telemetry' => 'telemetry.read',
            'GET api/calendar-view' => 'events.read',
            'GET api/sync-status' => 'sync.read',
            'POST api/events' => 'events.create',
            'PATCH api/events/{eventId}' => 'events.update',
            'DELETE api/events/{eventId}' => 'events.delete',
            'POST api/events/{eventId}/respond' => 'events.respond',
            'POST api/events/{eventId}/cancel' => 'events.cancel',
            'POST api/events/{eventId}/forward' => 'events.forward',
            'DELETE api/sync/accounts/{calendarAccountId}' => 'sync.account.archive',
            'POST api/sync/accounts/{calendarAccountId}/full' => 'sync.full',
            'POST api/sync/accounts/{calendarAccountId}/incremental' => 'sync.incremental',
            'POST api/sync/accounts/{calendarAccountId}/range' => 'sync.range',
            'POST api/sync/accounts/{calendarAccountId}/recover' => 'sync.recover',
            'POST api/sync/jobs/{syncJobId}/reprocess' => 'sync.job.reprocess',
            default => 'unknown',
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonResponse(Response $response): ?array
    {
        $content = $response->getContent();

        if (! is_string($content) || trim($content) === '') {
            return null;
        }

        $decoded = json_decode($content, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function routeParameter(Request $request, string $name): ?string
    {
        $value = $request->route($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return array{calendar_account_id?: string|null, owner_email?: string|null}
     */
    private function eventTarget(string $eventId): array
    {
        $event = DB::table('calendar_events')
            ->where('id', $eventId)
            ->select(['calendar_account_id', 'owner_email'])
            ->first();

        if ($event === null) {
            return [];
        }

        return [
            'calendar_account_id' => is_string($event->calendar_account_id ?? null) ? $event->calendar_account_id : null,
            'owner_email' => is_string($event->owner_email ?? null) ? $event->owner_email : null,
        ];
    }

    /**
     * @return array{calendar_account_id?: string|null, owner_email?: string|null}
     */
    private function accountTarget(string $calendarAccountId): array
    {
        $reference = trim($calendarAccountId);

        if ($reference === '') {
            return [];
        }

        $query = DB::table('calendar_accounts')
            ->select(['id', 'owner_email']);

        if (Str::isUuid($reference)) {
            $query->where('id', $reference);
        } else {
            $ownerEmail = mb_strtolower($reference);

            if (filter_var($ownerEmail, FILTER_VALIDATE_EMAIL) === false) {
                return [];
            }

            $query->where('owner_email', $ownerEmail);
        }

        $account = $query->first();

        if ($account === null) {
            return [];
        }

        return [
            'calendar_account_id' => is_string($account->id ?? null) ? $account->id : null,
            'owner_email' => is_string($account->owner_email ?? null) ? $account->owner_email : null,
        ];
    }

    /**
     * @return array{calendar_account_id?: string|null, owner_email?: string|null}
     */
    private function syncJobTarget(string $syncJobId): array
    {
        $syncJob = DB::table('sync_jobs')
            ->where('id', $syncJobId)
            ->select(['calendar_account_id', 'payload'])
            ->first();

        if ($syncJob === null) {
            return [];
        }

        $calendarAccountId = is_string($syncJob->calendar_account_id ?? null) ? $syncJob->calendar_account_id : null;

        if ($calendarAccountId === null && is_string($syncJob->payload ?? null)) {
            $payload = json_decode($syncJob->payload, true);
            $payloadAccountId = is_array($payload) ? ($payload['calendar_account_id'] ?? null) : null;
            $calendarAccountId = is_string($payloadAccountId) ? $payloadAccountId : null;
        }

        return $calendarAccountId !== null ? $this->accountTarget($calendarAccountId) : [];
    }

    private function stringValue(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function stringAttribute(Request $request, string $name): ?string
    {
        if ($name === 'authenticated_consumer_model.id') {
            $model = $request->attributes->get('authenticated_consumer_model');
            $value = is_object($model) && method_exists($model, 'getAttribute') ? $model->getAttribute('id') : null;

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        $value = $request->attributes->get($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function errorCodeForThrowable(Throwable $throwable): string
    {
        return match (true) {
            $throwable instanceof \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException => 'INTERNAL_AUTHORIZATION_FORBIDDEN',
            $throwable instanceof \App\Support\Exceptions\CalendarEventNotFoundException => 'CALENDAR_EVENT_NOT_FOUND',
            default => class_basename($throwable),
        };
    }
}

<?php

namespace App\Application\Services;

use App\Application\DTOs\AuthenticatedConsumer;
use Illuminate\Http\Request;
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
        return [
            'event_id' => $this->routeParameter($request, 'eventId'),
            'sync_job_id' => $this->routeParameter($request, 'syncJobId'),
            'owner_email' => $this->stringValue($request->input('owner_email', $request->query('owner_email'))),
            'calendar_account_id' => $this->routeParameter($request, 'calendarAccountId')
                ?? $this->stringValue($request->input('calendar_account_id', $request->query('calendar_account_id'))),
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

    private function stringValue(mixed $value): ?string
    {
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

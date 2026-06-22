<?php

namespace App\Support\Http;

use App\Support\Exceptions\CalendarEventNotFoundException;
use App\Support\Exceptions\CalendarEventIdempotencyConflictException;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use App\Support\Exceptions\CalendarSearchFilterNotFoundException;
use App\Support\Exceptions\SyncJobNotFoundException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use ValueError;

class ApiErrorResponse
{
    /**
     * @param  array<int|string, mixed>  $details
     */
    public static function make(
        Request $request,
        string $message,
        string $errorCode,
        int $status,
        array $details = [],
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'message' => $message,
            'error_code' => $errorCode,
            'request_id' => $request->attributes->get('request_id'),
            'details' => $details,
        ], $status);
    }

    public static function fromThrowable(Request $request, Throwable $throwable): JsonResponse
    {
        if ($throwable instanceof ValidationException) {
            return self::make(
                request: $request,
                message: 'The request payload is invalid.',
                errorCode: 'VALIDATION_FAILED',
                status: 422,
                details: $throwable->errors(),
            );
        }

        if ($throwable instanceof AuthenticationException) {
            return self::make(
                request: $request,
                message: 'Authentication is required for this resource.',
                errorCode: 'UNAUTHENTICATED',
                status: 401,
            );
        }

        if ($throwable instanceof CalendarEventNotFoundException) {
            return self::make(
                request: $request,
                message: 'The requested calendar event was not found.',
                errorCode: 'CALENDAR_EVENT_NOT_FOUND',
                status: 404,
            );
        }

        if ($throwable instanceof CalendarEventIdempotencyConflictException) {
            return self::make(
                request: $request,
                message: $throwable->getMessage(),
                errorCode: CalendarEventIdempotencyConflictException::ERROR_CODE,
                status: 409,
                details: $throwable->details(),
            );
        }

        if ($throwable instanceof CalendarAccountNotFoundException) {
            return self::make(
                request: $request,
                message: 'The requested calendar account was not found.',
                errorCode: 'CALENDAR_ACCOUNT_NOT_FOUND',
                status: 404,
            );
        }

        if ($throwable instanceof CalendarSearchFilterNotFoundException) {
            return self::make(
                request: $request,
                message: $throwable->safeMessage(),
                errorCode: $throwable->errorCode(),
                status: 404,
                details: [
                    'filter' => $throwable->filter,
                    'value' => $throwable->value,
                ],
            );
        }

        if ($throwable instanceof SyncJobNotFoundException) {
            return self::make(
                request: $request,
                message: 'The requested sync job was not found.',
                errorCode: 'SYNC_JOB_NOT_FOUND',
                status: 404,
            );
        }

        if (self::isCalendarEventTypeIntegrityError($throwable)) {
            return self::make(
                request: $request,
                message: 'Persisted calendar event data contains an event_type that is not supported by the current API contract.',
                errorCode: 'DATA_INTEGRITY_ERROR',
                status: 500,
                details: [
                    'reason' => 'invalid_calendar_event_type',
                    'hint' => 'Run data reconciliation and check /api/health/ready for calendar_event_data_integrity.',
                ],
            );
        }

        if ($throwable instanceof HttpExceptionInterface) {
            return self::make(
                request: $request,
                message: self::safeMessageForStatus($throwable->getStatusCode()),
                errorCode: self::errorCodeForStatus($throwable->getStatusCode()),
                status: $throwable->getStatusCode(),
            );
        }

        return self::make(
            request: $request,
            message: 'An unexpected error occurred.',
            errorCode: 'INTERNAL_SERVER_ERROR',
            status: 500,
            details: self::unexpectedDetails($throwable),
        );
    }

    private static function isCalendarEventTypeIntegrityError(Throwable $throwable): bool
    {
        return $throwable instanceof ValueError
            && str_contains($throwable->getMessage(), 'not a valid backing value for enum App\Domain\CalendarEvent\Enums\EventType');
    }

    /**
     * @return array<string, string|int>
     */
    private static function unexpectedDetails(Throwable $throwable): array
    {
        if (! config('app.debug')) {
            return [];
        }

        return [
            'exception' => $throwable::class,
            'message' => $throwable->getMessage(),
            'file' => $throwable->getFile(),
            'line' => $throwable->getLine(),
        ];
    }

    private static function safeMessageForStatus(int $status): string
    {
        return match ($status) {
            401 => 'Authentication is required for this resource.',
            403 => 'You are not allowed to perform this operation.',
            404 => 'The requested resource was not found.',
            405 => 'The requested method is not allowed for this resource.',
            429 => 'Too many requests.',
            default => 'The request could not be processed.',
        };
    }

    private static function errorCodeForStatus(int $status): string
    {
        return match ($status) {
            401 => 'UNAUTHENTICATED',
            403 => 'FORBIDDEN',
            404 => 'RESOURCE_NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            429 => 'TOO_MANY_REQUESTS',
            default => 'HTTP_ERROR',
        };
    }
}

<?php

namespace App\Application\Services;

use App\Infrastructure\Security\SensitiveDataSanitizer;

final class EventTelemetryPayloadSanitizer
{
    public function __construct(private readonly SensitiveDataSanitizer $sensitiveDataSanitizer)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function payloadForResponse(mixed $payload, bool $includePayload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }

        $sanitized = $this->sanitizeArray($payload);

        if ($includePayload) {
            return $sanitized;
        }

        $summaryKeys = [
            'event_id',
            'calendar_event_id',
            'calendar_account_id',
            'owner_email',
            'provider_event_id',
            'operation',
            'sync_job_id',
        ];
        $summary = [];

        foreach ($summaryKeys as $key) {
            if (array_key_exists($key, $sanitized)) {
                $summary[$key] = $sanitized[$key];
            }
        }

        return $summary;
    }

    /**
     * @param  array<int|string, mixed>  $payload
     * @return array<string, mixed>|object
     */
    public function objectPayload(array $payload): array|object
    {
        return $payload === [] ? (object) [] : $payload;
    }

    /**
     * @param  array<int|string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function sanitizeArray(array $payload): array
    {
        return $this->sensitiveDataSanitizer->maskArray($payload) ?? [];
    }

    public function sanitizeString(mixed $value): ?string
    {
        return is_string($value) ? $this->sensitiveDataSanitizer->sanitizeMessage($value) : null;
    }
}

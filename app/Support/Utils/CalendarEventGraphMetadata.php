<?php

namespace App\Support\Utils;

final class CalendarEventGraphMetadata
{
    public const RESERVED_KEY = '_graph_event';

    /**
     * @return array<string, mixed>
     */
    public static function graphData(?array $metadata): array
    {
        $graphData = $metadata[self::RESERVED_KEY] ?? null;

        if (is_array($graphData)) {
            return $graphData;
        }

        if ($metadata === null) {
            return [];
        }

        $legacyKeys = [
            'description_format',
            'response_requested',
            'allow_new_time_proposals',
            'hide_attendees',
            'importance',
            'sensitivity',
            'show_as',
            'locations',
            'is_online_meeting',
            'online_meeting_provider',
            'online_meeting',
            'recurrence',
            'response_status',
            'organizer',
            'is_organizer',
            'provider_etag',
            'provider_web_link',
            'graph_payload_limited',
            'graph_payload_limited_reason',
            'graph_publication_profile',
        ];

        return array_intersect_key($metadata, array_flip($legacyKeys));
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     * @return array<string, mixed>|null
     */
    public static function publicMetadata(?array $metadata): ?array
    {
        if ($metadata === null) {
            return null;
        }

        $publicMetadata = $metadata;
        unset($publicMetadata[self::RESERVED_KEY]);

        return $publicMetadata === [] ? null : $publicMetadata;
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     * @param  array<string, mixed>  $graphData
     * @return array<string, mixed>|null
     */
    public static function withGraphData(?array $metadata, array $graphData): ?array
    {
        $publicMetadata = self::publicMetadata($metadata) ?? [];
        $existingGraphData = self::graphData($metadata);

        $mergedGraphData = array_replace($existingGraphData, $graphData);
        $mergedGraphData = array_filter(
            $mergedGraphData,
            static fn (mixed $value): bool => $value !== null,
        );

        if ($mergedGraphData === []) {
            return $publicMetadata === [] ? null : $publicMetadata;
        }

        $publicMetadata[self::RESERVED_KEY] = $mergedGraphData;

        return $publicMetadata;
    }

    public static function string(?array $metadata, string $key, ?string $default = null): ?string
    {
        $value = self::graphData($metadata)[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }

    public static function bool(?array $metadata, string $key, ?bool $default = null): ?bool
    {
        $value = self::graphData($metadata)[$key] ?? $default;

        return is_bool($value) ? $value : $default;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function map(?array $metadata, string $key): ?array
    {
        $value = self::graphData($metadata)[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    public static function list(?array $metadata, string $key): ?array
    {
        $value = self::graphData($metadata)[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function toCanonicalFields(?array $metadata, ?array $location = null): array
    {
        $graphData = self::graphData($metadata);
        $locations = self::list($metadata, 'locations');

        if ($locations === null && $location !== null) {
            $locations = [$location];
        }

        return [
            'description_format' => self::string($metadata, 'description_format', 'text'),
            'response_requested' => self::bool($metadata, 'response_requested', true),
            'allow_new_time_proposals' => self::bool($metadata, 'allow_new_time_proposals', true),
            'hide_attendees' => self::bool($metadata, 'hide_attendees', false),
            'importance' => self::string($metadata, 'importance', 'normal'),
            'sensitivity' => self::string($metadata, 'sensitivity', 'normal'),
            'show_as' => self::string($metadata, 'show_as', 'busy'),
            'locations' => $locations,
            'is_online_meeting' => self::bool($metadata, 'is_online_meeting', false),
            'online_meeting_provider' => self::string($metadata, 'online_meeting_provider', 'unknown'),
            'online_meeting' => self::map($metadata, 'online_meeting'),
            'recurrence' => self::map($metadata, 'recurrence'),
            'response_status' => self::map($metadata, 'response_status'),
            'organizer' => self::map($metadata, 'organizer'),
            'is_organizer' => self::bool($metadata, 'is_organizer'),
        ];
    }
}

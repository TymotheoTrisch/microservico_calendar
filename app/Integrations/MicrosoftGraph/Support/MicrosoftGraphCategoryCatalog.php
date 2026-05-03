<?php

namespace App\Integrations\MicrosoftGraph\Support;

use App\Domain\CalendarEvent\Enums\EventType;

class MicrosoftGraphCategoryCatalog
{
    /**
     * @return array<string, array{display_name: string, color: ?string}>
     */
    public function definitions(): array
    {
        $configured = config('services.microsoft_graph.categories', []);

        return [
            EventType::HOME_OFFICE->value => $this->normalizeDefinition(
                $configured[EventType::HOME_OFFICE->value] ?? [
                    'display_name' => 'Home Office',
                    'color' => 'preset9',
                ],
                'Home Office',
            ),
            EventType::HOLIDAY->value => $this->normalizeDefinition(
                $configured[EventType::HOLIDAY->value] ?? [
                    'display_name' => 'Holiday',
                    'color' => 'preset1',
                ],
                'Holiday',
            ),
            EventType::BLACKOUT_PERIOD->value => $this->normalizeDefinition(
                $configured[EventType::BLACKOUT_PERIOD->value] ?? [
                    'display_name' => 'No Home Office / Leave',
                    'color' => 'preset4',
                ],
                'No Home Office / Leave',
            ),
        ];
    }

    /**
     * @return array{display_name: string, color: ?string}|null
     */
    public function definitionForEvent(EventType $eventType, string $sourceSystem): ?array
    {
        if ($sourceSystem === 'calendar_global') {
            $configured = config('services.microsoft_graph.categories', []);

            return $this->normalizeDefinition(
                $configured['calendar_global'] ?? [
                    'display_name' => 'Calendar Global',
                    'color' => 'preset7',
                ],
                'Calendar Global',
            );
        }

        return $this->definitionForEventType($eventType);
    }

    /**
     * @return array{display_name: string, color: ?string}|null
     */
    public function definitionForEventType(EventType $eventType): ?array
    {
        return $this->definitions()[$eventType->value] ?? null;
    }

    /**
     * @return array<int, string>|null
     */
    public function categoriesForEventType(EventType $eventType): ?array
    {
        $definition = $this->definitionForEventType($eventType);

        if ($definition === null) {
            return null;
        }

        return [$definition['display_name']];
    }

    /**
     * @return array<int, string>|null
     */
    public function categoriesForEvent(EventType $eventType, string $sourceSystem): ?array
    {
        $definition = $this->definitionForEvent($eventType, $sourceSystem);

        if ($definition === null) {
            return null;
        }

        return [$definition['display_name']];
    }

    public function eventTypeFromCategories(?array $categories): ?EventType
    {
        if ($categories === null || $categories === []) {
            return null;
        }

        $normalizedCategories = array_values(array_unique(array_filter(
            array_map(
                fn (mixed $category): string => is_string($category) ? $this->normalizeLabel($category) : '',
                $categories,
            ),
            fn (string $category): bool => $category !== '',
        )));

        if ($normalizedCategories === []) {
            return null;
        }

        foreach ($this->definitions() as $eventType => $definition) {
            if (in_array($this->normalizeLabel($definition['display_name']), $normalizedCategories, true)) {
                return EventType::from($eventType);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{display_name: string, color: ?string}
     */
    private function normalizeDefinition(array $definition, string $fallbackDisplayName): array
    {
        $displayName = trim((string) ($definition['display_name'] ?? ''));
        $color = trim((string) ($definition['color'] ?? ''));

        return [
            'display_name' => $displayName !== '' ? $displayName : $fallbackDisplayName,
            'color' => $color !== '' ? $color : null,
        ];
    }

    private function normalizeLabel(string $label): string
    {
        return mb_strtolower(trim($label));
    }
}

<?php

namespace App\Http\Resources;

use App\Application\DTOs\CalendarViewOutput;
use App\Application\DTOs\CanonicalCalendarEvent;
use App\Support\Utils\ApiDateTimeFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/** @mixin CalendarViewOutput */
class CalendarViewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($request->query('projection') === 'calendar') {
            return [
                'starts_at' => $this->startsAt,
                'ends_at' => $this->endsAt,
                'items' => array_map(
                    fn (CanonicalCalendarEvent $event): array => $this->calendarProjection($event),
                    $this->items,
                ),
            ];
        }

        return [
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'items' => CanonicalCalendarEventResource::collection(new Collection($this->items))->resolve($request),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function calendarProjection(CanonicalCalendarEvent $event): array
    {
        /** @var ApiDateTimeFormatter $dateTimeFormatter */
        $dateTimeFormatter = app(ApiDateTimeFormatter::class);

        return [
            'id' => $event->id,
            'calendar_account_id' => $event->calendarAccountId,
            'owner_email' => $event->ownerEmail,
            'source_system' => $event->sourceSystem,
            'title' => $event->title,
            'starts_at' => $dateTimeFormatter->formatForEvent($event->startsAt, $event->timezone),
            'ends_at' => $dateTimeFormatter->formatForEvent($event->endsAt, $event->timezone),
            'timezone' => $event->timezone,
            'is_all_day' => $event->isAllDay,
            'status' => $event->status,
            'show_as' => $event->showAs,
            'location' => $event->location,
            'team_code' => $event->teamCode,
            'team_name' => $event->teamName,
            'sector_code' => $event->sectorCode,
            'sector_name' => $event->sectorName,
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Application\DTOs\CalendarViewOutput;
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
        return [
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'items' => CanonicalCalendarEventResource::collection(new Collection($this->items))->resolve($request),
        ];
    }
}

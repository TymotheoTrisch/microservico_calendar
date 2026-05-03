<?php

namespace App\Integrations\MicrosoftGraph\DTOs;

final readonly class GraphDeltaEventsResponse
{
    /**
     * @param  array<int, GraphEventResponse>  $items
     */
    public function __construct(
        public array $items,
        public ?string $nextToken,
        public ?string $deltaToken,
        public int $rawItemCount = 0,
        public int $hydrationGetCount = 0,
        public int $pageCount = 1,
    ) {
    }
}

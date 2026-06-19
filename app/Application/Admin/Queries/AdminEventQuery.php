<?php

namespace App\Application\Admin\Queries;

final class AdminEventQuery
{
    public function __construct(
        private readonly AdminEventListQuery $list,
        private readonly AdminEventDetailQuery $detail,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginate(array $filters): array
    {
        return $this->list->paginate($filters);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(string $eventId): array
    {
        return $this->detail->detail($eventId);
    }
}

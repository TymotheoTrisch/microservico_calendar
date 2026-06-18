<?php

namespace App\Application\Admin\Support;

use Illuminate\Database\Eloquent\Builder;

final class AdminOperationsPaginator
{
    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @param  callable(TModel): array<string, mixed>  $mapper
     * @return array<string, mixed>
     */
    public function paginate(Builder $query, array $filters, callable $mapper): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $total = (clone $query)->count();

        return [
            'items' => $query
                ->forPage($page, $perPage)
                ->get()
                ->map($mapper)
                ->values()
                ->all(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $perPage)),
            ],
        ];
    }
}

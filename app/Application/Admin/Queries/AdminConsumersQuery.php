<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Support\AdminOperationsPaginator;
use App\Application\Admin\Support\AdminSchemaInspector;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Database\Eloquent\Builder;

final class AdminConsumersQuery
{
    public function __construct(
        private readonly AdminSchemaInspector $schema,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
        private readonly AdminOperationsPaginator $paginator,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        if (! $this->schema->hasTable('api_consumers')) {
            return ['items' => []];
        }

        $query = ApiConsumerModel::with(['scopes', 'operations', 'grants']);

        foreach (['consumer_id', 'source_system'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['status'] ?? '') !== '') {
            $query->where('enabled', $filters['status'] === 'enabled');
        }

        if (($filters['access_mode'] ?? '') === 'all_accounts') {
            $query->where('allow_all_accounts', true);
        } elseif (($filters['access_mode'] ?? '') === 'grants') {
            $query->where('allow_all_accounts', false);
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(consumer_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(display_name) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(entra_app_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(source_system) like ?', ['%'.$search.'%']);
            });
        }

        return $this->paginator->paginate($query->orderBy('consumer_id'), $filters, fn (ApiConsumerModel $consumer): array => [
            'id' => $consumer->getAttribute('id'),
            'consumer_id' => $consumer->getAttribute('consumer_id'),
            'display_name' => $consumer->getAttribute('display_name'),
            'entra_app_id' => $consumer->getAttribute('entra_app_id'),
            'source_system' => $consumer->getAttribute('source_system'),
            'enabled' => (bool) $consumer->getAttribute('enabled'),
            'allow_all_accounts' => (bool) $consumer->getAttribute('allow_all_accounts'),
            'description' => $consumer->getAttribute('description'),
            'disabled_at' => $this->formatDate($consumer->getAttribute('disabled_at')),
            'scopes' => $consumer->scopes->pluck('scope')->values()->all(),
            'operations' => $consumer->operations->pluck('operation')->values()->all(),
            'grants' => $consumer->grants
                ->map(fn ($grant): array => [
                    'grant_type' => $grant->getAttribute('grant_type'),
                    'grant_value' => $grant->getAttribute('grant_value'),
                ])
                ->values()
                ->all(),
        ]);
    }

    private function formatDate(mixed $value): ?string
    {
        return $this->dateTimeFormatter->format($value);
    }
}

<?php

namespace App\Application\Admin\Queries;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\Support\AdminOperationsPaginator;
use App\Application\Admin\Support\AdminSchemaInspector;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Infrastructure\Persistence\Models\SyncCheckpointModel;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Exceptions\SyncJobNotFoundException;
use App\Support\Utils\OperationalDateTimeFormatter;
use App\Infrastructure\Security\SensitiveDataSanitizer;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AdminIntegrationErrorsQuery extends AdminOperationsQuerySupport
{
    public function list(array $filters): array
    {
        $query = IntegrationErrorModel::query();
        $this->applyOperationalEntityScope($query);

        foreach (['provider', 'operation_type', 'entity_type', 'entity_id', 'source_system', 'error_code'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (array_key_exists('retryable', $filters)) {
            $query->where('retryable', (bool) $filters['retryable']);
        }

        if (($filters['status'] ?? '') === 'open') {
            $query->whereNull('resolved_at');
        } elseif (($filters['status'] ?? '') === 'resolved') {
            $query->whereNotNull('resolved_at');
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(cast(id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(operation_type) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(entity_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_message) like ?', ['%'.$search.'%']);
            });
        }

        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $total = (clone $query)->count();
        $errors = $query->select([
            'id',
            'provider',
            'operation_type',
            'entity_type',
            'entity_id',
            'source_system',
            'error_code',
            'error_message',
            'retryable',
            'occurred_at',
            'resolved_at',
            'created_at',
        ])
            ->orderByDesc('occurred_at')
            ->orderByDesc('created_at')
            ->forPage($page, $perPage)
            ->get();
        $accounts = $this->accountsForIntegrationErrors($errors);

        return [
            'items' => $errors->map(fn (IntegrationErrorModel $error): array => [
                'id' => $error->getAttribute('id'),
                'provider' => $error->getAttribute('provider'),
                'operation_type' => $error->getAttribute('operation_type'),
                'entity_type' => $error->getAttribute('entity_type'),
                'entity_id' => $error->getAttribute('entity_id'),
                'source_system' => $error->getAttribute('source_system'),
                'error_code' => $error->getAttribute('error_code'),
                'error_message' => $this->sanitizer->sanitizeMessage($error->getAttribute('error_message')),
                'retryable' => (bool) $error->getAttribute('retryable'),
                'occurred_at' => $this->formatDate($error->getAttribute('occurred_at')),
                'resolved_at' => $this->formatDate($error->getAttribute('resolved_at')),
                'related_account' => $this->mapRelatedAccount($accounts[(string) $error->getAttribute('id')] ?? null),
            ])->values()->all(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $perPage)),
            ],
        ];
    }
}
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

final class AdminAuditQuery extends AdminOperationsQuerySupport
{
    public function logs(array $filters): array
    {
        $query = AuditLogModel::query();
        $this->applyOperationalEntityScope($query);

        foreach (['request_id', 'correlation_id', 'source_system', 'operation_type', 'entity_type', 'entity_id', 'provider', 'status'] as $field) {
            if (($filters[$field] ?? null) !== null && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['duration_status'] ?? '') === 'measured') {
            $query->whereNotNull('duration_ms');
        } elseif (($filters['duration_status'] ?? '') === 'not_measured') {
            $query->whereNull('duration_ms');
        }

        if (($filters['search'] ?? '') !== '') {
            $search = mb_strtolower((string) $filters['search']);
            $query->where(function (Builder $query) use ($search): void {
                $query->whereRaw('lower(cast(id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(cast(request_id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(cast(correlation_id as text)) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(operation_type) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(entity_type) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(entity_id) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_code) like ?', ['%'.$search.'%'])
                    ->orWhereRaw('lower(error_message) like ?', ['%'.$search.'%']);
            });
        }

        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $total = (clone $query)->count();
        $logs = $query->select([
            'id',
            'request_id',
            'correlation_id',
            'source_system',
            'operation_type',
            'entity_type',
            'entity_id',
            'provider',
            'status',
            'duration_ms',
            'error_code',
            'error_message',
            'created_at',
        ])
            ->orderByDesc('created_at')
            ->forPage($page, $perPage)
            ->get();

        return [
            'items' => $logs
                ->map(fn (AuditLogModel $log): array => $this->mapAuditLog($log))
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

    /**
     * @return array<string, mixed>|null
     */
    public function log(string $auditLogId): ?array
    {
        $query = AuditLogModel::query();
        $this->applyOperationalEntityScope($query);

        $log = $query->find($auditLogId);

        return $log instanceof AuditLogModel ? $this->mapAuditLog($log, true) : null;
    }
}

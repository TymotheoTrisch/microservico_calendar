<?php

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\AuditLogRepositoryInterface;
use App\Domain\Shared\Entities\AuditLog;
use App\Infrastructure\Persistence\Models\AuditLogModel;

class EloquentAuditLogRepository implements AuditLogRepositoryInterface
{
    public function create(AuditLog $auditLog): void
    {
        $model = new AuditLogModel();
        $model->id = $auditLog->id;
        $model->request_id = $auditLog->requestId;
        $model->correlation_id = $auditLog->correlationId;
        $model->source_system = $auditLog->sourceSystem;
        $model->operation_type = $auditLog->operationType;
        $model->entity_type = $auditLog->entityType;
        $model->entity_id = $auditLog->entityId;
        $model->provider = $auditLog->provider;
        $model->status = $auditLog->status;
        $model->duration_ms = $auditLog->durationMs;
        $model->error_code = $auditLog->errorCode;
        $model->error_message = $auditLog->errorMessage;
        $model->metadata = $auditLog->metadata;
        $model->created_at = $auditLog->createdAt;
        $model->save();
    }
}

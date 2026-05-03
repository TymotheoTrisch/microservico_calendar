<?php

namespace App\Infrastructure\Persistence\Repositories;

use App\Application\Contracts\IntegrationErrorRepositoryInterface;
use App\Domain\Shared\Entities\IntegrationError;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;

class EloquentIntegrationErrorRepository implements IntegrationErrorRepositoryInterface
{
    public function create(IntegrationError $integrationError): void
    {
        $model = new IntegrationErrorModel();
        $model->id = $integrationError->id;
        $model->provider = $integrationError->provider;
        $model->operation_type = $integrationError->operationType;
        $model->entity_type = $integrationError->entityType;
        $model->entity_id = $integrationError->entityId;
        $model->source_system = $integrationError->sourceSystem;
        $model->error_code = $integrationError->errorCode;
        $model->error_message = $integrationError->errorMessage;
        $model->payload = $integrationError->payload;
        $model->retryable = $integrationError->retryable;
        $model->occurred_at = $integrationError->occurredAt;
        $model->resolved_at = $integrationError->resolvedAt;
        $model->created_at = $integrationError->createdAt;
        $model->updated_at = $integrationError->updatedAt;
        $model->save();
    }
}

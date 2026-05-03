<?php

namespace App\Application\Contracts;

use App\Domain\Shared\Entities\AuditLog;

interface AuditLogRepositoryInterface
{
    public function create(AuditLog $auditLog): void;
}

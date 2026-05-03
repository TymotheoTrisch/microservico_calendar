<?php

namespace App\Application\Contracts;

use App\Domain\Shared\Entities\IntegrationError;

interface IntegrationErrorRepositoryInterface
{
    public function create(IntegrationError $integrationError): void;
}

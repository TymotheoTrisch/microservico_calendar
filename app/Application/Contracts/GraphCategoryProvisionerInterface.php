<?php

namespace App\Application\Contracts;

use App\Integrations\MicrosoftGraph\DTOs\GraphEnsureCategoryRequest;

interface GraphCategoryProvisionerInterface
{
    public function ensureCategoryExists(GraphEnsureCategoryRequest $request): void;
}

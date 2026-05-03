<?php

namespace App\Integrations\MicrosoftGraph\DTOs;

final readonly class GraphEnsureCategoryRequest
{
    public function __construct(
        public string $userId,
        public string $displayName,
        public ?string $color,
        public string $sourceSystem,
    ) {
    }
}

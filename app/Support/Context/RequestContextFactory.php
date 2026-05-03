<?php

namespace App\Support\Context;

use Illuminate\Support\Str;

class RequestContextFactory
{
    public function make(?string $requestId, ?string $correlationId): RequestContext
    {
        return new RequestContext(
            requestId: $this->resolveIdentifier($requestId),
            correlationId: $this->resolveIdentifier($correlationId),
        );
    }

    private function resolveIdentifier(?string $value): string
    {
        $value = trim((string) $value);

        if (Str::isUuid($value)) {
            return $value;
        }

        return (string) Str::uuid();
    }
}

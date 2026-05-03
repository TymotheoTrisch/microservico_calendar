<?php

namespace App\Support\Context;

use Illuminate\Support\Str;

class RequestContextStore
{
    private ?RequestContext $context = null;

    public function set(RequestContext $context): void
    {
        $this->context = $context;
    }

    public function setSourceSystem(string $sourceSystem): void
    {
        $this->context = $this->context()->withSourceSystem($sourceSystem);
    }

    public function context(): RequestContext
    {
        if ($this->context === null) {
            $this->context = new RequestContext(
                requestId: (string) Str::uuid(),
                correlationId: (string) Str::uuid(),
            );
        }

        return $this->context;
    }
}

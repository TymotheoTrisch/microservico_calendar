<?php

namespace App\Support\Context;

final readonly class RequestContext
{
    public function __construct(
        public string $requestId,
        public string $correlationId,
        public string $sourceSystem = 'unknown',
    ) {
    }

    public function withSourceSystem(string $sourceSystem): self
    {
        return new self(
            requestId: $this->requestId,
            correlationId: $this->correlationId,
            sourceSystem: $sourceSystem,
        );
    }

    /**
     * @return array{request_id: string, correlation_id: string, source_system: string}
     */
    public function toLogContext(): array
    {
        return [
            'request_id' => $this->requestId,
            'correlation_id' => $this->correlationId,
            'source_system' => $this->sourceSystem,
        ];
    }
}

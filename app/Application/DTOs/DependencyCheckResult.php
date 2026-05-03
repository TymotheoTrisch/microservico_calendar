<?php

namespace App\Application\DTOs;

final readonly class DependencyCheckResult
{
    public function __construct(
        public string $dependency,
        public string $status,
        public ?string $message = null,
    ) {
    }

    public function isUp(): bool
    {
        return $this->status === 'up';
    }

    /**
     * @return array{status: string, message: ?string}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'message' => $this->message,
        ];
    }

    /**
     * @return array{dependency: string, status: string, message: ?string}
     */
    public function toErrorArray(): array
    {
        return [
            'dependency' => $this->dependency,
            'status' => $this->status,
            'message' => $this->message,
        ];
    }
}

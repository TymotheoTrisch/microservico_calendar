<?php

namespace App\Application\DTOs;

final readonly class ReadinessCheckResult
{
    /**
     * @param  array<int, DependencyCheckResult>  $checks
     */
    public function __construct(
        public array $checks,
    ) {
    }

    public function isReady(): bool
    {
        foreach ($this->checks as $check) {
            if (! $check->isUp()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, array{status: string, message: ?string}>
     */
    public function toArray(): array
    {
        $checks = [];

        foreach ($this->checks as $check) {
            $checks[$check->dependency] = $check->toArray();
        }

        return $checks;
    }

    /**
     * @return array<int, array{dependency: string, status: string, message: ?string}>
     */
    public function failures(): array
    {
        $failures = [];

        foreach ($this->checks as $check) {
            if (! $check->isUp()) {
                $failures[] = $check->toErrorArray();
            }
        }

        return $failures;
    }
}

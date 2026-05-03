<?php

namespace App\Application\DTOs;

final readonly class ConsumerResourcePolicy
{
    /**
     * @param  array<int, string>  $allowedOwnerEmails
     * @param  array<int, string>  $allowedTeamCodes
     * @param  array<int, string>  $allowedSectorCodes
     * @param  array<int, string>  $allowedEventSources
     * @param  array<int, string>  $allowedOperations
     */
    public function __construct(
        public bool $allowAllAccounts = true,
        public array $allowedOwnerEmails = [],
        public array $allowedTeamCodes = [],
        public array $allowedSectorCodes = [],
        public array $allowedEventSources = [],
        public array $allowedOperations = [],
    ) {
    }

    public function operationAllowed(string $operation): bool
    {
        return $this->allowedOperations === [] || in_array($operation, $this->allowedOperations, true);
    }
}

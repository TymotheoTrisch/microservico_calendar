<?php

namespace App\Application\DTOs;

final readonly class EntraGroupMember
{
    public function __construct(
        public string $id,
        public ?string $mail,
        public ?string $userPrincipalName,
        public ?string $displayName = null,
    ) {
    }

    public function email(): ?string
    {
        $email = mb_strtolower(trim((string) ($this->mail ?: $this->userPrincipalName)));

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }
}

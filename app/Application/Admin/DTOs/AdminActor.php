<?php

namespace App\Application\Admin\DTOs;

final readonly class AdminActor
{
    /**
     * @param  array<int, string>  $roles
     * @param  array<int, string>  $permissions
     */
    public function __construct(
        public string $id,
        public string $email,
        public string $name,
        public array $roles,
        public array $permissions,
    ) {
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /**
     * @return array{id: string, email: string, name: string, roles: array<int, string>, permissions: array<int, string>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'name' => $this->name,
            'roles' => $this->roles,
            'permissions' => $this->permissions,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Auth;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** @param list<string> $roles */
    public function __construct(
        public readonly string $id,
        public ?string $email,
        private string $password,
        private array $roles,
        public ?string $playerId,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->id;
    }

    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /** @return list<string> */
    public function storedRoles(): array
    {
        return $this->roles;
    }

    public function isAdmin(): bool
    {
        return \in_array('ROLE_ADMIN', $this->roles, true);
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hash): void
    {
        $this->password = $hash;
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): void
    {
        $this->roles = $roles;
    }

    public function __serialize(): array
    {
        // Session stores a hash of the password, not the hash itself (Symfony 7.3+ convention).
        return [
            'id' => $this->id,
            'email' => $this->email,
            'password' => hash('crc32c', $this->password),
            'roles' => $this->roles,
            'playerId' => $this->playerId,
        ];
    }

    /** @param array{id: string, email: ?string, password: string, roles: list<string>, playerId: ?string} $data */
    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->email = $data['email'];
        $this->password = $data['password'];
        $this->roles = $data['roles'];
        $this->playerId = $data['playerId'];
    }
}

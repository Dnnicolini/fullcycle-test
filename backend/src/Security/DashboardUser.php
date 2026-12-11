<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class DashboardUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** @param non-empty-string $username */
    public function __construct(
        private string $username,
        #[\SensitiveParameter] private string $passwordHash,
        private bool $canRead,
        private bool $canManageOrders = false,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->username;
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function getRoles(): array
    {
        if (!$this->canRead) {
            return [];
        }

        return $this->canManageOrders
            ? ['ROLE_DASHBOARD_READER', 'ROLE_DASHBOARD_ORDER_MANAGER']
            : ['ROLE_DASHBOARD_READER'];
    }

    #[\Deprecated(since: 'symfony/security-core 7.3')]
    public function eraseCredentials(): void
    {
    }

    /** @return array{username: non-empty-string, fingerprint: string, canRead: bool, canManageOrders: bool} */
    public function __serialize(): array
    {
        return [
            'username' => $this->username,
            // Symfony compares the fingerprint with the current hash when refreshing a session.
            'fingerprint' => hash('crc32c', $this->passwordHash),
            'canRead' => $this->canRead,
            'canManageOrders' => $this->canManageOrders,
        ];
    }

    /** @param array{username: non-empty-string, fingerprint: string, canRead: bool, canManageOrders?: bool} $data */
    public function __unserialize(array $data): void
    {
        $this->username = $data['username'];
        $this->passwordHash = $data['fingerprint'];
        $this->canRead = $data['canRead'];
        $this->canManageOrders = $data['canManageOrders'] ?? false;
    }
}

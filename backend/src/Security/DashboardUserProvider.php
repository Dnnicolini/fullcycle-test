<?php

declare(strict_types=1);

namespace App\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** @implements UserProviderInterface<DashboardUser> */
final readonly class DashboardUserProvider implements UserProviderInterface
{
    public function __construct(private Connection $database)
    {
    }

    public function loadUserByIdentifier(string $identifier): DashboardUser
    {
        /** @var array{username: non-empty-string, password_hash: string, can_read: bool, can_manage_orders: bool}|false $row */
        $row = $this->database->fetchAssociative(
            'SELECT username, password_hash, can_read, can_manage_orders FROM dashboard_users WHERE username_key = ? AND enabled',
            [strtolower($identifier)],
        );

        if ($row === false) {
            $exception = new UserNotFoundException('Usuário do painel indisponível.');
            $exception->setUserIdentifier($identifier);
            throw $exception;
        }

        return new DashboardUser($row['username'], $row['password_hash'], $row['can_read'], $row['can_manage_orders']);
    }

    public function refreshUser(UserInterface $user): DashboardUser
    {
        if (!$this->supportsClass($user::class)) {
            throw new UnsupportedUserException();
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        // An older session is refreshed once so Symfony can invalidate its previous user type.
        return $class === DashboardUser::class || $class === InMemoryUser::class;
    }
}

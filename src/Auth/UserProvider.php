<?php

declare(strict_types=1);

namespace App\Auth;

use App\Doc\DocumentStore;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Login identifier = e-mail, a player's nickname (case-insensitive), or the internal user id
 * (used by session refresh and remember-me).
 *
 * @implements UserProviderInterface<User>
 */
final readonly class UserProvider implements UserProviderInterface, PasswordUpgraderInterface
{
    public function __construct(private UserRepository $users, private DocumentStore $docs)
    {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $identifier = trim($identifier);
        $user = str_starts_with($identifier, 'u_') ? $this->users->find($identifier) : null;
        $user ??= str_contains($identifier, '@') ? $this->users->findByEmail($identifier) : null;
        if (null === $user && '' !== $identifier) {
            foreach ($this->docs->all('players') as $id => $p) {
                if (mb_strtolower((string) ($p['nick'] ?? '')) === mb_strtolower($identifier)) {
                    $user = $this->users->findByPlayer((string) $id);
                    break;
                }
            }
        }

        return $user ?? throw new UserNotFoundException();
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException();
        }

        return $this->users->find($user->id) ?? throw new UserNotFoundException();
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class;
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if ($user instanceof User) {
            $user->setPassword($newHashedPassword);
            $this->users->save($user);
        }
    }
}

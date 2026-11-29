<?php

declare(strict_types=1);

namespace App\Command;

use App\Auth\User;
use App\Auth\UserRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Bootstrap or promote a league admin. Run interactively on the box so the password never
 * touches shell history:  docker compose exec web bin/console app:user:create-admin you@example.com
 * With --player=<id> the account is linked to that player profile.
 */
#[AsCommand('app:user:create-admin', 'Create a league admin (or grant/revoke admin on an existing account)')]
final readonly class CreateAdminCommand
{
    public function __construct(private UserRepository $users, private UserPasswordHasherInterface $hasher)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('E-mail of the admin account')] string $email,
        #[Option('Link the account to this player id')] ?string $player = null,
        #[Option('Remove the admin role instead')] bool $revoke = false,
        #[Option('Read the password from the first line of STDIN (also resets it on an existing account)', name: 'password-stdin')] bool $passwordStdin = false,
    ): int {
        $user = $this->users->findByEmail($email);
        if ($revoke) {
            if (null === $user) {
                $io->error('No such account.');

                return 1;
            }
            $user->setRoles(array_values(array_diff($user->storedRoles(), ['ROLE_ADMIN'])));
            $this->users->save($user);
            $io->success("Admin role removed from {$email}.");

            return 0;
        }
        $pw = null;
        if ($passwordStdin) {
            $pw = rtrim((string) fgets(\STDIN), "\r\n");
            if (mb_strlen($pw) < 8) {
                $io->error('Password must have at least 8 characters.');

                return 1;
            }
        }
        if (null === $user && null === $pw) {
            $pw = (string) $io->askHidden('Password (min 8 chars)', static function (?string $v): string {
                if (null === $v || mb_strlen($v) < 8) {
                    throw new \RuntimeException('At least 8 characters.');
                }

                return $v;
            });
        }
        $user ??= new User(UserRepository::newId(), trim($email), '', [], null);
        if (null !== $pw) {
            $user->setPassword($this->hasher->hashPassword($user, $pw));
        }
        $user->setRoles(array_values(array_unique([...$user->storedRoles(), 'ROLE_ADMIN'])));
        if (null !== $player) {
            $user->playerId = $player;
        }
        $this->users->save($user);
        $io->success("{$email} is an admin.");

        return 0;
    }
}

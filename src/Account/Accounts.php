<?php

declare(strict_types=1);

namespace App\Account;

use App\Auth\ClaimTokens;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Doc\AccessDenied;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Creating accounts and changing their credentials, with the e-mail/password rules in one place. */
final readonly class Accounts
{
    public function __construct(
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private ClaimTokens $tokens,
    ) {
    }

    public function create(string $email, string $password, ?string $playerId): User
    {
        $user = new User(UserRepository::newId(), $this->email($email, null), '', [], $playerId);

        return $this->setCredentials($user, $email, $password);
    }

    public function setCredentials(User $user, string $email, string $password): User
    {
        if (mb_strlen($password) < 8) {
            throw new AccessDenied('Heslo musí mít aspoň 8 znaků.');
        }
        $user->email = $this->email($email, $user->id);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->users->save($user);
        $this->revokeLinks($user);

        return $user;
    }

    /** New credentials retire every unused reset/claim link of the account — a second mail can't be used later. */
    public function revokeLinks(User $user): void
    {
        $this->tokens->revokeForUser($user->id);
        if (null !== $user->playerId) {
            $this->tokens->revokeForPlayer($user->playerId);
        }
    }

    /** The account of a removed player can no longer sign in (spec: the login is disabled). */
    public function removeForPlayer(string $playerId): void
    {
        $user = $this->users->findByPlayer($playerId);
        $this->tokens->revokeForPlayer($playerId);
        if (null === $user) {
            return;
        }
        $this->tokens->revokeForUser($user->id);
        if ($user->isAdmin()) {
            $this->users->unlinkPlayer($playerId); // an admin keeps the admin login
        } else {
            $this->users->delete($user->id);
        }
    }

    private function email(string $email, ?string $exceptUserId): string
    {
        $email = trim($email);
        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
            throw new AccessDenied('Zadej platný e-mail.');
        }
        if ($this->users->emailTaken($email, $exceptUserId)) {
            throw new AccessDenied('Tento e-mail nejde použít. Pokud už v lize účet máš, přihlas se nebo si obnov heslo.');
        }

        return $email;
    }
}

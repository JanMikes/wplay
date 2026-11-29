<?php

declare(strict_types=1);

namespace App\Account;

use App\Auth\Actor;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Doc\AccessDenied;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class ChangePasswordHandler
{
    public function __construct(
        private Actor $actor,
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private Accounts $accounts,
    ) {
    }

    public function __invoke(ChangePassword $c): User
    {
        $user = $this->users->find($this->actor->requireUser()->id) ?? throw new AccessDenied('Účet už neexistuje.');
        if (!$this->hasher->isPasswordValid($user, $c->currentPassword)) {
            throw new AccessDenied('Současné heslo nesouhlasí.');
        }
        if (mb_strlen($c->newPassword) < 8) {
            throw new AccessDenied('Nové heslo musí mít aspoň 8 znaků.');
        }
        // a new hash also invalidates remember-me cookies of other devices (signed with the password)
        $user->setPassword($this->hasher->hashPassword($user, $c->newPassword));
        $this->users->save($user);
        $this->accounts->revokeLinks($user);

        return $user;
    }
}

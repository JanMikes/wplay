<?php

declare(strict_types=1);

namespace App\Account;

use App\Auth\ClaimTokens;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class ClaimProfileHandler
{
    public function __construct(
        private DocumentStore $docs,
        private ClaimTokens $tokens,
        private UserRepository $users,
        private Accounts $accounts,
    ) {
    }

    public function __invoke(ClaimProfile $c): User
    {
        $target = $this->tokens->peek($c->token) ?? throw new AccessDenied('Odkaz je neplatný nebo už vypršel.');
        if (null !== $target['userId']) {
            // password reset of an existing account (with or without a player)
            $user = $this->users->find($target['userId']) ?? throw new AccessDenied('Účet už neexistuje.');
            $this->accounts->setCredentials($user, $c->email, $c->password);
        } else {
            $playerId = (string) $target['playerId'];
            $player = $this->docs->get('players', $playerId) ?? throw new AccessDenied('Hráč už neexistuje.');
            $user = $this->users->findByPlayer($playerId);
            $user = null === $user
                ? $this->accounts->create($c->email, $c->password, $playerId)
                : $this->accounts->setCredentials($user, $c->email, $c->password);
            if (($player['uid'] ?? null) !== $user->id) {
                $this->docs->put('players', $playerId, ['uid' => $user->id] + $player);
            }
        }
        $this->tokens->consume($c->token);

        return $user;
    }
}

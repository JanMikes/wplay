<?php

declare(strict_types=1);

namespace App\Account;

use App\Auth\User;
use App\Bus\EventBus;
use App\Doc\DocumentStore;
use App\Doc\Ids;
use App\Player\PlayerRules;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class RegisterPlayerHandler
{
    public function __construct(
        private DocumentStore $docs,
        private PlayerRules $rules,
        private Accounts $accounts,
        private EventBus $events,
    ) {
    }

    public function __invoke(RegisterPlayer $c): User
    {
        $nick = $this->rules->nick($c->nick, null);
        $avatar = $this->rules->avatar($c->avatar);
        $playerId = Ids::new('p', $this->docs, 'players');
        $user = $this->accounts->create($c->email, $c->password, $playerId);
        // spec deviation (docs/SPEC.md): self-registered players wait for an admin
        $this->docs->put('players', $playerId, [
            'id' => $playerId, 'nick' => $nick, 'avatar' => $avatar, 'uid' => $user->id, 'hidden' => true, 'pending' => true,
        ]);
        $this->events->record(new PlayerRegistered($playerId, $nick));

        return $user;
    }
}

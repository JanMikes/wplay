<?php

declare(strict_types=1);

namespace App\Player;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class UpdatePlayerProfileHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
        private PlayerRules $rules,
    ) {
    }

    public function __invoke(UpdatePlayerProfile $c): null
    {
        if (!$this->actor->isAdmin() && ($this->actor->requireApprovedPlayer()['id'] ?? null) !== $c->playerId) {
            throw new AccessDenied('Upravit můžeš jen svůj profil.');
        }
        $player = $this->rules->get($c->playerId);
        $player['nick'] = $this->rules->nick($c->nick, $c->playerId);
        $player['avatar'] = $this->rules->avatar($c->avatar);
        $this->docs->put('players', $c->playerId, $player);

        return null;
    }
}

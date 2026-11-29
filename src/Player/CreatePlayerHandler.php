<?php

declare(strict_types=1);

namespace App\Player;

use App\Auth\Actor;
use App\Doc\DocumentStore;
use App\Doc\Ids;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class CreatePlayerHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
        private PlayerRules $rules,
    ) {
    }

    /** @return array{id: string} */
    public function __invoke(CreatePlayer $c): array
    {
        $this->actor->requireAdmin();
        $id = Ids::new('p', $this->docs, 'players');
        $this->docs->put('players', $id, ['id' => $id, 'nick' => $this->rules->nick($c->nick, null), 'avatar' => $this->rules->avatar($c->avatar)]);

        return ['id' => $id];
    }
}

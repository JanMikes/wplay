<?php

declare(strict_types=1);

namespace App\Game;

use App\Auth\Actor;
use App\Doc\DocumentStore;
use App\Doc\Ids;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class SaveGameHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
        private ProposalPromoter $promoter,
    ) {
    }

    /** @return array{id: string} */
    public function __invoke(SaveGame $c): array
    {
        $this->actor->requireAdmin();
        $existing = null === $c->gameId ? null : $this->docs->get('games', $c->gameId);
        $id = $c->gameId ?? Ids::new('g', $this->docs, 'games');
        $this->docs->put('games', $id, [
            'name' => $c->name, 'bonus' => $c->bonus, 'rules' => $c->rules, 'novinka' => $c->novinka,
            'order' => $existing['order'] ?? $this->promoter->nextOrder(),
        ] + ($existing ?? []) + ['id' => $id]);

        return ['id' => $id];
    }
}

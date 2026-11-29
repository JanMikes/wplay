<?php

declare(strict_types=1);

namespace App\Player;

use App\Auth\Actor;
use App\Doc\DocumentStore;
use App\Game\ProposalPromoter;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class ApprovePlayerHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
        private PlayerRules $rules,
        private ProposalPromoter $promoter,
    ) {
    }

    public function __invoke(ApprovePlayer $c): null
    {
        $this->actor->requireAdmin();
        $player = $this->rules->get($c->playerId);
        unset($player['pending']);
        $player['hidden'] = false;
        $this->docs->put('players', $c->playerId, $player);
        $this->promoter->promote();

        return null;
    }
}

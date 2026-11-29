<?php

declare(strict_types=1);

namespace App\Player;

use App\Auth\Actor;
use App\Account\Accounts;
use App\Doc\DocumentStore;
use App\Game\ProposalPromoter;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class DeletePlayerHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
        private PlayerRules $rules,
        private Accounts $accounts,
        private ProposalPromoter $promoter,
    ) {
    }

    public function __invoke(DeletePlayer $c): null
    {
        $this->actor->requireAdmin();
        // spec "Datový model": a deleted player is only hidden, so the result history stays
        $player = $this->rules->get($c->playerId);
        unset($player['uid'], $player['pending']);
        $player['hidden'] = true;
        $this->docs->put('players', $c->playerId, $player);
        $this->accounts->removeForPlayer($c->playerId);
        $this->promoter->promote();

        return null;
    }
}

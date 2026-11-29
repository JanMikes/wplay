<?php

declare(strict_types=1);

namespace App\Game;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use App\Doc\JsonObject;
use App\Doc\DocumentStore;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class CastVoteHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
        private ProposalPromoter $promoter,
    ) {
    }

    public function __invoke(CastVote $c): null
    {
        $me = $this->actor->requireApprovedPlayer();
        $game = $this->docs->get('games', $c->gameId);
        if (null === $this->docs->get('proposals', $c->gameId) && (null === $game || empty($game['novinka']))) {
            throw new AccessDenied('O této hře se nehlasuje.');
        }
        $pid = (string) $me['id'];
        $votes = JsonObject::toArray($this->docs->get('votes', $pid)['v'] ?? []);
        if (($votes[$c->gameId] ?? null) === $c->value) {
            unset($votes[$c->gameId]);
        } else {
            $votes[$c->gameId] = $c->value;
        }
        $this->docs->put('votes', $pid, ['pid' => $pid, 'v' => JsonObject::obj($votes)]);
        $this->promoter->promote();

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Game;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class DeleteProposalHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
    ) {
    }

    public function __invoke(DeleteProposal $c): null
    {
        $user = $this->actor->requireUser();
        $existing = $this->docs->get('proposals', $c->proposalId) ?? throw new AccessDenied('Návrh nenalezen.');
        if (($existing['uid'] ?? null) !== $user->id && !$this->actor->isAdmin()) {
            throw new AccessDenied('Tohle není tvůj návrh.');
        }
        $this->docs->delete('proposals', $c->proposalId);

        return null;
    }
}

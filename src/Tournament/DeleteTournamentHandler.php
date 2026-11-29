<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Auth\Actor;
use App\Doc\DocumentStore;
use App\Doc\LeagueSettings;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class DeleteTournamentHandler
{
    public function __construct(
        private Tournaments $tournaments,
        private DocumentStore $docs,
        private Actor $actor,
        private LeagueSettings $settings,
    ) {
    }

    public function __invoke(DeleteTournament $c): null
    {
        $this->actor->requireAdmin();
        $this->tournaments->get($c->tournamentId);
        if ($this->settings->liveId() === $c->tournamentId) {
            $this->settings->update(['liveId' => '']);
        }
        $this->docs->delete('tournaments', $c->tournamentId);

        return null;
    }
}

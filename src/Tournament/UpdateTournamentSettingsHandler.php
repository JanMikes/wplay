<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Auth\Actor;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class UpdateTournamentSettingsHandler
{
    public function __construct(
        private Tournaments $tournaments,
        private Actor $actor,
    ) {
    }

    public function __invoke(UpdateTournamentSettings $c): null
    {
        $this->actor->requireAdmin();
        Dates::assertValid($c->date);
        $this->tournaments->save([
            'name' => $c->name, 'date' => $c->date, 'levelMin' => $c->levelMin, 'blinds' => $c->blinds,
            'league' => $c->league, 'tiebreakBonus' => $c->tiebreakBonus, 'buyIn' => $c->buyIn, 'payout' => $c->payout,
        ] + $this->tournaments->get($c->tournamentId));

        return null;
    }
}

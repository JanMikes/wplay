<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Auth\Actor;
use App\Doc\JsonObject;
use App\Doc\LeagueSettings;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class FinishTournamentHandler
{
    public function __construct(
        private Tournaments $tournaments,
        private Actor $actor,
        private LeagueSettings $settings,
    ) {
    }

    public function __invoke(FinishTournament $c): null
    {
        $this->actor->requireAdmin();
        $t = $this->tournaments->get($c->tournamentId);
        $t['status'] = 'done';
        $t['live'] = ['running' => false, 'timeout' => null] + JsonObject::toArray($t['live'] ?? []);
        $this->tournaments->save($t);
        if ($this->settings->liveId() === $c->tournamentId) {
            $this->settings->update(['liveId' => '']);
        }

        return null;
    }
}

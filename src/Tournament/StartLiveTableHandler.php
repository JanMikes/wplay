<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use App\Doc\LeagueSettings;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class StartLiveTableHandler
{
    public function __construct(
        private Tournaments $tournaments,
        private Actor $actor,
        private LeagueSettings $settings,
    ) {
    }

    public function __invoke(StartLiveTable $c): null
    {
        $this->actor->requireAdmin();
        $t = $this->tournaments->get($c->tournamentId);
        if ('done' === ($t['status'] ?? null)) {
            throw new AccessDenied('Dohraný turnaj už nejde zahájit.');
        }
        // spec "Turnaje": the tournament that was live before goes back to planned
        $previous = $this->settings->liveId();
        if ('' !== $previous && $previous !== $c->tournamentId && $this->tournaments->exists($previous)) {
            $this->tournaments->save(['status' => 'planned'] + $this->tournaments->get($previous));
        }
        $t['status'] = 'live';
        $t['live'] = [
            'gameIndex' => 0, 'level' => 0, 'running' => false, 'remaining' => LiveClock::state($t, 0)['duration'],
            'times' => new \stdClass(), 'timeout' => null,
        ];
        $this->tournaments->save($t);
        $this->settings->update(['liveId' => $c->tournamentId]);

        return null;
    }
}

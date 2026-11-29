<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class LiveTableActionHandler
{
    public function __construct(
        private Tournaments $tournaments,
        private Actor $actor,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(LiveTableAction $c): null
    {
        $this->actor->requireAdmin();
        $t = $this->tournaments->get($c->tournamentId);
        if ('live' !== ($t['status'] ?? null)) {
            throw new AccessDenied('Turnaj neběží na živém stole.');
        }
        $t['live'] = LiveClock::apply($t, $c->action, (int) $this->clock->now()->format('Uv'));
        $this->tournaments->save($t);

        return null;
    }
}

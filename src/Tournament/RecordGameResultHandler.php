<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class RecordGameResultHandler
{
    public function __construct(
        private Tournaments $tournaments,
        private Actor $actor,
        private ResultSheet $sheet,
    ) {
    }

    public function __invoke(RecordGameResult $c): null
    {
        $this->actor->requireAdmin();
        $t = $this->tournaments->get($c->tournamentId);
        $n = $this->sheet->assertCell($t, $c->playerId, $c->gameId);
        // spec "Výpočty": points = players knocked out before you — 0 … n − 1
        if (null !== $c->points && $c->points > $n - 1) {
            throw new AccessDenied('Body za hru mohou být 0 až '.($n - 1).'.');
        }
        $t = ResultSheet::set($t, 'scores', $c->playerId, $c->gameId, $c->points);
        if (null !== $c->bonus) {
            $t = ResultSheet::set($t, 'bonus', $c->playerId, $c->gameId, $c->bonus);
        }
        $this->tournaments->save($t);

        return null;
    }
}

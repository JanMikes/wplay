<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Auth\Actor;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class SetBonusHandler
{
    public function __construct(
        private Tournaments $tournaments,
        private Actor $actor,
        private ResultSheet $sheet,
    ) {
    }

    public function __invoke(SetBonus $c): null
    {
        $this->actor->requireAdmin();
        $t = $this->tournaments->get($c->tournamentId);
        $this->sheet->assertCell($t, $c->playerId, $c->gameId);
        $this->tournaments->save(ResultSheet::set($t, 'bonus', $c->playerId, $c->gameId, $c->bonus));

        return null;
    }
}

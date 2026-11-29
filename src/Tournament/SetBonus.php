<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin sets the bonus count of a player in one game — see docs/DOMAIN.md. */
final readonly class SetBonus implements Command
{
    public function __construct(
        public string $tournamentId,
        public string $playerId,
        public string $gameId,
        public int $bonus,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('tournamentId'),
            $p->id('playerId'),
            $p->id('gameId'),
            $p->int('bonus', 0, 100),
        );
    }
}

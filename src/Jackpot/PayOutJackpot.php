<?php

declare(strict_types=1);

namespace App\Jackpot;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin pays the whole current jackpot to the player who hit a straight flush — see docs/DOMAIN.md. */
final readonly class PayOutJackpot implements Command
{
    public function __construct(
        public string $playerId,
        public string $tournamentId,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('playerId'),
            $p->id('tournamentId'),
        );
    }
}

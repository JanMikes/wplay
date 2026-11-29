<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin records (or clears) the placing points of a player in one game, optionally with the bonus — see docs/DOMAIN.md. */
final readonly class RecordGameResult implements Command
{
    public function __construct(
        public string $tournamentId,
        public string $playerId,
        public string $gameId,
        public ?int $points,
        public ?int $bonus,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('tournamentId'),
            $p->id('playerId'),
            $p->id('gameId'),
            $p->requiredNullableInt('points', 0, 100),
            $p->nullableInt('bonus', 0, 100),
        );
    }
}

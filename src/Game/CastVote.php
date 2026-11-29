<?php

declare(strict_types=1);

namespace App\Game;

use App\Bus\Command;
use App\Bus\Payload;

/** A player votes yes/no on a new game or proposal; the same vote again withdraws it — see docs/DOMAIN.md. */
final readonly class CastVote implements Command
{
    public function __construct(
        public string $gameId,
        public int $value,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('gameId'),
            $p->int('value', 0, 1),
        );
    }
}

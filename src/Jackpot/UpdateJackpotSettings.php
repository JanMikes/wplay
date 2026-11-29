<?php

declare(strict_types=1);

namespace App\Jackpot;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin sets the contribution per player and tournament and the opening balance — see docs/DOMAIN.md. */
final readonly class UpdateJackpotSettings implements Command
{
    public function __construct(
        public int $fee,
        public int $start,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->int('fee', 0, 1_000_000),
            $p->int('start', 0, 1_000_000_000),
        );
    }
}

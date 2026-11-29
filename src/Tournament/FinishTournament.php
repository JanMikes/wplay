<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin finishes a tournament; it starts counting in the statistics — see docs/DOMAIN.md. */
final readonly class FinishTournament implements Command
{
    public function __construct(
        public string $tournamentId,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('tournamentId'),
        );
    }
}

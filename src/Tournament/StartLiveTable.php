<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin puts a tournament on the live table — see docs/DOMAIN.md. */
final readonly class StartLiveTable implements Command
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

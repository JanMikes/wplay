<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin controls the live-table clock, computed with the server clock — see docs/DOMAIN.md. */
final readonly class LiveTableAction implements Command
{
    public function __construct(
        public string $tournamentId,
        public string $action,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('tournamentId'),
            $p->string('action', 80, 1),
        );
    }
}

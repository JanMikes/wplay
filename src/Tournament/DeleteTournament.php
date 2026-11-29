<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin deletes a tournament — see docs/DOMAIN.md. */
final readonly class DeleteTournament implements Command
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

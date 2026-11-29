<?php

declare(strict_types=1);

namespace App\Game;

use App\Bus\Command;
use App\Bus\Payload;

/** The author (or an admin) deletes a proposal — see docs/DOMAIN.md. */
final readonly class DeleteProposal implements Command
{
    public function __construct(
        public string $proposalId,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('proposalId'),
        );
    }
}

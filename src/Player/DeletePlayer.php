<?php

declare(strict_types=1);

namespace App\Player;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin removes a player: hidden, history kept, account sign-in disabled — see docs/DOMAIN.md. */
final readonly class DeletePlayer implements Command
{
    public function __construct(
        public string $playerId,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('playerId'),
        );
    }
}

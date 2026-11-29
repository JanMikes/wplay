<?php

declare(strict_types=1);

namespace App\Player;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin rejects a pending self-registration (no history, so it is deleted) — see docs/DOMAIN.md. */
final readonly class RejectRegistration implements Command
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

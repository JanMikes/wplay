<?php

declare(strict_types=1);

namespace App\Player;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin approves a pending self-registration — see docs/DOMAIN.md. */
final readonly class ApprovePlayer implements Command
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

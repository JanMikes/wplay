<?php

declare(strict_types=1);

namespace App\Player;

use App\Bus\Command;
use App\Bus\Payload;

/** A player (or an admin) changes the nickname and avatar — see docs/DOMAIN.md. */
final readonly class UpdatePlayerProfile implements Command
{
    public function __construct(
        public string $playerId,
        public string $nick,
        public int $avatar,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('playerId'),
            $p->string('nick', 20, 1),
            $p->int('avatar', 0, 19),
        );
    }
}

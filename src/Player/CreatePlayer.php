<?php

declare(strict_types=1);

namespace App\Player;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin adds a player (the person later claims it with a claim link) — see docs/DOMAIN.md. */
final readonly class CreatePlayer implements Command
{
    public function __construct(
        public string $nick,
        public int $avatar,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->string('nick', 20, 1),
            $p->int('avatar', 0, 19),
        );
    }
}

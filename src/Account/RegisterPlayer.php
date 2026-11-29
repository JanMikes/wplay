<?php

declare(strict_types=1);

namespace App\Account;

use App\Bus\Command;
use App\Bus\Payload;

/** A newcomer registers: account + pending, hidden player (via /api/auth/register) — see docs/DOMAIN.md. */
final readonly class RegisterPlayer implements Command
{
    public function __construct(
        public string $nick,
        public int $avatar,
        public string $email,
        public string $password,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->string('nick', 20, 1),
            $p->int('avatar', 0, 19),
            $p->string('email', 180),
            $p->text('password', 4096),
        );
    }
}

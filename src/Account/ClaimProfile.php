<?php

declare(strict_types=1);

namespace App\Account;

use App\Bus\Command;
use App\Bus\Payload;

/** Someone with a claim/reset link sets the e-mail and password (via /api/auth/claim) — see docs/DOMAIN.md. */
final readonly class ClaimProfile implements Command
{
    public function __construct(
        public string $token,
        public string $email,
        public string $password,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->string('token', 100, 1),
            $p->string('email', 180),
            $p->text('password', 4096),
        );
    }
}

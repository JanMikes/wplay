<?php

declare(strict_types=1);

namespace App\Account;

use App\Bus\Command;
use App\Bus\Payload;

/** Anyone asks for a password reset e-mail (via /api/auth/forgot; same answer for unknown e-mails) — see docs/DOMAIN.md. */
final readonly class RequestPasswordReset implements Command
{
    public function __construct(
        public string $email,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->string('email', 180),
        );
    }
}

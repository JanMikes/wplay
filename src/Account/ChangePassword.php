<?php

declare(strict_types=1);

namespace App\Account;

use App\Bus\Command;
use App\Bus\Payload;

/** A signed-in user changes the own password (via /api/auth/password) — see docs/DOMAIN.md. */
final readonly class ChangePassword implements Command
{
    public function __construct(
        public string $currentPassword,
        public string $newPassword,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->text('currentPassword', 4096),
            $p->text('newPassword', 4096),
        );
    }
}

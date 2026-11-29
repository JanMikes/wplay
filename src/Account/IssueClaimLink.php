<?php

declare(strict_types=1);

namespace App\Account;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin issues a one-time link to claim a player profile (and optionally e-mails it) — see docs/DOMAIN.md. */
final readonly class IssueClaimLink implements Command
{
    public function __construct(
        public string $playerId,
        public bool $send,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('playerId'),
            $p->bool('send', false),
        );
    }
}

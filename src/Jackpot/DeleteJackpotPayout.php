<?php

declare(strict_types=1);

namespace App\Jackpot;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin deletes a payout; the money returns to the bank — see docs/DOMAIN.md. */
final readonly class DeleteJackpotPayout implements Command
{
    public function __construct(
        public string $payoutId,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('payoutId'),
        );
    }
}

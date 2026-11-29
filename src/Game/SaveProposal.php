<?php

declare(strict_types=1);

namespace App\Game;

use App\Bus\Command;
use App\Bus\Payload;

/** A player proposes a new game or edits the own proposal — see docs/DOMAIN.md. */
final readonly class SaveProposal implements Command
{
    public function __construct(
        public ?string $proposalId,
        public string $name,
        public string $bonus,
        public string $rules,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->optionalId('proposalId'),
            $p->string('name', 40, 1),
            $p->optionalString('bonus', 40),
            $p->text('rules', 8000),
        );
    }
}

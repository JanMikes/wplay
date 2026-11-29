<?php

declare(strict_types=1);

namespace App\Game;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin creates or edits a game type — see docs/DOMAIN.md. */
final readonly class SaveGame implements Command
{
    public function __construct(
        public ?string $gameId,
        public string $name,
        public string $bonus,
        public string $rules,
        public bool $novinka,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->optionalId('gameId'),
            $p->string('name', 40, 1),
            $p->optionalString('bonus', 40),
            $p->text('rules', 8000),
            $p->bool('novinka', false),
        );
    }
}

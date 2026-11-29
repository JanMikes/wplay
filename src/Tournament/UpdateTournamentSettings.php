<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin edits the settings of a tournament (also a finished one) — see docs/DOMAIN.md. */
final readonly class UpdateTournamentSettings implements Command
{
    /** @param list<int|null> $payout [1st, 2nd, per-game win] */
    public function __construct(
        public string $tournamentId,
        public string $name,
        public string $date,
        public float|int $levelMin,
        public string $blinds,
        public bool $league,
        public bool $tiebreakBonus,
        public ?int $buyIn,
        public array $payout,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->id('tournamentId'),
            $p->string('name', 80, 1),
            $p->optionalString('date', 10),
            $p->number('levelMin', 1, 600),
            $p->text('blinds', 600),
            $p->bool('league', true),
            $p->bool('tiebreakBonus', false),
            $p->nullableInt('buyIn', 0, 1_000_000_000),
            $p->nullableIntList('payout', 3, 0, 1_000_000_000),
        );
    }
}

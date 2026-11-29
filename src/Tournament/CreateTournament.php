<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Bus\Command;
use App\Bus\Payload;

/** Admin founds a tournament (status planned) — see docs/DOMAIN.md. */
final readonly class CreateTournament implements Command
{
    /**
     * @param list<string>          $gameIds   in play order
     * @param list<string>          $playerIds
     * @param list<int|null>        $payout    [1st, 2nd, per-game win]
     * @param list<float|int>|null  $paySplit  custom split % to remember in the settings
     */
    public function __construct(
        public string $name,
        public string $date,
        public array $gameIds,
        public array $playerIds,
        public float|int $levelMin,
        public string $blinds,
        public ?int $buyIn,
        public array $payout,
        public bool $league,
        public ?array $paySplit,
    ) {
    }

    public static function fromPayload(Payload $p): static
    {
        return new static(
            $p->string('name', 80, 1),
            $p->optionalString('date', 10),
            $p->ids('gameIds', 30),
            $p->ids('playerIds', 60),
            $p->number('levelMin', 1, 600),
            $p->text('blinds', 600),
            $p->nullableInt('buyIn', 0, 1_000_000_000),
            $p->nullableIntList('payout', 3, 0, 1_000_000_000),
            $p->bool('league', true),
            $p->has('paySplit') ? $p->numberList('paySplit', 3, 0, 100) : null,
        );
    }
}

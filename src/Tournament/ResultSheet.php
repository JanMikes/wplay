<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Doc\AccessDenied;
use App\Doc\JsonObject;

/** The scores/bonus grid of a tournament: player × game. */
final readonly class ResultSheet
{
    public function __construct(private Tournaments $tournaments)
    {
    }

    /**
     * @param array<string, mixed> $t
     *
     * @return int n — the number of players of the tournament
     */
    public function assertCell(array $t, string $playerId, string $gameId): int
    {
        $present = $this->tournaments->presentPlayers($t);
        if (!\in_array($playerId, $present, true)) {
            throw new AccessDenied('Hráč v turnaji nehraje.');
        }
        if (!\in_array($gameId, (array) ($t['gameIds'] ?? []), true)) {
            throw new AccessDenied('Taková hra v turnaji není.');
        }

        return \count($present);
    }

    /**
     * @param array<string, mixed> $t
     * @param 'scores'|'bonus'     $grid
     *
     * @return array<string, mixed>
     */
    public static function set(array $t, string $grid, string $playerId, string $gameId, ?int $value): array
    {
        $rows = JsonObject::toArray($t[$grid] ?? []);
        $row = JsonObject::toArray($rows[$playerId] ?? []);
        $row[$gameId] = $value;
        $rows[$playerId] = $row;
        $t[$grid] = $rows;

        return $t;
    }
}

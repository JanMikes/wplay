<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Doc\AccessDenied;
use App\Doc\DocumentStore;

/** Loading and saving tournament documents. */
final readonly class Tournaments
{
    public function __construct(private DocumentStore $docs)
    {
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        return $this->docs->get('tournaments', $id) ?? throw new AccessDenied('Turnaj nenalezen.');
    }

    public function exists(string $id): bool
    {
        return null !== $this->docs->get('tournaments', $id);
    }

    /** @param array<string, mixed> $tournament */
    public function save(array $tournament): void
    {
        $this->docs->put('tournaments', (string) $tournament['id'], $tournament);
    }

    /**
     * Players of the tournament that still exist (spec "Výpočty": n = počet hráčů turnaje).
     *
     * @param array<string, mixed> $tournament
     *
     * @return list<string>
     */
    public function presentPlayers(array $tournament): array
    {
        $players = $this->docs->all('players');

        return array_values(array_filter((array) ($tournament['playerIds'] ?? []), static fn ($p) => isset($players[$p])));
    }
}

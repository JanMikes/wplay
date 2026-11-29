<?php

declare(strict_types=1);

namespace App\Game;

use App\Doc\JsonObject;
use App\Doc\DocumentStore;

/**
 * Vote tally for a "novinka" game or a proposal (spec "Novinky a hlasování"): approved = YES from a
 * majority of active players (⌊N/2⌋ + 1), rejected = as many NO. Active = not hidden, not pending.
 */
final readonly class Votes
{
    public function __construct(private DocumentStore $docs)
    {
    }

    /** @return array{yes: int, no: int, need: int, status: 'approved'|'rejected'|'voting'} */
    public function tally(string $gameId): array
    {
        $active = $this->activePlayers();
        $yes = $no = 0;
        foreach ($this->docs->all('votes') as $vote) {
            if (!isset($active[(string) ($vote['pid'] ?? '')])) {
                continue;
            }
            $v = JsonObject::toArray($vote['v'] ?? [])[$gameId] ?? null;
            if (1 === $v) {
                ++$yes;
            } elseif (0 === $v) {
                ++$no;
            }
        }
        $need = intdiv(\count($active), 2) + 1;
        $status = $yes >= $need ? 'approved' : ($no >= $need ? 'rejected' : 'voting');

        return ['yes' => $yes, 'no' => $no, 'need' => $need, 'status' => $status];
    }

    /** Playable in tournaments: an established game, or a "novinka" the players approved. */
    public function playable(string $gameId): bool
    {
        $game = $this->docs->get('games', $gameId);

        return null !== $game && (empty($game['novinka']) || 'approved' === $this->tally($gameId)['status']);
    }

    /** @return array<string, array<string, mixed>> */
    public function activePlayers(): array
    {
        return array_filter($this->docs->all('players'), static fn (array $p) => empty($p['hidden']) && empty($p['pending']));
    }
}

<?php

declare(strict_types=1);

namespace App\Game;

use App\Doc\DocumentStore;

/**
 * Moves every proposal the players approved into `games` (still labelled "novinka") and deletes the
 * proposal (spec: "Schválený návrh se automaticky přesune mezi hry"). Runs inside the transaction of
 * every command that can change a tally: votes, proposals, player approval/removal.
 */
final readonly class ProposalPromoter
{
    public function __construct(private DocumentStore $docs, private Votes $votes)
    {
    }

    public function promote(): void
    {
        foreach ($this->docs->all('proposals') as $id => $prop) {
            if (null !== $this->docs->get('games', $id) || 'approved' !== $this->votes->tally($id)['status']) {
                continue;
            }
            $this->docs->put('games', $id, [
                'id' => $id,
                'name' => (string) ($prop['name'] ?? ''),
                'bonus' => (string) ($prop['bonus'] ?? ''),
                'rules' => (string) ($prop['rules'] ?? ''),
                'novinka' => true,
                'author' => $prop['by'] ?? null,
                'order' => $this->nextOrder(),
            ]);
            $this->docs->delete('proposals', $id);
        }
    }

    public function nextOrder(): int
    {
        $max = 0;
        foreach ($this->docs->all('games') as $g) {
            $max = max($max, (int) ($g['order'] ?? 0));
        }

        return $max + 1;
    }
}

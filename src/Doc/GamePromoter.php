<?php

declare(strict_types=1);

namespace App\Doc;

/**
 * Moves a proposal that a majority of active players voted YES on into `games`
 * (was `promote()` running in the admin's browser in the artifact). Same maths as the UI's gameVotes().
 * Must run inside DocumentStore::transactional().
 */
final readonly class GamePromoter
{
    public function promote(DocumentStore $docs): void
    {
        $players = array_filter($docs->all('players'), static fn (array $p): bool => empty($p['hidden']) && empty($p['pending']));
        $n = \count($players);
        if (0 === $n) {
            return;
        }
        $need = intdiv($n, 2) + 1;
        $votes = $docs->all('votes');
        $games = $docs->all('games');

        foreach ($docs->all('proposals') as $id => $prop) {
            if (isset($games[$id])) {
                continue;
            }
            $yes = 0;
            foreach ($votes as $vote) {
                $pid = (string) ($vote['pid'] ?? '');
                if (isset($players[$pid]) && 1 === (DeepMerge::toArray($vote['v'] ?? [])[$id] ?? null)) {
                    ++$yes;
                }
            }
            if ($yes < $need) {
                continue;
            }
            $order = 0;
            foreach ($games as $g) {
                $order = max($order, (int) ($g['order'] ?? 0));
            }
            $game = [
                'id' => $id,
                'name' => (string) ($prop['name'] ?? ''),
                'bonus' => (string) ($prop['bonus'] ?? ''),
                'rules' => (string) ($prop['rules'] ?? ''),
                'novinka' => true,
                'author' => $prop['by'] ?? null,
                'order' => $order + 1,
            ];
            $docs->put('games', $id, $game);
            $docs->delete('proposals', $id);
            $games[$id] = $game;
        }
    }
}

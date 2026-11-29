<?php

declare(strict_types=1);

namespace App\Tournament;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use App\Doc\Ids;
use App\Doc\LeagueSettings;
use App\Game\Votes;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class CreateTournamentHandler
{
    public function __construct(
        private Tournaments $tournaments,
        private DocumentStore $docs,
        private Actor $actor,
        private LeagueSettings $settings,
        private Votes $votes,
        private ClockInterface $clock,
    ) {
    }

    /** @return array{id: string} */
    public function __invoke(CreateTournament $c): array
    {
        $this->actor->requireAdmin();
        if ([] === $c->gameIds) {
            throw new AccessDenied('Vyber alespoň jednu hru.');
        }
        foreach ($c->gameIds as $g) {
            if (!$this->votes->playable($g)) {
                throw new AccessDenied("Hru {$g} nelze hrát (neexistuje nebo ještě není schválená).");
            }
        }
        if (\count($c->playerIds) < 2) {
            throw new AccessDenied('Vyber alespoň 2 hráče.');
        }
        $players = $this->docs->all('players');
        foreach ($c->playerIds as $p) {
            if (!isset($players[$p]) || !empty($players[$p]['hidden'])) {
                throw new AccessDenied("Hráč {$p} nemůže hrát.");
            }
        }
        Dates::assertValid($c->date);
        $seq = 0;
        foreach ($this->docs->all('tournaments') as $t) {
            $seq = max($seq, (int) ($t['seq'] ?? 0));
        }
        $id = Ids::new('t', $this->docs, 'tournaments');
        $this->tournaments->save([
            'id' => $id,
            'name' => $c->name,
            'date' => $c->date,
            'seq' => $seq + 1,
            'createdAt' => (int) $this->clock->now()->format('Uv'),
            'status' => 'planned',
            'league' => $c->league,
            'gameIds' => $c->gameIds,
            'playerIds' => $c->playerIds,
            'levelMin' => $c->levelMin,
            'blinds' => $c->blinds,
            'buyIn' => $c->buyIn,
            'payout' => $c->payout,
            // spec "Jackpot": the tournament keeps the contribution valid when it was founded
            'jackpotFee' => $this->settings->jackpotFee(),
            'scores' => new \stdClass(),
            'bonus' => new \stdClass(),
            'live' => ['gameIndex' => 0, 'level' => 0, 'running' => false],
        ]);
        if (null !== $c->paySplit) {
            // spec "Výplaty": the last custom percentages are remembered in the settings
            $this->settings->update(['paySplit2' => $c->paySplit]);
        }

        return ['id' => $id];
    }
}

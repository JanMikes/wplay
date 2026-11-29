<?php

declare(strict_types=1);

namespace App\Jackpot;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use App\Doc\Ids;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class PayOutJackpotHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
        private JackpotBalance $balance,
        private ClockInterface $clock,
    ) {
    }

    /** @return array{id: string, amount: int} */
    public function __invoke(PayOutJackpot $c): array
    {
        $this->actor->requireAdmin();
        $player = $this->docs->get('players', $c->playerId);
        if (null === $player || !empty($player['hidden'])) {
            throw new AccessDenied('Hráč nenalezen.');
        }
        if (null === $this->docs->get('tournaments', $c->tournamentId)) {
            throw new AccessDenied('Turnaj nenalezen.');
        }
        $amount = $this->balance->current();
        if ($amount <= 0) {
            throw new AccessDenied('Jackpot je prázdný.');
        }
        $id = Ids::new('j', $this->docs, 'jackpot');
        $this->docs->put('jackpot', $id, [
            'id' => $id, 'pid' => $c->playerId, 'tid' => $c->tournamentId, 'amount' => $amount,
            'ts' => (int) $this->clock->now()->format('Uv'),
        ]);

        return ['id' => $id, 'amount' => $amount];
    }
}

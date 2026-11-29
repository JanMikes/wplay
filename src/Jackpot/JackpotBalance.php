<?php

declare(strict_types=1);

namespace App\Jackpot;

use App\Doc\DocumentStore;
use App\Doc\LeagueSettings;

/**
 * spec "Jackpot za čistou postupku": balance = opening balance + contributions of all tournaments
 * (fee stored on the tournament × its players) − payouts.
 */
final readonly class JackpotBalance
{
    public function __construct(private DocumentStore $docs, private LeagueSettings $settings)
    {
    }

    public function current(): int
    {
        $players = $this->docs->all('players');
        $balance = (int) ($this->settings->get()['jackpotStart'] ?? 0);
        foreach ($this->docs->all('tournaments') as $t) {
            $present = array_filter((array) ($t['playerIds'] ?? []), static fn ($p) => isset($players[$p]));
            $balance += (int) ($t['jackpotFee'] ?? 0) * \count($present);
        }
        foreach ($this->docs->all('jackpot') as $payout) {
            $balance -= (int) ($payout['amount'] ?? 0);
        }

        return $balance;
    }
}

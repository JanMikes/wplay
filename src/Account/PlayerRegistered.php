<?php

declare(strict_types=1);

namespace App\Account;

/** Event: a newcomer registered and waits for approval. */
final readonly class PlayerRegistered
{
    public function __construct(public string $playerId, public string $nick)
    {
    }
}

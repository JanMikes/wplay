<?php

declare(strict_types=1);

namespace App\Player;

use App\Doc\AccessDenied;
use App\Doc\DocumentStore;

/** Nickname and avatar rules shared by registration, admin edits and profile edits. */
final readonly class PlayerRules
{
    public const int AVATARS = 20;

    public function __construct(private DocumentStore $docs)
    {
    }

    /** 1–20 chars, no "@" (nicknames are login identifiers next to e-mails), unique case-insensitively. */
    public function nick(string $nick, ?string $exceptPlayerId): string
    {
        $nick = trim($nick);
        if ('' === $nick || mb_strlen($nick) > 20 || str_contains($nick, '@')) {
            throw new AccessDenied('Přezdívka musí mít 1–20 znaků (bez @).');
        }
        foreach ($this->docs->all('players') as $id => $p) {
            if ($id !== $exceptPlayerId && mb_strtolower((string) ($p['nick'] ?? '')) === mb_strtolower($nick)) {
                throw new AccessDenied('Tahle přezdívka už existuje.');
            }
        }

        return $nick;
    }

    public function avatar(int $avatar): int
    {
        if ($avatar < 0 || $avatar >= self::AVATARS) {
            throw new AccessDenied('Vyber si avatara.');
        }

        return $avatar;
    }

    /** @return array<string, mixed> */
    public function get(string $playerId): array
    {
        return $this->docs->get('players', $playerId) ?? throw new AccessDenied('Hráč nenalezen.');
    }
}

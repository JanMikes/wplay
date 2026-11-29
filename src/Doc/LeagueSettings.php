<?php

declare(strict_types=1);

namespace App\Doc;

/** settings/main — the single league settings document. */
final readonly class LeagueSettings
{
    public const int DEFAULT_JACKPOT_FEE = 50;

    public function __construct(private DocumentStore $docs)
    {
    }

    /** @return array<string, mixed> */
    public function get(): array
    {
        return $this->docs->get('settings', 'main') ?? ['id' => 'main', 'liveId' => ''];
    }

    /** @param array<string, mixed> $changes */
    public function update(array $changes): void
    {
        $this->docs->put('settings', 'main', ['id' => 'main'] + $changes + $this->get());
    }

    public function jackpotFee(): int
    {
        return (int) ($this->get()['jackpotFee'] ?? self::DEFAULT_JACKPOT_FEE);
    }

    public function liveId(): string
    {
        return (string) ($this->get()['liveId'] ?? '');
    }
}

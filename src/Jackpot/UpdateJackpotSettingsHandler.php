<?php

declare(strict_types=1);

namespace App\Jackpot;

use App\Auth\Actor;
use App\Doc\LeagueSettings;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class UpdateJackpotSettingsHandler
{
    public function __construct(
        private LeagueSettings $settings,
        private Actor $actor,
    ) {
    }

    public function __invoke(UpdateJackpotSettings $c): null
    {
        $this->actor->requireAdmin();
        $this->settings->update(['jackpotFee' => $c->fee, 'jackpotStart' => $c->start]);

        return null;
    }
}

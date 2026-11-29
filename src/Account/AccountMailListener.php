<?php

declare(strict_types=1);

namespace App\Account;

use App\Mail\LeagueMailer;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Sends account e-mails after the command committed — and, over HTTP, after the response. */
final readonly class AccountMailListener
{
    public function __construct(private LeagueMailer $mailer)
    {
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onRegistered(PlayerRegistered $e): void
    {
        $this->mailer->registrationPending($e->nick, $e->playerId);
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onClaimLink(ClaimLinkMailRequested $e): void
    {
        $this->mailer->claimLink($e->email, $e->nick, $e->url, $e->expires, $e->reset, defer: true);
    }
}

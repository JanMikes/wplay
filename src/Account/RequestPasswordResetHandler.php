<?php

declare(strict_types=1);

namespace App\Account;

use App\Auth\ClaimTokens;
use App\Auth\UserRepository;
use App\Bus\EventBus;
use App\Doc\DocumentStore;
use App\Mail\LeagueMailer;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class RequestPasswordResetHandler
{
    public function __construct(
        private DocumentStore $docs,
        private ClaimTokens $tokens,
        private UserRepository $users,
        private LeagueMailer $mailer,
        private EventBus $events,
    ) {
    }

    public function __invoke(RequestPasswordReset $c): null
    {
        $user = '' === $c->email ? null : $this->users->findByEmail($c->email);
        if (null === $user || null === $user->email) {
            return null;
        }
        $player = null === $user->playerId ? null : $this->docs->get('players', $user->playerId);
        // a reset link must not cancel a claim link an admin has just sent (anyone can trigger this)
        $token = $this->tokens->issueForUser($user->id);
        $this->events->record(new ClaimLinkMailRequested(
            $user->email, (string) ($player['nick'] ?? $user->email), $this->mailer->link('/#claim-'.$token),
            (new \DateTimeImmutable(ClaimTokens::TTL))->format('j. n. Y'), true,
        ));

        return null;
    }
}

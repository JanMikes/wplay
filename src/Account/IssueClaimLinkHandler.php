<?php

declare(strict_types=1);

namespace App\Account;

use App\Auth\Actor;
use App\Auth\ClaimTokens;
use App\Auth\UserRepository;
use App\Bus\EventBus;
use App\Mail\LeagueMailer;
use App\Player\PlayerRules;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class IssueClaimLinkHandler
{
    public function __construct(
        private Actor $actor,
        private PlayerRules $rules,
        private ClaimTokens $tokens,
        private UserRepository $users,
        private LeagueMailer $mailer,
        private EventBus $events,
    ) {
    }

    /**
     * `queued` = a mail was handed over for sending after the response; delivery is not confirmed
     * (failures are logged) — the admin can always copy the link.
     *
     * @return array{url: string, expires: string, email: ?string, queued: bool}
     */
    public function __invoke(IssueClaimLink $c): array
    {
        $admin = $this->actor->requireAdmin();
        $player = $this->rules->get($c->playerId);
        $token = $this->tokens->issueForPlayer($c->playerId, $admin->id);
        $url = $this->mailer->link('/#claim-'.$token);
        $expires = new \DateTimeImmutable(ClaimTokens::TTL);
        $email = $this->users->findByPlayer($c->playerId)?->email;
        $queued = false;
        if ($c->send && null !== $email) {
            $this->events->record(new ClaimLinkMailRequested($email, (string) ($player['nick'] ?? ''), $url, $expires->format('j. n. Y'), false));
            $queued = true;
        }

        return ['url' => $url, 'expires' => $expires->format('Y-m-d'), 'email' => $email, 'queued' => $queued];
    }
}

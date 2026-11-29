<?php

declare(strict_types=1);

namespace App\Mail;

use App\Auth\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * All outgoing league e-mail (plain text, Czech). Sending never breaks the action that
 * triggered it: a failure is logged and the caller carries on (the admin can always copy a link).
 */
final readonly class LeagueMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private UserRepository $users,
        private LoggerInterface $logger,
        #[Autowire('%env(MAILER_FROM)%')] private string $from,
        #[Autowire('%env(DEFAULT_URI)%')] private string $baseUri,
    ) {
    }

    public function claimLink(string $to, string $nick, string $url, string $expires, bool $reset): bool
    {
        $body = $reset
            ? "Ahoj {$nick},\n\nněkdo (snad ty) požádal o nové heslo do Hrozen ligy. Nové heslo si nastavíš tady:\n\n{$url}\n\nOdkaz funguje jednou a platí do {$expires}. Pokud jsi o nic nežádal, tento e-mail ignoruj – tvoje heslo zůstává beze změny.\n\nHrozen liga · All in or nothing"
            : "Ahoj {$nick},\n\nsprávce Hrozen ligy ti posílá odkaz pro přihlášení. Nastavíš si přes něj e-mail a heslo:\n\n{$url}\n\nOdkaz funguje jednou a platí do {$expires}.\n\nHrozen liga · All in or nothing";

        return $this->send($to, $reset ? 'Hrozen liga – nové heslo' : 'Hrozen liga – odkaz pro přihlášení', $body);
    }

    public function registrationPending(string $nick, string $playerId): void
    {
        foreach ($this->users->all() as $u) {
            if ($u->isAdmin() && null !== $u->email) {
                $this->send($u->email, "Hrozen liga – nový hráč {$nick} čeká na schválení",
                    "Ahoj,\n\ndo Hrozen ligy se zaregistroval nový hráč {$nick}. Schválíš ho na stránce Hráči:\n\n".rtrim($this->baseUri, '/')."/#hrac-{$playerId}\n\nHrozen liga");
            }
        }
    }

    private function send(string $to, string $subject, string $text): bool
    {
        try {
            $this->mailer->send((new Email())->from(Address::create($this->from))->to($to)->subject($subject)->text($text));

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Mail to {to} failed: {err}', ['to' => $to, 'err' => $e->getMessage()]);

            return false;
        }
    }
}

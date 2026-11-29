<?php

declare(strict_types=1);

namespace App\Mail;

use App\Auth\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * All outgoing league e-mail (plain text, Czech). Sending never breaks the action that
 * triggered it: a failure is logged and the caller carries on (the admin can always copy a link).
 * Every mail is sent AFTER the response (kernel.terminate), so the response time does not reveal
 * whether an account exists and a slow SMTP server never delays a page.
 */
final class LeagueMailer
{
    /** @var list<Email> */
    private array $deferred = [];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UserRepository $users,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(MAILER_FROM)%')] private readonly string $from,
        #[Autowire('%env(DEFAULT_URI)%')] private readonly string $baseUri,
    ) {
    }

    #[AsEventListener(event: KernelEvents::TERMINATE)]
    public function flush(): void
    {
        $queue = $this->deferred;
        $this->deferred = [];
        foreach ($queue as $mail) {
            $this->deliver($mail);
        }
    }

    /** Absolute URL on the canonical origin (DEFAULT_URI) — never derived from request headers. */
    public function link(string $path): string
    {
        return rtrim($this->baseUri, '/').$path;
    }

    public function claimLink(string $to, string $nick, string $url, string $expires, bool $reset): void
    {
        $body = $reset
            ? "Ahoj {$nick},\n\nněkdo (snad ty) požádal o nové heslo do Hrozen ligy. Nové heslo si nastavíš tady:\n\n{$url}\n\nOdkaz funguje jednou a platí do {$expires}. Pokud jsi o nic nežádal, tento e-mail ignoruj – tvoje heslo zůstává beze změny.\n\nHrozen liga · All in or nothing"
            : "Ahoj {$nick},\n\nsprávce Hrozen ligy ti posílá odkaz pro přihlášení. Nastavíš si přes něj e-mail a heslo:\n\n{$url}\n\nOdkaz funguje jednou a platí do {$expires}.\n\nHrozen liga · All in or nothing";

        $this->send($to, $reset ? 'Hrozen liga – nové heslo' : 'Hrozen liga – odkaz pro přihlášení', $body);
    }

    public function registrationPending(string $nick, string $playerId): void
    {
        foreach ($this->users->all() as $u) {
            if ($u->isAdmin() && null !== $u->email) {
                $this->send($u->email, "Hrozen liga – nový hráč {$nick} čeká na schválení",
                    "Ahoj,\n\ndo Hrozen ligy se zaregistroval nový hráč {$nick}. Schválíš ho na stránce Hráči:\n\n".$this->link("/#hrac-{$playerId}")."\n\nHrozen liga");
            }
        }
    }

    /** Every mail is queued and delivered after the response (flush on kernel.terminate). */
    private function send(string $to, string $subject, string $text): void
    {
        $this->deferred[] = (new Email())->from(Address::create($this->from))->to($to)->subject($subject)->text($text);
    }

    private function deliver(Email $mail): void
    {
        $to = implode(', ', array_map(static fn (Address $a) => $a->getAddress(), $mail->getTo()));
        try {
            $this->mailer->send($mail);
        } catch (\Throwable $e) {
            $this->logger->error('Mail to {to} failed: {err}', ['to' => $to, 'err' => $e->getMessage()]);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\ClaimTokens;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Doc\AccessDenied;
use App\Doc\AccessPolicy;
use App\Doc\DeepMerge;
use App\Doc\DocumentStore;
use App\Doc\Json;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use App\Mail\LeagueMailer;

final class AuthController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly DocumentStore $docs,
        private readonly AccessPolicy $policy,
        private readonly ClaimTokens $claims,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly Security $security,
        #[Autowire(service: 'limiter.account_ops')]
        private readonly RateLimiterFactoryInterface $accountLimiter,
        private readonly LeagueMailer $mailer,
    ) {
    }

    /** Handled by the json_login authenticator; this body only runs if it is misconfigured. */
    #[Route('/api/auth/login', name: 'api_login', methods: ['POST'])]
    public function login(): JsonResponse
    {
        // Reached only when json_login did not handle the request (e.g. not a JSON body).
        return new JsonResponse(['code' => 'invalid_argument', 'message' => 'Neplatný požadavek.'], 400);
    }

    #[Route('/api/auth/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('The firewall logout handles this route.');
    }

    #[Route('/api/auth/register', methods: ['POST'])]
    public function register(Request $request): Response
    {
        $this->throttle($request);
        $in = $this->body($request);
        $email = $this->validEmail($in['email'] ?? null, null);
        $password = $this->validPassword($in['password'] ?? null);

        $user = $this->docs->transactional(function (DocumentStore $docs) use ($in, $email, $password) {
            $nick = $this->policy->validNick($in['nick'] ?? null, null);
            $avatar = AccessPolicy::validAvatar($in['avatar'] ?? null);
            $playerId = 'p'.bin2hex(random_bytes(4));
            $user = new User(UserRepository::newId(), $email, '', [], $playerId);
            $user->setPassword($this->hasher->hashPassword($user, $password));
            $this->users->save($user);
            // New self-registered players wait for an admin (hidden = out of votes, stats and tournament setup).
            $docs->put('players', $playerId, ['id' => $playerId, 'nick' => $nick, 'avatar' => $avatar, 'uid' => $user->id, 'hidden' => true, 'pending' => true]);

            return $user;
        });
        $this->mailer->registrationPending(trim((string) $in['nick']), (string) $user->playerId);

        return $this->signIn($user);
    }

    /** Always answers the same way, so it cannot be used to find out which e-mails have accounts. */
    #[Route('/api/auth/forgot', methods: ['POST'])]
    public function forgot(Request $request): JsonResponse
    {
        $this->throttle($request);
        $email = $this->body($request)['email'] ?? null;
        $user = \is_string($email) && '' !== trim($email) ? $this->users->findByEmail($email) : null;
        $player = null === $user?->playerId ? null : $this->docs->get('players', $user->playerId);
        if (null !== $user && null !== $user->email && null !== $player) {
            // A reset link must not cancel a claim link an admin has just sent (anyone can trigger this).
            $token = $this->claims->issue((string) $user->playerId, null, invalidateOthers: false);
            $this->mailer->claimLink($user->email, (string) ($player['nick'] ?? ''), $this->mailer->link('/#claim-'.$token),
                (new \DateTimeImmutable(ClaimTokens::TTL))->format('j. n. Y'), true, defer: true);
        }

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/api/auth/claim/{token}', methods: ['GET'])]
    public function peekClaim(string $token): JsonResponse
    {
        $playerId = $this->claims->peek($token);
        $player = null === $playerId ? null : $this->docs->get('players', $playerId);
        if (null === $player) {
            throw new AccessDenied('Odkaz je neplatný nebo už vypršel.');
        }
        $existing = $this->users->findByPlayer((string) $playerId);

        return new JsonResponse([
            'player' => ['id' => $playerId, 'nick' => $player['nick'] ?? '', 'avatar' => $player['avatar'] ?? null],
            'email' => $existing?->email,
        ]);
    }

    #[Route('/api/auth/claim', methods: ['POST'])]
    public function claim(Request $request): Response
    {
        $this->throttle($request);
        $in = $this->body($request);
        $token = \is_string($in['token'] ?? null) ? $in['token'] : '';
        $password = $this->validPassword($in['password'] ?? null);

        $user = $this->docs->transactional(function (DocumentStore $docs) use ($token, $in, $password) {
            $playerId = $this->claims->peek($token);
            $player = null === $playerId ? null : $docs->get('players', $playerId);
            if (null === $playerId || null === $player) {
                throw new AccessDenied('Odkaz je neplatný nebo už vypršel.');
            }
            $user = $this->users->findByPlayer($playerId);
            $email = $this->validEmail($in['email'] ?? null, $user?->id);
            if (null === $user) {
                $user = new User(UserRepository::newId(), $email, '', [], $playerId);
            }
            $user->email = $email;
            $user->setPassword($this->hasher->hashPassword($user, $password));
            $this->users->save($user);
            $this->claims->consume($token);
            if (($player['uid'] ?? null) !== $user->id) {
                $docs->put('players', $playerId, ['uid' => $user->id] + $player);
            }

            return $user;
        });

        return $this->signIn($user);
    }

    private function signIn(User $user): Response
    {
        $this->security->login($user, 'json_login', 'main', [(new RememberMeBadge())->enable()]);

        return new JsonResponse(['ok' => true, 'id' => $user->id]);
    }

    private function throttle(Request $request): void
    {
        if (!$this->accountLimiter->create($request->getClientIp() ?? 'x')->consume()->isAccepted()) {
            throw new AccessDenied('Příliš mnoho pokusů, zkus to za chvíli.');
        }
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        return DeepMerge::toArray(Json::decode($request->getContent() ?: '{}'));
    }

    private function validEmail(mixed $email, ?string $exceptUserId): string
    {
        $email = trim(\is_string($email) ? $email : '');
        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
            throw new AccessDenied('Zadej platný e-mail.');
        }
        if ($this->users->emailTaken($email, $exceptUserId)) {
            throw new AccessDenied('Tento e-mail nejde použít. Pokud už v lize účet máš, přihlas se nebo si obnov heslo.');
        }

        return $email;
    }

    private function validPassword(mixed $pw): string
    {
        if (!\is_string($pw) || mb_strlen($pw) < 8 || \strlen($pw) > 4096) {
            throw new AccessDenied('Heslo musí mít aspoň 8 znaků.');
        }

        return $pw;
    }
}

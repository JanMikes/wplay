<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\ChangePassword;
use App\Account\ClaimProfile;
use App\Account\RegisterPlayer;
use App\Account\RequestPasswordReset;
use App\Auth\ClaimTokens;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Bus\CommandBus;
use App\Bus\Payload;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use App\Doc\Json;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;

/** Account endpoints: HTTP concerns only (rate limit, sign-in); the logic lives in the handlers. */
final readonly class AuthController
{
    public function __construct(
        private CommandBus $bus,
        private ClaimTokens $tokens,
        private UserRepository $users,
        private DocumentStore $docs,
        private Security $security,
        #[Autowire(service: 'limiter.account_ops')] private RateLimiterFactoryInterface $limiter,
    ) {
    }

    /** Reached only when json_login did not handle the request (e.g. not a JSON body). */
    #[Route('/api/auth/login', name: 'api_login', methods: ['POST'])]
    public function login(): JsonResponse
    {
        return new JsonResponse(['code' => 'invalid_argument', 'message' => 'Neplatný požadavek.'], 400);
    }

    #[Route('/api/auth/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('The firewall logout handles this route.');
    }

    #[Route('/api/auth/register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        $this->throttle($request);

        return $this->signIn($this->bus->dispatch(RegisterPlayer::fromPayload($this->payload($request))));
    }

    #[Route('/api/auth/claim', methods: ['POST'])]
    public function claim(Request $request): JsonResponse
    {
        $this->throttle($request);

        return $this->signIn($this->bus->dispatch(ClaimProfile::fromPayload($this->payload($request))));
    }

    /** Changes the own password, then signs this session in again (the old remember-me cookie is void). */
    #[Route('/api/auth/password', methods: ['POST'])]
    public function changePassword(Request $request): JsonResponse
    {
        $this->throttle($request);

        return $this->signIn($this->bus->dispatch(ChangePassword::fromPayload($this->payload($request))));
    }

    /** Always the same answer, so it cannot reveal which e-mails have accounts. */
    #[Route('/api/auth/forgot', methods: ['POST'])]
    public function forgot(Request $request): JsonResponse
    {
        $this->throttle($request);
        $this->bus->dispatch(RequestPasswordReset::fromPayload($this->payload($request)));

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/api/auth/claim/{token}', methods: ['GET'])]
    public function peekClaim(string $token): JsonResponse
    {
        $target = $this->tokens->peek($token) ?? throw new AccessDenied('Odkaz je neplatný nebo už vypršel.');
        $user = null === $target['userId'] ? null : $this->users->find($target['userId']);
        $playerId = $target['playerId'] ?? $user?->playerId;
        $player = null === $playerId ? null : $this->docs->get('players', $playerId);
        $user ??= null === $playerId ? null : $this->users->findByPlayer($playerId);
        if (null === $player && null === $user) {
            throw new AccessDenied('Odkaz je neplatný nebo už vypršel.');
        }

        return new JsonResponse([
            'player' => null === $player ? null : ['id' => $playerId, 'nick' => $player['nick'] ?? '', 'avatar' => $player['avatar'] ?? null],
            'email' => $user?->email,
        ]);
    }

    private function signIn(mixed $user): JsonResponse
    {
        \assert($user instanceof User);
        $this->security->login($user, 'json_login', 'main', [(new RememberMeBadge())->enable()]);

        return new JsonResponse(['ok' => true, 'id' => $user->id]);
    }

    private function throttle(Request $request): void
    {
        if (!$this->limiter->create($request->getClientIp() ?? 'x')->consume()->isAccepted()) {
            throw new AccessDenied('Příliš mnoho pokusů, zkus to za chvíli.');
        }
    }

    private function payload(Request $request): Payload
    {
        $data = Json::decode($request->getContent() ?: '{}');

        return Payload::from(\is_array($data) || $data instanceof \stdClass ? $data : []);
    }
}

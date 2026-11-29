<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\ClaimTokens;
use App\Auth\User;
use App\Doc\AccessDenied;
use App\Doc\DeepMerge;
use App\Doc\DocumentStore;
use App\Doc\GamePromoter;
use App\Doc\Json;
use App\Auth\UserRepository;
use App\Mail\LeagueMailer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AdminController
{
    public function __construct(
        private readonly DocumentStore $docs,
        private readonly ClaimTokens $claims,
        private readonly GamePromoter $promoter,
        private readonly UserRepository $users,
        private readonly LeagueMailer $mailer,
    ) {
    }

    #[Route('/api/admin/claim-link', methods: ['POST'])]
    public function claimLink(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $playerId = $this->playerId($request, $user);
        $token = $this->claims->issue($playerId, $user?->id);
        $url = $request->getSchemeAndHttpHost().'/#claim-'.$token;
        $expires = new \DateTimeImmutable(ClaimTokens::TTL);
        $email = $this->users->findByPlayer($playerId)?->email;
        $sent = false;
        if (null !== $email && true === (DeepMerge::toArray(Json::decode($request->getContent() ?: '{}'))['send'] ?? false)) {
            $nick = (string) ($this->docs->get('players', $playerId)['nick'] ?? '');
            $sent = $this->mailer->claimLink($email, $nick, $url, $expires->format('j. n. Y'), false);
        }

        return new JsonResponse(['url' => $url, 'expires' => $expires->format('Y-m-d'), 'email' => $email, 'sent' => $sent]);
    }

    #[Route('/api/admin/approve', methods: ['POST'])]
    public function approve(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $playerId = $this->playerId($request, $user);
        $rev = $this->docs->transactional(function (DocumentStore $docs) use ($playerId) {
            $p = $docs->get('players', $playerId) ?? throw new AccessDenied('Hráč nenalezen.');
            unset($p['pending']);
            $p['hidden'] = false;
            $rev = $docs->put('players', $playerId, $p);
            $this->promoter->promote($docs);

            return max($rev, $docs->currentRev());
        });

        return new JsonResponse(['ok' => true, 'rev' => $rev]);
    }

    private function playerId(Request $request, ?User $user): string
    {
        if (!$user?->isAdmin()) {
            throw new AccessDenied('Jen pro správce ligy.');
        }
        $id = DeepMerge::toArray(Json::decode($request->getContent() ?: '{}'))['playerId'] ?? null;
        if (!\is_string($id) || null === $this->docs->get('players', $id)) {
            throw new AccessDenied('Hráč nenalezen.');
        }

        return $id;
    }
}

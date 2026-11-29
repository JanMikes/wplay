<?php

declare(strict_types=1);

namespace App\Auth;

use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use Symfony\Bundle\SecurityBundle\Security;

/** Who is executing the current command. Identity never comes from a payload. */
final readonly class Actor
{
    public function __construct(private Security $security, private DocumentStore $docs)
    {
    }

    public function user(): ?User
    {
        $u = $this->security->getUser();

        return $u instanceof User ? $u : null;
    }

    public function isAdmin(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function requireUser(): User
    {
        return $this->user() ?? throw new AccessDenied('Nejsi přihlášený.');
    }

    public function requireAdmin(): User
    {
        $u = $this->requireUser();
        if (!$u->isAdmin()) {
            throw new AccessDenied('Jen pro správce ligy.');
        }

        return $u;
    }

    /** @return array<string, mixed>|null the actor's approved (not pending, not hidden) player, id included */
    public function approvedPlayer(): ?array
    {
        $id = $this->user()?->playerId;
        $p = null === $id ? null : $this->docs->get('players', $id);

        return null === $p || !empty($p['hidden']) || !empty($p['pending']) ? null : ['id' => $id] + $p;
    }

    /** @return array<string, mixed> */
    public function requireApprovedPlayer(): array
    {
        $this->requireUser();

        return $this->approvedPlayer() ?? throw new AccessDenied('Jen pro schválené hráče ligy.');
    }
}

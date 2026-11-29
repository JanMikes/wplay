<?php

declare(strict_types=1);

namespace App\Game;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use App\Doc\Ids;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class SaveProposalHandler
{
    /** A player may have at most this many proposals waiting for votes. */
    public const int MAX_OPEN = 5;

    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
        private ProposalPromoter $promoter,
        private ClockInterface $clock,
    ) {
    }

    /** @return array{id: string} */
    public function __invoke(SaveProposal $c): array
    {
        $user = $this->actor->requireUser();
        $me = $this->actor->isAdmin() ? $this->actor->approvedPlayer() : $this->actor->requireApprovedPlayer();
        $existing = null === $c->proposalId ? null : $this->docs->get('proposals', $c->proposalId);
        if (null !== $c->proposalId && null === $existing) {
            throw new AccessDenied('Návrh nenalezen (možná už byl schválen).');
        }
        if (null !== $existing && ($existing['uid'] ?? null) !== $user->id && !$this->actor->isAdmin()) {
            throw new AccessDenied('Tohle není tvůj návrh.');
        }
        if (null === $existing && !$this->actor->isAdmin()) {
            $open = array_filter($this->docs->all('proposals'), static fn (array $p) => ($p['uid'] ?? null) === $user->id);
            if (\count($open) >= self::MAX_OPEN) {
                throw new AccessDenied('Můžeš mít nejvýš '.self::MAX_OPEN.' otevřených návrhů.');
            }
        }
        $id = $c->proposalId ?? Ids::new('n', $this->docs, 'proposals');
        $this->docs->put('proposals', $id, [
            'id' => $id, 'name' => $c->name, 'bonus' => $c->bonus, 'rules' => $c->rules,
            'by' => $existing['by'] ?? $me['id'] ?? null,
            'uid' => $existing['uid'] ?? $user->id,
            'ts' => $existing['ts'] ?? (int) $this->clock->now()->format('Uv'),
        ]);
        $this->promoter->promote();

        return ['id' => $id];
    }
}

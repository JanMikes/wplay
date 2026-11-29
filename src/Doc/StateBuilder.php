<?php

declare(strict_types=1);

namespace App\Doc;

use App\Auth\User;
use App\Auth\UserRepository;
use Symfony\Component\Clock\ClockInterface;

/** Builds the per-viewer sync payload for GET /api/state. */
final readonly class StateBuilder
{
    public function __construct(
        private DocumentStore $docs,
        private UserRepository $users,
        private ClockInterface $clock, // the same clock the handlers use, so the UI's offset matches the stored times
    ) {
    }

    /** @return array<string, mixed> */
    public function build(int $since, ?User $user): array
    {
        $rev = $this->docs->currentRev();
        if ($since > $rev) {
            $since = 0; // the server was restored/reset: force a full resync
        }
        $full = 0 === $since;
        $admin = $user?->isAdmin() ?? false;

        $docs = [];
        foreach ($this->docs->changedSince($since) as $d) {
            $rev = max($rev, $d['rev']);
            $data = $d['data'];
            // Pending (unapproved) registrations are visible only to admins and to their owner.
            if ('players' === $d['c'] && null !== $data && !empty($data['pending']) && !$admin && $user?->playerId !== $d['id']) {
                $data = null;
            }
            if (null === $data && $full) {
                continue;
            }
            $docs[] = ['c' => $d['c'], 'id' => $d['id'], 'data' => null === $data ? null : Json::normalize($data)];
        }

        return [
            'rev' => $rev,
            'full' => $full,
            'now' => (int) $this->clock->now()->format('Uv'),
            'docs' => $docs,
            'me' => null === $user ? null : [
                'id' => $user->id,
                'admin' => $admin,
                'playerId' => $user->playerId,
                'email' => $user->email,
                'emails' => $admin ? (object) $this->emailsByPlayer() : null,
            ],
        ];
    }

    /** @return array<string, string> */
    private function emailsByPlayer(): array
    {
        $out = [];
        foreach ($this->users->all() as $u) {
            if (null !== $u->playerId && null !== $u->email) {
                $out[$u->playerId] = $u->email;
            }
        }

        return $out;
    }
}
